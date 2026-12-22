<?php

declare(strict_types=1);

use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderBatchIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderBatchShowController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderBatchSiteStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderBatchStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderFileAccessController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderFileDownloadController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderFileIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderFoundationShowController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderGapIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRecurringIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRegisterIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRegisterShowController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRegisterStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRegisterUpdateController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderReportController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderReportExportController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementFileDestroyController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementNotApplicableController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementPreviewController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementReinstateController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementRejectController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementRemarkStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementSubmitController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRequirementVerifyController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRestrictedAccessApproveController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRestrictedAccessBatchStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRestrictedAccessDenyController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRestrictedAccessIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderRestrictedAccessSiteStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteEventStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteExportController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteImportController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteImportPlanController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteIndexController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteShowController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderSiteWorkspaceController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderUploadCompleteController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderUploadFileStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderUploadPlanController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderUploadStoreController;
use App\Modules\ESiteFolder\Http\Controllers\V1\ESiteFolderVerificationQueueController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant.module:esitefolder')->group(function (): void {
    Route::get('esitefolder/reports/export', ESiteFolderReportExportController::class)
        ->name('api.tenant.v1.esitefolder.reports.export');
    Route::get('esitefolder/reports', ESiteFolderReportController::class)
        ->name('api.tenant.v1.esitefolder.reports');
    Route::get('esitefolder/foundation', ESiteFolderFoundationShowController::class)
        ->name('api.tenant.v1.esitefolder.foundation');
    Route::get('esitefolder/register', ESiteFolderRegisterIndexController::class)
        ->name('api.tenant.v1.esitefolder.register.index');
    Route::post('esitefolder/register', ESiteFolderRegisterStoreController::class)
        ->name('api.tenant.v1.esitefolder.register.store');
    Route::patch('esitefolder/register/{registerItem}', ESiteFolderRegisterUpdateController::class)
        ->name('api.tenant.v1.esitefolder.register.update');
    Route::get('esitefolder/register/{registerItem}', ESiteFolderRegisterShowController::class)
        ->name('api.tenant.v1.esitefolder.register.show');
    Route::get('esitefolder/sites', ESiteFolderSiteIndexController::class)
        ->name('api.tenant.v1.esitefolder.sites.index');
    Route::get('esitefolder/sites/export', ESiteFolderSiteExportController::class)
        ->name('api.tenant.v1.esitefolder.sites.export');
    Route::post('esitefolder/sites/import/plan', ESiteFolderSiteImportPlanController::class)
        ->name('api.tenant.v1.esitefolder.sites.import.plan');
    Route::post('esitefolder/sites/import', ESiteFolderSiteImportController::class)
        ->name('api.tenant.v1.esitefolder.sites.import');
    Route::post('esitefolder/sites', ESiteFolderSiteStoreController::class)
        ->name('api.tenant.v1.esitefolder.sites.store');
    Route::get('esitefolder/sites/{site}', ESiteFolderSiteShowController::class)
        ->name('api.tenant.v1.esitefolder.sites.show');
    Route::get('esitefolder/sites/{site}/workspace', ESiteFolderSiteWorkspaceController::class)
        ->name('api.tenant.v1.esitefolder.sites.workspace');
    Route::post('esitefolder/sites/{site}/events', ESiteFolderSiteEventStoreController::class)
        ->name('api.tenant.v1.esitefolder.sites.events.store');
    Route::post('esitefolder/sites/{site}/requirements/{code}/not-applicable', ESiteFolderRequirementNotApplicableController::class)
        ->name('api.tenant.v1.esitefolder.requirements.not-applicable');
    Route::post('esitefolder/sites/{site}/requirements/{code}/reinstate', ESiteFolderRequirementReinstateController::class)
        ->name('api.tenant.v1.esitefolder.requirements.reinstate');
    Route::post('esitefolder/sites/{site}/requirements/{code}/remarks', ESiteFolderRequirementRemarkStoreController::class)
        ->name('api.tenant.v1.esitefolder.requirements.remarks.store');
    Route::post('esitefolder/sites/{site}/requirements/{code}/submit', ESiteFolderRequirementSubmitController::class)
        ->name('api.tenant.v1.esitefolder.requirements.submit');
    Route::post('esitefolder/sites/{site}/requirements/{code}/verify', ESiteFolderRequirementVerifyController::class)
        ->name('api.tenant.v1.esitefolder.requirements.verify');
    Route::post('esitefolder/sites/{site}/requirements/{code}/reject', ESiteFolderRequirementRejectController::class)
        ->name('api.tenant.v1.esitefolder.requirements.reject');
    Route::delete('esitefolder/sites/{site}/requirements/{code}/file', ESiteFolderRequirementFileDestroyController::class)
        ->name('api.tenant.v1.esitefolder.requirements.file.destroy');
    Route::get('esitefolder/sites/{site}/requirements/{code}/preview', ESiteFolderRequirementPreviewController::class)
        ->name('api.tenant.v1.esitefolder.requirements.preview');
    Route::get('esitefolder/verification', ESiteFolderVerificationQueueController::class)
        ->name('api.tenant.v1.esitefolder.verification.index');
    Route::get('esitefolder/batches', ESiteFolderBatchIndexController::class)
        ->name('api.tenant.v1.esitefolder.batches.index');
    Route::post('esitefolder/batches', ESiteFolderBatchStoreController::class)
        ->name('api.tenant.v1.esitefolder.batches.store');
    Route::get('esitefolder/batches/{batch}', ESiteFolderBatchShowController::class)
        ->name('api.tenant.v1.esitefolder.batches.show');
    Route::post('esitefolder/batches/{batch}/sites', ESiteFolderBatchSiteStoreController::class)
        ->name('api.tenant.v1.esitefolder.batches.sites.store');
    Route::get('esitefolder/gaps', ESiteFolderGapIndexController::class)
        ->name('api.tenant.v1.esitefolder.gaps.index');
    Route::get('esitefolder/recurring', ESiteFolderRecurringIndexController::class)
        ->name('api.tenant.v1.esitefolder.recurring.index');
    Route::post('esitefolder/uploads/plan', ESiteFolderUploadPlanController::class)
        ->name('api.tenant.v1.esitefolder.uploads.plan');
    Route::post('esitefolder/uploads', ESiteFolderUploadStoreController::class)
        ->name('api.tenant.v1.esitefolder.uploads.store');
    Route::post('esitefolder/uploads/{token}/complete', ESiteFolderUploadCompleteController::class)
        ->name('api.tenant.v1.esitefolder.uploads.complete');
    Route::post('esitefolder/uploads/{token}', ESiteFolderUploadFileStoreController::class)
        ->name('api.tenant.v1.esitefolder.uploads.file');
    Route::get('esitefolder/restricted-access', ESiteFolderRestrictedAccessIndexController::class)
        ->name('api.tenant.v1.esitefolder.restricted_access.index');
    Route::post('esitefolder/restricted-access/{accessRequest}/approve', ESiteFolderRestrictedAccessApproveController::class)
        ->name('api.tenant.v1.esitefolder.restricted_access.approve');
    Route::post('esitefolder/restricted-access/{accessRequest}/deny', ESiteFolderRestrictedAccessDenyController::class)
        ->name('api.tenant.v1.esitefolder.restricted_access.deny');
    Route::post('esitefolder/sites/{site}/restricted-access', ESiteFolderRestrictedAccessSiteStoreController::class)
        ->name('api.tenant.v1.esitefolder.restricted_access.site');
    Route::post('esitefolder/batches/{batch}/restricted-access', ESiteFolderRestrictedAccessBatchStoreController::class)
        ->name('api.tenant.v1.esitefolder.restricted_access.batch');
    Route::get('esitefolder/files', ESiteFolderFileIndexController::class)
        ->name('api.tenant.v1.esitefolder.files.index');
    Route::get('esitefolder/files/{file}/access', ESiteFolderFileAccessController::class)
        ->name('api.tenant.v1.esitefolder.files.access');
    Route::get('esitefolder/files/{file}', ESiteFolderFileDownloadController::class)
        ->name('api.tenant.v1.esitefolder.files.download');
});
