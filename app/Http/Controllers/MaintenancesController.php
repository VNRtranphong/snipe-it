<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Helpers\Helper;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\UploadFileRequest;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Services\BudgetAppClient;
use App\Services\MaintenanceForms\IncidentDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * This controller handles all actions related to Asset Maintenance for
 * the Snipe-IT Asset Management application.
 *
 * @version    v2.0
 */
class MaintenancesController extends Controller
{
    /**
     *  Returns a view that invokes the ajax tables which actually contains
     * the content for the asset maintenances listing.
     */
    public function index(): View
    {
        $this->authorize('view', Asset::class);

        // Normalize array-shaped query probes (?completed[$ptt]=true)
        // on the request itself so every downstream read in the blade
        // and included partials sees a string.
        request()->merge([
            'completed' => is_string(request()->input('completed')) ? request()->input('completed') : 'false',
            'upcoming_status' => is_string(request()->input('upcoming_status')) ? request()->input('upcoming_status') : '',
        ]);

        return view('maintenances.index');
    }

    /**
     *  Returns a form view to create a new asset maintenance.
     *
     * @see MaintenancesController::postCreate() method that stores the data
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @version v1.0
     *
     * @since [v1.8]
     *
     * @return mixed
     */
    public function create(): View
    {
        $this->authorize('update', Asset::class);
        $asset = null;

        if ($asset = Asset::find(request('asset_id'))) {
            // We have to set this so that the correct property is set in the select2 ajax dropdown
            $asset->asset_id = $asset->id;
        }

        return view('maintenances/edit')
            ->with('maintenanceType', Maintenance::getImprovementOptions())
            ->with('maintenanceTypes', MaintenanceType::orderBy('name')->get())
            ->with('asset', $asset)
            ->with('item', new Maintenance);
    }

    /**
     *  Validates and stores the new asset maintenance
     *
     * @see MaintenancesController::getCreate() method for the form
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @version v1.0
     *
     * @since [v1.8]
     */
    public function store(ImageUploadRequest $request, BudgetAppClient $budget): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $this->validateUploadedFiles($request);

        $assets = Asset::whereIn('id', $request->input('selected_assets'))->get();

        // Loop through the selected assets
        foreach ($assets as $asset) {

            if (! Company::isCurrentUserHasAccess($asset)) {
                continue;
            }

            $maintenance = new Maintenance;
            $maintenance->supplier_id = $request->input('supplier_id');
            $maintenance->is_warranty = $request->input('is_warranty');
            $maintenance->cost = $request->input('cost');
            $maintenance->notes = $request->input('notes');
            $this->fillCinemaCancelled($maintenance, $request);
            $maintenance->url = $request->input('url');
            $maintenance->incident_remark = $request->input('incident_remark');
            $maintenance->incident_solution = $request->input('incident_solution');
            $maintenance->incident_materials = $request->input('incident_materials');

            // Save the asset maintenance data
            $maintenance->asset_id = $asset->id;
            $this->applyBudgetSpareLinks($maintenance, $request, $budget);
            $maintenance->asset_maintenance_type = $request->input('asset_maintenance_type');
            $maintenance->maintenance_type_id = $request->input('maintenance_type_id');
            $maintenance->name = $request->input('name');
            $maintenance->start_date = $request->input('start_date');
            $maintenance->expected_completion_date = $request->input('expected_completion_date', $request->input('completion_date'));
            // Honor an explicit clear: an empty submission means "no
            // responsible party," not "default to the creator." The
            // create form pre-selects the current user as a UX default
            // (edit.blade.php), so a submitted null here is a
            // deliberate deselection by the user. Matches update()'s
            // behavior. Fixes issue #19452.
            $maintenance->responsible_party_id = $request->input('responsible_party_id');
            $maintenance->created_by = auth()->id();

            // Backfilled completion: user is recording a maintenance that
            // was already finished. Same transition logic as update() —
            // null-blank submissions stay null, a supplied date marks the
            // row complete and stamps who did it plus how long it took.
            $shouldLogComplete = $this->applyCompletionState(
                $maintenance,
                $request->filled('completed_at') ? $request->input('completed_at') : null,
                wasCompletedBefore: false,
            );

            $request->handleImages($maintenance);

            // Was the asset maintenance created?
            if (! $maintenance->save()) {
                return redirect()->back()->withInput()->withErrors($maintenance->getErrors());
            }

            if ($shouldLogComplete) {
                $this->logMaintenanceCompleteAction($maintenance);
            }

            $this->storeUploadedFiles($request, $maintenance);
        }

        return redirect()->route('maintenances.index')
            ->with('success', trans('admin/maintenances/message.create.success'));

    }

    /**
     *  Returns a form view to edit a selected asset maintenance.
     *
     * @see MaintenancesController::postEdit() method that stores the data
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @version v1.0
     *
     * @since [v1.8]
     */
    public function edit(Maintenance $maintenance): View|RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $this->authorize('update', $maintenance->asset);

        // Capture the referring page (filtered index, asset-detail tab)
        // server-side so update() can restore the caller's context via
        // redirect()->intended() without trusting a hidden form field.
        // Same-origin gated on write; also host-validated on read in
        // update() below.
        if ($safeReferer = Helper::sameOriginUrl(url()->previous())) {
            session()->put('url.intended', $safeReferer);
        }

        return view('maintenances/edit')
            ->with('selected_assets', $maintenance->asset->pluck('id')->toArray())
            ->with('asset_ids', request()->input('asset_ids', []))
            ->with('maintenanceType', Maintenance::getImprovementOptions())
            ->with('maintenanceTypes', MaintenanceType::orderBy('name')->get())
            ->with('item', $maintenance);
    }

    /**
     *  Validates and stores an update to an asset maintenance
     *
     * @see MaintenancesController::postEdit() method that stores the data
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @param  Request  $request
     *
     * @version v1.0
     *
     * @since [v1.8]
     */
    public function update(ImageUploadRequest $request, Maintenance $maintenance, BudgetAppClient $budget): View|RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $this->authorize('update', $maintenance->asset);
        $this->validateUploadedFiles($request);

        $maintenance->supplier_id = $request->input('supplier_id');
        $maintenance->is_warranty = $request->input('is_warranty', 0);
        $maintenance->cost = $request->input('cost');
        $maintenance->notes = $request->input('notes');
        $this->fillCinemaCancelled($maintenance, $request);
        $maintenance->asset_maintenance_type = $request->input('asset_maintenance_type');
        $maintenance->maintenance_type_id = $request->input('maintenance_type_id');
        $maintenance->name = $request->input('name');
        $maintenance->start_date = $request->input('start_date');
        $maintenance->expected_completion_date = $request->input('expected_completion_date', $request->input('completion_date'));
        $maintenance->responsible_party_id = $request->input('responsible_party_id');
        $maintenance->url = $request->input('url');
        $maintenance->incident_remark = $request->input('incident_remark');
        $maintenance->incident_solution = $request->input('incident_solution');
        $maintenance->incident_materials = $request->input('incident_materials');
        $this->applyBudgetSpareLinks($maintenance, $request, $budget);
        $request->handleImages($maintenance);

        $shouldLogComplete = $this->applyCompletionState(
            $maintenance,
            $request->filled('completed_at') ? $request->input('completed_at') : null,
            wasCompletedBefore: $maintenance->completed_at !== null,
        );

        if ($maintenance->save()) {
            $this->storeUploadedFiles($request, $maintenance);

            if ($shouldLogComplete) {
                $this->logMaintenanceCompleteAction($maintenance);
            }

            // url.intended was seeded from url()->previous() in edit();
            // sanitize through Helper::sameOriginUrl() (rejects off-host
            // and non-http(s) schemes) so an attacker-controlled referrer
            // can't turn this into an open-redirect. Falls back to the
            // plain index when the stored URL is missing or unsafe.
            $target = Helper::sameOriginUrl(session()->pull('url.intended')) ?? route('maintenances.index');

            return redirect($target)
                ->with('success', trans('admin/maintenances/message.edit.success'));
        }

        return redirect()->back()->withInput()->withErrors($maintenance->getErrors());
    }

    /**
     * AJAX: các lần xuất spare part bên budget app cho (các) thiết bị đang
     * chọn mà CHƯA gắn vào maintenance nào. Dùng cho ô chọn trên form.
     */
    public function budgetSpare(Request $request, BudgetAppClient $budget): JsonResponse
    {
        $this->authorize('update', Asset::class);

        $assetIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('asset_ids', [])))));
        if ($assetIds === [] || ! $budget->isEnabled()) {
            return response()->json(['rows' => []]);
        }

        // Budget khớp theo asset_tag (mã tài sản), không theo id — id budget là
        // id nội bộ, khác id Snipe. Dịch id Snipe -> asset_tag.
        $tags = Asset::whereIn('id', $assetIds)->pluck('asset_tag')->filter()->unique()->values()->all();
        if ($tags === []) {
            return response()->json(['rows' => []]);
        }

        $linked = $this->linkedBudgetCostIds();
        $rows = [];
        try {
            foreach ($tags as $tag) {
                foreach ($budget->assetSpareUsage((string) $tag) as $row) {
                    $costId = (int) ($row['cost_id'] ?? 0);
                    if ($costId > 0 && ! in_array($costId, $linked, true)) {
                        $rows[] = $row;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Budget app: không lấy được spare theo thiết bị. '.$e->getMessage());

            return response()->json(['rows' => []]);
        }

        return response()->json(['rows' => $rows]);
    }

    /**
     * Mọi cost_id (bên budget app) đã gắn vào bất kỳ maintenance nào — để
     * không cho chọn lại lần xuất đã gắn.
     *
     * @return array<int, int>
     */
    private function linkedBudgetCostIds(): array
    {
        $ids = [];
        Maintenance::query()
            ->whereNotNull('budget_spare_links')
            ->get(['id', 'budget_spare_links'])
            ->each(function (Maintenance $maintenance) use (&$ids): void {
                foreach ((array) $maintenance->budget_spare_links as $costId) {
                    $ids[] = (int) $costId;
                }
            });

        return array_values(array_unique($ids));
    }

    /**
     * Gắn các lần xuất spare part (đã chọn trên form) vào maintenance: điền
     * thêm dòng vật tư, cộng chi phí (chỉ khi còn trống) và lưu cost_id để
     * chống trùng. Idempotent: chỉ xử lý cost_id mới, lấy số liệu gốc từ
     * budget app (không tin dữ liệu client).
     */
    private function applyBudgetSpareLinks(Maintenance $maintenance, Request $request, BudgetAppClient $budget): void
    {
        $selected = array_filter(array_map('intval', (array) $request->input('budget_spare_cost_ids', [])));
        $assetTag = (string) ($maintenance->asset?->asset_tag ?? '');
        if ($selected === [] || ! $budget->isEnabled() || $assetTag === '') {
            return;
        }

        $existing = array_map('intval', (array) $maintenance->budget_spare_links);

        // Budget khớp theo asset_tag, và budget app chết không được chặn việc lưu.
        $usage = [];
        try {
            foreach ($budget->assetSpareUsage($assetTag) as $row) {
                $usage[(int) $row['cost_id']] = $row;
            }
        } catch (\Throwable $e) {
            Log::warning('Budget app: không gắn được spare vào maintenance. '.$e->getMessage());

            return;
        }

        $newIds = [];
        $lines = [];
        $addedCost = 0.0;
        foreach ($selected as $costId) {
            if (! isset($usage[$costId]) || in_array($costId, $existing, true)) {
                continue;
            }
            $row = $usage[$costId];
            $qty = rtrim(rtrim(number_format((float) ($row['qty'] ?? 0), 2, '.', ''), '0'), '.');
            $name = trim((string) ($row['part_name'] ?? ''));
            $code = trim((string) ($row['part_code'] ?? ''));
            $lines[] = ($name !== '' ? $name : ('#'.$costId)).($code !== '' ? ' ['.$code.']' : '').' ×'.$qty;
            $addedCost += (float) ($row['amount'] ?? 0);
            $newIds[] = $costId;
        }

        if ($newIds === []) {
            return;
        }

        $materials = trim((string) $maintenance->incident_materials);
        $maintenance->incident_materials = trim($materials."\n".implode("\n", $lines));

        if (blank($maintenance->cost) && $addedCost > 0) {
            $maintenance->cost = $addedCost;
        }

        $maintenance->budget_spare_links = array_values(array_unique(array_merge($existing, $newIds)));
    }

    /**
     * Apply the null / date / cleared transitions of `completed_at` on
     * either create or edit. Returns true when the transition is
     * "not-completed → completed" so the caller knows to fire the
     * MaintenanceComplete action log AFTER the row is saved (and thus
     * has an id).
     *
     * asset_maintenance_time uses start_date → completed_at (not
     * created_at → completed_at). For a real-time completion the two are
     * effectively the same; for a backfill (start_date well in the past,
     * created_at just now) using start_date is the truthful duration of
     * the actual maintenance work.
     */
    private function applyCompletionState(Maintenance $maintenance, ?string $submittedCompletedAt, bool $wasCompletedBefore): bool
    {
        if ($submittedCompletedAt !== null) {
            $maintenance->completed_at = $submittedCompletedAt;
            if (! $wasCompletedBefore) {
                $maintenance->completed_by = auth()->id();
                $maintenance->asset_maintenance_time = $this->computeMaintenanceDurationDays($maintenance);

                return true;
            }

            return false;
        }

        $maintenance->completed_at = null;
        $maintenance->completed_by = null;
        $maintenance->asset_maintenance_time = null;

        return false;
    }

    /**
     * Days between start_date and completed_at, absolute so ordering of
     * inputs doesn't matter. Falls back to now() for start_date when the
     * caller somehow submitted a completion without a start (shouldn't
     * happen — start_date is required by the model — but guards against
     * a null-deref if a future validation change lets one through).
     */
    private function computeMaintenanceDurationDays(Maintenance $maintenance): int
    {
        $start = $maintenance->start_date ?? now();

        return (int) $start->diffInDays($maintenance->completed_at, true);
    }

    private function logMaintenanceCompleteAction(Maintenance $maintenance): void
    {
        $logAction = new Actionlog;
        $logAction->item_type = Maintenance::class;
        $logAction->item_id = $maintenance->id;
        $logAction->target_type = Asset::class;
        $logAction->target_id = $maintenance->asset_id;
        $logAction->created_by = auth()->id();
        $logAction->logaction(ActionType::MaintenanceComplete);
    }

    /**
     * Stores any generic file uploads submitted from the maintenance form.
     */
    /**
     * "Số suất hủy tính cho Rạp" – only once the column exists (migration run),
     * so the form keeps working before `php artisan migrate`.
     */
    private function fillCinemaCancelled(Maintenance $maintenance, Request $request): void
    {
        static $hasColumn = null;
        $hasColumn ??= Schema::hasColumn('maintenances', 'cancelled_shows_cinema');
        if ($hasColumn) {
            $maintenance->cancelled_shows_cinema = $request->input('cancelled_shows_cinema');
        }
    }

    private function storeUploadedFiles(ImageUploadRequest $request, Maintenance $maintenance): void
    {
        if (! $request->hasFile('file')) {
            return;
        }

        $objectType = 'maintenances';
        $storagePath = parent::getMapStoragePath()[$objectType];

        $uploadFileRequest = app(UploadFileRequest::class);

        foreach ((array) $request->file('file') as $file) {
            if (! $file) {
                continue;
            }

            $fileName = $uploadFileRequest->handleFile(
                $storagePath,
                parent::getMapFilePrefix()[$objectType].'-'.$maintenance->id,
                $file
            );

            $maintenance->logUpload($fileName, $request->input('file_notes'));
        }
    }

    /**
     * Validate generic file uploads with the shared UploadFileRequest rules.
     */
    private function validateUploadedFiles(ImageUploadRequest $request): void
    {
        if (! $request->hasFile('file')) {
            return;
        }

        $uploadFileRequest = app(UploadFileRequest::class);

        Validator::make(
            array_merge($request->all(), ['file' => $request->file('file')]),
            $uploadFileRequest->rules()
        )->validate();
    }

    /**
     * Mark a maintenance record as complete, logging who completed it and when.
     */
    public function complete(Request $request, Maintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', $maintenance->asset);

        if ($maintenance->completed_at) {
            return redirect()->back()
                ->with('warning', trans('admin/maintenances/form.already_complete'));
        }

        $maintenance->completed_at = now();
        $maintenance->completed_by = auth()->id();
        $maintenance->asset_maintenance_time = (int) $maintenance->created_at->diffInDays(now(), true);
        $maintenance->saveQuietly();

        $logAction = new Actionlog;
        $logAction->item_type = Maintenance::class;
        $logAction->item_id = $maintenance->id;
        $logAction->target_type = Asset::class;
        $logAction->target_id = $maintenance->asset_id;
        $logAction->created_by = auth()->id();
        $logAction->note = $request->input('note');
        $logAction->logaction(ActionType::MaintenanceComplete);

        return redirect()->back()
            ->with('success', trans('admin/maintenances/message.complete.success'));
    }

    /**
     *  Delete an asset maintenance
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @version v1.0
     *
     * @since [v1.8]
     */
    public function destroy(Maintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $this->authorize('update', $maintenance->asset);
        // Delete the asset maintenance
        $maintenance->delete();

        // Redirect to the asset_maintenance management page
        return redirect()->route('maintenances.index')
            ->with('success', trans('admin/maintenances/message.delete.success'));
    }

    /**
     *  View an asset maintenance
     *
     * @author  Vincent Sposato <vincent.sposato@gmail.com>
     *
     * @version v1.0
     *
     * @since [v1.8]
     */
    public function show(Maintenance $maintenance): View|RedirectResponse
    {
        $this->authorize('view', $maintenance->asset);

        return view('maintenances.view')->with('maintenance', $maintenance);
    }

    /**
     * Download the "Biên bản sự cố kỹ thuật" form (xlsx) pre-filled
     * from this maintenance record.
     */
    public function exportIncidentReport(Maintenance $maintenance, IncidentDocumentService $documents): BinaryFileResponse
    {
        $this->authorize('view', $maintenance->asset);

        // Same numbering / locked copy as the "Báo cáo sự cố" page.
        $file = $documents->incident($maintenance);

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend($file['temp']);
    }

    /**
     * Download the "Maintenance/Services Report - Projection" form (xlsx)
     * pre-filled from this maintenance record.
     */
    public function exportServiceReport(Maintenance $maintenance, IncidentDocumentService $documents): BinaryFileResponse
    {
        $this->authorize('view', $maintenance->asset);

        $file = $documents->service($maintenance);

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend($file['temp']);
    }
}
