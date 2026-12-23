<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * "Điều chuyển thiết bị": device moves read from Snipe-IT's own history
 * (checkout to a location, checkin, or an edit of Location / Default
 * Location) and the "Biên bản điều chuyển, bàn giao nội bộ" built from them
 * (template P.QA-QT08-BM01), printed for signature and followed until the
 * signed copy comes back (RETURN_DAYS).
 *
 * The accounting asset code ("Mã tài sản") is written by hand on paper, so
 * it is left empty in the export.
 */
class TransferReportService
{
    public const DOCS = 'transfer_documents';

    public const ITEMS = 'transfer_document_items';

    /** Biên bản number: HO-TEC.PJE/NDU-01-29/11/2026-BBDC */
    public const NUMBER_PREFIX = 'HO-TEC.PJE';

    public const NUMBER_SUFFIX = 'BBDC';

    /** Rows 14…24 of the template. */
    public const MAX_ITEMS = 11;

    /** The signed copy must come back within … days. */
    public const RETURN_DAYS = 7;

    public const FORM_CODE = 'P.QA-QT08-BM01';

    public const SHEET_DOC = 'Mẫu BB Điều chuyển rạp KT';

    public const SHEET_LIST = 'Template Excel điều chuyển';

    /** Entity codes (sheet "Master Data" of the template). */
    public const ENTITIES = [
        'CIN-AGI-LXU' => 'Cinema - Rạp Long Xuyên',
        'CIN-BRV-GMA' => 'Cinema- Vũng Tàu - GO mall',
        'CIN-BTR-BTR' => 'Cinema-Rạp Bến Tre',
        'CIN-CHUNG' => 'Cinema-Chờ phân bổ',
        'CIN-CMA-CMA' => 'Cinema-Rạp Cà Mau',
        'CIN-DAK-BMT' => 'Cinema-Rạp Buôn Mê Thuột',
        'CIN-DEVELOP' => 'Cinema-Develop',
        'CIN-DNA-DBP' => 'Cinema- Rạp Đà Nẵng Aeon Thanh Khê',
        'CIN-DNA-DNA' => 'Cinema-Rạp Đà Nẵng',
        'CIN-DNA-TDT' => 'Cinema-Rạp Tôn Đức Thắng Đà Nẵng',
        'CIN-DTH-CLA' => 'Cinema-Rạp Cao Lãnh',
        'CIN-HCM-BENTHANH' => 'Ben Thanh, GLX',
        'CIN-HCM-BTH' => 'Cinema-Rạp Bình Thạnh',
        'CIN-HCM-HTP' => 'Cinema-Rạp Huỳnh Tấn Phát',
        'CIN-HCM-KDV' => 'Cinema-Rạp KDV',
        'CIN-HCM-LGI' => 'Cinema-Rạp Phú Thọ',
        'CIN-HCM-LTR' => 'Cinema-Rạp Linh Trung, Thủ đức',
        'CIN-HCM-MHP' => 'Cinema-Rạp Mega Hiệp phú',
        'CIN-HCM-NDU' => 'Cinema-Rạp Nguyễn Du',
        'CIN-HCM-NTR' => 'Cinema-Rạp Nguyễn Trãi',
        'CIN-HCM-NVQ' => 'Cinema-Rạp Nguyễn Văn Quá',
        'CIN-HCM-PAR' => 'Cinema-Rạp Parc Mall quận 8',
        'CIN-HCM-PHI' => 'Cinema - Thiso Phan Huy Ích',
        'CIN-HCM-PVC' => 'Cinema-Rạp Phạm Văn Chí',
        'CIN-HCM-QTR' => 'Cinema-Rạp Quang Trung',
        'CIN-HCM-T12' => 'Cinema-Rạp Trung Chánh-Trung tâm văn hóa Quận 12',
        'CIN-HCM-TBI' => 'Cinema-Rạp Tân Bình',
        'CIN-HCM-THS' => 'Cinema - Rạp Thiso',
        'CIN-HCM-TLO' => 'Cinema-Rạp Trường Chinh',
        'CIN-HNO-MLB' => 'Cinema-Rạp Mipec Long Biên',
        'CIN-HNO-TBO' => 'Cinema-Rạp Hà Nội Centre',
        'CIN-HNO-TTH' => 'Cinema-Rạp Tràng Thi',
        'CIN-HPH-NKH' => 'Cinema-Rạp Nguyễn Kim Hải Phòng',
        'CIN-HUE-AEO' => 'Cinema-Rạp Aeon Mall Huế',
        'CIN-KHH-GCO' => 'Galaxy Gold Coast',
        'CIN-KHH-NTR' => 'Galaxy Nha Trang',
        'CIN-LAN-TAN' => 'Cinema-Aeon Tân An, Long An',
        'CIN-LXU-LXU' => 'Cinema-Rap Long Xuyen',
        'CIN-QNI-HLO' => 'Cinema-Rạp Aeon Hạ Long',
        'CIN-THO-THO' => 'Cinema-Rạp Thanh Hóa',
        'CIN-TNI-TNI' => 'Cinema-Rạp Tây Ninh',
        'CIN-VIN-LHP' => 'Cinema-Rạp Vinh',
        'DIS' => 'Distribution-Phát hành',
        'HO' => 'HO-Công ty mẹ',
    ];

    /**
     * Cinemas whose assets are registered as bank collateral (sheet "List
     * TS phong tỏa"): moving an asset out of them must be checked first.
     */
    public const PLEDGED_SITES = [
        'Long Xuyên', 'Linh Trung', 'Trường Chinh', 'Bà Rịa', 'Huế', 'Parc Mall', 'Sala',
        'Nha Trang Center', 'Gold Coast', 'Phan Huy Ích',
    ];

    /**
     * Snipe-IT cinema names that the entity list spells differently
     * (ascii, lower case, contained in the cinema name) => entity code.
     */
    public const ALIASES = [
        'ban me thuoc' => 'CIN-DAK-BMT',
        'buon ma thuot' => 'CIN-DAK-BMT',
        'sala' => 'CIN-HCM-THS',
        'ba ria' => 'CIN-BRV-GMA',
        'vung tau' => 'CIN-BRV-GMA',
    ];

    /** Words that do not identify a cinema. */
    private const GENERIC_WORDS = ['cinema', 'rap', 'galaxy', 'glx', 'aeon', 'go', 'gomall', 'mall', 'thiso', 'vincom',
        'center', 'centre', 'plaza', 'tttm', 'cgv', 'cine'];

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable(self::DOCS) && Schema::hasTable(self::ITEMS);
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    // ------------------------------------------------------------------
    // Names / codes
    // ------------------------------------------------------------------

    /** @return list<string> */
    private static function words(string $text): array
    {
        $ascii = Str::lower(Str::ascii($text));
        $parts = preg_split('/[^a-z0-9]+/', $ascii) ?: [];

        return array_values(array_filter($parts, fn ($w) => $w !== '' && ! in_array($w, self::GENERIC_WORDS, true)));
    }

    private static function squash(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($text)));
    }

    /**
     * Does the cinema name $site designate $candidate (entity name, list
     * entry …)? Returns a score (higher = better) or null.
     */
    public static function matchScore(string $site, string $candidate): ?float
    {
        $siteWords = self::words($site);
        $candWords = self::words($candidate);
        if (! $siteWords || ! $candWords) {
            return null;
        }
        $extra = count(array_diff($candWords, $siteWords));
        if (! array_diff($siteWords, $candWords)) {
            return count($siteWords) - 0.01 * $extra;
        }
        // "GoldCoast" vs "Gold Coast"
        if (str_contains(self::squash($candidate), implode('', $siteWords))) {
            return count($siteWords) - 0.02 * $extra;
        }
        // "Kinh Dương Vương" vs "KDV"
        $initials = implode('', array_map(fn ($w) => $w[0], $siteWords));
        if (strlen($initials) >= 2 && in_array($initials, $candWords, true)) {
            return 1 - 0.01 * $extra;
        }

        return null;
    }

    /** Entity code of a cinema ("Nguyễn Du" => CIN-HCM-NDU, "VP HO" => HO), '' if unknown. */
    public static function entityFor(string $site): string
    {
        $ascii = trim(Str::lower(Str::ascii($site)));
        if ($ascii === 'ho' || preg_match('/(^|[^a-z])(vp|van phong|head office)([^a-z]|$)/', $ascii)) {
            return 'HO';
        }
        foreach (self::ALIASES as $alias => $code) {
            if (str_contains($ascii, $alias)) {
                return $code;
            }
        }
        $best = null;
        $bestScore = -1.0;
        foreach (self::ENTITIES as $code => $name) {
            $score = self::matchScore($site, $name);
            if ($score !== null && $score > $bestScore) {
                $best = $code;
                $bestScore = $score;
            }
        }

        return $best ?? '';
    }

    /** Short code used in the number: CIN-HCM-NDU => NDU, else initials of the cinema. */
    public static function shortCode(string $entity, string $site): string
    {
        if ($entity !== '') {
            $parts = explode('-', $entity);

            return strtoupper((string) end($parts));
        }
        $words = self::words($site);
        $code = strtoupper(implode('', array_map(fn ($w) => $w[0], $words)));

        return $code !== '' ? substr($code, 0, 6) : 'TEC';
    }

    public static function formatNumber(string $code, int $seq, Carbon $date): string
    {
        return self::NUMBER_PREFIX.'/'.$code.'-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT).'-'.$date->format('d/m/Y').'-'.self::NUMBER_SUFFIX;
    }

    public static function isPledgedSite(string $site): bool
    {
        foreach (self::PLEDGED_SITES as $p) {
            if (self::matchScore($p, $site) !== null || self::matchScore($site, $p) !== null) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Moves from the history
    // ------------------------------------------------------------------

    /**
     * Turn one action_logs row into a move (from / to location ids), or null.
     *
     * @return array{from: ?int, to: ?int, kind: string}|null
     */
    public static function moveOfLog(object $log): ?array
    {
        $meta = json_decode((string) ($log->log_meta ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $type = (string) $log->action_type;
        $target = (string) ($log->target_type ?? '');

        $from = null;
        $to = null;
        $kind = $type === 'update' ? 'edit' : ($type === 'checkout' ? 'checkout' : 'checkin');

        if (isset($meta['location_id']) && is_array($meta['location_id'])) {
            $from = $meta['location_id']['old'] ?? null;
            $to = $meta['location_id']['new'] ?? null;
        } elseif ($type === 'checkout' && str_ends_with($target, 'Location')) {
            $to = $log->target_id;
        } elseif ($type === 'checkin from' && str_ends_with($target, 'Location')) {
            $from = $log->target_id;
            $to = $log->location_id ?? null;
        } elseif ($type === 'update' && isset($meta['rtd_location_id']) && is_array($meta['rtd_location_id'])) {
            $from = $meta['rtd_location_id']['old'] ?? null;
            $to = $meta['rtd_location_id']['new'] ?? null;
            $kind = 'default';
        } else {
            return null;
        }

        $from = is_numeric($from) ? (int) $from : null;
        $to = is_numeric($to) ? (int) $to : null;
        if ($from === $to || ($from === null && $to === null)) {
            return null;
        }

        return ['from' => $from, 'to' => $to, 'kind' => $kind];
    }

    /**
     * Site / hall / label of a location ("Hall 3" under "Nguyễn Du" => Nguyễn Du, 3).
     *
     * @return array{site: string, hall: string, label: string}
     */
    public static function placeOf(?Location $loc): array
    {
        if (! $loc) {
            return ['site' => '', 'hall' => '', 'label' => ''];
        }
        if (preg_match('/\b(hall|phong chieu)\b/i', Str::ascii((string) $loc->name))) {
            $hall = trim((string) preg_replace('/^\s*hall\s*/i', '', (string) $loc->name));
            $site = (string) ($loc->parent?->name ?? '');

            return ['site' => $site, 'hall' => $hall, 'label' => trim($site.' – Hall '.$hall, ' –')];
        }

        return ['site' => (string) $loc->name, 'hall' => '', 'label' => (string) $loc->name];
    }

    /**
     * Moves in a period (newest first), or the given log ids.
     *
     * @param  array{from?: string, to?: string, site_from?: string, site_to?: string, q?: string, cross?: bool, pending?: bool}  $f
     * @param  list<int>|null  $logIds
     * @return list<array<string, mixed>>
     */
    public function moves(array $f, ?array $logIds = null, int $limit = 3000): array
    {
        $query = DB::table('action_logs')
            ->where('item_type', Asset::class)
            ->whereIn('action_type', ['checkout', 'checkin from', 'update'])
            // plain edits only matter when they changed a location
            ->where(fn ($q) => $q->where('action_type', '!=', 'update')->orWhere('log_meta', 'like', '%location_id%'))
            ->whereNull('deleted_at');
        if ($logIds !== null) {
            $query->whereIn('id', $logIds ?: [0]);
        } else {
            $query->whereBetween('created_at', [
                Carbon::parse($f['from'] ?? Carbon::now()->subDays(30))->startOfDay(),
                Carbon::parse($f['to'] ?? Carbon::now())->endOfDay(),
            ]);
        }
        $logs = $query->orderByDesc('created_at')->orderByDesc('id')->limit($limit)
            ->get(['id', 'item_id', 'action_type', 'target_type', 'target_id', 'location_id', 'log_meta', 'note', 'created_by', 'created_at', 'action_date']);

        $parsed = [];
        $locIds = [];
        $assetIds = [];
        $userIds = [];
        foreach ($logs as $log) {
            $move = self::moveOfLog($log);
            if (! $move) {
                continue;
            }
            $parsed[] = [$log, $move];
            array_push($locIds, $move['from'], $move['to']);
            $assetIds[] = (int) $log->item_id;
            $userIds[] = (int) $log->created_by;
            if (! str_ends_with((string) $log->target_type, 'Location') && $log->target_id && str_ends_with((string) $log->target_type, 'User')) {
                $userIds[] = (int) $log->target_id;
            }
        }
        if (! $parsed) {
            return [];
        }

        $assets = Asset::withTrashed()->with(['model.category', 'supplier', 'status'])->whereIn('id', array_unique($assetIds))->get()->keyBy('id');
        foreach ($assets as $a) {
            $locIds[] = $a->rtd_location_id;
        }
        $locations = Location::withTrashed()->with('parent')->whereIn('id', array_filter(array_unique($locIds)))->get()->keyBy('id');
        $users = User::withTrashed()->whereIn('id', array_filter(array_unique($userIds)))->get()->keyBy('id');
        $docOf = $this->documentsOfLogs(array_map(fn ($p) => (int) $p[0]->id, $parsed));

        $rows = [];
        foreach ($parsed as [$log, $move]) {
            $asset = $assets[(int) $log->item_id] ?? null;
            // "Checked out on asset creation" is the first placement, not a move.
            if ($move['from'] === null && $move['kind'] === 'checkout' && str_contains(Str::lower((string) $log->note), 'asset creation')) {
                continue;
            }
            // A checkin sends the asset back to its Default Location.
            if ($move['to'] === null && $move['kind'] === 'checkin' && $asset?->rtd_location_id) {
                $move['to'] = (int) $asset->rtd_location_id;
                if ($move['to'] === $move['from']) {
                    continue;
                }
            }
            // A checkout log records only the destination; treat the asset's
            // Default Location (home cinema) as where it moved from, so a
            // checkout within the same cinema is not counted as a transfer.
            if ($move['from'] === null && $move['kind'] === 'checkout' && $asset?->rtd_location_id) {
                $move['from'] = (int) $asset->rtd_location_id;
                if ($move['from'] === $move['to']) {
                    continue;
                }
            }
            $from = self::placeOf($move['from'] ? ($locations[$move['from']] ?? null) : null);
            $to = self::placeOf($move['to'] ? ($locations[$move['to']] ?? null) : null);
            $targetUser = str_ends_with((string) $log->target_type, 'User') ? ($users[(int) $log->target_id] ?? null) : null;
            $row = [
                'log_id' => (int) $log->id,
                'date' => Carbon::parse($log->action_date ?: $log->created_at),
                'kind' => $move['kind'],
                'asset' => $asset ? self::assetInfo($asset) : ['id' => (int) $log->item_id, 'name' => '#'.$log->item_id, 'asset_tag' => '', 'serial' => '', 'model' => '', 'model_number' => '', 'category' => '', 'supplier' => '', 'condition' => '', 'warranty_end' => '', 'description' => ''],
                'from' => $from,
                'to' => $to,
                'to_user' => $targetUser ? trim($targetUser->first_name.' '.$targetUser->last_name) : '',
                'by' => ($u = $users[(int) $log->created_by] ?? null) ? trim($u->first_name.' '.$u->last_name) : '',
                'note' => trim(strip_tags((string) $log->note)),
                // Cross-cinema only when both cinemas are known and differ, so
                // same-cinema and incomplete moves are not treated as transfers.
                'cross' => $from['site'] !== '' && $to['site'] !== '' && self::squash($from['site']) !== self::squash($to['site']),
                'document' => $docOf[(int) $log->id] ?? null,
            ];
            if (! self::passes($row, $f)) {
                continue;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @param array<string, mixed> $f */
    private static function passes(array $row, array $f): bool
    {
        if (! empty($f['cross']) && ! $row['cross']) {
            return false;
        }
        if (! empty($f['pending']) && $row['document'] !== null) {
            return false;
        }
        if (! empty($f['site_from']) && self::squash($row['from']['site']) !== self::squash((string) $f['site_from'])) {
            return false;
        }
        if (! empty($f['site_to']) && self::squash($row['to']['site']) !== self::squash((string) $f['site_to'])) {
            return false;
        }
        if (! empty($f['q'])) {
            $hay = Str::lower(Str::ascii(implode(' ', [$row['asset']['name'], $row['asset']['asset_tag'], $row['asset']['serial'], $row['asset']['model'], $row['asset']['category']])));
            if (! str_contains($hay, Str::lower(Str::ascii((string) $f['q'])))) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> */
    public static function assetInfo(Asset $asset): array
    {
        $model = $asset->model;
        $d = [
            'model' => (string) ($model?->name ?? ''),
            'model_number' => (string) ($model?->model_number ?? ''),
        ];
        $modelLabel = MaintenanceFormExporter::modelLabel($d);
        $category = (string) ($model?->category?->name ?? '');
        $serial = (string) $asset->serial;
        $status = (string) ($asset->status?->name ?? '');

        $warranty = '';
        if ($asset->purchase_date && $asset->warranty_months) {
            $warranty = Carbon::parse($asset->purchase_date)->addMonthsNoOverflow((int) $asset->warranty_months)->format('d/m/Y');
        }

        return [
            'id' => (int) $asset->id,
            'name' => (string) $asset->name,
            'asset_tag' => (string) $asset->asset_tag,
            'serial' => $serial,
            'model' => $d['model'],
            'model_number' => $d['model_number'],
            'category' => $category,
            'supplier' => (string) ($asset->supplier?->name ?? ''),
            'condition' => $status === '' || ! InventoryRepository::isBrokenStatus($status) ? 'Tốt' : $status,
            'warranty_end' => $warranty,
            'description' => trim(implode(' - ', array_filter([$category, $modelLabel]))).($serial !== '' ? ' - SN: '.$serial : ''),
        ];
    }

    /** @return array<int, array{id: int, number: string}> log id => document */
    private function documentsOfLogs(array $logIds): array
    {
        if (! self::ready() || ! $logIds) {
            return [];
        }
        $out = [];
        foreach (array_chunk($logIds, 1000) as $chunk) {
            $rows = DB::table(self::ITEMS.' as i')->join(self::DOCS.' as d', 'd.id', '=', 'i.document_id')
                ->whereIn('i.log_id', $chunk)->get(['i.log_id', 'd.id', 'd.number']);
            foreach ($rows as $r) {
                $out[(int) $r->log_id] = ['id' => (int) $r->id, 'number' => (string) $r->number];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Documents
    // ------------------------------------------------------------------

    public function nextSeq(string $code, Carbon $date, ?int $exceptId = null): int
    {
        $q = DB::table(self::DOCS)->where('code', $code)->where('doc_date', $date->format('Y-m-d'));
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }

        return (int) $q->max('seq') + 1;
    }

    /**
     * New document from selected moves (same hand-over).
     *
     * @param  list<int>  $logIds
     */
    public function createFromMoves(array $logIds, ?int $userId): int
    {
        $this->assertReady();
        $moves = $this->moves([], array_values(array_unique(array_map('intval', $logIds))));
        if (! $moves) {
            throw new RuntimeException('Không tìm thấy lần điều chuyển nào trong các dòng đã chọn.');
        }
        if (count($moves) > self::MAX_ITEMS) {
            throw new RuntimeException('Mẫu biên bản chỉ có '.self::MAX_ITEMS.' dòng: chọn tối đa '.self::MAX_ITEMS.' thiết bị cho 1 biên bản.');
        }
        $taken = array_filter($moves, fn ($m) => $m['document'] !== null);
        if ($taken) {
            $t = reset($taken);
            throw new RuntimeException('Thiết bị '.$t['asset']['name'].' đã nằm trong biên bản '.$t['document']['number'].'.');
        }

        $fromSite = self::mostCommon(array_map(fn ($m) => $m['from']['site'], $moves));
        $toSite = self::mostCommon(array_map(fn ($m) => $m['to']['site'], $moves));
        $date = max(array_map(fn ($m) => $m['date']->copy()->startOfDay(), $moves));
        $reason = '';
        foreach ($moves as $m) {
            if ($m['note'] !== '') {
                $reason = $m['note'];
                break;
            }
        }

        return DB::transaction(function () use ($moves, $fromSite, $toSite, $date, $reason, $userId) {
            $id = $this->insertDocument($fromSite, $toSite, $date, $reason, $userId);
            foreach ($moves as $m) {
                $this->insertItem($id, $m['asset'], $m['log_id'], $m['from']['label'], $m['to']['label']);
            }

            return $id;
        });
    }

    /** Empty document (devices added by asset tag / serial afterwards). */
    public function createEmpty(string $fromSite, string $toSite, Carbon $date, ?int $userId): int
    {
        $this->assertReady();

        return $this->insertDocument($fromSite, $toSite, $date, '', $userId);
    }

    private function insertDocument(string $fromSite, string $toSite, Carbon $date, string $reason, ?int $userId): int
    {
        $fromEntity = self::entityFor($fromSite);
        $toEntity = self::entityFor($toSite);
        $code = self::shortCode($toEntity, $toSite);
        $seq = $this->nextSeq($code, $date);
        $now = Carbon::now();

        return (int) DB::table(self::DOCS)->insertGetId([
            'number' => self::formatNumber($code, $seq, $date),
            'code' => $code,
            'seq' => $seq,
            'doc_date' => $date->format('Y-m-d'),
            'from_site' => $fromSite ?: null,
            'to_site' => $toSite ?: null,
            'from_entity' => $fromEntity ?: null,
            'to_entity' => $toEntity ?: null,
            'reason' => $reason !== '' ? mb_substr($reason, 0, 1000) : null,
            'status' => 'open',
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $asset */
    private function insertItem(int $docId, array $asset, ?int $logId, string $fromPlace, string $toPlace): void
    {
        $now = Carbon::now();
        DB::table(self::ITEMS)->insert([
            'document_id' => $docId,
            'asset_id' => $asset['id'] ?: null,
            'log_id' => $logId,
            'category' => $asset['category'] ?: null,
            'description' => mb_substr((string) $asset['description'], 0, 255) ?: null,
            'model' => $asset['model'] ?: null,
            'serial' => $asset['serial'] ?: null,
            'from_place' => $fromPlace ?: null,
            'to_place' => $toPlace ?: null,
            'unit' => 'Cái',
            'quantity' => 1,
            'condition' => $asset['condition'] ?: null,
            'warranty_end' => $asset['warranty_end'] ?: null,
            'supplier' => $asset['supplier'] ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Add devices by asset tag or serial ("A001, SN123 …").
     *
     * @return array{added: int, missing: list<string>}
     */
    public function addAssets(int $docId, string $codes): array
    {
        $this->assertReady();
        $doc = DB::table(self::DOCS)->where('id', $docId)->first();
        if (! $doc) {
            throw new RuntimeException('Không tìm thấy biên bản.');
        }
        $list = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/u', $codes) ?: []))));
        $count = DB::table(self::ITEMS)->where('document_id', $docId)->count();
        $added = 0;
        $missing = [];
        foreach ($list as $code) {
            $asset = Asset::with(['model.category', 'supplier', 'status'])
                ->where('asset_tag', $code)->orWhere('serial', $code)->first();
            if (! $asset) {
                $missing[] = $code;

                continue;
            }
            if ($count >= self::MAX_ITEMS) {
                throw new RuntimeException('Biên bản đã đủ '.self::MAX_ITEMS.' dòng.');
            }
            $this->insertItem($docId, self::assetInfo($asset), null, (string) $doc->from_site, (string) $doc->to_site);
            $count++;
            $added++;
        }

        return ['added' => $added, 'missing' => $missing];
    }

    /**
     * Save header + lines. A new date / receiving entity gives a new number.
     *
     * @param  array<string, mixed>  $header
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public function update(int $docId, array $header, array $items, ?int $userId): void
    {
        $this->assertReady();
        $doc = DB::table(self::DOCS)->where('id', $docId)->first();
        if (! $doc) {
            throw new RuntimeException('Không tìm thấy biên bản.');
        }
        $s = fn (string $k, int $max = 191) => ($v = mb_substr(trim((string) ($header[$k] ?? '')), 0, $max)) !== '' ? $v : null;

        $date = ! empty($header['doc_date']) ? Carbon::parse((string) $header['doc_date']) : Carbon::parse($doc->doc_date);
        $toSite = $s('to_site');
        $toEntity = $s('to_entity', 60);
        $code = self::shortCode((string) $toEntity, (string) $toSite);
        $data = [
            'doc_date' => $date->format('Y-m-d'),
            'from_site' => $s('from_site'),
            'to_site' => $toSite,
            'from_entity' => $s('from_entity', 60),
            'to_entity' => $toEntity,
            'giver_name' => $s('giver_name'),
            'giver_title' => $s('giver_title'),
            'receiver_name' => $s('receiver_name'),
            'receiver_title' => $s('receiver_title'),
            'reason' => $s('reason', 1000),
            'note' => $s('note', 1000),
            'updated_by' => $userId,
            'updated_at' => Carbon::now(),
        ];
        if ($code !== $doc->code || $date->format('Y-m-d') !== Carbon::parse($doc->doc_date)->format('Y-m-d')) {
            $seq = $this->nextSeq($code, $date, $docId);
            $data += ['code' => $code, 'seq' => $seq, 'number' => self::formatNumber($code, $seq, $date)];
        }

        DB::transaction(function () use ($docId, $data, $items) {
            DB::table(self::DOCS)->where('id', $docId)->update($data);
            $ids = DB::table(self::ITEMS)->where('document_id', $docId)->pluck('id')->map(fn ($i) => (int) $i)->all();
            foreach ($items as $id => $row) {
                $id = (int) $id;
                if (! in_array($id, $ids, true) || ! is_array($row)) {
                    continue;
                }
                if (! empty($row['delete'])) {
                    DB::table(self::ITEMS)->where('id', $id)->delete();

                    continue;
                }
                $t = fn (string $k, int $max = 191) => ($v = mb_substr(trim((string) ($row[$k] ?? '')), 0, $max)) !== '' ? $v : null;
                $cost = preg_replace('/[^\d]/', '', (string) ($row['shipping_cost'] ?? ''));
                $qty = str_replace(',', '.', (string) ($row['quantity'] ?? '1'));
                DB::table(self::ITEMS)->where('id', $id)->update([
                    'description' => $t('description', 255),
                    'unit' => $t('unit', 30),
                    'quantity' => is_numeric($qty) && (float) $qty > 0 ? (float) $qty : 1,
                    'condition' => $t('condition'),
                    'warranty_end' => $t('warranty_end', 30),
                    'supplier' => $t('supplier'),
                    'shipping_cost' => $cost !== '' ? (int) $cost : null,
                    'note' => $t('note', 1000),
                    'updated_at' => Carbon::now(),
                ]);
            }
        });
    }

    public function setReturned(int $docId, bool $returned, ?int $userId): void
    {
        $this->assertReady();
        DB::table(self::DOCS)->where('id', $docId)->update([
            'status' => $returned ? 'returned' : 'open',
            'returned_at' => $returned ? Carbon::now() : null,
            'updated_by' => $userId,
            'updated_at' => Carbon::now(),
        ]);
    }

    public function delete(int $docId): void
    {
        $this->assertReady();
        $doc = DB::table(self::DOCS)->where('id', $docId)->first();
        if ($doc && $doc->status === 'returned') {
            throw new RuntimeException('Biên bản đã nhận lại bản ký, không xóa được.');
        }
        DB::transaction(function () use ($docId) {
            DB::table(self::ITEMS)->where('document_id', $docId)->delete();
            DB::table(self::DOCS)->where('id', $docId)->delete();
        });
    }

    /** @return array{doc: array<string, mixed>, items: list<array<string, mixed>>}|null */
    public function document(int $docId, ?Carbon $today = null): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $doc = DB::table(self::DOCS)->where('id', $docId)->first();
        if (! $doc) {
            return null;
        }
        $items = array_map(fn ($i) => (array) $i, DB::table(self::ITEMS)->where('document_id', $docId)->orderBy('id')->get()->all());

        return ['doc' => self::decorateDoc($doc, count($items), $today ?? Carbon::now()), 'items' => $items];
    }

    /**
     * @param  array{status?: string, q?: string}  $f
     * @return list<array<string, mixed>>
     */
    public function documents(array $f, Carbon $today, int $limit = 500): array
    {
        if (! self::ready()) {
            return [];
        }
        $counts = DB::table(self::ITEMS)->select('document_id', DB::raw('count(*) as n'))->groupBy('document_id')->pluck('n', 'document_id');
        $rows = [];
        foreach (DB::table(self::DOCS)->orderByDesc('doc_date')->orderByDesc('id')->limit($limit)->get() as $doc) {
            $d = self::decorateDoc($doc, (int) ($counts[$doc->id] ?? 0), $today);
            if (($f['status'] ?? '') === 'open' && $d['status'] !== 'open') {
                continue;
            }
            if (($f['status'] ?? '') === 'overdue' && ! $d['overdue']) {
                continue;
            }
            if (($f['status'] ?? '') === 'returned' && $d['status'] !== 'returned') {
                continue;
            }
            if (! empty($f['q'])) {
                $hay = Str::lower(Str::ascii(implode(' ', [$d['number'], $d['from_site'], $d['to_site'], $d['giver_name'], $d['receiver_name'], $d['reason']])));
                if (! str_contains($hay, Str::lower(Str::ascii((string) $f['q'])))) {
                    continue;
                }
            }
            $rows[] = $d;
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function decorateDoc(object $doc, int $itemCount, Carbon $today): array
    {
        $d = (array) $doc;
        $date = Carbon::parse($doc->doc_date);
        $deadline = $date->copy()->addDays(self::RETURN_DAYS);
        $d['date'] = $date;
        $d['deadline'] = $deadline;
        $d['item_count'] = $itemCount;
        $d['overdue'] = $doc->status === 'open' && $deadline->lt($today->copy()->startOfDay());
        $d['days_to_deadline'] = (int) floor(($deadline->getTimestamp() - $today->copy()->startOfDay()->getTimestamp()) / 86400);
        $d['pledged'] = self::isPledgedSite((string) ($doc->from_site ?? ''));
        foreach (['number', 'from_site', 'to_site', 'from_entity', 'to_entity', 'giver_name', 'giver_title', 'receiver_name', 'receiver_title', 'reason', 'note'] as $k) {
            $d[$k] = (string) ($d[$k] ?? '');
        }

        return $d;
    }

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    /**
     * Fill the template: the biên bản (sheet 1) + the accounting list
     * ("Template Excel điều chuyển"); other sheets hidden.
     *
     * @param  array{doc: array<string, mixed>, items: list<array<string, mixed>>}  $data
     */
    public static function export(array $data, string $templatePath, string $path): string
    {
        $doc = $data['doc'];
        $items = array_slice($data['items'], 0, self::MAX_ITEMS);
        $x = new XlsxTemplateFiller($templatePath, $path);
        $s = self::SHEET_DOC;
        $date = $doc['date'];

        // Left-aligned like the "Mã số:" label so the text runs to the right instead of being cut.
        $x->copyStyle($s, 'G2', 'H2');
        $x->copyStyle($s, 'G2', 'H3');
        $x->setCell($s, 'H2', self::FORM_CODE);
        $x->setCell($s, 'H3', $doc['number']);
        $x->setCell($s, 'B6', 'Ngày '.$date->format('d').' Tháng '.$date->format('m').' Năm '.$date->format('Y'));
        $x->setCell($s, 'C8', $doc['giver_name']);
        $x->setCell($s, 'G8', $doc['receiver_name']);
        $x->setCell($s, 'C9', $doc['giver_title']);
        $x->setCell($s, 'G9', $doc['receiver_title']);
        $x->setCell($s, 'C10', self::entityLabel($doc['from_entity'], $doc['from_site']));
        $x->setCell($s, 'G10', self::entityLabel($doc['to_entity'], $doc['to_site']));
        $x->setCell($s, 'C11', $doc['reason']);

        foreach ($items as $i => $it) {
            $r = 14 + $i;
            $x->setCell($s, 'B'.$r, (string) ($i + 1));
            $x->setCell($s, 'D'.$r, (string) ($it['description'] ?? ''));
            $x->setCell($s, 'E'.$r, (string) ($it['unit'] ?? ''));
            $x->setCell($s, 'F'.$r, self::qty($it['quantity'] ?? 1));
            $x->setCell($s, 'G'.$r, (string) ($it['condition'] ?? ''));
            $x->setCell($s, 'H'.$r, (string) ($it['warranty_end'] ?? ''));
            $x->setCell($s, 'I'.$r, (string) ($it['supplier'] ?? ''));
            $x->setCell($s, 'J'.$r, $it['shipping_cost'] !== null && $it['shipping_cost'] !== '' ? number_format((float) $it['shipping_cost'], 0, ',', '.') : '');
            $x->setCell($s, 'K'.$r, (string) ($it['note'] ?? ''));
        }

        // Accounting list.
        $l = self::SHEET_LIST;
        foreach ($items as $i => $it) {
            $r = 3 + $i;
            $values = [
                'A' => (string) ($i + 1), 'B' => $doc['number'], 'C' => $date->format('d/m/Y'), 'D' => 'Tech',
                'E' => $doc['from_entity'], 'F' => $doc['to_entity'], 'G' => (string) ($it['category'] ?? ''), 'H' => '',
                'I' => (string) ($it['category'] ?? ''), 'J' => trim((string) ($it['model'] ?? '').(($it['serial'] ?? '') !== '' ? ' - SN: '.$it['serial'] : '')),
                'K' => (string) ($it['unit'] ?? ''), 'L' => self::qty($it['quantity'] ?? 1), 'M' => (string) ($it['condition'] ?? ''),
                'N' => (string) ($it['warranty_end'] ?? ''), 'O' => (string) ($it['supplier'] ?? ''), 'P' => $doc['reason'],
                'Q' => $it['shipping_cost'] !== null && $it['shipping_cost'] !== '' ? number_format((float) $it['shipping_cost'], 0, ',', '.') : '',
                'R' => (string) ($it['note'] ?? ''),
            ];
            foreach ($values as $col => $v) {
                $x->setCell($l, $col.$r, $v);
            }
        }

        $x->showSheets([$s, $l], $s);

        return $x->save();
    }

    public static function qty(mixed $q): string
    {
        $f = (float) $q;

        return $f == (int) $f ? (string) (int) $f : str_replace('.', ',', (string) $f);
    }

    public static function entityLabel(string $entity, string $site): string
    {
        // The cell is narrow: the entity code alone (the guideline asks for it), else the cinema name.
        return $entity !== '' ? $entity : $site;
    }

    public static function fileName(array $doc): string
    {
        return 'BBDC_'.preg_replace('/[^A-Za-z0-9_-]+/', '-', Str::ascii((string) $doc['number'])).'.xlsx';
    }

    /** @param list<string> $values */
    private static function mostCommon(array $values): string
    {
        $values = array_filter($values, fn ($v) => $v !== '');
        if (! $values) {
            return '';
        }
        $counts = array_count_values($values);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function assertReady(): void
    {
        if (! self::ready()) {
            throw new RuntimeException('Chưa chạy migrate cho Biên bản điều chuyển trên server.');
        }
    }
}
