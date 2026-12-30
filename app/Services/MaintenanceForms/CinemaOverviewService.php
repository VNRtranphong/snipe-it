<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Location;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Per-cinema overview: headline numbers and recent incidents for one location
 * (a cinema plus its child halls). Each piece is a small scoped query that
 * runs only when the cinema page is opened, so it adds no load elsewhere.
 */
class CinemaOverviewService
{
    /**
     * Locations for the picker.
     *
     * @return array<int,string> id => name
     */
    public function locations(): array
    {
        return Location::orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * The cinema itself plus its direct child halls.
     *
     * @return list<int>
     */
    public function scopeIds(int $locationId): array
    {
        return DB::table('locations')
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('id', $locationId)->orWhere('parent_id', $locationId))
            ->pluck('id')
            ->map(fn ($v): int => (int) $v)
            ->all();
    }

    /**
     * Headline numbers for a cinema over the last 12 months.
     *
     * @return array{devices:int,open_incidents:int,incidents_12m:int,avg_repair_days:?float}
     */
    public function summary(int $locationId): array
    {
        $ids = $this->scopeIds($locationId);

        $devices = DB::table('assets')
            ->whereIn('rtd_location_id', $ids)
            ->whereNull('deleted_at')
            ->whereNotIn('status_id', InventoryRepository::brokenStatusIds())
            ->count();

        $open = $this->incidentQuery($ids)
            ->whereNull('m.completed_at')
            ->count();

        $from = Carbon::now()->subYear();
        $recent = $this->incidentQuery($ids)->where('m.start_date', '>=', $from);

        $incidents12m = (clone $recent)->count();
        $avg = (clone $recent)
            ->whereNotNull('m.completed_at')
            ->selectRaw('ROUND(AVG(DATEDIFF(m.completed_at, m.start_date)), 1) as avg_days')
            ->value('avg_days');

        return [
            'devices' => $devices,
            'open_incidents' => $open,
            'incidents_12m' => $incidents12m,
            'avg_repair_days' => $avg !== null ? (float) $avg : null,
        ];
    }

    /**
     * Most recent incidents at the cinema.
     *
     * @return list<array{at:?string,asset_tag:?string,asset_name:?string,name:?string,status:string}>
     */
    public function recentIncidents(int $locationId, int $limit = 10): array
    {
        $ids = $this->scopeIds($locationId);

        return $this->incidentQuery($ids)
            ->orderByDesc('m.start_date')
            ->limit($limit)
            ->get(['m.start_date', 'm.completed_at', 'm.name', 'a.asset_tag', 'a.name as asset_name'])
            ->map(fn ($r): array => [
                'at' => $r->start_date,
                'asset_tag' => $r->asset_tag,
                'asset_name' => $r->asset_name,
                'name' => $r->name,
                'status' => $r->completed_at ? 'Xong' : 'Đang mở',
            ])
            ->all();
    }

    /**
     * Base query of a cinema's incidents (asset maintenances joined to assets).
     */
    private function incidentQuery(array $locationIds): \Illuminate\Database\Query\Builder
    {
        return DB::table('maintenances as m')
            ->join('assets as a', 'a.id', '=', 'm.item_id')
            ->where('m.item_type', Asset::class)
            ->whereNull('m.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereIn('a.rtd_location_id', $locationIds);
    }
}
