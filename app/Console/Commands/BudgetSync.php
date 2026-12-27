<?php

namespace App\Console\Commands;

use App\Listeners\BudgetAppSpareListener;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Component;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\BudgetAppClient;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Đồng bộ hai chiều spare part với budget app.
 *
 * Khớp part theo `serial` của Component = mã kỹ thuật bên budget app.
 *
 *  1. Snipe-IT -> app: Component mới (chưa có part) được tạo thành part ở kho kỹ
 *     thuật; Component tăng số lượng thì app nhập thêm; giảm số lượng thì app trừ.
 *  2. Checkout Component vào Asset -> app ghi xuất cho rạp (đối chiếu cả checkin).
 *  3. App -> Snipe-IT: kéo tồn, tồn tối thiểu, giá về Component. Part còn tồn mà
 *     chưa có Component thì tự tạo (trừ khi --no-create); hết hàng thì không tạo.
 *
 * Mốc "lần đồng bộ trước" của mỗi Component lưu ở bảng budget_component_sync
 * (tự tạo lần đầu chạy) để biết phần số lượng thay đổi bên Snipe-IT.
 */
class BudgetSync extends Command
{
    protected $signature = 'budget:sync {--dry-run : Chỉ in ra, không ghi gì} {--no-create : Không tự tạo Component cho part chưa có} {--report : Chỉ in bảng đối chiếu tồn kho giữa budget app và Snipe-IT, không ghi gì} {--prune : Xóa (soft delete) Component do lệnh này tự tạo mà tồn bằng 0 hoặc không còn là spare part, chưa từng checkout}';

    protected $description = 'Đồng bộ spare part hai chiều với budget app';

    private const AUTO_NOTE = 'Tự tạo từ budget app';

    /**
     * Loại hàng được đưa sang Snipe-IT (vật tư không đưa) và tên Category tương ứng.
     * Tên Category phải khớp kindFromCategory() để chiều ngược lại phân loại đúng.
     *
     * @var array<string, string>
     */
    private const KIND_CATEGORIES = ['sp' => 'Spare part', 'tb' => 'Thiết bị dự phòng'];

    public function handle(BudgetAppClient $budget): int
    {
        if (! $budget->isEnabled()) {
            $this->warn('Chưa cấu hình BUDGET_API_TOKEN, bỏ qua.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');

        try {
            if ($this->option('prune')) {
                $this->pruneEmptyComponents($budget, $dry);

                return self::SUCCESS;
            }

            if ($this->option('report')) {
                $this->reportDifferences($budget);

                return self::SUCCESS;
            }

            $this->ensureStateTable($dry);
            $parts = $budget->allParts();
        } catch (\Throwable $e) {
            $this->error('Không đọc được budget app: '.$e->getMessage());

            return self::FAILURE;
        }

        $byCode = $this->indexByCode($parts);
        $conflicts = collect($parts)->where('code_conflict', true)->pluck('part_code')->map(fn ($c) => mb_strtolower($c))->unique()->flip()->all();

        $components = $this->loadComponents();
        $skip = $this->pushLocalChanges($budget, $components, $byCode, $conflicts, $dry);

        if (! $this->option('no-create') && $this->createMissingComponents($components, $parts, $dry)) {
            $components = $this->loadComponents();
        }

        $this->reconcileCheckouts($budget, $components, $byCode, $dry);

        try {
            $fresh = $this->indexByCode($budget->allParts());
        } catch (\Throwable) {
            $fresh = $byCode;
        }

        $this->pullStock($components, $fresh, $skip, $dry);
        $this->reportUnmatched($components, $parts, $fresh);
        Cache::forget('budget_spare_serials');

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<int, \stdClass> Component chưa xóa, có Serial
     */
    protected function loadComponents(): Collection
    {
        return DB::table('components')
            ->leftJoin('categories', 'categories.id', '=', 'components.category_id')
            ->leftJoin('manufacturers', 'manufacturers.id', '=', 'components.manufacturer_id')
            ->whereNull('components.deleted_at')
            ->whereNotNull('components.serial')
            ->where('components.serial', '!=', '')
            ->get(['components.*', 'categories.name as category_name', 'manufacturers.name as manufacturer_name']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @return array<string, array<string, mixed>> mã kỹ thuật (chữ thường) -> part, bỏ part thiếu mã hoặc trùng mã
     */
    protected function indexByCode(array $parts): array
    {
        $index = [];
        foreach ($parts as $part) {
            if ($part['has_tech_code'] && ! $part['code_conflict']) {
                $index[mb_strtolower($part['part_code'])] = $part;
            }
        }

        return $index;
    }

    protected function ensureStateTable(bool $dry): void
    {
        if (! $dry && ! Schema::hasTable('budget_component_sync')) {
            Schema::create('budget_component_sync', function ($table): void {
                $table->unsignedInteger('component_id')->primary();
                $table->integer('synced_qty');
                $table->timestamp('synced_at')->nullable();
            });
        }
    }

    /**
     * @return array<int, int> component_id => số lượng tổng ở lần đồng bộ trước
     */
    protected function syncedQuantities(): array
    {
        return Schema::hasTable('budget_component_sync')
            ? DB::table('budget_component_sync')->pluck('synced_qty', 'component_id')->map(fn ($q) => (int) $q)->all()
            : [];
    }

    protected function rememberQuantity(int $componentId, int $qty): void
    {
        DB::table('budget_component_sync')->updateOrInsert(['component_id' => $componentId], ['synced_qty' => $qty, 'synced_at' => now()]);
    }

    /**
     * Đơn giá nhập gần nhất của Component: Unit Cost ở form tạo / hộp Adjust quantity nằm
     * trong order_items.price, không nằm ở bảng components. Không có thì dùng giá mặc định.
     */
    protected function unitCost(\stdClass $component): float
    {
        $price = DB::table('order_items')
            ->where('item_type', Component::class)
            ->where('item_id', $component->id)
            ->where('qty', '>', 0)
            ->whereNotNull('price')
            ->orderByDesc('id')
            ->value('price');

        return (float) ($price ?? $component->default_purchase_cost ?? 0);
    }

    /**
     * loại hàng theo tên Category của Component: "Thiết bị" -> tb, "Vật tư" -> vt, còn lại spare part.
     */
    protected function kindFromCategory(?string $category): string
    {
        $name = Str::lower(Str::ascii((string) $category));

        return match (true) {
            str_contains($name, 'thiet bi'), str_contains($name, 'device'), str_contains($name, 'equipment') => 'tb',
            str_contains($name, 'vat tu'), str_contains($name, 'supply'), str_contains($name, 'consumable') => 'vt',
            default => 'sp',
        };
    }

    /**
     * Chiều Snipe-IT -> app. Trả về danh sách Component (theo mã) không được kéo ngược
     * về lần này vì chưa đẩy được hoặc đang xung đột.
     *
     * @param  Collection<int, \stdClass>  $components
     * @param  array<string, array<string, mixed>>  $byCode
     * @param  array<string, int>  $conflicts
     * @return array<int, bool> component_id => true
     */
    protected function pushLocalChanges(BudgetAppClient $budget, Collection $components, array $byCode, array $conflicts, bool $dry): array
    {
        $synced = $this->syncedQuantities();
        $skip = [];

        foreach ($components as $component) {
            $code = mb_strtolower(trim((string) $component->serial));
            $total = (int) $component->qty;

            if (isset($conflicts[$code])) {
                $this->warn('Mã '.$component->serial.' đang trùng ở nhiều part bên budget app, bỏ qua '.$component->name);
                $skip[$component->id] = true;

                continue;
            }

            $isAuto = str_starts_with((string) $component->notes, self::AUTO_NOTE);
            $part = $byCode[$code] ?? null;

            if (! array_key_exists($component->id, $synced)) {
                if ($part === null) {
                    $this->line('Tạo part mới bên budget app từ Component: '.$component->name.' ['.$component->serial.'] x'.$total);
                    if (! $dry) {
                        $result = $budget->post('spare-parts/in', [
                            'part_code' => trim((string) $component->serial),
                            'name' => $component->name,
                            'qty' => $total,
                            'price' => $this->unitCost($component),
                            'kind' => $this->kindFromCategory($component->category_name),
                            'brand' => $component->manufacturer_name,
                            'model' => $component->model_number,
                            'min_qty' => (int) $component->min_amt,
                            'external_id' => 'snipe-newcomp-'.$component->id,
                            'note' => 'Nhập từ Snipe-IT (Component mới)',
                        ]);
                        if ($result['_status'] >= 400) {
                            $this->warn('  Budget app từ chối: '.($result['error'] ?? $result['_status']));
                            $skip[$component->id] = true;

                            continue;
                        }
                        $this->rememberQuantity($component->id, $total);
                    }
                } elseif ($isAuto) {
                    if (! $dry) {
                        $this->rememberQuantity($component->id, $total);
                    }
                } else {
                    $this->warn('Component '.$component->name.' ['.$component->serial.'] trùng mã với part đã có bên budget app ('.$part['name'].'). Không ghi đè, hãy dùng Component đã có hoặc đổi Serial.');
                    $skip[$component->id] = true;
                }

                continue;
            }

            $delta = $total - $synced[$component->id];
            if ($delta === 0 || $part === null) {
                continue;
            }

            $ext = 'snipe-qty-'.$component->id.'-'.$synced[$component->id].'-'.$total;
            $this->line(($delta > 0 ? 'Nhập thêm ' : 'Giảm ').abs($delta).' cho '.$component->name.' ['.$component->serial.'] bên budget app');
            if ($dry) {
                continue;
            }

            $result = $delta > 0
                ? $budget->post('spare-parts/in', [
                    'part_code' => trim((string) $component->serial),
                    'qty' => $delta,
                    'price' => $this->unitCost($component),
                    'external_id' => $ext,
                    'note' => 'Nhập thêm từ Snipe-IT',
                ])
                : $budget->post('spare-parts/adjust', [
                    'part_code' => trim((string) $component->serial),
                    'qty' => abs($delta),
                    'external_id' => $ext,
                    'note' => 'Điều chỉnh giảm từ Snipe-IT',
                ]);

            if ($result['_status'] >= 400) {
                $this->warn('  Budget app từ chối: '.($result['error'] ?? $result['_status']));
                $skip[$component->id] = true;

                continue;
            }
            $this->rememberQuantity($component->id, $total);
        }

        return $skip;
    }

    /**
     * Tạo Component cho các part loại spare part, còn tồn, chưa có Component nào mang mã đó.
     * Serial của Component = mã kỹ thuật.
     *
     * @param  Collection<int, \stdClass>  $components
     * @param  array<int, array<string, mixed>>  $parts
     * @return bool có tạo mới ít nhất một Component hay không
     */
    protected function createMissingComponents(Collection $components, array $parts, bool $dry): bool
    {
        $existing = $components->map(fn ($c) => mb_strtolower(trim((string) $c->serial)))->flip()->all();
        $missing = [];
        foreach ($this->indexByCode($parts) as $key => $part) {
            if (isset(self::KIND_CATEGORIES[$part['kind'] ?? 'sp']) && ! isset($existing[$key]) && (int) floor($part['stock']) >= 1) {
                $missing[$key] = $part;
            }
        }

        if ($missing === []) {
            return false;
        }

        if ($dry) {
            $this->line('Sẽ tạo '.count($missing).' Component mới (Spare part: '.collect($missing)->where('kind', 'sp')->count().', Thiết bị dự phòng: '.collect($missing)->where('kind', 'tb')->count().').');

            return false;
        }

        $categories = [];
        foreach (self::KIND_CATEGORIES as $kind => $name) {
            $categories[$kind] = Category::withTrashed()->firstOrCreate(['name' => $name, 'category_type' => 'component']);
        }
        $creator = Schema::hasColumn('components', 'created_by')
            ? DB::table('users')->where('activated', 1)->orderBy('id')->value('id')
            : null;

        foreach ($missing as $part) {
            $component = new Component;
            $component->forceFill([
                'name' => mb_substr((string) $part['name'], 0, 255),
                'serial' => $part['part_code'],
                'category_id' => $categories[$part['kind'] ?? 'sp']->id,
                'qty' => max(0, (int) floor($part['stock'])),
                'min_amt' => (int) ceil($part['min_qty']),
                'default_purchase_cost' => $part['price'],
                'notes' => self::AUTO_NOTE.' (kho '.$part['warehouse'].', mã kế toán '.($part['code'] ?: '-').')',
            ]);
            if ($creator !== null) {
                $component->created_by = $creator;
            }
            $component->saveQuietly();
            $this->rememberQuantity((int) $component->id, (int) $component->qty);
            $this->info('Đã tạo Component: '.$part['name'].' ['.$part['part_code'].']');
        }

        return true;
    }

    /**
     * So các dòng gán Component trong Snipe-IT với lệnh xuất đã có bên budget app:
     * thiếu thì đẩy, thừa (đã checkin) hoặc lệch số lượng thì hủy rồi đẩy lại.
     *
     * @param  Collection<int, \stdClass>  $components
     * @param  array<string, array<string, mixed>>  $byCode
     */
    protected function reconcileCheckouts(BudgetAppClient $budget, Collection $components, array $byCode, bool $dry): void
    {
        $have = [];
        foreach ($budget->get('spare-parts/outs', ['prefix' => 'snipe-comp-'])['rows'] ?? [] as $row) {
            $have[$row['external_id']] = $row;
        }

        $want = [];
        $codeById = $components->mapWithKeys(fn ($c) => [$c->id => mb_strtolower(trim((string) $c->serial))]);
        $pivots = DB::table('components_assets')->whereIn('component_id', $components->pluck('id'))->get();

        foreach ($pivots as $pivot) {
            $code = $codeById[$pivot->component_id] ?? null;
            if ($code === null || ! isset($byCode[$code]) || (int) $pivot->assigned_qty < 1) {
                continue;
            }
            $ext = BudgetAppSpareListener::componentExternalId((int) $pivot->id, (int) $pivot->assigned_qty);
            $want[$ext] = [$pivot, $byCode[$code]];
        }

        $stale = array_diff_key($have, $want);
        if (count($stale) > max(10, intdiv(count($have), 2))) {
            $this->warn('Quá nhiều lệnh xuất ('.count($stale).'/'.count($have).') không còn khớp dòng gán nào, nghi cấu hình sai (serial Component?). Bỏ qua bước hủy, hãy kiểm tra rồi chạy lại.');
            $stale = [];
        }

        foreach ($stale as $ext => $row) {
            $this->line('Hủy lệnh xuất đã checkin/lệch: '.$ext);
            if (! $dry) {
                $budget->post('spare-parts/out/'.rawurlencode($ext).'/cancel');
            }
        }

        foreach (array_diff_key($want, $have) as $ext => [$pivot, $part]) {
            $tag = Asset::withTrashed()->whereKey($pivot->asset_id)->value('asset_tag');
            $this->line('Đẩy lệnh xuất: '.$ext.' ('.$part['name'].' x'.$pivot->assigned_qty.')');
            if ($dry) {
                continue;
            }
            $result = $budget->post('spare-parts/out', [
                'part_id' => $part['id'],
                'external_id' => $ext,
                'qty' => (int) $pivot->assigned_qty,
                'date' => substr((string) $pivot->created_at, 0, 10),
                'asset_tag' => $tag,
                'note' => 'Snipe-IT đối chiếu',
            ]);
            if ($result['_status'] >= 400) {
                $this->warn('  Budget app từ chối: '.($result['error'] ?? $result['_status']));
            }
        }
    }

    /**
     * Chiều app -> Snipe-IT: số lượng Component = tồn bên app + số đang checkout.
     *
     * @param  Collection<int, \stdClass>  $components
     * @param  array<string, array<string, mixed>>  $fresh
     * @param  array<int, bool>  $skip
     */
    protected function pullStock(Collection $components, array $fresh, array $skip, bool $dry): void
    {
        foreach ($components as $component) {
            $part = $fresh[mb_strtolower(trim((string) $component->serial))] ?? null;
            if ($part === null || isset($skip[$component->id])) {
                continue;
            }

            $checkedOut = (int) DB::table('components_assets')->where('component_id', $component->id)->sum('assigned_qty');
            $values = [
                'qty' => max(0, (int) floor($part['stock'])) + $checkedOut,
                'min_amt' => (int) ceil($part['min_qty']),
                'default_purchase_cost' => $part['price'],
            ];
            $this->line('Cập nhật '.$component->name.' ['.$part['part_code'].']: tồn '.$part['stock'].', giá '.$part['price']);
            if (! $dry) {
                DB::table('components')->where('id', $component->id)->update($values + ['updated_at' => now()]);
                if (Schema::hasTable('budget_component_sync')) {
                    $this->rememberQuantity((int) $component->id, (int) $values['qty']);
                }
                if (str_starts_with((string) $component->notes, self::AUTO_NOTE)) {
                    $this->syncCategory($component, (string) ($part['kind'] ?? 'sp'));
                    $this->syncOrderLedger($component, (int) $values['qty'], (float) $part['price']);
                }
            }
        }
    }

    /**
     * Component tự tạo đổi loại bên app (spare part <-> thiết bị) thì đổi Category theo.
     */
    protected function syncCategory(\stdClass $component, string $kind): void
    {
        if (! isset(self::KIND_CATEGORIES[$kind]) || $this->kindFromCategory($component->category_name ?? null) === $kind) {
            return;
        }

        $category = Category::withTrashed()->firstOrCreate(['name' => self::KIND_CATEGORIES[$kind], 'category_type' => 'component']);
        DB::table('components')->where('id', $component->id)->update(['category_id' => $category->id]);
    }

    /**
     * Snipe-IT tính "Last Unit Cost" và tổng giá trị từ dòng đơn nhập (order_items), không từ cột
     * giá của Component. Component do lệnh này tự tạo chỉ có một dòng đơn nhập duy nhất, nên giữ
     * dòng đó khớp với số lượng và đơn giá trung bình bên budget app. Component đã có nhiều dòng
     * đơn nhập (do người dùng Adjust quantity) thì không đụng tới.
     */
    protected function syncOrderLedger(\stdClass $component, int $qty, float $price): void
    {
        $items = OrderItem::query()->where('item_type', Component::class)->where('item_id', $component->id)->get();

        if ($items->count() === 1) {
            $item = $items->first();
            if ($qty > 0 && ((int) $item->qty !== $qty || (float) $item->price !== $price)) {
                $item->qty = $qty;
                $item->price = $price;
                $item->saveQuietly();
            }

            return;
        }

        if ($items->isEmpty() && $qty > 0) {
            $order = new Order([
                'order_number' => null,
                'supplier_id' => null,
                'company_id' => $component->company_id,
                'purchase_date' => null,
                'currency' => \App\Models\Setting::getSettings()?->default_currency,
            ]);
            $order->created_by = $component->created_by ?? null;
            $order->saveQuietly();

            $item = new OrderItem([
                'order_id' => $order->id,
                'item_type' => Component::class,
                'item_id' => $component->id,
                'qty' => $qty,
                'price' => $price,
            ]);
            $item->created_by = $component->created_by ?? null;
            $item->saveQuietly();
        }
    }

    /**
     * Bảng đối chiếu: so từng part spare part còn tồn bên budget app với Component cùng mã.
     */
    protected function reportDifferences(BudgetAppClient $budget): void
    {
        $parts = $budget->allParts();
        $byCode = $this->indexByCode($parts);
        $components = $this->loadComponents();
        $comp = [];
        foreach ($components as $c) {
            $comp[mb_strtolower(trim((string) $c->serial))] = $c;
        }

        $appQty = 0;
        $appValue = 0.0;
        $snipeQty = 0;
        $rows = [];
        foreach ($byCode as $key => $part) {
            $isSpare = isset(self::KIND_CATEGORIES[$part['kind'] ?? 'sp']);
            $stock = (int) floor($part['stock']);
            if ($isSpare && $stock >= 1) {
                $appQty += $stock;
                $appValue += $stock * $part['price'];
            }
            $c = $comp[$key] ?? null;
            $remain = $c === null ? null : (int) $c->qty - (int) DB::table('components_assets')->where('component_id', $c->id)->sum('assigned_qty');
            if ($c !== null) {
                $snipeQty += max(0, (int) $remain);
            }
            if (($isSpare && $stock >= 1 && $remain !== $stock) || ($c !== null && $remain !== $stock)) {
                $rows[] = [$part['part_code'], mb_substr($part['name'], 0, 34), $part['kind'] ?? 'sp', $stock, $remain ?? 'không có'];
            }
        }

        $this->table(['Mã kỹ thuật', 'Tên', 'Loại', 'Tồn app', 'Còn lại Snipe-IT'], $rows);
        $this->line('Spare part + thiết bị còn tồn bên app: '.$appQty.' cái, giá trị '.number_format($appValue).'.');
        $this->line('Tổng "còn lại" của các Component khớp mã bên Snipe-IT: '.$snipeQty.' cái.');
        $this->line('Part vật tư và part hết hàng không nằm trong Snipe-IT là do thiết kế.');
        $withoutCode = collect($parts)->where('has_tech_code', false)->count();
        if ($withoutCode > 0) {
            $this->warn($withoutCode.' part bên app chưa có mã kỹ thuật nên không thể khớp.');
        }
    }

    /**
     * @param  Collection<int, \stdClass>  $components
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<string, array<string, mixed>>  $fresh
     */
    protected function reportUnmatched(Collection $components, array $parts, array $fresh): void
    {
        $have = $components->map(fn ($c) => mb_strtolower(trim((string) $c->serial)))->flip()->all();

        foreach ($fresh as $key => $part) {
            if (! isset($have[$key]) && isset(self::KIND_CATEGORIES[$part['kind'] ?? 'sp']) && (int) floor($part['stock']) >= 1) {
                $this->comment('Chưa có Component trong Snipe-IT cho part '.$part['part_code'].' ('.$part['name'].')');
            }
        }

        $missing = collect($parts)->where('has_tech_code', false)->whereIn('kind', array_keys(self::KIND_CATEGORIES))->count();
        if ($missing > 0) {
            $this->comment($missing.' part spare part bên budget app chưa có mã kỹ thuật nên Snipe-IT không khớp được.');
        }

        $noSerial = DB::table('components')->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('serial')->orWhere('serial', ''))->count();
        if ($noSerial > 0) {
            $this->comment($noSerial.' Component trong Snipe-IT chưa có Serial (mã kỹ thuật) nên không đồng bộ được.');
        }
    }

    /**
     * Dọn các Component do lệnh này tự tạo (ghi chú "Tự tạo từ budget app") mà chưa
     * có dòng gán nào và: số lượng bằng 0, hoặc part không còn là spare part bên
     * budget app (đã đổi thành thiết bị / vật tư). Chỉ soft delete, khôi phục được.
     */
    protected function pruneEmptyComponents(BudgetAppClient $budget, bool $dry): void
    {
        $spareCodes = [];
        foreach ($budget->allParts() as $part) {
            if ($part['has_tech_code'] && isset(self::KIND_CATEGORIES[$part['kind'] ?? 'sp'])) {
                $spareCodes[mb_strtolower($part['part_code'])] = true;
            }
        }

        $ids = DB::table('components')
            ->whereNull('deleted_at')
            ->where('notes', 'like', self::AUTO_NOTE.'%')
            ->whereNotIn('id', DB::table('components_assets')->select('component_id'))
            ->get(['id', 'qty', 'serial'])
            ->filter(fn ($c) => (int) $c->qty <= 0 || ! isset($spareCodes[mb_strtolower(trim((string) $c->serial))]))
            ->pluck('id');

        $this->line('Component tự tạo, chưa checkout, tồn 0 hoặc không còn là spare part: '.$ids->count());
        if (! $dry && $ids->isNotEmpty()) {
            DB::table('components')->whereIn('id', $ids)->update(['deleted_at' => now()]);
            $this->info('Đã xóa (soft delete) '.$ids->count().' Component.');
        }
    }
}
