<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Location;
use Illuminate\Support\Str;

/**
 * "Thiết bị hư / thanh lý": every asset carrying a broken or disposed status
 * label (see InventoryRepository::BROKEN_STATUS_PATTERNS), across ALL
 * categories. Such assets are excluded from every inventory count, filter and
 * report; this is the one place that lists them.
 */
class BrokenDeviceReportService
{
    /**
     * The full broken/disposed device list, grouped-sortable, with its value.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, value: float}
     */
    public function report(): array
    {
        $ids = InventoryRepository::brokenStatusIds();
        if (! $ids) {
            return ['rows' => [], 'total' => 0, 'value' => 0.0];
        }

        $rows = [];
        $value = 0.0;
        Asset::query()
            ->whereIn('status_id', $ids)
            ->with([
                'model:id,name,category_id',
                'model.category:id,name',
                'status:id,name',
                'location.parent',
                'defaultLoc',
                'assignedTo' => fn ($morph) => $morph->morphWith([Location::class => ['parent']]),
            ])
            ->select(['id', 'name', 'asset_tag', 'serial', 'status_id', 'model_id', 'location_id', 'rtd_location_id', 'assigned_to', 'assigned_type', 'company_id', 'purchase_cost', 'updated_at'])
            ->orderBy('id')
            ->chunk(1000, function ($assets) use (&$rows, &$value): void {
                foreach ($assets as $asset) {
                    [$site, $hall, $guessed] = MaintenanceFormExporter::siteAndHall($asset);
                    $value += (float) $asset->purchase_cost;
                    $rows[] = [
                        'id' => $asset->id,
                        'name' => (string) $asset->name,
                        'asset_tag' => (string) $asset->asset_tag,
                        'serial' => (string) $asset->serial,
                        'status' => (string) ($asset->status?->name ?? ''),
                        'category' => (string) ($asset->model?->category?->name ?? ''),
                        'model' => (string) ($asset->model?->name ?? ''),
                        'site' => $site,
                        'hall' => $hall,
                        'hall_guessed' => (bool) $guessed,
                        'cost' => (float) $asset->purchase_cost,
                        'updated' => $asset->updated_at?->format('d/m/Y'),
                    ];
                }
            });

        usort($rows, fn (array $a, array $b): int => strnatcasecmp($a['status'], $b['status'])
            ?: strnatcasecmp($a['category'], $b['category'])
            ?: strnatcasecmp($a['site'], $b['site'])
            ?: strnatcasecmp($a['model'], $b['model'])
            ?: strnatcasecmp($a['serial'], $b['serial']));

        return ['rows' => $rows, 'total' => count($rows), 'value' => $value];
    }

    /**
     * Light count for the overview badge (no row hydration).
     */
    public function count(): int
    {
        $ids = InventoryRepository::brokenStatusIds();

        return $ids ? Asset::whereIn('status_id', $ids)->count() : 0;
    }

    /**
     * Excel export of the broken-device report.
     *
     * @param  array{rows: list<array<string, mixed>>, total: int, value: float}  $report
     */
    public function export(array $report, string $path): string
    {
        $rows = [];
        foreach ($report['rows'] as $i => $r) {
            $rows[] = [
                $i + 1,
                $r['status'],
                $r['category'],
                $r['model'],
                $r['name'] !== '' ? $r['name'] : $r['asset_tag'],
                $r['serial'],
                $r['asset_tag'],
                $r['site'] !== '' ? $r['site'] : InventoryRepository::NO_SITE,
                $r['hall'] !== '' ? 'Hall '.$r['hall'].($r['hall_guessed'] ? '*' : '') : '',
                $r['cost'] ? number_format($r['cost'], 0, ',', '.').' đ' : '',
            ];
        }

        $w = new SimpleXlsxWriter;
        $w->addSheet(
            'Thiết bị hư',
            ['STT', 'Status', 'Category', 'Model', 'Tên thiết bị', 'Serial', 'Mã TS', 'Rạp / nơi để', 'Phòng', 'Giá mua'],
            $rows,
            [
                'title' => 'THIẾT BỊ HƯ / ĐÃ THANH LÝ',
                'subtitle' => 'Tổng '.$report['total'].' thiết bị  |  Giá trị '
                    .number_format($report['value'], 0, ',', '.').' đ  |  Xuất lúc '.date('d/m/Y H:i'),
                'widths' => [5, 24, 18, 18, 30, 20, 14, 24, 12, 16],
            ]
        );

        return $w->save($path);
    }
}
