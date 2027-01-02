<?php

use App\Http\Controllers\Assets\AssetCheckinController;
use App\Http\Controllers\Assets\AssetCheckoutController;
use App\Http\Controllers\Assets\AssetsController;
use App\Http\Controllers\Assets\BulkAssetsController;
use App\Http\Controllers\BulkMaintenancesController;
use App\Http\Controllers\IncidentReportsController;
use App\Http\Controllers\MaintenancesController;
use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Tabuna\Breadcrumbs\Trail;

/*
|--------------------------------------------------------------------------
| Asset Routes
|--------------------------------------------------------------------------
|
| Register all the asset routes.
|
*/
Route::group(
    [
        'prefix' => 'hardware',
        'middleware' => ['auth'],
    ],

    function () {

        Route::get('bulkaudit', [AssetsController::class, 'quickScan'])
            ->name('assets.bulkaudit')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans('general.bulkaudit'), route('assets.bulkaudit'))
            );

        Route::get('quickscancheckin', [AssetsController::class, 'quickScanCheckin'])
            ->name('hardware/quickscancheckin')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push('Quickscan Checkin', route('hardware/quickscancheckin'))
            );

        // Legacy /hardware/requested URL. Route + name have moved to
        // /requests since the queue covers every requestable item
        // type now (not just hardware). Kept here as a 301 so external
        // bookmarks + integrations that point at the old URL land in
        // the right place. Delete once we're confident nothing in the
        // wild still references it.
        Route::redirect('requested', '/requests', 301);
        Route::redirect('requested/bulk-cancel', '/requests/bulk-cancel', 301);

        Route::get('audit/due', [AssetsController::class, 'dueForAudit'])
            ->name('assets.audit.due')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans_choice('general.audit_due_days', Setting::getSettings()->audit_warning_days, ['days' => Setting::getSettings()->audit_warning_days]), route('assets.audit.due'))
            );

        Route::get('checkins/due',
            [AssetsController::class, 'dueForCheckin']
        )->name('assets.checkins.due')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans_choice('general.checkin_due_days', Setting::getSettings()->due_checkin_days, ['days' => Setting::getSettings()->due_checkin_days]), route('assets.audit.due'))
            );

        Route::get('{asset}/audit', [AssetsController::class, 'audit'])
            ->name('asset.audit.create')
            ->breadcrumbs(fn (Trail $trail, Asset $asset) => $trail->parent('hardware.show', $asset)
                ->push(trans('general.audit'))
            );

        Route::post('{asset}/audit',
            [AssetsController::class, 'auditStore']
        )->name('asset.audit.store');

        Route::post('{asset}/forcecheckin',
            [AssetCheckinController::class, 'forceCheckin']
        )->name('asset.checkin.force');

        // Legacy import-history endpoint. The dedicated `/hardware/history`
        // controller + form was folded into the main Livewire importer
        // (import type "assetHistory"). Keep the route name so any external
        // bookmark or deep-link still lands somewhere sane.
        Route::get('history', fn () => redirect()->route('imports.index'))
            ->name('asset.import-history');

        Route::get('bytag/{any?}',
            [AssetsController::class, 'getAssetByTag']
        )->where('any', '.*')->name('findbytag/hardware');

        Route::get('byserial/{any?}',
            [AssetsController::class, 'getAssetBySerial']
        )->where('any', '.*')->name('findbyserial/hardware');

        Route::get('{asset}/clone',
            [AssetsController::class, 'getClone']
        )->name('clone/hardware')->withTrashed();

        Route::get('{assetId}/label',
            [AssetsController::class, 'getLabel']
        )->name('label/hardware');

        Route::get('{asset}/checkout', [AssetCheckoutController::class, 'create'])
            ->name('hardware.checkout.create')
            ->breadcrumbs(fn (Trail $trail, Asset $asset) => $trail->parent('hardware.show', $asset)
                ->push(trans('admin/hardware/general.checkout'), route('hardware.index'))
            );

        Route::post('{assetId}/checkout',
            [AssetCheckoutController::class, 'store']
        )->name('hardware.checkout.store');

        Route::get('{asset}/checkin/{backto?}',
            [AssetCheckinController::class, 'create']
        )->name('hardware.checkin.create')->withTrashed()
            ->breadcrumbs(fn (Trail $trail, Asset $asset) => $trail->parent('hardware.show', $asset)
                ->push(trans('admin/hardware/general.checkin'), route('hardware.index'))
            );

        Route::post('{assetId}/checkin/{backto?}',
            [AssetCheckinController::class, 'store']
        )->name('hardware.checkin.store');

        // Redirect old legacy /asset_id/view urls to the resource route version
        Route::get('{assetId}/view', function ($assetId) {
            return redirect()->route('hardware.show', $assetId);
        });

        Route::get('{asset}/barcode',
            [AssetsController::class, 'getBarCode']
        )->name('barcode/hardware')->withTrashed();

        Route::post('{asset}/restore',
            [AssetsController::class, 'getRestore']
        )->name('restore/hardware')->withTrashed();

        Route::post(
            'bulkedit',
            [BulkAssetsController::class, 'edit']
        )->name('hardware.bulkedit.show')
            ->breadcrumbs(function (Trail $trail) {
                // Single POST endpoint fans out to several bulk-action
                // confirmation views (edit, delete, restore). Pick the
                // breadcrumb label to match the action the caller
                // submitted so the crumb matches the confirmation heading.
                // Other bulk_actions values on this route (labels renders a
                // PDF; checkout / checkin / maintenance redirect away) never
                // reach a template that renders breadcrumbs.
                $label = match (request()->input('bulk_actions')) {
                    'edit' => trans('general.bulk_edit'),
                    'delete' => trans('general.bulk_delete'),
                    'restore' => trans('general.bulk_restore'),
                    default => trans('general.bulk_actions'),
                };

                return $trail->parent('hardware.index')->push($label, route('hardware.index'));
            });

        Route::post(
            'bulkdelete',
            [BulkAssetsController::class, 'destroy']
        )->name('hardware.bulkdelete.store');

        Route::post(
            'bulkrestore',
            [BulkAssetsController::class, 'restore']
        )->name('hardware/bulkrestore');

        Route::post(
            'bulksave',
            [BulkAssetsController::class, 'update']
        )->name('hardware/bulksave');

        // Bulk checkout / checkin
        Route::get('bulkcheckout', [BulkAssetsController::class, 'showCheckout'])
            ->name('hardware.bulkcheckout.show')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans('admin/hardware/general.bulk_checkout'), route('hardware.index'))
            );

        Route::post('bulkcheckout',
            [BulkAssetsController::class, 'storeCheckout']
        )->name('hardware.bulkcheckout.store');

        Route::get('bulkcheckin', [BulkAssetsController::class, 'showCheckin'])
            ->name('hardware.bulkcheckin.show')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans('admin/hardware/general.bulk_checkin'), route('hardware.index'))
            );

        Route::post('bulkcheckin',
            [BulkAssetsController::class, 'storeCheckin']
        )->name('hardware.bulkcheckin.store');

        // Checked-rows bulk audit. URL uses a dash to stay distinct
        // from /hardware/bulkaudit (the barcode-scanner quickscan flow
        // at assets.bulkaudit above).
        Route::get('bulk-audit', [BulkAssetsController::class, 'showAudit'])
            ->name('hardware.bulk-audit.show')
            ->breadcrumbs(fn (Trail $trail) => $trail->parent('hardware.index')
                ->push(trans('admin/hardware/general.bulk_audit'), route('hardware.index'))
            );

        Route::post('bulk-audit',
            [BulkAssetsController::class, 'storeAudit']
        )->name('hardware.bulk-audit.store');

    });

Route::resource('hardware',
    AssetsController::class,
    ['middleware' => ['auth'],
    ])->parameters(['hardware' => 'asset'])->withTrashed();

// Asset Maintenances
//
// Expanded from a Route::resource so per-route breadcrumbs can chain.
// maintenances.show is parented through the maintenance's type so the
// trail reads: Maintenance Types → {type name} → {maintenance name}.
// That matches the sidebar reshuffle that moved MT under Settings and
// positioned it as the drill-down entry point for related maintenances.
Route::group(['middleware' => ['auth']], function () {
    Route::get('maintenances', [MaintenancesController::class, 'index'])
        ->name('maintenances.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push(trans('admin/maintenances/general.maintenances'), route('maintenances.index'))
        );

    Route::get('maintenances/create', [MaintenancesController::class, 'create'])
        ->name('maintenances.create')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('maintenances.index')
            ->push(trans('admin/maintenances/general.create'))
        );

    // AJAX: spare part bên budget app cho form maintenance (đặt trước route
    // wildcard maintenances/{maintenance} để không bị nuốt làm tham số).
    Route::get('maintenances/budget-spare', [MaintenancesController::class, 'budgetSpare'])
        ->name('maintenances.budgetSpare');

    Route::post('maintenances', [MaintenancesController::class, 'store'])
        ->name('maintenances.store');

    Route::get('maintenances/{maintenance}', [MaintenancesController::class, 'show'])
        ->name('maintenances.show')
        ->breadcrumbs(fn (Trail $trail, Maintenance $maintenance) => $trail->parent('maintenances.index')
            ->push($maintenance->name, route('maintenances.show', $maintenance))
        );

    Route::get('maintenances/{maintenance}/edit', [MaintenancesController::class, 'edit'])
        ->name('maintenances.edit')
        ->breadcrumbs(fn (Trail $trail, Maintenance $maintenance) => $trail->parent('maintenances.show', $maintenance)
            ->push(trans('admin/maintenances/general.edit'))
        );

    Route::put('maintenances/{maintenance}', [MaintenancesController::class, 'update'])
        ->name('maintenances.update');

    Route::patch('maintenances/{maintenance}', [MaintenancesController::class, 'update']);

    Route::delete('maintenances/{maintenance}', [MaintenancesController::class, 'destroy'])
        ->name('maintenances.destroy');
});

Route::post('maintenances/{maintenance}/complete',
    [MaintenancesController::class, 'complete']
)->name('maintenances.complete')->middleware(['auth']);

Route::get('maintenances/{maintenance}/export/incident-report',
    [MaintenancesController::class, 'exportIncidentReport']
)->name('maintenances.export.incident')->middleware(['auth']);

Route::get('maintenances/{maintenance}/export/service-report',
    [MaintenancesController::class, 'exportServiceReport']
)->name('maintenances.export.service')->middleware(['auth']);

// Báo cáo sự cố: read-only incident list + BBSC / Service Report exports.
// Open to every logged-in user on purpose (only the auth middleware).
Route::group(['prefix' => 'incident-reports', 'middleware' => ['auth']], function () {
    Route::get('/', [IncidentReportsController::class, 'index'])
        ->name('incident-reports.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push('Báo cáo sự cố', route('incident-reports.index'))
        );
    Route::get('summary', [IncidentReportsController::class, 'summary'])
        ->name('incident-reports.summary');
    Route::get('certificates/export', [IncidentReportsController::class, 'certificatesExport'])
        ->name('incident-reports.certificates.export');
    Route::get('certificates/export-all', [IncidentReportsController::class, 'certificatesExportAll'])
        ->name('incident-reports.certificates.export-all');
    Route::get('certificates/import', [IncidentReportsController::class, 'certificatesImport'])
        ->name('incident-reports.certificates.import')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Nạp file certificate', route('incident-reports.certificates.import'))
        );
    Route::post('certificates/import', [IncidentReportsController::class, 'certificatesPreview'])
        ->name('incident-reports.certificates.preview');
    Route::post('certificates/apply', [IncidentReportsController::class, 'certificatesApply'])
        ->name('incident-reports.certificates.apply');
    Route::post('certificates/verify', [IncidentReportsController::class, 'certificatesVerify'])
        ->name('incident-reports.certificates.verify');
    Route::get('licenses/export', [IncidentReportsController::class, 'licensesExport'])
        ->name('incident-reports.licenses.export');
    Route::get('inventory', [IncidentReportsController::class, 'inventory'])
        ->name('incident-reports.inventory');
    Route::get('inventory/export', [IncidentReportsController::class, 'inventoryExport'])
        ->name('incident-reports.inventory.export');
    Route::post('bulk', [IncidentReportsController::class, 'bulk'])
        ->name('incident-reports.bulk');
    Route::post('sites/recompute', [IncidentReportsController::class, 'sitesRecompute'])
        ->name('incident-reports.sites.recompute');
    Route::get('batch-lock', [IncidentReportsController::class, 'batchLock'])
        ->name('incident-reports.batch-lock')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Chốt biên bản hàng loạt', route('incident-reports.batch-lock')));
    Route::post('batch-lock', [IncidentReportsController::class, 'batchLockRun'])
        ->name('incident-reports.batch-lock.run');
    Route::get('cinema-overview', [IncidentReportsController::class, 'cinemaOverview'])
        ->name('incident-reports.cinema-overview')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Tổng quan theo rạp', route('incident-reports.cinema-overview')));
    Route::get('device-failures', [IncidentReportsController::class, 'deviceFailures'])
        ->name('incident-reports.device-failures')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Thiết bị hay hỏng', route('incident-reports.device-failures')));
    Route::get('device-failures/export', [IncidentReportsController::class, 'deviceFailuresExport'])
        ->name('incident-reports.device-failures.export');
    Route::get('wall', [IncidentReportsController::class, 'wall'])
        ->name('incident-reports.wall')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Màn hình giám sát', route('incident-reports.wall')));
    Route::get('wall-data', [IncidentReportsController::class, 'wallData'])
        ->name('incident-reports.wall-data');
    Route::get('xenon-lamps', [IncidentReportsController::class, 'xenonLamps'])
        ->name('incident-reports.xenon-lamps')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Bóng đèn Xenon', route('incident-reports.xenon-lamps')));
    Route::get('xenon-lamps/export', [IncidentReportsController::class, 'xenonLampsExport'])
        ->name('incident-reports.xenon-lamps.export');
    Route::get('broken-devices', [IncidentReportsController::class, 'brokenDevices'])
        ->name('incident-reports.broken-devices')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Thiết bị hư / thanh lý', route('incident-reports.broken-devices')));
    Route::get('broken-devices/export', [IncidentReportsController::class, 'brokenDevicesExport'])
        ->name('incident-reports.broken-devices.export');
    Route::get('device-timeline/{asset}', [IncidentReportsController::class, 'deviceTimeline'])
        ->where('asset', '[0-9]+')
        ->name('incident-reports.device-timeline')
        ->breadcrumbs(fn (Trail $trail, $asset) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Vòng đời thiết bị', route('incident-reports.device-timeline', $asset)));
    Route::get('maintenance-backups', [IncidentReportsController::class, 'maintenanceBackups'])
        ->name('incident-reports.maintenance-backups')
        ->breadcrumbs(fn (Trail $trail) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Sao lưu Maintenance', route('incident-reports.maintenance-backups')));
    Route::post('maintenance-backups/run', [IncidentReportsController::class, 'maintenanceBackupRun'])
        ->name('incident-reports.maintenance-backups.run');
    Route::post('maintenance-backups/restore', [IncidentReportsController::class, 'maintenanceBackupRestore'])
        ->name('incident-reports.maintenance-backups.restore');
    Route::get('maintenance-backups/{file}/download', [IncidentReportsController::class, 'maintenanceBackupDownload'])
        ->name('incident-reports.maintenance-backups.download');
    Route::get('{maintenance}/site', [IncidentReportsController::class, 'siteEdit'])
        ->name('incident-reports.sites.edit')
        ->breadcrumbs(fn (Trail $trail, $maintenance) => $trail
            ->push('Báo cáo sự cố', route('incident-reports.index'))
            ->push('Sửa rạp sự cố', route('incident-reports.sites.edit', $maintenance)));
    Route::post('{maintenance}/site', [IncidentReportsController::class, 'siteUpdate'])
        ->name('incident-reports.sites.update');
    Route::get('{maintenance}/incident-report', [IncidentReportsController::class, 'incident'])
        ->name('incident-reports.incident');
    Route::get('{maintenance}/service-report', [IncidentReportsController::class, 'service'])
        ->name('incident-reports.service');
    Route::post('{maintenance}/lock', [IncidentReportsController::class, 'lock'])
        ->name('incident-reports.lock');
    Route::post('{maintenance}/unlock', [IncidentReportsController::class, 'unlock'])
        ->name('incident-reports.unlock');
});

// Thống kê sự cố: so sánh theo năm (open to every logged-in user).
// Sự cố & cam kết: KPI năm (main page of the incident menu). View: every logged-in user; commitment: superuser.
Route::get('incident-kpi', [IncidentReportsController::class, 'kpi'])
    ->name('incident-kpi.index')
    ->middleware(['auth'])
    ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
        ->push('Sự cố & cam kết', route('incident-kpi.index'))
    );
Route::post('incident-kpi', [IncidentReportsController::class, 'kpiSave'])
    ->name('incident-kpi.save')
    ->middleware(['auth']);
Route::get('incident-kpi/export', [IncidentReportsController::class, 'kpiExport'])
    ->name('incident-kpi.export')
    ->middleware(['auth']);

Route::get('incident-stats', [IncidentReportsController::class, 'stats'])
    ->name('incident-stats.index')
    ->middleware(['auth'])
    ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
        ->push('Thống kê sự cố', route('incident-stats.index'))
    );

// Tra cứu thiết bị theo Model / Category (open to every logged-in user).
Route::get('equipment-lookup', [IncidentReportsController::class, 'inventoryPage'])
    ->name('equipment-lookup.index')
    ->middleware(['auth'])
    ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
        ->push('Tra cứu thiết bị', route('equipment-lookup.index'))
    );

// Điều chuyển thiết bị + Biên bản điều chuyển, bàn giao nội bộ. View: every logged-in user; actions: asset edit rights.
Route::group(['prefix' => 'transfers', 'middleware' => ['auth']], function () {
    Route::get('/', [\App\Http\Controllers\TransferReportsController::class, 'index'])
        ->name('transfers.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push('Điều chuyển thiết bị', route('transfers.index'))
        );
    Route::post('create', [\App\Http\Controllers\TransferReportsController::class, 'create'])->name('transfers.create');
    Route::post('create-empty', [\App\Http\Controllers\TransferReportsController::class, 'createEmpty'])->name('transfers.create-empty');
    Route::get('{document}', [\App\Http\Controllers\TransferReportsController::class, 'edit'])
        ->whereNumber('document')
        ->name('transfers.edit')
        ->breadcrumbs(fn (Trail $trail, $document) => $trail->parent('home', route('home'))
            ->push('Điều chuyển thiết bị', route('transfers.index'))
            ->push('Biên bản #'.$document, route('transfers.edit', $document))
        );
    Route::post('{document}', [\App\Http\Controllers\TransferReportsController::class, 'update'])->whereNumber('document')->name('transfers.update');
    Route::post('{document}/assets', [\App\Http\Controllers\TransferReportsController::class, 'addAssets'])->whereNumber('document')->name('transfers.assets');
    Route::post('{document}/returned', [\App\Http\Controllers\TransferReportsController::class, 'returned'])->whereNumber('document')->name('transfers.returned');
    Route::post('{document}/delete', [\App\Http\Controllers\TransferReportsController::class, 'destroy'])->whereNumber('document')->name('transfers.delete');
    Route::get('{document}/export', [\App\Http\Controllers\TransferReportsController::class, 'export'])->whereNumber('document')->name('transfers.export');
});

// Lịch bảo trì theo rạp × hệ (máy chiếu / âm thanh). View: every logged-in user; actions: asset edit rights.
Route::group(['prefix' => 'maintenance-plan', 'middleware' => ['auth']], function () {
    Route::get('/', [\App\Http\Controllers\MaintenancePlanController::class, 'index'])
        ->name('maintenance-plan.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push('Lịch bảo trì', route('maintenance-plan.index'))
        );
    Route::get('export', [\App\Http\Controllers\MaintenancePlanController::class, 'export'])
        ->name('maintenance-plan.export');
    Route::post('start', [\App\Http\Controllers\MaintenancePlanController::class, 'start'])
        ->name('maintenance-plan.start');
    Route::post('skip', [\App\Http\Controllers\MaintenancePlanController::class, 'skip'])
        ->name('maintenance-plan.skip');
    Route::get('year/{year}', [\App\Http\Controllers\MaintenancePlanController::class, 'year'])
        ->whereNumber('year')
        ->name('maintenance-plan.year')
        ->breadcrumbs(fn (Trail $trail, $year) => $trail->parent('home', route('home'))
            ->push('Lịch bảo trì', route('maintenance-plan.index'))
            ->push('Kế hoạch năm '.$year, route('maintenance-plan.year', $year))
        );
    Route::get('year/{year}/export', [\App\Http\Controllers\MaintenancePlanController::class, 'yearExport'])
        ->whereNumber('year')
        ->name('maintenance-plan.year.export');
    Route::post('year/{year}/generate', [\App\Http\Controllers\MaintenancePlanController::class, 'yearGenerate'])
        ->whereNumber('year')
        ->name('maintenance-plan.year.generate');
    Route::post('year/{year}/save', [\App\Http\Controllers\MaintenancePlanController::class, 'yearSave'])
        ->whereNumber('year')
        ->name('maintenance-plan.year.save');
    Route::post('year/{year}/add', [\App\Http\Controllers\MaintenancePlanController::class, 'yearAdd'])
        ->whereNumber('year')
        ->name('maintenance-plan.year.add');
    Route::get('run/{run}', [\App\Http\Controllers\MaintenancePlanController::class, 'run'])
        ->whereNumber('run')
        ->name('maintenance-plan.run')
        ->breadcrumbs(fn (Trail $trail, $run) => $trail->parent('home', route('home'))
            ->push('Lịch bảo trì', route('maintenance-plan.index'))
            ->push('Đợt bảo trì #'.$run, route('maintenance-plan.run', $run))
        );
    Route::get('run/{run}/reports', [\App\Http\Controllers\MaintenancePlanController::class, 'reports'])
        ->whereNumber('run')
        ->name('maintenance-plan.reports');
    Route::post('run/{run}/complete', [\App\Http\Controllers\MaintenancePlanController::class, 'complete'])
        ->whereNumber('run')
        ->name('maintenance-plan.complete');
    Route::post('run/{run}/results', [\App\Http\Controllers\MaintenancePlanController::class, 'results'])
        ->whereNumber('run')
        ->name('maintenance-plan.results');
    Route::post('run/{run}/cancel', [\App\Http\Controllers\MaintenancePlanController::class, 'cancel'])
        ->whereNumber('run')
        ->name('maintenance-plan.cancel');
});

// Bảo hành thiết bị: hạn bảo hành + lịch sử sửa chữa (open to every logged-in user).
Route::group(['prefix' => 'warranty-report', 'middleware' => ['auth']], function () {
    Route::get('/', [IncidentReportsController::class, 'warrantyPage'])
        ->name('warranty-report.index')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home', route('home'))
            ->push('Bảo hành thiết bị', route('warranty-report.index'))
        );
    Route::get('export', [IncidentReportsController::class, 'warrantyExport'])
        ->name('warranty-report.export');
});

Route::post('maintenances/bulk',
    [BulkMaintenancesController::class, 'store']
)->name('maintenances.bulk')->middleware(['auth']);

Route::get('ht/{any?}',
    [AssetsController::class, 'getAssetByTag'])
    ->where('any', '.*')
    ->name('ht/assetTag');
