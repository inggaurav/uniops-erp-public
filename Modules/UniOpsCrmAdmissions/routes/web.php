<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsCrmAdmissions\Http\Controllers\AdmissionsFunnelController;

Route::middleware(['auth'])->group(function () {
    Route::get('/admissions/funnel', [AdmissionsFunnelController::class, 'index'])->name('crm-admissions.web.funnel');
    Route::get('/admissions/metrics', [AdmissionsFunnelController::class, 'metricsDashboard'])->name('crm-admissions.web.metrics-dashboard');
    Route::get('/crm-admissions/funnel-metrics', [AdmissionsFunnelController::class, 'metrics'])->name('crm-admissions.web.metrics');
});
