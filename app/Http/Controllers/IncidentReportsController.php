<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\CustomField;
use App\Models\License;
use App\Models\Location;
use App\Models\Maintenance;
use App\Services\BudgetAppClient;
use App\Services\MaintenanceForms\CertificateImportService;
use App\Services\MaintenanceForms\IncidentDocumentService;
use App\Services\MaintenanceForms\IncidentKpiService;
use App\Services\MaintenanceForms\IncidentReportRepository;
use App\Services\MaintenanceForms\IncidentStatsService;
use App\Services\MaintenanceForms\IncidentSummaryExporter;
use App\Services\MaintenanceForms\BrokenDeviceReportService;
use App\Services\MaintenanceForms\InventoryRepository;
use App\Services\MaintenanceForms\CertificateReportService;
use App\Services\MaintenanceForms\CinemaOverviewService;
use App\Services\MaintenanceForms\DeviceFailureReportService;
use App\Services\MaintenanceForms\DeviceTimelineService;
use App\Services\MaintenanceForms\LicenseReportService;
use App\Services\MaintenanceForms\MaintenanceBackupService;
use App\Services\MaintenanceForms\MaintenanceFormExporter;
use App\Services\MaintenanceForms\WarrantyReportService;
use App\Services\MaintenanceForms\XenonLampReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Read-only "Báo cáo sự cố" page: list incidents (maintenances) with
 * filters and export BBSC / Service Report forms, in bulk as a zip, or
 * a summary workbook.
 *
 * Open to every logged-in user (route uses only the `auth` middleware).
 * Company scoping of Maintenance still applies when Full Multiple
 * Companies Support is on.
 */
class IncidentReportsController extends Controller
{
    /** Max assets listed on the warranty page (export has no limit). */
    private const WARRANTY_MAX_ROWS = 1500;

    public function __construct(
        private IncidentReportRepository $repository,
        private IncidentDocumentService $documents,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = IncidentReportRepository::filters($request->query(), $request->user());
        $inRange = $this->repository->rowsInRange($filters, null, ! $filters['strict']);
        $rows = IncidentReportRepository::applyFilters($inRange, $filters);

        // Cards count everything except the status filter, so clicking a
        // card (which sets the status) does not change the numbers.
        $forStats = $filters['status'] === ''
            ? $rows
            : IncidentReportRepository::applyFilters($inRange, ['status' => ''] + $filters);

        $user = $request->user();

        return view('incident-reports.index', [
            'filters' => $filters,
            'rows' => $rows,
            'docs' => $this->documents->findMany(array_map(fn ($r) => (int) $r['id'], $rows)),
            'docsReady' => $this->documents->ready(),
            // Báo cáo License: only for users allowed to see licenses in Snipe-IT.
            'licenses' => ($user?->can('view', License::class) ?? false) ? app(LicenseReportService::class)->report() : null,
            // Certificate: custom field "Hạn certificate" on assets, warn 3 months ahead.
            'certs' => $this->certificateReport(),
            'canLock' => ($user?->can('update', Asset::class) ?? false) && $this->documents->ready(),
            'canUnlock' => (bool) $user?->isSuperUser(),
            'canEditSite' => ($user?->can('update', Asset::class) ?? false) && $this->documents->sitesReady(),
            'trend' => $this->trendFor($filters),
            'stats' => IncidentReportRepository::stats($forStats),
            'options' => IncidentReportRepository::options($inRange, $filters['site']),
            'truncated' => count($inRange) >= IncidentReportRepository::MAX_ROWS,
            'overdueHours' => IncidentReportRepository::OVERDUE_HOURS,
        ]);
    }

    /**
     * Thống kê sự cố: year-over-year comparison.
     * ?year=2026 &span=same|full &metric=incidents|maintenance|cancelled|cancelled_over24|overdue
     */
    public function stats(Request $request): View
    {
        $now = Carbon::now();
        $currentYear = (int) $now->format('Y');
        $year = (int) $request->query('year', $currentYear);
        if ($year < 2000 || $year > $currentYear) {
            $year = $currentYear;
        }
        $sameSpan = $request->query('span', 'same') !== 'full';
        $metric = (string) $request->query('metric', 'incidents');

        $rows = $this->repository->rowsInRange([
            'from' => Carbon::create($year - 2, 1, 1, 0, 0, 0),
            'to' => Carbon::create($year, 12, 31, 23, 59, 59),
        ], $now, false, 50000);

        return view('incident-reports.stats', [
            'stats' => IncidentStatsService::build($rows, $year, $now, $sameSpan, $metric),
            'metrics' => IncidentStatsService::METRICS,
            'yearOptions' => range($currentYear, $currentYear - 5),
            'cutoff' => $now,
        ]);
    }

    // ------------------------------------------------------------------
    // Sự cố & cam kết (KPI năm)
    // ------------------------------------------------------------------

    /** @return array{0: int, 1: array<string, mixed>, 2: array<string, mixed>, 3: list<array<string, mixed>>} */
    private function kpiData(Request $request, IncidentKpiService $kpi): array
    {
        $now = Carbon::now();
        $year = (int) $request->query('year', $now->format('Y'));
        $year = max(2015, min((int) $now->format('Y') + 1, $year));
        $rows = $this->repository->rowsInRange([
            'from' => Carbon::create($year, 1, 1, 0, 0, 0),
            'to' => Carbon::create($year, 12, 31, 23, 59, 59),
        ], $now, false, 50000);
        $target = $kpi->target($year);

        return [$year, IncidentKpiService::build($rows, $year, $target, $now), $target, $rows];
    }

    public function kpi(Request $request, IncidentKpiService $kpi): View
    {
        [$year, $k, $target] = $this->kpiData($request, $kpi);
        $now = Carbon::now();
        $years = array_values(array_unique(array_merge(range((int) $now->format('Y') + 1, (int) $now->format('Y') - 4), $kpi->years())));
        rsort($years);

        return view('incident-reports.kpi', [
            'ready' => IncidentKpiService::ready(),
            'year' => $year,
            'k' => $k,
            'target' => $target,
            'years' => $years,
            'docs' => $this->documents->findMany(array_map(fn ($r) => (int) $r['id'], array_merge($k['over24_rows'], $k['cancel_rows']))),
            'canSetTarget' => (bool) $request->user()?->isSuperUser(),
        ]);
    }

    public function kpiSave(Request $request, IncidentKpiService $kpi): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        $validated = $request->validate([
            'year' => 'required|integer|min:2015|max:2100',
            'total_shows' => 'nullable|string|max:20',
            'max_cancelled' => 'nullable|string|max:12',
            'note' => 'nullable|string|max:2000',
            'prepared_by' => 'nullable|string|max:191',
            'approved_by' => 'nullable|string|max:191',
        ]);
        try {
            $kpi->saveTarget((int) $validated['year'], $validated, $request->user()?->id);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('incident-kpi.index', ['year' => $validated['year']])->with('success', 'Đã lưu cam kết năm '.$validated['year'].'.');
    }

    public function kpiExport(Request $request, IncidentKpiService $kpi): BinaryFileResponse
    {
        [$year, $k, $target] = $this->kpiData($request, $kpi);
        $docs = $this->documents->findMany(array_map(fn ($r) => (int) $r['id'], array_merge($k['over24_rows'], $k['cancel_rows'])));
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kpi_'.Str::random(16).'.xlsx';
        IncidentKpiService::export($k, $docs, $target, $path);

        return response()->download($path, 'Bao_cao_su_co_cam_ket_'.$year.'.xlsx')->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------------
    // Nạp file certificate (superuser)
    // ------------------------------------------------------------------

    public function certificatesImport(Request $request): View
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);

        return view('incident-reports.cert-import', ['field' => CertificateImportService::field(), 'preview' => null, 'verify' => null]);
    }

    public function certificatesPreview(Request $request, CertificateImportService $import): View|RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        $request->validate([
            'files' => 'required|array|min:1|max:'.CertificateImportService::MAX_FILES,
            'files.*' => 'file|max:20480',
        ], ['files.required' => 'Chọn ít nhất 1 file certificate.']);

        $files = CertificateImportService::readUploads($request->file('files', []));
        $archives = CertificateImportService::readArchives($request->file('files', []));
        $preview = $import->preview($files, $archives);

        // Originals kept in a temp folder until "Cập nhật" (for attaching them to the servers).
        self::cleanCertTemp();
        $token = Str::random(24);
        $dir = storage_path('app/cert-import/'.$token);
        @mkdir($dir, 0775, true);
        $hashes = [];
        foreach ($files as $bytes) {
            if ($bytes !== '') {
                $hashes[hash('sha256', $bytes)] = $bytes;
            }
        }
        foreach ($archives as $zbytes) {
            if ($zbytes !== '') {
                $hashes[hash('sha256', $zbytes)] = $zbytes;
            }
        }
        foreach ($preview['entries'] as $e) {
            foreach (array_merge($e['files'], $e['zips'] ?? []) as $f) {
                if (isset($hashes[$f['hash']])) {
                    file_put_contents($dir.DIRECTORY_SEPARATOR.$f['hash'], $hashes[$f['hash']]);
                }
            }
        }

        // What may be written, kept server side (the form only sends which rows are ticked).
        $allowed = [];
        foreach ($preview['entries'] as $e) {
            if ($e['state'] !== 'no_field') {
                $allowed[$e['asset_id']] = ['date' => $e['new'], 'files' => $e['files'], 'zips' => $e['zips'] ?? []];
            }
        }
        $request->session()->put('cert_import', ['token' => $token, 'assets' => $allowed]);

        return view('incident-reports.cert-import', ['field' => $preview['field'], 'preview' => $preview, 'verify' => null]);
    }

    public function certificatesApply(Request $request, CertificateImportService $import): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        $data = (array) $request->session()->pull('cert_import', []);
        $allowed = (array) ($data['assets'] ?? []);
        $ids = array_map('intval', (array) $request->input('assets', []));
        $chosen = array_intersect_key($allowed, array_flip($ids));
        $dir = storage_path('app/cert-import/'.preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['token'] ?? 'x')));
        if (! $chosen) {
            return redirect()->route('incident-reports.certificates.import')->with('error', 'Không có dòng nào được chọn (hoặc phiên xem trước đã hết hạn, hãy nạp lại file).');
        }
        try {
            $result = $import->apply(array_map(fn ($c) => $c['date'], $chosen));
            $attached = 0;
            $zipsAttached = 0;
            $bytesOf = fn (string $hash) => is_file($dir.DIRECTORY_SEPARATOR.$hash) ? (string) file_get_contents($dir.DIRECTORY_SEPARATOR.$hash) : null;
            $store = self::getMapStoragePath()['assets'];
            if ($request->boolean('attach') || $request->boolean('attach_zip')) {
                $assetsById = \App\Models\Asset::whereIn('id', array_keys($chosen))->get()->keyBy('id');
                foreach ($chosen as $id => $c) {
                    $asset = $assetsById->get($id);
                    if (! $asset) {
                        continue;
                    }
                    if ($request->boolean('attach')) {
                        $attached += $import->attach($asset, $c['files'], $bytesOf, $store);
                    }
                    if ($request->boolean('attach_zip') && ! empty($c['zips'])) {
                        $zipsAttached += $import->attach($asset, $c['zips'], $bytesOf, $store, 'zip');
                    }
                }
            }
        } catch (\Throwable $e) {
            return redirect()->route('incident-reports.certificates.import')->with('error', $e->getMessage());
        } finally {
            self::removeDir($dir);
        }
        $msg = 'Đã cập nhật hạn certificate cho '.$result['updated'].' server'
            .($request->boolean('attach') ? ', đính kèm '.$attached.' file cert' : '')
            .($request->boolean('attach_zip') && $zipsAttached ? ', '.$zipsAttached.' file zip gốc' : '')
            .(($request->boolean('attach') || $request->boolean('attach_zip')) ? ' (file đã có sẵn thì bỏ qua)' : '').'.';
        if ($result['failed']) {
            return redirect()->route('incident-reports.index')->with('warning', $msg.' Lỗi: '.implode('; ', $result['failed']));
        }

        return redirect()->to(route('incident-reports.index').'#ir-certs')->with('success', $msg);
    }

    /** "Kiểm tra cert": is this file the one stored on the server? */
    public function certificatesVerify(Request $request, CertificateImportService $import): View
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        $request->validate([
            'verify_files' => 'required|array|min:1|max:50',
            'verify_files.*' => 'file|max:20480',
        ], ['verify_files.required' => 'Chọn file certificate cần kiểm tra.']);

        return view('incident-reports.cert-import', [
            'field' => CertificateImportService::field(),
            'preview' => null,
            'verify' => $import->verify(CertificateImportService::readUploads($request->file('verify_files', []))),
        ]);
    }

    /** Temp folders of previews older than a day. */
    private static function cleanCertTemp(): void
    {
        foreach (glob(storage_path('app/cert-import/*'), GLOB_ONLYDIR) ?: [] as $d) {
            if (@filemtime($d) < time() - 86400) {
                self::removeDir($d);
            }
        }
    }

    private static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    /**
     * Chốt biên bản hàng loạt: list incidents + maintenance and lock many at once.
     */
    public function batchLock(Request $request): View
    {
        $this->authorize('update', Asset::class);
        $filters = IncidentReportRepository::filters($request->query(), $request->user());
        $inRange = $this->repository->rowsInRange($filters, null, false);
        $rows = IncidentReportRepository::applyFilters($inRange, $filters);

        $kind = in_array($request->query('kind'), ['incident', 'maintenance'], true) ? (string) $request->query('kind') : '';
        if ($kind === 'incident') {
            $rows = array_values(array_filter($rows, fn ($r) => empty($r['is_maintenance'])));
        } elseif ($kind === 'maintenance') {
            $rows = array_values(array_filter($rows, fn ($r) => ! empty($r['is_maintenance'])));
        }

        $docs = $this->documents->findMany(array_map(fn ($r) => (int) $r['id'], $rows));
        $onlyUnlocked = $request->query('show', 'unlocked') !== 'all';
        if ($onlyUnlocked) {
            $rows = array_values(array_filter($rows, fn ($r) => empty($docs[(int) $r['id']]->locked_at ?? null)));
        }

        return view('incident-reports.batch-lock', [
            'filters' => $filters,
            'rows' => $rows,
            'docs' => $docs,
            'kind' => $kind,
            'onlyUnlocked' => $onlyUnlocked,
            'options' => IncidentReportRepository::options($inRange, $filters['site']),
            'canLock' => $this->documents->ready(),
            'truncated' => count($inRange) >= IncidentReportRepository::MAX_ROWS,
        ]);
    }

    public function batchLockRun(Request $request): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        if (! $ids) {
            return redirect()->back()->with('error', 'Chưa chọn phiếu nào để chốt.');
        }
        if (count($ids) > 50) {
            return redirect()->back()->with('error', 'Mỗi lần chốt tối đa 50 phiếu. Hãy thu hẹp lựa chọn.');
        }

        // Each lock builds two Excel files, so a full batch can run long; keep
        // the request alive and finish even if the user navigates away.
        @set_time_limit(0);
        @ignore_user_abort(true);

        $maintenances = Maintenance::with([
            'asset.model.category', 'asset.location.parent', 'asset.defaultLoc', 'asset.assignedTo',
            'asset.company', 'maintenanceType', 'supplier', 'responsibleParty', 'adminuser',
        ])->whereIn('id', $ids)->get();

        $locked = 0;
        $already = 0;
        $errors = [];
        foreach ($maintenances as $m) {
            try {
                $wasLocked = (bool) ($this->documents->find((int) $m->id)?->locked_at);
                $this->documents->lock($m, $request->user()?->id);
                $wasLocked ? $already++ : $locked++;
            } catch (\Throwable $e) {
                Log::warning('Batch lock failed for maintenance '.$m->id.': '.$e->getMessage());
                $errors[] = '#'.$m->id;
            }
        }

        $msg = 'Đã chốt '.$locked.' biên bản'.($already ? ', '.$already.' phiếu đã chốt từ trước' : '').'.';
        if ($errors) {
            return redirect()->back()->with('warning', $msg.' Không chốt được: '.implode(', ', array_slice($errors, 0, 25)).'.');
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Rạp của sự cố: a person corrects which cinema an incident belongs to.
     * Only for users who may edit assets.
     */
    public function siteEdit(Request $request, int $maintenance): View
    {
        $this->authorize('update', Asset::class);
        $m = Maintenance::with('asset')->findOrFail($maintenance);
        $date = $m->start_date instanceof Carbon
            ? $m->start_date
            : ($m->start_date ? Carbon::parse((string) $m->start_date) : Carbon::now());
        $history = $m->asset
            ? app(\App\Services\MaintenanceForms\IncidentSiteResolver::class)->resolveOne($maintenance, (int) $m->asset->id, $date)
            : ['site' => '', 'hall' => '', 'location_id' => null];
        [$liveSite, $liveHall] = \App\Services\MaintenanceForms\MaintenanceFormExporter::siteAndHall($m->asset);
        $back = (string) $request->query('back', '');
        if (! preg_match('#^/[^/]#', $back)) {
            $back = '';
        }

        return view('incident-reports.site-edit', [
            'm' => $m,
            'current' => $this->documents->places([$maintenance])[$maintenance] ?? null,
            'history' => $history,
            'live' => ['site' => $liveSite, 'hall' => $liveHall],
            'siteOptions' => $this->documents->knownSites(),
            'back' => $back,
        ]);
    }

    public function siteUpdate(Request $request, int $maintenance): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $data = $request->validate([
            'site' => 'nullable|string|max:191',
            'hall' => 'nullable|string|max:50',
            'back' => 'nullable|string|max:2000',
        ]);
        $this->documents->setManualPlace($maintenance, (string) ($data['site'] ?? ''), (string) ($data['hall'] ?? ''), $request->user()?->id);
        $back = (string) ($data['back'] ?? '');
        $to = preg_match('#^/[^/]#', $back) ? $back : route('incident-reports.index');

        return redirect()->to($to)->with('success', 'Đã cập nhật rạp của sự cố #'.$maintenance.'.');
    }

    /** Recompute the history-based cinema for the incidents in the current range. */
    public function sitesRecompute(Request $request): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $filters = IncidentReportRepository::filters($request->all(), $request->user());
        $n = $this->repository->recomputeSites($filters);

        return redirect()->back()->with('success', 'Đã tính lại rạp theo lịch sử cho '.$n.' sự cố (các sự cố đã sửa tay được giữ nguyên).');
    }

    /** Certificate report; never breaks the page if the field is missing / odd. */
    private function certificateReport(): ?array
    {
        try {
            return app(CertificateReportService::class)->report();
        } catch (\Throwable $e) {
            Log::warning('Certificate report failed: '.$e->getMessage());

            return null;
        }
    }

    /** Excel: certificate sắp hết hạn. */
    public function certificatesExport(): BinaryFileResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'certs_'.Str::random(16).'.xlsx';
        CertificateReportService::export(app(CertificateReportService::class)->report(), $path);

        return response()
            ->download($path, 'CertificateSapHetHan_'.Carbon::now()->format('d-m-Y').'.xlsx')
            ->deleteFileAfterSend(true);
    }

    public function certificatesExportAll(): BinaryFileResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'certs_all_'.Str::random(16).'.xlsx';
        CertificateReportService::exportAll(app(CertificateReportService::class)->report(), $path);

        return response()
            ->download($path, 'CertificateTatCa_'.Carbon::now()->format('d-m-Y').'.xlsx')
            ->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------------
    // Sao lưu / phục hồi thư mục maintenances (superuser)
    // ------------------------------------------------------------------

    /** Trang liệt kê các bản sao lưu maintenances, tải về và phục hồi. */
    public function maintenanceBackups(Request $request, MaintenanceBackupService $backups): View
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);

        return view('incident-reports.maintenance-backups', ['backups' => $backups->listBackups()]);
    }

    /** Tạo một bản sao lưu maintenances ngay. */
    public function maintenanceBackupRun(Request $request, MaintenanceBackupService $backups): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        @set_time_limit((int) config('backup.time_limit', 600));

        $result = $backups->backup();

        if ($result === null) {
            return redirect()->route('incident-reports.maintenance-backups')
                ->with('error', 'Không tìm thấy thư mục maintenances để sao lưu.');
        }

        return redirect()->route('incident-reports.maintenance-backups')
            ->with('success', 'Đã tạo bản sao lưu: '.$result['files'].' file, '.MaintenanceBackupService::humanSize($result['bytes']).'.');
    }

    /** Tải về một bản sao lưu. */
    public function maintenanceBackupDownload(Request $request, string $file, MaintenanceBackupService $backups): StreamedResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        abort_unless($backups->exists($file), 404);

        return response()->streamDownload(function () use ($backups, $file) {
            $stream = $backups->readStream($file);
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, $file, [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) $backups->size($file),
        ]);
    }

    /** Phục hồi thư mục maintenances từ một bản sao lưu. */
    public function maintenanceBackupRestore(Request $request, MaintenanceBackupService $backups): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);
        $request->validate(['file' => 'required|string']);
        @set_time_limit((int) config('backup.time_limit', 600));

        $file = (string) $request->input('file');
        abort_unless($backups->exists($file), 404);

        $result = $backups->restore($file);

        return redirect()->route('incident-reports.maintenance-backups')
            ->with('success', 'Đã phục hồi '.$result['restored'].' file từ '.$file.
                ($result['skipped'] > 0 ? ' (bỏ qua '.$result['skipped'].' mục ngoài thư mục maintenances)' : '').'.');
    }

    /**
     * "Thiết bị hay hỏng": devices and models ranked by incident count in a
     * date range (default: the last 12 months), with average repair time.
     */
    public function deviceFailures(Request $request, DeviceFailureReportService $report): View
    {
        [$from, $to] = $this->deviceFailureRange($request);

        return view('incident-reports.device-failures', [
            'from' => $from,
            'to' => $to,
            'byAsset' => $report->byAsset($from, $to),
            'byModel' => $report->byModel($from, $to),
            'threshold' => DeviceFailureReportService::REPEAT_THRESHOLD,
        ]);
    }

    /** Tổng quan theo rạp: số liệu đầu trang + thiết bị hay hỏng + sự cố gần đây. */
    public function cinemaOverview(Request $request, CinemaOverviewService $cinema, DeviceFailureReportService $failures): View
    {
        $locations = $cinema->locations();
        $locationId = (int) $request->input('location', (int) (array_key_first($locations) ?? 0));

        $data = [
            'locations' => $locations,
            'locationId' => $locationId,
            'locationName' => $locations[$locationId] ?? null,
        ];

        if ($locationId > 0 && isset($locations[$locationId])) {
            $from = Carbon::now()->subYear()->startOfDay();
            $to = Carbon::now()->endOfDay();

            $data['summary'] = $cinema->summary($locationId);
            $data['devices'] = $failures->byAsset($from, $to, 100, $cinema->scopeIds($locationId));
            $data['recent'] = $cinema->recentIncidents($locationId);
        }

        return view('incident-reports.cinema-overview', $data);
    }

    /** Timeline vòng đời của một thiết bị (nhập, bàn giao, điều chuyển, sự cố). */
    public function deviceTimeline(Request $request, int $asset, DeviceTimelineService $timeline): View
    {
        $model = Asset::withTrashed()->with('model')->findOrFail($asset);

        return view('incident-reports.device-timeline', [
            'asset' => $model,
            'events' => $timeline->timeline($asset),
        ]);
    }

    /** Excel: "Thiết bị hay hỏng" (2 sheet: theo thiết bị, theo model). */
    public function deviceFailuresExport(Request $request, DeviceFailureReportService $report): BinaryFileResponse
    {
        [$from, $to] = $this->deviceFailureRange($request);

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'device_failures_'.Str::random(16).'.xlsx';
        $report->export($from, $to, $path);

        return response()
            ->download($path, 'ThietBiHayHong_'.Carbon::now()->format('d-m-Y').'.xlsx')
            ->deleteFileAfterSend(true);
    }

    /**
     * Resolve the [from, to] date range for the device-failure reports from the
     * request, defaulting to the last 12 months.
     *
     * @return array{0:\Carbon\Carbon,1:\Carbon\Carbon}
     */
    private function deviceFailureRange(Request $request): array
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);

        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : Carbon::now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : $to->copy()->subYear()->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /** Excel: license cần mua tiếp (per cinema, quantity = rooms). */
    public function licensesExport(Request $request, LicenseReportService $licenses): BinaryFileResponse
    {
        $this->authorize('view', License::class);

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'licenses_'.Str::random(16).'.xlsx';
        LicenseReportService::exportPurchase($licenses->report(), $path);

        return response()
            ->download($path, 'LicenseCanMua_'.Carbon::now()->format('d-m-Y').'.xlsx')
            ->deleteFileAfterSend(true);
    }

    /** Tra cứu thiết bị: separate page (data comes from inventory()). */
    public function inventoryPage(Request $request, InventoryRepository $inventory): View
    {
        $overview = $inventory->cachedOverview($request->boolean('refresh'));

        // Cinema name => its Snipe-IT location (to open the location's asset list).
        $names = array_merge(array_column($overview['sites'] ?? [], 'site'), array_column($overview['offsite'] ?? [], 'site'));
        $siteLocations = [];
        if ($names) {
            foreach (\App\Models\Location::whereIn('name', array_values(array_unique($names)))->orderBy('parent_id')->orderBy('id')->get(['id', 'name']) as $loc) {
                $siteLocations[$loc->name] ??= (int) $loc->id;
            }
        }

        // Số thiết bị hư/thanh lý cho dòng link; không được làm sập trang tra cứu.
        $brokenTotal = 0;
        try {
            $brokenTotal = Asset::whereIn('status_id', InventoryRepository::brokenStatusIds())->count();
        } catch (\Throwable $e) {
            Log::warning('equipment-lookup broken count failed: '.$e->getMessage());
        }

        return view('incident-reports.inventory', [
            'overview' => $overview,
            'siteLocations' => $siteLocations,
            'brokenTotal' => $brokenTotal,
            'inventoryCategories' => Category::where('category_type', 'asset')->orderBy('name')->get(['id', 'name']),
            'inventoryModels' => AssetModel::orderBy('name')->get(['id', 'name', 'model_number', 'category_id']),
        ]);
    }

    /**
     * "Bảo hành thiết bị": warranty state of every asset + its repairs.
     * Repairs are loaded only for the rows shown (max WARRANTY_MAX_ROWS).
     */
    public function warrantyPage(Request $request, WarrantyReportService $warranty): View
    {
        $filters = WarrantyReportService::filters($request->query());
        $all = $warranty->assets();
        $rows = WarrantyReportService::applyFilters($all, $filters);
        $truncated = count($rows) > self::WARRANTY_MAX_ROWS;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::WARRANTY_MAX_ROWS);
        }
        $rows = WarrantyReportService::withRepairs($rows, $warranty->repairs(array_column($rows, 'id')));

        return view('incident-reports.warranty', [
            'filters' => $filters,
            'rows' => $rows,
            'truncated' => $truncated,
            'counts' => WarrantyReportService::counts(WarrantyReportService::applyFilters($all, $filters, false)),
            'totals' => WarrantyReportService::totals($rows),
            'options' => WarrantyReportService::options($all),
            'soonDays' => WarrantyReportService::SOON_DAYS,
        ]);
    }

    /** Excel of the current filter (all matching rows, with repair history). */
    public function warrantyExport(Request $request, WarrantyReportService $warranty): BinaryFileResponse
    {
        $filters = WarrantyReportService::filters($request->query());
        $rows = WarrantyReportService::applyFilters($warranty->assets(), $filters);
        $rows = WarrantyReportService::withRepairs($rows, $warranty->repairs(array_column($rows, 'id')));

        $scope = array_filter([
            $filters['state'] === 'all' ? 'Tất cả' : (WarrantyReportService::STATE_LABELS[$filters['state']] ?? 'Còn bảo hành (gồm sắp hết)'),
            $filters['site'] !== '' ? 'Site: '.$filters['site'] : null,
            $filters['category'] !== '' ? 'Loại: '.$filters['category'] : null,
            $filters['q'] !== '' ? 'Tìm: '.$filters['q'] : null,
        ]);
        $subtitle = implode('  |  ', $scope).'  |  Xuất lúc '.Carbon::now()->format('d/m/Y H:i');

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'warranty_'.Str::random(16).'.xlsx';
        WarrantyReportService::export($rows, $subtitle, $path);

        return response()->download($path, 'Bao_hanh_thiet_bi_'.date('Ymd_Hi').'.xlsx')->deleteFileAfterSend(true);
    }

    /**
     * Single BBSC download (no asset permission needed on this page).
     * Issues the official number on first export; returns the locked file
     * once the biên bản has been "chốt".
     */
    public function incident(Maintenance $maintenance): BinaryFileResponse
    {
        return self::send($this->documents->incident($maintenance));
    }

    /** Single Service Report download (locked copy if chốt). */
    public function service(Maintenance $maintenance): BinaryFileResponse
    {
        return self::send($this->documents->service($maintenance));
    }

    /** Chốt biên bản: snapshot BBSC + Service Report. Needs asset edit rights. */
    public function lock(Request $request, Maintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', Asset::class);

        try {
            $doc = $this->documents->lock($maintenance, $request->user()?->id);
        } catch (\Throwable $e) {
            Log::error('Incident lock failed for maintenance '.$maintenance->id.': '.$e->getMessage());

            return redirect()->back()->with('error', 'Không chốt được biên bản: '.$e->getMessage());
        }

        return redirect()->back()->with('success', 'Đã chốt biên bản '.$doc->number.'. Từ giờ tải về sẽ ra đúng bản đã chốt.');
    }

    /** Mở chốt: superusers only. The number is kept. */
    public function unlock(Request $request, Maintenance $maintenance): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isSuperUser(), 403);

        $this->documents->unlock((int) $maintenance->id);

        return redirect()->back()->with('success', 'Đã mở chốt biên bản. Bản đã chốt trước đó được lưu lại trong thư mục _unlocked.');
    }

    /** @param array{path: string, name: string, temp: bool} $file */
    private static function send(array $file): BinaryFileResponse
    {
        return response()->download($file['path'], $file['name'])->deleteFileAfterSend($file['temp']);
    }

    /**
     * 12 months ending with the month of the "to" date, same site / hall /
     * equipment / search filters as the list (status ignored).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function trendFor(array $filters): array
    {
        $end = $filters['to']->copy()->endOfMonth();
        $start = $filters['to']->copy()->startOfMonth()->subMonths(11);

        $rows = $this->repository->rowsInRange(['from' => $start, 'to' => $end] + $filters, null, false, 10000);
        $rows = IncidentReportRepository::applyFilters($rows, ['status' => ''] + $filters);

        return IncidentReportRepository::trend($rows, $end, 12);
    }

    /**
     * Zip of the forms for the ticked rows.
     * type = bbsc | report | both
     */
    public function bulk(Request $request): BinaryFileResponse|RedirectResponse
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        $type = in_array($request->input('type'), ['bbsc', 'report', 'both'], true) ? $request->input('type') : 'both';

        if (! $ids) {
            return redirect()->back()->with('error', 'Chưa chọn sự cố nào để xuất.');
        }
        if (count($ids) > 200) {
            return redirect()->back()->with('error', 'Mỗi lần xuất tối đa 200 sự cố.');
        }

        $maintenances = Maintenance::with([
            'asset.model.category', 'asset.location.parent', 'asset.defaultLoc', 'asset.assignedTo',
            'asset.company', 'maintenanceType', 'supplier', 'responsibleParty', 'adminuser',
        ])->whereIn('id', $ids)->get();

        if ($maintenances->isEmpty()) {
            return redirect()->back()->with('error', 'Không tìm thấy sự cố đã chọn.');
        }

        $zipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'incidents_'.Str::random(16).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Không tạo được file zip');
        }

        $temp = [];
        $used = [];
        foreach ($maintenances as $m) {
            $jobs = [];
            if ($type !== 'report') {
                $jobs[] = ['BBSC', fn () => $this->documents->incident($m)];
            }
            if ($type !== 'bbsc') {
                $jobs[] = ['Service Report', fn () => $this->documents->service($m)];
            }

            foreach ($jobs as [$folder, $make]) {
                try {
                    $file = $make();
                } catch (\Throwable $e) {
                    Log::warning('Incident export failed for maintenance '.$m->id.': '.$e->getMessage());

                    continue;
                }
                [$path, $name] = [$file['path'], $file['name']];
                if ($file['temp']) {
                    $temp[] = $path;
                }
                $entry = $folder.'/'.$name;
                if (isset($used[$entry])) {
                    $entry = $folder.'/'.pathinfo($name, PATHINFO_FILENAME).'_'.$m->id.'.xlsx';
                }
                $used[$entry] = true;
                $zip->addFile($path, $entry);
            }
        }
        $zip->close();

        // Files are read on close(), so the temp xlsx can go now.
        foreach ($temp as $p) {
            @unlink($p);
        }

        $label = ['bbsc' => 'BBSC', 'report' => 'ServiceReport', 'both' => 'BBSC_ServiceReport'][$type];

        return response()
            ->download($zipPath, $label.'_'.count($maintenances).'_su-co_'.Carbon::now()->format('d-m-Y').'.zip')
            ->deleteFileAfterSend(true);
    }

    /** Summary workbook for the current filters. */
    public function summary(Request $request): BinaryFileResponse
    {
        $filters = IncidentReportRepository::filters($request->query(), $request->user());
        $rows = IncidentReportRepository::applyFilters($this->repository->rowsInRange($filters, null, ! $filters['strict']), $filters);

        $docs = $this->documents->findMany(array_map(fn ($r) => (int) $r['id'], $rows));
        foreach ($rows as &$r) {
            $doc = $docs[(int) $r['id']] ?? null;
            $r['doc_number'] = $doc?->number ?? '';
            $r['doc_locked'] = (bool) ($doc?->locked_at);
        }
        unset($r);

        // Oldest first reads better in a report.
        usort($rows, fn ($a, $b) => ($a['start_at']?->getTimestamp() ?? 0) <=> ($b['start_at']?->getTimestamp() ?? 0));

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'incident_summary_'.Str::random(16).'.xlsx';
        (new IncidentSummaryExporter)->build($rows, $filters, $path);

        $sitePart = $filters['site'] !== '' ? '_'.Str::slug($filters['site']) : '';
        $name = 'TongHopSuCo'.$sitePart.'_'.$filters['from']->format('d-m-Y').'_'.$filters['to']->format('d-m-Y').'.xlsx';

        return response()->download($path, $name)->deleteFileAfterSend(true);
    }

    /** Tra cứu thiết bị: JSON for the inventory panel. */
    public function inventory(Request $request, InventoryRepository $inventory): JsonResponse
    {
        return response()->json($inventory->lookup(
            $request->integer('category_id') ?: null,
            $request->integer('model_id') ?: null,
        ));
    }

    /** Tra cứu thiết bị: Excel download of the same lookup. */
    public function inventoryExport(Request $request, InventoryRepository $inventory): BinaryFileResponse|RedirectResponse
    {
        $result = $inventory->lookup(
            $request->integer('category_id') ?: null,
            $request->integer('model_id') ?: null,
        );
        if ($result['title'] === '') {
            return redirect()->route('incident-reports.index')->with('error', 'Chưa chọn Category hoặc Model.');
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory_'.Str::random(16).'.xlsx';
        InventoryRepository::export($result, $path);

        return response()
            ->download($path, 'ThietBi_'.Str::slug($result['title']).'_'.Carbon::now()->format('d-m-Y').'.xlsx')
            ->deleteFileAfterSend(true);
    }

    // ------------------------------------------------------------------
    // Màn hình giám sát (wall) – chạy toàn màn hình trên TV 4K
    // ------------------------------------------------------------------

    /** Seconds the assembled wall payload is cached; the TV polls more often than this. */
    private const WALL_CACHE_SECONDS = 60;

    /** Full-screen status wall. Open to any logged-in user (route uses `auth`). */
    public function wall(): View
    {
        return view('incident-reports.wall');
    }

    /**
     * JSON feed for the wall, assembled from the existing report services and
     * cached briefly so a TV polling every minute adds almost no load.
     */
    public function wallData(
        Request $request,
        IncidentKpiService $kpi,
        InventoryRepository $inventory,
        DeviceFailureReportService $failures,
        CertificateReportService $certificates,
        BudgetAppClient $budget,
        XenonLampReportService $lamps
    ): JsonResponse {
        $user = $request->user();
        $key = 'incident-wall:v1:'.($user?->isSuperUser() ? 'su' : 'c'.($user?->company_id ?? 0));

        $payload = Cache::remember($key, self::WALL_CACHE_SECONDS, fn (): array => $this->buildWallPayload($kpi, $inventory, $failures, $certificates, $budget, $lamps));

        return response()->json($payload);
    }

    /**
     * Assemble everything the wall shows. Heavy pieces reuse the report
     * services (several are themselves cached); wallData() adds the outer cache.
     *
     * @return array<string, mixed>
     */
    private function buildWallPayload(
        IncidentKpiService $kpi,
        InventoryRepository $inventory,
        DeviceFailureReportService $failures,
        CertificateReportService $certificates,
        BudgetAppClient $budget,
        XenonLampReportService $lamps
    ): array {
        $now = Carbon::now();
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');

        // One pass over this year's incidents (open-before included so currently
        // open older incidents still show); KpiService filters to the year itself.
        $rows = $this->repository->rowsInRange([
            'from' => Carbon::create($year, 1, 1, 0, 0, 0),
            'to' => Carbon::create($year, 12, 31, 23, 59, 59),
        ], $now, true, 50000);

        $k = IncidentKpiService::build($rows, $year, $kpi->target($year), $now);
        $certReport = $certificates->report($now);
        $overview = $inventory->cachedOverview();

        $openRows = array_values(array_filter(
            $rows,
            fn (array $r): bool => empty($r['is_maintenance']) && empty($r['done'])
        ));

        return [
            'updated_at' => $now->format('H:i:s'),
            'updated_date' => $now->format('d/m/Y'),
            'year' => $year,
            'kpi' => [
                'total_devices' => Asset::count(),
                'open_incidents' => count($openRows),
                'incidents_month' => (int) ($k['months'][$month]['incidents'] ?? 0),
                'incidents_year' => (int) $k['incidents'],
                'cancels_month' => (int) ($k['months'][$month]['cancelled'] ?? 0),
                'cancels_year' => (int) $k['cancelled'],
                'max_cancelled' => $k['max'] !== null ? (int) $k['max'] : null,
                'used_pct' => $k['used_pct'],
                'state' => $k['state'],
                'certs_6m' => (int) $certReport['total'],
                'certs_expired' => (int) $certReport['expired'],
            ],
            'device_types' => $this->wallDeviceTypes($overview),
            'light_sources' => $this->wallLightSources(),
            'projector_age' => $this->wallProjectorAge(),
            'server_disk' => $this->wallServerDiskAge(),
            'sites' => $this->wallSites($overview, $openRows),
            'cancel_sites' => $this->wallCancelSites($rows, $year, $month),
            'monthly' => $this->wallMonthly($k),
            'fail_parts' => $this->wallFailParts($now),
            'fail_models' => $this->wallFailModels($failures, $now),
            'certs' => $this->wallCerts($certReport),
            'lamps' => $this->wallLamps($lamps),
            'spare' => $this->wallSpare($budget),
            'feed' => $this->wallFeed($rows),
        ];
    }

    /**
     * Projector / Server / Processor totals with their top models, from the
     * category-based equipment overview.
     *
     * @param  array<string, mixed>  $overview
     * @return list<array{type: string, ic: string, count: int, models: list<array{model: string, n: int}>}>
     */
    private function wallDeviceTypes(array $overview): array
    {
        $labels = ['Projector' => 'Projector', 'Server' => 'Server / IMB', 'Processor' => 'Sound Processor'];
        $icons = ['Projector' => '📽️', 'Server' => '🧠', 'Processor' => '🔊'];

        $out = [];
        foreach ($labels as $kind => $label) {
            $models = array_map(
                fn (array $m): array => ['model' => (string) $m['model'], 'n' => (int) $m['count']],
                $overview['models'][$kind] ?? []
            );
            $out[] = [
                'type' => $label,
                'ic' => $icons[$kind],
                'count' => (int) ($overview['totals'][$kind] ?? 0),
                'models' => $models,
            ];
        }

        return $out;
    }

    /**
     * Projector fleet split by light source, from the projector asset custom
     * field "Nguồn sáng" (values: Laser / Xenon / Xenon nâng cấp Laser).
     * Matched tolerantly so slight wording differences still classify.
     *
     * Counts exactly the same projectors the "Thiết bị theo loại" donut does:
     * broken/disposed assets and off-cinema locations (VP HO, MEP, Projection)
     * are excluded, so the total matches the Projector donut.
     *
     * @return array{ready: bool, total: int, laser: int, xenon: int, upgraded: int, unknown: int}
     */
    private function wallLightSources(): array
    {
        $out = ['ready' => false, 'total' => 0, 'laser' => 0, 'xenon' => 0, 'upgraded' => 0, 'unknown' => 0];

        $col = null;
        foreach (CustomField::all() as $field) {
            if ($field->field_encrypted) {
                continue;
            }
            $c = $field->db_column_name();
            if ($c && Schema::hasColumn('assets', $c) && Str::contains(Str::lower(Str::ascii((string) $field->name)), 'nguon sang')) {
                $col = $c;
                break;
            }
        }
        $out['ready'] = $col !== null;

        $categoryIds = Category::where('category_type', 'asset')
            ->get(['id', 'name'])
            ->filter(fn ($c) => InventoryRepository::kindOfCategory((string) $c->name) === 'Projector')
            ->pluck('id')
            ->all();
        if (! $categoryIds) {
            return $out;
        }

        $select = ['id', 'name', 'asset_tag', 'serial', 'model_id', 'status_id', 'location_id', 'rtd_location_id', 'assigned_to', 'assigned_type', 'company_id'];
        if ($col) {
            $select[] = $col;
        }

        Asset::query()
            ->whereHas('model', fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->with([
                'status:id,name',
                'location.parent',
                'defaultLoc',
                'assignedTo' => fn ($morph) => $morph->morphWith([Location::class => ['parent']]),
            ])
            ->select($select)
            ->chunk(1000, function ($projectors) use (&$out, $col) {
                foreach ($projectors as $projector) {
                    if (InventoryRepository::isBrokenStatus($projector->status?->name)) {
                        continue; // bóng hư / thanh lý: không đếm (khớp donut)
                    }
                    [$site] = MaintenanceFormExporter::siteAndHall($projector);
                    if ($site !== '' && InventoryRepository::isExcludedSite($site)) {
                        continue; // VP HO / MEP / Projection: không phải rạp
                    }

                    $out['total']++;
                    $v = $col ? Str::lower(Str::ascii((string) $projector->{$col})) : '';
                    if ($v === '') {
                        $out['unknown']++;
                    } elseif (Str::contains($v, ['nang cap', 'upgrade'])) {
                        $out['upgraded']++;
                    } elseif (Str::contains($v, 'laser')) {
                        $out['laser']++;
                    } elseif (Str::contains($v, 'xenon')) {
                        $out['xenon']++;
                    } else {
                        $out['unknown']++;
                    }
                }
            });

        return $out;
    }

    /** Projector online 24/7, so operating years = Projector hours ÷ 8760. */
    private const HOURS_PER_YEAR = 8760;

    /** Hard drives at/over this many power-on hours are "old" (≈5 years 24/7). */
    private const DISK_OLD_HOURS = 43800;

    /** Hard drives at/over this many power-on hours are "aging" (≈4 years). */
    private const DISK_WARN_HOURS = 35000;

    /**
     * First asset custom-field column whose name contains every needle
     * (accent/case-insensitive). Null when none matches.
     */
    private function customFieldColumn(string ...$needles): ?string
    {
        foreach (CustomField::all() as $field) {
            if ($field->field_encrypted) {
                continue;
            }
            $c = $field->db_column_name();
            if (! $c || ! Schema::hasColumn('assets', $c)) {
                continue;
            }
            $name = Str::lower(Str::ascii((string) $field->name));
            foreach ($needles as $needle) {
                if (! Str::contains($name, $needle)) {
                    continue 2;
                }
            }

            return $c;
        }

        return null;
    }

    /**
     * Non-broken, in-cinema assets of a category kind (Projector/Server/…)
     * that have a positive hours value in $col. Same exclusions as the donut.
     *
     * @param  list<string>  $extra  extra asset columns to also load
     * @return list<array{asset: Asset, site: string, hours: int}>
     */
    private function assetsWithHours(string $kind, string $col, array $extra = []): array
    {
        $categoryIds = Category::where('category_type', 'asset')
            ->get(['id', 'name'])
            ->filter(fn ($c) => InventoryRepository::kindOfCategory((string) $c->name) === $kind)
            ->pluck('id')
            ->all();
        if (! $categoryIds) {
            return [];
        }

        $out = [];
        Asset::query()
            ->whereHas('model', fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->with([
                'model:id,name',
                'status:id,name',
                'location.parent',
                'defaultLoc',
                'assignedTo' => fn ($morph) => $morph->morphWith([Location::class => ['parent']]),
            ])
            ->select(array_values(array_unique(array_merge(['id', 'name', 'asset_tag', 'serial', 'model_id', 'status_id', 'location_id', 'rtd_location_id', 'assigned_to', 'assigned_type', 'company_id', $col], $extra))))
            ->chunk(1000, function ($assets) use (&$out, $col) {
                foreach ($assets as $asset) {
                    if (InventoryRepository::isBrokenStatus($asset->status?->name)) {
                        continue;
                    }
                    [$site] = MaintenanceFormExporter::siteAndHall($asset);
                    if ($site !== '' && InventoryRepository::isExcludedSite($site)) {
                        continue;
                    }
                    $hours = (int) preg_replace('/\D/', '', (string) $asset->{$col});
                    if ($hours <= 0) {
                        continue;
                    }
                    $out[] = ['asset' => $asset, 'site' => $site, 'hours' => $hours];
                }
            });

        return $out;
    }

    private function assetLabel(Asset $asset): string
    {
        $model = (string) ($asset->model?->name ?? '');
        $id = (string) ($asset->serial ?: $asset->asset_tag ?: ('#'.$asset->id));

        return $model !== '' ? $id.' · '.$model : $id;
    }

    /**
     * Projectors whose operating time (Projector hours ÷ 8760) is ≥ 5 years,
     * oldest first. ≥ 10 years is critical.
     *
     * @return list<array{dev: string, years: float, hours: int, site: string, lvl: string}>
     */
    private function wallProjectorAge(): array
    {
        $col = $this->customFieldColumn('projector', 'hour');
        if (! $col) {
            return [];
        }

        $rows = [];
        foreach ($this->assetsWithHours('Projector', $col) as $r) {
            $years = $r['hours'] / self::HOURS_PER_YEAR;
            if ($years < 5) {
                continue;
            }
            $rows[] = [
                'dev' => $this->assetLabel($r['asset']),
                'years' => round($years, 1),
                'hours' => $r['hours'],
                'site' => $r['site'],
                'lvl' => $years >= 10 ? 'crit' : 'warn',
            ];
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice($rows, 0, 8);
    }

    /**
     * Servers whose average hard-drive power-on hours are aging (≥ 35k) or
     * old (≥ 43.8k ≈ 5 years), highest first. Leave the field blank for SSD.
     *
     * @return list<array{dev: string, hours: int, years: float, site: string, lvl: string}>
     */
    private function wallServerDiskAge(): array
    {
        $col = $this->customFieldColumn('trung binh', 'o cung');
        if (! $col) {
            return [];
        }
        $typeCol = $this->customFieldColumn('loai', 'o cung');

        $rows = [];
        foreach ($this->assetsWithHours('Server', $col, $typeCol ? [$typeCol] : []) as $r) {
            if ($r['hours'] < self::DISK_WARN_HOURS) {
                continue;
            }
            if ($typeCol && Str::contains(Str::lower(Str::ascii((string) $r['asset']->{$typeCol})), 'ssd')) {
                continue; // SSD: không cảnh báo theo giờ
            }
            $rows[] = [
                'dev' => $this->assetLabel($r['asset']),
                'hours' => $r['hours'],
                'years' => round($r['hours'] / self::HOURS_PER_YEAR, 1),
                'site' => $r['site'],
                'lvl' => $r['hours'] >= self::DISK_OLD_HOURS ? 'crit' : 'warn',
            ];
        }
        usort($rows, fn ($a, $b) => $b['hours'] <=> $a['hours']);

        return array_slice($rows, 0, 8);
    }

    /**
     * Per-cinema card: devices installed (from the overview) and how many
     * incidents are open there right now.
     *
     * @param  array<string, mixed>  $overview
     * @param  list<array<string, mixed>>  $openRows
     * @return list<array{nm: string, dev: int, open: int, st: string}>
     */
    private function wallSites(array $overview, array $openRows): array
    {
        $fold = fn (string $s): string => Str::lower(Str::ascii(trim($s)));

        $openBySite = [];
        foreach ($openRows as $r) {
            $site = (string) ($r['site'] ?? '');
            if ($site === '') {
                continue;
            }
            $openBySite[$fold($site)] = ($openBySite[$fold($site)] ?? 0) + 1;
        }

        $out = [];
        foreach ($overview['sites'] ?? [] as $s) {
            $open = (int) ($openBySite[$fold((string) $s['site'])] ?? 0);
            $out[] = [
                'nm' => (string) $s['site'],
                'dev' => (int) array_sum(array_map('intval', $s['counts'] ?? [])),
                'open' => $open,
                'st' => $open >= 3 ? 'crit' : ($open === 2 ? 'serious' : ($open === 1 ? 'warn' : 'ok')),
            ];
        }

        return $out;
    }

    /**
     * Cancelled shows grouped by cinema for the current month, most first.
     * Reads the per-incident cancelled-show count the KPI service aggregates.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{nm: string, n: int}>
     */
    private function wallCancelSites(array $rows, int $year, int $month): array
    {
        $bySite = [];
        foreach ($rows as $r) {
            if (! empty($r['is_maintenance'])) {
                continue;
            }
            $start = $r['start_at'] ?? null;
            if (! $start instanceof Carbon || (int) $start->format('Y') !== $year || (int) $start->format('n') !== $month) {
                continue;
            }
            $n = (int) ($r['cancelled_count'] ?? 0);
            if ($n <= 0) {
                continue;
            }
            $site = (string) ($r['site'] ?? '') !== '' ? (string) $r['site'] : '(chưa rõ rạp)';
            $bySite[$site] = ($bySite[$site] ?? 0) + $n;
        }

        arsort($bySite);

        $out = [];
        foreach ($bySite as $nm => $n) {
            $out[] = ['nm' => (string) $nm, 'n' => (int) $n];
        }

        return $out;
    }

    /**
     * Incidents and cancelled shows per month (Jan–Dec) for the chart.
     *
     * @param  array<string, mixed>  $k  IncidentKpiService::build() result
     * @return list<array{m: int, incidents: int, cancels: int}>
     */
    private function wallMonthly(array $k): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[] = [
                'm' => $m,
                'incidents' => (int) ($k['months'][$m]['incidents'] ?? 0),
                'cancels' => (int) ($k['months'][$m]['cancelled'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Parts that fail most, grouped by the incident's Maintenance Type (the
     * managed list: Card CCB, SMPS, BackPlane, Board màu DMD…), last 90 days.
     * Planned-maintenance types (bảo trì / bảo dưỡng / vệ sinh …) are left out.
     *
     * @return list<array{nm: string, n: int}>
     */
    private function wallFailParts(Carbon $now): array
    {
        $rows = DB::table('maintenances as m')
            ->join('maintenance_types as mt', 'mt.id', '=', 'm.maintenance_type_id')
            ->where('m.item_type', Asset::class)
            ->whereNull('m.deleted_at')
            ->whereBetween('m.start_date', [$now->copy()->subDays(90), $now])
            ->groupBy('mt.id', 'mt.name')
            ->select(['mt.name', DB::raw('COUNT(*) as n')])
            ->orderByDesc('n')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $name = (string) $row->name;
            if (preg_match('/\b(maintenance|bao tri|bao duong|dinh ky|ve sinh|preventive)\b/', Str::lower(Str::ascii($name)))) {
                continue; // loại bảo trì/bảo dưỡng không phải part hỏng
            }
            $out[] = ['nm' => $name, 'n' => (int) $row->n];
            if (count($out) >= 12) {
                break;
            }
        }

        return $out;
    }

    /**
     * Asset models with the most incidents in the last 90 days.
     *
     * @return list<array{nm: string, n: int}>
     */
    private function wallFailModels(DeviceFailureReportService $failures, Carbon $now): array
    {
        return array_map(
            fn (array $r): array => [
                'nm' => (string) ($r['model_name'] ?: '(Không rõ model)'),
                'n' => (int) $r['incident_count'],
            ],
            $failures->byModel($now->copy()->subDays(90), $now, 12)
        );
    }

    /**
     * Certificates expiring soonest.
     *
     * @param  array<string, mixed>  $report  CertificateReportService::report() result
     * @return list<array{dev: string, days: int}>
     */
    private function wallCerts(array $report): array
    {
        // Chỉ lấy server đang dùng, đang ở rạp: bỏ hàng hư/thanh lý, bỏ HO/MEP/Projection
        // và các asset chưa gán vị trí (nằm kho/bảng hủy).
        $rows = array_filter($report['rows'], function (array $r): bool {
            $site = (string) ($r['site'] ?? '');
            if ($site === '' || $site === InventoryRepository::NO_SITE) {
                return false;
            }
            if (InventoryRepository::isExcludedSite($site)) {
                return false;
            }

            return ! InventoryRepository::isBrokenStatus((string) ($r['status'] ?? ''));
        });

        return array_map(function (array $r): array {
            $where = trim(((string) $r['site']).($r['hall'] !== '' ? ' Hall '.$r['hall'] : ''));

            return [
                'dev' => $where !== '' ? $where : (string) $r['name'],
                'mdl' => (string) $r['model'],
                'days' => (int) $r['days_left'],
            ];
        }, array_slice(array_values($rows), 0, 16));
    }

    /**
     * Xenon/Laser lamps near or past their rated hours (≥80% life), soonest
     * first, for the "Bóng đèn sắp thay" panel. Reuses the lamp report.
     *
     * @return list<array{dev: string, pct: ?float, state: string, place: string}>
     */
    private function wallLamps(XenonLampReportService $lamps): array
    {
        $report = $lamps->report();
        $rows = array_filter(
            $report['rows'],
            fn (array $r): bool => in_array($r['state'], ['over', 'warn'], true)
        );

        return array_map(function (array $r): array {
            $serial = (string) $r['serial'];
            $model = (string) $r['model'];
            $dev = $serial !== '' ? ($model !== '' ? $serial.' · '.$model : $serial) : ($model !== '' ? $model : '#'.$r['id']);
            $place = $r['installed'] ? ($r['projector'] !== '' ? $r['projector'] : 'đang lắp') : ($r['site'] !== '' ? 'kho '.$r['site'] : 'kho');

            return ['dev' => $dev, 'pct' => $r['pct'], 'state' => $r['state'], 'place' => $place];
        }, array_slice(array_values($rows), 0, 8));
    }


    /**
     * Spare-part inventory: from the budget app when it is configured,
     * otherwise summed from Snipe-IT components + consumables.
     *
     * @return array{items: int, value: float, source: string}
     */
    private function wallSpare(BudgetAppClient $budget): array
    {
        if ($budget->isEnabled()) {
            try {
                $value = 0.0;
                $parts = $budget->allParts();
                foreach ($parts as $part) {
                    $value += (float) ($part['stock'] ?? 0) * (float) ($part['price'] ?? 0);
                }

                return ['items' => count($parts), 'value' => $value, 'source' => 'budget'];
            } catch (\Throwable $e) {
                Log::warning('Wall: không lấy được tồn kho budget app. '.$e->getMessage());
            }
        }

        $sum = function (string $table): array {
            $row = DB::table($table)
                ->whereNull('deleted_at')
                ->selectRaw('COUNT(*) as items, COALESCE(SUM(qty * COALESCE(purchase_cost, 0)), 0) as value')
                ->first();

            return ['items' => (int) ($row->items ?? 0), 'value' => (float) ($row->value ?? 0)];
        };
        $components = $sum('components');
        $consumables = $sum('consumables');

        return [
            'items' => $components['items'] + $consumables['items'],
            'value' => $components['value'] + $consumables['value'],
            'source' => 'snipeit',
        ];
    }

    /**
     * Most recent incidents (not planned maintenance) for the ticker.
     *
     * @param  list<array<string, mixed>>  $rows  decorated incident rows
     * @return list<array{t: string, c: string, d: string, s: string}>
     */
    private function wallFeed(array $rows): array
    {
        $sorted = $rows;
        usort($sorted, fn (array $a, array $b): int => ($b['start_at'] ?? null) <=> ($a['start_at'] ?? null));

        $out = [];
        foreach ($sorted as $r) {
            if (! empty($r['is_maintenance'])) {
                continue;
            }
            $start = $r['start_at'] ?? null;
            $where = trim(((string) ($r['site'] ?? '')).(($r['hall'] ?? '') !== '' ? ' '.$r['hall_label'] : ''));
            $out[] = [
                't' => $start instanceof Carbon ? $start->format('d/m H:i') : '',
                'c' => $where !== '' ? $where : '(chưa rõ rạp)',
                'd' => (string) ($r['name'] ?? ''),
                's' => ! empty($r['done']) ? 'done' : 'open',
            ];
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Bóng đèn Xenon máy chiếu (serial + giá + giờ chạy)
    // ------------------------------------------------------------------

    /** Report of every xenon lamp: serial, cost, where installed, hours used vs rated. */
    /** "Thiết bị hư / thanh lý": mọi asset mang nhãn hư, tách khỏi mọi báo cáo khác. */
    public function brokenDevices(BrokenDeviceReportService $broken): View
    {
        return view('incident-reports.broken-devices', [
            'report' => $broken->report(),
        ]);
    }

    /** Excel download of the broken-device report. */
    public function brokenDevicesExport(BrokenDeviceReportService $broken): BinaryFileResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'broken_'.Str::random(16).'.xlsx';
        $broken->export($broken->report(), $path);

        return response()->download($path, 'Thiet_bi_hu_'.Carbon::now()->format('d-m-Y').'.xlsx')->deleteFileAfterSend(true);
    }

    public function xenonLamps(XenonLampReportService $lamps): View
    {
        return view('incident-reports.xenon-lamps', [
            'report' => $lamps->report(),
            'warnPct' => XenonLampReportService::WARN_PCT,
        ]);
    }

    /** Excel download of the xenon lamp report. */
    public function xenonLampsExport(XenonLampReportService $lamps): BinaryFileResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xenon_'.Str::random(16).'.xlsx';
        $lamps->export($lamps->report(), $path);

        return response()->download($path, 'Bong_den_Xenon_'.Carbon::now()->format('d-m-Y').'.xlsx')->deleteFileAfterSend(true);
    }
}
