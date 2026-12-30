<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Location;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * "Bóng đèn Xenon": every xenon lamp (an asset whose category name contains
 * "xenon"), with its serial, cost, where it is installed (which projector and
 * cinema) or how many spares sit in each cinema, and how much of its rated
 * life has been burned.
 *
 * Hours come from two asset custom fields on the "Giờ đèn" fieldset:
 *   - "Giờ xenon"       → rated life in hours (the limit),
 *   - "Giờ đã sử dụng"  → hours already run.
 * % life = used / limit. Values are read tolerantly (digits only) so the
 * fields work whether their format is NUMERIC or free text.
 *
 * Everything is a few scoped queries that run only when the page/export is
 * opened; nothing here touches any other request.
 */
class XenonLampReportService
{
    /** Amber from this % of rated life; at/over 100% the lamp is "hết tuổi thọ". */
    public const WARN_PCT = 80;

    /** A lamp counts as installed when it is checked out to a projector (asset). */
    private function isInstalled(Asset $lamp): bool
    {
        return $lamp->assigned_type === Asset::class && $lamp->assigned_to !== null;
    }

    /**
     * @return array{
     *     ready: bool, fields: array{limit: ?string, used: ?string},
     *     rows: list<array<string, mixed>>, stock: list<array{site: string, count: int}>,
     *     total: int, installed: int, spare: int, value: float,
     *     over: int, warn: int
     * }
     */
    public function report(): array
    {
        [$limitCol, $usedCol] = $this->fieldColumns();
        $categoryIds = $this->categoryIds();

        if (! $categoryIds) {
            return self::empty($limitCol, $usedCol);
        }

        $select = ['id', 'name', 'asset_tag', 'serial', 'model_id', 'status_id', 'location_id', 'rtd_location_id', 'assigned_to', 'assigned_type', 'company_id', 'purchase_cost'];
        foreach ([$limitCol, $usedCol] as $col) {
            if ($col && ! in_array($col, $select, true)) {
                $select[] = $col;
            }
        }

        $lamps = Asset::query()
            ->whereHas('model', fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->with([
                'model:id,name',
                'status:id,name',
                'location.parent',
                'defaultLoc',
                'assignedTo' => fn ($morph) => $morph->morphWith([
                    Asset::class => ['location.parent', 'defaultLoc', 'assignedTo', 'model:id,name'],
                    Location::class => ['parent'],
                ]),
            ])
            ->select($select)
            ->orderBy('id')
            ->get();

        $toInt = fn ($v): int => (int) preg_replace('/\D/', '', (string) $v);

        $rows = [];
        $stock = [];
        $value = 0.0;
        $installed = 0;
        foreach ($lamps as $lamp) {
            if (InventoryRepository::isBrokenStatus($lamp->status?->name)) {
                continue; // đèn nhãn hư / thanh lý: để báo cáo thiết bị hư riêng
            }
            $used = $usedCol ? $toInt($lamp->{$usedCol}) : 0;
            $limit = $limitCol ? $toInt($lamp->{$limitCol}) : 0;
            $pct = $limit > 0 ? round(100 * $used / $limit, 1) : null;
            $state = $limit <= 0 ? 'none' : ($used >= $limit ? 'over' : ($pct >= self::WARN_PCT ? 'warn' : 'ok'));

            $isInstalled = $this->isInstalled($lamp);
            if ($isInstalled) {
                $installed++;
                $projector = $lamp->assignedTo;
                [$site] = MaintenanceFormExporter::siteAndHall($projector instanceof Asset ? $projector : null);
                $place = $projector instanceof Asset
                    ? trim(($projector->asset_tag ?: ('#'.$projector->id)).' '.$projector->name)
                    : '';
            } else {
                [$site] = MaintenanceFormExporter::siteAndHall($lamp);
                $place = '';
                $siteKey = $site !== '' ? $site : InventoryRepository::NO_SITE;
                $stock[$siteKey] = ($stock[$siteKey] ?? 0) + 1;
            }

            $value += (float) $lamp->purchase_cost;

            $rows[] = [
                'id' => $lamp->id,
                'asset_tag' => (string) $lamp->asset_tag,
                'serial' => (string) $lamp->serial,
                'name' => (string) $lamp->name,
                'model' => (string) ($lamp->model?->name ?? ''),
                'cost' => (float) $lamp->purchase_cost,
                'status' => (string) ($lamp->status?->name ?? ''),
                'installed' => $isInstalled,
                'projector' => $place,
                'site' => $site,
                'used' => $used,
                'limit' => $limit,
                'pct' => $pct,
                'state' => $state,
            ];
        }

        // Worst first: hết tuổi thọ, rồi sắp hết, rồi theo % giảm dần.
        $order = ['over' => 0, 'warn' => 1, 'ok' => 2, 'none' => 3];
        usort($rows, fn ($a, $b) => ($order[$a['state']] <=> $order[$b['state']])
            ?: (($b['pct'] ?? -1) <=> ($a['pct'] ?? -1))
            ?: strnatcasecmp($a['serial'], $b['serial']));

        $stockOut = [];
        foreach ($stock as $site => $count) {
            $stockOut[] = ['site' => $site, 'count' => $count];
        }
        usort($stockOut, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['site'], $b['site']));

        return [
            'ready' => $limitCol !== null || $usedCol !== null,
            'fields' => ['limit' => $limitCol, 'used' => $usedCol],
            'rows' => $rows,
            'stock' => $stockOut,
            'total' => count($rows),
            'installed' => $installed,
            'spare' => count($rows) - $installed,
            'value' => $value,
            'over' => count(array_filter($rows, fn ($r) => $r['state'] === 'over')),
            'warn' => count(array_filter($rows, fn ($r) => $r['state'] === 'warn')),
        ];
    }

    /**
     * Asset categories whose name marks them as xenon lamps.
     *
     * @return list<int>
     */
    private function categoryIds(): array
    {
        return Category::where('category_type', 'asset')
            ->get(['id', 'name'])
            ->filter(fn ($c) => Str::contains(Str::lower(Str::ascii((string) $c->name)), 'xenon'))
            ->pluck('id')
            ->map(fn ($v): int => (int) $v)
            ->all();
    }

    /**
     * Resolve the two hour custom-field columns by name (accent/case
     * insensitive): "đã sử dụng" is the used-hours field, "xenon" the limit.
     *
     * @return array{0: ?string, 1: ?string} [limitColumn, usedColumn]
     */
    private function fieldColumns(): array
    {
        $limitCol = null;
        $usedCol = null;
        foreach (CustomField::all() as $field) {
            if ($field->field_encrypted) {
                continue;
            }
            $col = $field->db_column_name();
            if (! $col || ! Schema::hasColumn('assets', $col)) {
                continue;
            }
            $name = Str::lower(Str::ascii((string) $field->name));
            if ($usedCol === null && Str::contains($name, 'su dung')) {
                $usedCol = $col;

                continue;
            }
            if ($limitCol === null && Str::contains($name, 'xenon')) {
                $limitCol = $col;
            }
        }

        return [$limitCol, $usedCol];
    }

    /**
     * @return array<string, mixed>
     */
    private static function empty(?string $limitCol, ?string $usedCol): array
    {
        return [
            'ready' => $limitCol !== null || $usedCol !== null,
            'fields' => ['limit' => $limitCol, 'used' => $usedCol],
            'rows' => [],
            'stock' => [],
            'total' => 0,
            'installed' => 0,
            'spare' => 0,
            'value' => 0.0,
            'over' => 0,
            'warn' => 0,
        ];
    }

    /**
     * Build an .xlsx of the lamp list + per-cinema stock and return the path.
     *
     * @param  array<string, mixed>  $report  report() result
     */
    public function export(array $report, string $path): string
    {
        $rows = [];
        $styles = [];
        foreach ($report['rows'] as $i => $r) {
            $rows[] = [
                $i + 1,
                $r['serial'] ?: ('#'.$r['id']),
                $r['model'],
                $r['cost'] ? number_format($r['cost'], 0, ',', '.').' đ' : '',
                $r['installed'] ? 'Đang lắp: '.$r['projector'] : 'Tồn kho',
                $r['site'] !== '' ? $r['site'] : InventoryRepository::NO_SITE,
                $r['used'] ?: '',
                $r['limit'] ?: '',
                $r['pct'] !== null ? $r['pct'].'%' : '',
                $this->stateLabel($r['state']),
            ];
            if (in_array($r['state'], ['over', 'warn'], true)) {
                $styles[$i] = 'red';
            }
        }

        $w = new SimpleXlsxWriter;
        $w->addSheet(
            'Bóng Xenon',
            ['STT', 'Serial', 'Model', 'Giá', 'Vị trí', 'Rạp', 'Giờ đã dùng', 'Giới hạn giờ', '% tuổi thọ', 'Tình trạng'],
            $rows,
            [
                'title' => 'BÓNG ĐÈN XENON MÁY CHIẾU',
                'subtitle' => 'Tổng '.$report['total'].' bóng  |  Đang lắp '.$report['installed'].'  |  Tồn kho '.$report['spare']
                    .'  |  Giá trị '.number_format($report['value'], 0, ',', '.').' đ  |  Xuất lúc '.date('d/m/Y H:i'),
                'widths' => [5, 20, 16, 16, 34, 22, 12, 12, 11, 18],
                'rowStyles' => $styles,
            ]
        );

        $stockRows = [];
        foreach ($report['stock'] as $s) {
            $stockRows[] = [$s['site'], $s['count']];
        }
        $w->addSheet('Tồn theo rạp', ['Rạp', 'Số bóng tồn'], $stockRows, [
            'title' => 'TỒN KHO BÓNG XENON THEO RẠP',
            'widths' => [30, 14],
            'totalRow' => $stockRows ? ['Tổng', $report['spare']] : null,
        ]);

        return $w->save($path);
    }

    private function stateLabel(string $state): string
    {
        return match ($state) {
            'over' => 'Hết tuổi thọ',
            'warn' => 'Sắp hết',
            'ok' => 'Bình thường',
            default => 'Chưa nhập giờ',
        };
    }
}
