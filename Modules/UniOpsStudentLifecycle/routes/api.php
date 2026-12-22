<?php

use Illuminate\Support\Facades\Route;
use Modules\UniOpsStudentLifecycle\Http\Controllers\AdmissionCycleController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\AdmissionOfferController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\ApplicantController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\ApplicationController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\StudentController;

Route::middleware(['auth:sanctum'])->group(function () {
    // Admission Cycles
    Route::get('admissions/cycles', [AdmissionCycleController::class, 'index']);
    Route::post('admissions/cycles', [AdmissionCycleController::class, 'store']);
    Route::get('admissions/cycles/{id}', [AdmissionCycleController::class, 'show']);
    Route::post('admissions/cycles/{id}/offerings', [AdmissionCycleController::class, 'storeOffering']);

    // Applicants
    Route::get('admissions/applicants', [ApplicantController::class, 'index']);
    Route::post('admissions/applicants', [ApplicantController::class, 'store']);
    Route::get('admissions/applicants/{id}', [ApplicantController::class, 'show']);

    // Applications
    Route::get('admissions/applications', [ApplicationController::class, 'index']);
    Route::post('admissions/applications', [ApplicationController::class, 'store']);
    Route::get('admissions/applications/{id}', [ApplicationController::class, 'show']);
    Route::post('admissions/applications/{id}/submit', [ApplicationController::class, 'submit']);
    Route::post('admissions/applications/{id}/review', [ApplicationController::class, 'review']);
    Route::post('admissions/applications/{id}/evaluate-eligibility', [ApplicationController::class, 'evaluateEligibility']);
    Route::post('admissions/applications/{id}/withdraw', [ApplicationController::class, 'withdraw']);

    // Admission Offers
    Route::post('admissions/applications/{id}/offers', [AdmissionOfferController::class, 'store']);
    Route::get('admissions/offers/{id}', [AdmissionOfferController::class, 'show']);
    Route::post('admissions/offers/{id}/accept', [AdmissionOfferController::class, 'accept']);
    Route::post('admissions/offers/{id}/decline', [AdmissionOfferController::class, 'decline']);
    Route::post('admissions/offers/{id}/convert-to-student', [AdmissionOfferController::class, 'convertToStudent']);

    // Students
    Route::get('students', [StudentController::class, 'index']);
    Route::get('students/{id}', [StudentController::class, 'show']);
    Route::patch('students/{id}/profile', [StudentController::class, 'updateProfile']);
    Route::post('students/{id}/status', [StudentController::class, 'updateStatus']);
    Route::post('students/{id}/guardians', [StudentController::class, 'linkGuardian']);
});
