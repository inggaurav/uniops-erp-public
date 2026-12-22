<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Portal\PortalApplicationController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Portal\PortalOfferController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Portal\PortalRegistrationController;
use Modules\UniOpsStudentLifecycle\Http\Middleware\EnsurePortalApplicant;

Route::middleware(['web'])->prefix('apply')->name('uniops.apply.')->group(function () {
    // Guest Landing & Auth
    Route::get('/', fn () => redirect()->route('uniops.apply.dashboard'));
    Route::get('/register', [PortalRegistrationController::class, 'showRegister'])->name('register');
    Route::post('/register', [PortalRegistrationController::class, 'register'])->name('register.submit');
    Route::get('/login', [PortalRegistrationController::class, 'showLogin'])->name('login');
    Route::post('/login', [PortalRegistrationController::class, 'login'])->name('login.submit');
    Route::post('/logout', [PortalRegistrationController::class, 'logout'])->name('logout');

    // Protected Applicant Portal
    Route::middleware(['auth', EnsurePortalApplicant::class])->group(function () {
        Route::get('/dashboard', [PortalApplicationController::class, 'dashboard'])->name('dashboard');
        Route::get('/applications/new', [PortalApplicationController::class, 'newWizard'])->name('applications.new');
        Route::post('/applications', [PortalApplicationController::class, 'submitWizard'])->name('applications.store');
        Route::get('/applications/{id}', [PortalApplicationController::class, 'showStatus'])->name('applications.show');
        Route::post('/applications/{id}/withdraw', [PortalApplicationController::class, 'withdraw'])->name('applications.withdraw');

        Route::get('/offers/{id}', [PortalOfferController::class, 'showOffer'])->name('offers.show');
        Route::get('/offers/{id}/pdf', [PortalOfferController::class, 'downloadPdf'])->name('offers.pdf');
        Route::post('/offers/{id}/accept', [PortalOfferController::class, 'accept'])->name('offers.accept');
        Route::post('/offers/{id}/decline', [PortalOfferController::class, 'decline'])->name('offers.decline');
    });
});
