<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Thiết bị hay hỏng" — ranks devices (and device models) by how many
 * incidents they logged in a period, with the average repair time, so repeat
 * offenders stand out as replacement candidates.
 *
 * Each report is a single grouped query over the maintenances table joined to
 * assets, so it runs only when the report page is opened and never touches any
 * other request. It reads across all companies (raw query, no company scope),
 * which suits a chain-wide view.
 */
class DeviceFailureReportService
{
    /**
     * At or above this many incidents, a device is flagged as a replacement
     * candidate (highlighted red on screen and in the export).
     */
    public const REPEAT_THRESHOLD = 3;

    /**
     * Devices ranked by number of incidents in the period.
     *
     * @return list<array{asset_id:int,asset_tag:?string,asset_name:?string,model_name:?string,site_name:?string,incident_count:int,last_incident:?string,avg_repair_days:?float}>
     */
    public function byAsset(Carbon $from, Carbon $to, int $limit = 200, ?array $locationIds = null): array
    {
        return $this->baseQuery($from, $to, $locationIds)
            ->leftJoin('models as mo', 'mo.id', '=', 'a.model_id')
            ->leftJoin('locations as l', 'l.id', '=', 'a.rtd_location_id')
            ->groupBy('m.item_id', 'a.asset_tag', 'a.name', 'mo.name', 'l.name')
            ->select([
                'm.item_id as asset_id',
                'a.asset_tag',
                'a.name as asset_name',
                'mo.name as model_name',
                'l.name as site_name',
                DB::raw('COUNT(*) as incident_count'),
                DB::raw('MAX(m.start_date) as last_incident'),
                DB::raw('ROUND(AVG(CASE WHEN m.completed_at IS NOT NULL THEN DATEDIFF(m.completed_at, m.start_date) END), 1) as avg_repair_days'),
            ])
            ->orderByDesc('incident_count')
            ->orderByDesc('last_incident')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => (array) $row)
            ->all();
    }

    /**
     * Asset models ranked by number of incidents in the period, with how many
     * distinct devices of that model were involved.
     *
     * @return list<array{model_id:?int,model_name:?string,incident_count:int,device_count:int}>
     */
    public function byModel(Carbon $from, Carbon $to, int $limit = 50): array
    {
        return $this->baseQuery($from, $to)
            ->leftJoin('models as mo', 'mo.id', '=', 'a.model_id')
            ->groupBy('a.model_id', 'mo.name')
            ->select([
                'a.model_id',
                'mo.name as model_name',
                DB::raw('COUNT(*) as incident_count'),
                DB::raw('COUNT(DISTINCT m.item_id) as device_count'),
            ])
            ->orderByDesc('incident_count')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => (array) $row)
            ->all();
    }

    /**
     * Build an .xlsx of both reports (two sheets) and return the saved path.
     */
    public function export(Carbon $from, Carbon $to, string $path): string
    {
        $assetRows = [];
        $assetStyles = [];
        foreach ($this->byAsset($from, $to, 1000) as $i => $r) {
            $assetRows[] = [
                $i + 1,
                $r['asset_tag'] ?: ('#'.$r['asset_id']),
                $r['asset_name'] ?: '',
                $r['model_name'] ?: '',
                $r['site_name'] ?: '',
                (int) $r['incident_count'],
                $r['last_incident'] ? Carbon::parse($r['last_incident'])->format('d/m/Y') : '',
                $r['avg_repair_days'] !== null ? $r['avg_repair_days'] : '',
            ];
            if ((int) $r['incident_count'] >= self::REPEAT_THRESHOLD) {
                $assetStyles[$i] = 'red';
            }
        }

        $modelRows = [];
        foreach ($this->byModel($from, $to, 500) as $i => $r) {
            $modelRows[] = [
                $i + 1,
                $r['model_name'] ?: '',
                (int) $r['incident_count'],
                (int) $r['device_count'],
            ];
        }

        $period = $from->format('d/m/Y').' - '.$to->format('d/m/Y');

        $w = new SimpleXlsxWriter;
        $w->addSheet(
            'Theo thiết bị',
            ['STT', 'Mã TS', 'Tên thiết bị', 'Model', 'Rạp', 'Số sự cố', 'Lần gần nhất', 'TB sửa (ngày)'],
            $assetRows,
            [
                'title' => 'THIẾT BỊ HAY HỎNG',
                'subtitle' => 'Kỳ '.$period.'  |  Tô đỏ: ≥ '.self::REPEAT_THRESHOLD.' sự cố  |  Xuất lúc '.date('d/m/Y H:i'),
                'widths' => [5, 16, 28, 20, 20, 10, 14, 14],
                'rowStyles' => $assetStyles,
            ]
        );
        $w->addSheet(
            'Theo model',
            ['STT', 'Model', 'Số sự cố', 'Số thiết bị'],
            $modelRows,
            [
                'title' => 'THEO MODEL',
                'subtitle' => 'Kỳ '.$period,
                'widths' => [5, 30, 12, 12],
            ]
        );

        return $w->save($path);
    }

    /**
     * Incidents (asset maintenances) that started in the range, joined to their
     * live asset. Shared by both reports.
     */
    private function baseQuery(Carbon $from, Carbon $to, ?array $locationIds = null): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('maintenances as m')
            ->join('assets as a', 'a.id', '=', 'm.item_id')
            ->where('m.item_type', Asset::class)
            ->whereNull('m.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereBetween('m.start_date', [$from, $to]);

        if ($locationIds !== null) {
            $query->whereIn('a.rtd_location_id', $locationIds);
        }

        return $query;
    }
}
