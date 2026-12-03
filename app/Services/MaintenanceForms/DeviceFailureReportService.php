<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use Illuminate\Support\Carbon;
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
     * Devices ranked by number of incidents in the period.
     *
     * @return list<array{asset_id:int,asset_tag:?string,asset_name:?string,model_name:?string,site_name:?string,incident_count:int,last_incident:?string,avg_repair_days:?float}>
     */
    public function byAsset(Carbon $from, Carbon $to, int $limit = 200): array
    {
        return $this->baseQuery($from, $to)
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
     * Incidents (asset maintenances) that started in the range, joined to their
     * live asset. Shared by both reports.
     */
    private function baseQuery(Carbon $from, Carbon $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('maintenances as m')
            ->join('assets as a', 'a.id', '=', 'm.item_id')
            ->where('m.item_type', Asset::class)
            ->whereNull('m.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereBetween('m.start_date', [$from, $to]);
    }
}
