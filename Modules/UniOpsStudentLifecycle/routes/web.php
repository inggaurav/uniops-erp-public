<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsStudentLifecycle\Http\Controllers\AdmissionOfferController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\AdmissionWizardController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\ApplicantController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\ApplicationController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\StudentController;

Route::middleware(['web', 'auth', 'verified'])->prefix('uniops/students')->name('uniops.students.')->group(function () {
    // Applicants
    Route::get('/applicants', [ApplicantController::class, 'indexWeb'])->name('applicants.index');
    Route::get('/applicants/create', [AdmissionWizardController::class, 'createStaff'])->name('applicants.create');
    Route::post('/applicants', [ApplicantController::class, 'storeWeb'])->name('applicants.store');
    Route::get('/applicants/{id}', [ApplicantController::class, 'showWeb'])->name('applicants.show');
    Route::put('/applicants/{id}', [ApplicantController::class, 'updateWeb'])->name('applicants.update');

    // Applications
    Route::get('/applications', [ApplicationController::class, 'indexWeb'])->name('applications.index');
    Route::post('/applications', [ApplicationController::class, 'storeWeb'])->name('applications.store');
    Route::get('/applications/{id}', [ApplicationController::class, 'showWeb'])->name('applications.show');
    Route::post('/applications/{id}/submit', [ApplicationController::class, 'submitWeb'])->name('applications.submit');
    Route::post('/applications/{id}/review', [ApplicationController::class, 'reviewWeb'])->name('applications.review');
    Route::post('/applications/{id}/evaluate-eligibility', [ApplicationController::class, 'evaluateEligibilityWeb'])->name('applications.evaluate');

    // Offers
    Route::get('/offers', [AdmissionOfferController::class, 'indexWeb'])->name('offers.index');
    Route::post('/offers', [AdmissionOfferController::class, 'storeWeb'])->name('offers.store');
    Route::get('/offers/{id}', [AdmissionOfferController::class, 'showWeb'])->name('offers.show');
    Route::post('/offers/{id}/accept', [AdmissionOfferController::class, 'acceptWeb'])->name('offers.accept');
    Route::post('/offers/{id}/decline', [AdmissionOfferController::class, 'declineWeb'])->name('offers.decline');
    Route::post('/offers/{id}/convert', [AdmissionOfferController::class, 'convertToStudentWeb'])->name('offers.convert');
    Route::get('/offers/{id}/pdf', [AdmissionOfferController::class, 'downloadPdf'])->name('offers.pdf');

    // Students
    Route::get('/students', [StudentController::class, 'indexWeb'])->name('students.index');
    Route::get('/students/{id}', [StudentController::class, 'showWeb'])->name('students.show');

    // Wizard submit
    Route::post('/wizard/submit', [AdmissionWizardController::class, 'submitStaff'])->name('wizard.submit');
});
