<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsCrmAdmissions\Http\Controllers\AdmissionsFunnelController;
use Modules\UniOpsCrmAdmissions\Http\Controllers\AdmissionsLossController;

Route::middleware(['auth:sanctum'])->group(function () {
    // Funnel & Metrics
    Route::get('/metrics', [AdmissionsFunnelController::class, 'metrics'])->name('crm-admissions.metrics');
    Route::get('/deals', [AdmissionsFunnelController::class, 'listDealApplications'])->name('crm-admissions.deals.list');
    Route::post('/stages/configure', [AdmissionsFunnelController::class, 'configureStage'])->name('crm-admissions.stages.configure');
    Route::post('/deals/{dealAppId}/transition', [AdmissionsFunnelController::class, 'transition'])->name('crm-admissions.deals.transition');

    // Deal to Application Linkage
    Route::post('/deals/{dealId}/link-application', [AdmissionsFunnelController::class, 'linkDealApplication'])->name('crm-admissions.deals.link-application');
    Route::get('/deals/{dealId}/application', [AdmissionsFunnelController::class, 'showDealApplication'])->name('crm-admissions.deals.application');

    // Loss Recording
    Route::post('/deals/{dealId}/loss', [AdmissionsLossController::class, 'recordLoss'])->name('crm-admissions.deals.loss');
});
