<?php

namespace App\Console\Commands;

use App\Listeners\BudgetAppSpareListener;
use App\Models\Asset;
use App\Services\BudgetAppClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Đồng bộ spare part với budget app: đối chiếu lệnh xuất, rồi kéo tồn + giá.
 *
 * Budget app giữ tồn kho và giá; Snipe-IT chỉ phản chiếu: Component có
 * `serial` trùng mã kỹ thuật của part sẽ được cập nhật số lượng, tồn tối
 * thiểu và giá mua mặc định.
 */
class BudgetSync extends Command
{
    protected $signature = 'budget:sync {--dry-run : Chỉ in ra, không ghi gì}';

    protected $description = 'Đồng bộ spare part với budget app (đẩy bù lệnh xuất, kéo tồn kho và giá)';

    public function handle(BudgetAppClient $budget): int
    {
        if (! $budget->isEnabled()) {
            $this->warn('Chưa cấu hình BUDGET_API_TOKEN, bỏ qua.');

            return self::SUCCESS;
        }

        try {
            $parts = $budget->allParts();
        } catch (\Throwable $e) {
            $this->error('Không đọc được budget app: '.$e->getMessage());

            return self::FAILURE;
        }

        $byCode = [];
        foreach ($parts as $part) {
            if ($part['has_tech_code'] && ! $part['code_conflict']) {
                $byCode[mb_strtolower($part['part_code'])] = $part;
            }
        }

        $components = DB::table('components')->whereNull('deleted_at')->whereNotNull('serial')->where('serial', '!=', '')->get();
        $dry = (bool) $this->option('dry-run');

        $this->reconcileCheckouts($budget, $components, $byCode, $dry);
        $this->pullStock($components, $byCode, $parts, $dry);
        Cache::forget('budget_spare_serials');

        return self::SUCCESS;
    }

    /**
     * So các dòng gán Component trong Snipe-IT với lệnh xuất đã có bên budget app:
     * thiếu thì đẩy, thừa (đã checkin) hoặc lệch số lượng thì hủy rồi đẩy lại.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $components
     * @param  array<string, array<string, mixed>>  $byCode
     */
    protected function reconcileCheckouts(BudgetAppClient $budget, $components, array $byCode, bool $dry): void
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
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $components
     * @param  array<string, array<string, mixed>>  $byCode
     * @param  array<int, array<string, mixed>>  $parts
     */
    protected function pullStock($components, array $byCode, array $parts, bool $dry): void
    {
        $fresh = [];
        foreach ($this->freshParts($parts) as $part) {
            $fresh[mb_strtolower($part['part_code'])] = $part;
        }

        $matched = [];
        foreach ($components as $component) {
            $key = mb_strtolower(trim((string) $component->serial));
            $part = $fresh[$key] ?? null;
            if ($part === null || ! isset($byCode[$key])) {
                continue;
            }
            $matched[$key] = true;
            $checkedOut = (int) DB::table('components_assets')->where('component_id', $component->id)->sum('assigned_qty');
            $values = [
                'qty' => max(0, (int) floor($part['stock'])) + $checkedOut,
                'min_amt' => (int) ceil($part['min_qty']),
                'default_purchase_cost' => $part['price'],
            ];
            $this->line('Cập nhật '.$component->name.' ['.$part['part_code'].']: tồn '.$part['stock'].', giá '.$part['price']);
            if (! $dry) {
                DB::table('components')->where('id', $component->id)->update($values + ['updated_at' => now()]);
            }
        }

        foreach ($byCode as $key => $part) {
            if (! isset($matched[$key])) {
                $this->comment('Chưa có Component trong Snipe-IT cho part '.$part['part_code'].' ('.$part['name'].', kho '.$part['warehouse'].')');
            }
        }

        $missing = collect($parts)->where('has_tech_code', false)->count();
        if ($missing > 0) {
            $this->comment($missing.' part bên budget app chưa có mã kỹ thuật nên Snipe-IT không khớp được.');
        }
    }

    /**
     * Đọc lại tồn sau khi đã đẩy bù, để số lượng phản ánh đúng.
     *
     * @param  array<int, array<string, mixed>>  $parts
     * @return array<int, array<string, mixed>>
     */
    protected function freshParts(array $parts): array
    {
        try {
            $parts = app(BudgetAppClient::class)->allParts();
        } catch (\Throwable) {
            // dùng bản đã đọc đầu lệnh
        }

        return array_values(array_filter($parts, fn ($p) => $p['has_tech_code'] && ! $p['code_conflict']));
    }
}
