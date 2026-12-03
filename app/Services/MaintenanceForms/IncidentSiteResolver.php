<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Location;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Works out which cinema an asset was in on the day an incident happened,
 * from the asset's own movement history (checkout / checkin / location edits
 * recorded in action_logs). This is what lets an old incident stay counted
 * against the cinema where it actually occurred, even after the asset has
 * been transferred somewhere else.
 *
 * Pure read-only: it computes site/hall, it never writes. Storing the result
 * (so it is stable and auditable) is IncidentDocumentService's job.
 */
class IncidentSiteResolver
{
    /**
     * Resolve the cinema/hall for a batch of incidents.
     *
     * @param  list<array{maintenance_id: int, asset_id: int|null, date: Carbon}>  $items
     * @return array<int, array{site: string, hall: string, location_id: int|null}>  keyed by maintenance_id
     */
    public function resolve(array $items): array
    {
        $assetIds = array_values(array_unique(array_filter(
            array_map(fn ($i) => isset($i['asset_id']) ? (int) $i['asset_id'] : 0, $items)
        )));
        if (! $assetIds) {
            return [];
        }

        $timelines = $this->timelines($assetIds);

        // Location in effect for each incident, then resolve those ids to site/hall in one go.
        $locForItem = [];
        $locIds = [];
        foreach ($items as $it) {
            $mid = (int) $it['maintenance_id'];
            $aid = isset($it['asset_id']) ? (int) $it['asset_id'] : 0;
            $loc = $this->locationAt($timelines[$aid] ?? null, $it['date']);
            $locForItem[$mid] = $loc;
            if ($loc !== null) {
                $locIds[$loc] = true;
            }
        }

        $places = $this->placesOfLocations(array_keys($locIds));

        $out = [];
        foreach ($locForItem as $mid => $loc) {
            $p = $loc !== null ? ($places[$loc] ?? null) : null;
            $out[$mid] = [
                'site' => $p['site'] ?? '',
                'hall' => $p['hall'] ?? '',
                'location_id' => $loc,
            ];
        }

        return $out;
    }

    /**
     * Convenience for a single incident.
     *
     * @return array{site: string, hall: string, location_id: int|null}
     */
    public function resolveOne(int $maintenanceId, ?int $assetId, Carbon $date): array
    {
        $r = $this->resolve([['maintenance_id' => $maintenanceId, 'asset_id' => $assetId, 'date' => $date]]);

        return $r[$maintenanceId] ?? ['site' => '', 'hall' => '', 'location_id' => null];
    }

    /**
     * Per-asset movement history, oldest first.
     *
     * @param  list<int>  $assetIds
     * @return array<int, array{events: list<array{date: Carbon, to: int|null}>, first_from: int|null}>
     */
    private function timelines(array $assetIds): array
    {
        $byAsset = [];
        foreach (array_chunk($assetIds, 500) as $chunk) {
            $logs = DB::table('action_logs')
                ->where('item_type', Asset::class)
                ->whereIn('item_id', $chunk)
                ->whereIn('action_type', ['checkout', 'checkin from', 'update'])
                ->where(fn ($q) => $q->where('action_type', '!=', 'update')->orWhere('log_meta', 'like', '%location_id%'))
                ->whereNull('deleted_at')
                ->orderBy('action_date')
                ->orderBy('id')
                ->get(['item_id', 'action_type', 'target_type', 'target_id', 'location_id', 'log_meta', 'action_date', 'created_at']);

            foreach ($logs as $log) {
                $move = TransferReportService::moveOfLog($log);
                if ($move === null) {
                    continue;
                }
                $aid = (int) $log->item_id;
                if (! isset($byAsset[$aid])) {
                    // Location before the very first recorded move = where the asset
                    // sat at the start of its history.
                    $byAsset[$aid] = ['events' => [], 'first_from' => $move['from']];
                }
                $byAsset[$aid]['events'][] = [
                    'date' => Carbon::parse($log->action_date ?: $log->created_at),
                    'to' => $move['to'],
                ];
            }
        }

        return $byAsset;
    }

    /**
     * Location id the asset was in on $date: the target of the last move on or
     * before that day, or the pre-history location if the incident predates
     * every recorded move.
     *
     * @param  array{events: list<array{date: Carbon, to: int|null}>, first_from: int|null}|null  $timeline
     */
    private function locationAt(?array $timeline, Carbon $date): ?int
    {
        if ($timeline === null) {
            return null;
        }
        $loc = $timeline['first_from'];
        foreach ($timeline['events'] as $e) {
            if ($e['date']->gt($date)) {
                break;
            }
            if ($e['to'] !== null) {
                $loc = $e['to'];
            }
        }

        return $loc;
    }

    /**
     * @param  list<int>  $locIds
     * @return array<int, array{site: string, hall: string}>
     */
    private function placesOfLocations(array $locIds): array
    {
        if (! $locIds) {
            return [];
        }
        $out = [];
        // Bypass the company scope (keep SoftDeletes) so a site resolves even
        // when this runs without an authenticated user (CLI / scheduler) under
        // FMCS; we only read the location's name and parent here.
        $locations = Location::withoutGlobalScope(\App\Models\CompanyableScope::class)
            ->with(['parent' => fn ($q) => $q->withoutGlobalScope(\App\Models\CompanyableScope::class)->select('id', 'name')])
            ->whereIn('id', $locIds)
            ->get(['id', 'name', 'parent_id']);
        foreach ($locations as $loc) {
            $p = TransferReportService::placeOf($loc);
            $out[(int) $loc->id] = ['site' => $p['site'], 'hall' => $p['hall']];
        }

        return $out;
    }
}
