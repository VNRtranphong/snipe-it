<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Builds the lifecycle timeline of a single asset — creation, checkouts and
 * checkins, transfers (location changes) and incidents — newest first, by
 * merging action_logs with the maintenances table.
 *
 * Runs only when an asset's timeline page is opened, scoped to that one asset
 * (indexed item_id lookups), so it adds no load to any other request.
 */
class DeviceTimelineService
{
    /**
     * Timeline events for one asset, newest first.
     *
     * @return list<array{at:\Carbon\Carbon,kind:string,icon:string,color:string,title:string,detail:string,user:?string}>
     */
    public function timeline(int $assetId): array
    {
        $logs = DB::table('action_logs')
            ->where('item_type', Asset::class)
            ->where('item_id', $assetId)
            ->whereIn('action_type', ['create', 'checkout', 'checkin from', 'update'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'action_type', 'target_type', 'target_id', 'location_id', 'log_meta', 'note', 'created_by', 'created_at', 'action_date']);

        [$users, $locations] = $this->decorations($logs);

        $events = [];

        foreach ($logs as $log) {
            $event = $this->eventForLog($log, $users, $locations);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        foreach ($this->incidents($assetId) as $event) {
            $events[] = $event;
        }

        usort($events, fn (array $a, array $b): int => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());

        return $events;
    }

    /**
     * Load the users and locations referenced by the logs, keyed by id.
     *
     * @return array{0:\Illuminate\Support\Collection,1:\Illuminate\Support\Collection}
     */
    private function decorations(\Illuminate\Support\Collection $logs): array
    {
        $userIds = [];
        $locIds = [];

        foreach ($logs as $log) {
            if ($log->created_by) {
                $userIds[] = $log->created_by;
            }
            if (str_ends_with((string) $log->target_type, 'User') && $log->target_id) {
                $userIds[] = $log->target_id;
            }
            $move = TransferReportService::moveOfLog($log);
            if ($move) {
                $locIds[] = $move['from'];
                $locIds[] = $move['to'];
            }
        }

        $users = User::withTrashed()
            ->whereIn('id', array_filter(array_unique($userIds)))
            ->get()
            ->keyBy('id');

        $locations = Location::withTrashed()
            ->with('parent')
            ->whereIn('id', array_filter(array_unique($locIds)))
            ->get()
            ->keyBy('id');

        return [$users, $locations];
    }

    /**
     * Turn one action_logs row into a timeline event, or null to skip it.
     *
     * @return array{at:\Carbon\Carbon,kind:string,icon:string,color:string,title:string,detail:string,user:?string}|null
     */
    private function eventForLog(object $log, \Illuminate\Support\Collection $users, \Illuminate\Support\Collection $locations): ?array
    {
        $at = Carbon::parse($log->action_date ?: $log->created_at);
        $actor = $this->userName($users->get($log->created_by));
        $move = TransferReportService::moveOfLog($log);

        switch ($log->action_type) {
            case 'create':
                return $this->event($at, 'create', 'fa-plus-circle', 'green', 'Nhập thiết bị', '', $actor);

            case 'checkout':
                if (str_ends_with((string) $log->target_type, 'User')) {
                    $who = $this->userName($users->get($log->target_id));

                    return $this->event($at, 'checkout', 'fa-sign-out-alt', 'aqua', 'Bàn giao', $who ? 'Cho '.$who : '', $actor);
                }
                $to = $move ? $this->placeLabel($locations->get($move['to'])) : '';

                return $this->event($at, 'checkout', 'fa-sign-out-alt', 'aqua', 'Bàn giao', $to !== '' ? 'Về '.$to : '', $actor);

            case 'checkin from':
                $from = $move ? $this->placeLabel($locations->get($move['from'])) : '';

                return $this->event($at, 'checkin', 'fa-sign-in-alt', 'yellow', 'Thu hồi', $from !== '' ? 'Từ '.$from : '', $actor);

            case 'update':
                if (! $move) {
                    return null;
                }
                $from = $this->placeLabel($locations->get($move['from']));
                $to = $this->placeLabel($locations->get($move['to']));
                $title = $move['kind'] === 'default' ? 'Đổi rạp mặc định' : 'Điều chuyển';

                return $this->event($at, 'transfer', 'fa-exchange-alt', 'purple', $title, ($from !== '' ? $from : '—').' → '.($to !== '' ? $to : '—'), $actor);
        }

        return null;
    }

    /**
     * Incident / maintenance events for the asset.
     *
     * @return list<array{at:\Carbon\Carbon,kind:string,icon:string,color:string,title:string,detail:string,user:?string}>
     */
    private function incidents(int $assetId): array
    {
        $rows = DB::table('maintenances')
            ->where('item_type', Asset::class)
            ->where('item_id', $assetId)
            ->whereNull('deleted_at')
            ->orderByDesc('start_date')
            ->limit(500)
            ->get(['id', 'name', 'start_date', 'completed_at', 'url']);

        $events = [];

        foreach ($rows as $m) {
            $at = Carbon::parse($m->start_date);
            $desc = trim((string) $m->url);
            $status = $m->completed_at
                ? 'Xong '.Carbon::parse($m->completed_at)->format('d/m/Y')
                : 'Chưa xong';
            $detail = $desc !== '' ? $desc.' · '.$status : $status;

            $events[] = $this->event($at, 'incident', 'fa-wrench', 'red', $m->name ?: 'Sự cố / bảo trì', $detail, null);
        }

        return $events;
    }

    /**
     * Display label of a location ("Rạp – Hall 3"), or '' when unknown.
     */
    private function placeLabel(?Location $loc): string
    {
        return $loc ? TransferReportService::placeOf($loc)['label'] : '';
    }

    /**
     * Full name of a user, falling back to the username.
     */
    private function userName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        $name = trim(((string) ($user->first_name ?? '')).' '.((string) ($user->last_name ?? '')));

        return $name !== '' ? $name : ($user->username ?? null);
    }

    /**
     * @return array{at:\Carbon\Carbon,kind:string,icon:string,color:string,title:string,detail:string,user:?string}
     */
    private function event(Carbon $at, string $kind, string $icon, string $color, string $title, string $detail, ?string $user): array
    {
        return [
            'at' => $at,
            'kind' => $kind,
            'icon' => $icon,
            'color' => $color,
            'title' => $title,
            'detail' => $detail,
            'user' => $user,
        ];
    }
}
