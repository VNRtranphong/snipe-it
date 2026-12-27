<?php

namespace App\Listeners;

use App\Events\CheckoutableCheckedIn;
use App\Events\CheckoutableCheckedOut;
use App\Models\Asset;
use App\Models\Component;
use App\Services\BudgetAppClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Đẩy xuất spare part sang budget app.
 *
 * - Component checkout vào Asset: vật tư thay thế nhỏ, khớp part theo
 *   `serial` của Component = mã kỹ thuật trong budget app.
 * - Asset checkout: thiết bị dự phòng, khớp theo serial của Asset.
 *
 * Lỗi mạng chỉ ghi log, không chặn thao tác checkout. `budget:sync` chạy mỗi
 * 15 phút sẽ đẩy bù và đối chiếu lại (cả checkin) nên không mất dữ liệu.
 */
class BudgetAppSpareListener
{
    public function __construct(protected BudgetAppClient $budget)
    {
    }

    public function handleCheckedOut(CheckoutableCheckedOut $event): void
    {
        if (! $this->budget->isEnabled()) {
            return;
        }

        try {
            if ($event->checkoutable instanceof Component && $event->checkedOutTo instanceof Asset) {
                $this->pushComponentCheckout($event->checkoutable, $event->checkedOutTo);
            } elseif ($event->checkoutable instanceof Asset) {
                $this->pushSpareUnitOut($event->checkoutable, $event->checkedOutTo);
            }
        } catch (\Throwable $e) {
            Log::warning('Budget app: không đẩy được checkout, chờ budget:sync. '.$e->getMessage());
        }
    }

    public function handleCheckedIn(CheckoutableCheckedIn $event): void
    {
        if (! $this->budget->isEnabled() || ! $event->checkoutable instanceof Asset) {
            return;
        }

        try {
            if ($this->isSpareUnitSerial((string) $event->checkoutable->serial)) {
                $this->budget->post('spare-units/out/'.rawurlencode($this->unitExternalId($event->checkoutable)).'/cancel');
            }
        } catch (\Throwable $e) {
            Log::warning('Budget app: không hoàn kho được thiết bị dự phòng. '.$e->getMessage());
        }
    }

    /**
     * Component checkin không mang id dòng gán, nên việc hủy lệnh xuất do
     * budget:sync đối chiếu (so assigned_qty với lệnh xuất bên budget app).
     */
    protected function pushComponentCheckout(Component $component, Asset $asset): void
    {
        $pivot = DB::table('components_assets')
            ->where('component_id', $component->id)
            ->where('asset_id', $asset->id)
            ->orderByDesc('id')
            ->first();

        if ($pivot !== null && filled($component->serial)) {
            $this->budget->post('spare-parts/out', [
                'part_code' => trim((string) $component->serial),
                'external_id' => self::componentExternalId((int) $pivot->id, (int) $pivot->assigned_qty),
                'qty' => (int) $pivot->assigned_qty,
                'date' => substr((string) $pivot->created_at, 0, 10),
                'asset_tag' => $asset->asset_tag,
                'note' => 'Snipe-IT checkout '.$component->name,
            ]);
        }
    }

    protected function pushSpareUnitOut(Asset $asset, mixed $target): void
    {
        if (! $this->isSpareUnitSerial((string) $asset->serial)) {
            return;
        }

        $payload = [
            'serial' => trim((string) $asset->serial),
            'external_id' => $this->unitExternalId($asset),
            'note' => 'Snipe-IT checkout '.$asset->asset_tag,
        ];

        if ($target instanceof Asset) {
            $payload += ['mode' => 'replace', 'replaced_asset_tag' => $target->asset_tag];
        } else {
            $payload += ['mode' => 'add', 'location' => (string) ($target->name ?? '')];
        }

        $this->budget->post('spare-units/out', $payload);
    }

    /**
     * Chuỗi external_id cho một dòng gán Component. Kèm số lượng để khi checkin
     * một phần (assigned_qty đổi) thì lệnh cũ bị hủy và đẩy lại đúng số lượng.
     */
    public static function componentExternalId(int $pivotId, int $qty): string
    {
        return 'snipe-comp-'.$pivotId.'-q'.$qty;
    }

    protected function unitExternalId(Asset $asset): string
    {
        return 'snipe-asset-'.$asset->id;
    }

    protected function isSpareUnitSerial(string $serial): bool
    {
        $serial = mb_strtolower(trim($serial));

        return $serial !== '' && in_array($serial, self::spareSerials($this->budget), true);
    }

    /**
     * Serial các thiết bị dự phòng của budget app (cả trong kho lẫn đã xuất),
     * nhớ 5 phút để không gọi budget app ở mỗi lần checkout asset thường.
     *
     * @return array<int, string>
     */
    public static function spareSerials(BudgetAppClient $budget): array
    {
        return Cache::remember('budget_spare_serials', 300, function () use ($budget): array {
            $serials = [];
            foreach (['in', 'out'] as $status) {
                foreach ($budget->get('spare-units', ['status' => $status])['rows'] ?? [] as $row) {
                    if (filled($row['serial'] ?? null)) {
                        $serials[] = mb_strtolower(trim((string) $row['serial']));
                    }
                }
            }

            return $serials;
        });
    }
}
