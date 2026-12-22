<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamCorrectionController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamMarkEntryController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamModerationController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamRegistrationController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamResultController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamRevaluationController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamSchemeController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamSessionController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\StudentExamPortalController;

// Assessment Schemes
Route::prefix('schemes')->group(function () {
    Route::get('/', [ExamSchemeController::class, 'index']);
    Route::post('/', [ExamSchemeController::class, 'store']);
    Route::get('/{id}', [ExamSchemeController::class, 'show']);
    Route::post('/{id}/components', [ExamSchemeController::class, 'addComponent']);
    Route::delete('/{id}/components/{componentId}', [ExamSchemeController::class, 'removeComponent']);
});

// Exam Sessions & Courses
Route::prefix('sessions')->group(function () {
    Route::get('/', [ExamSessionController::class, 'index']);
    Route::post('/', [ExamSessionController::class, 'store']);
    Route::get('/{id}', [ExamSessionController::class, 'show']);
    Route::patch('/{id}/status', [ExamSessionController::class, 'updateStatus']);
    Route::post('/{id}/courses', [ExamSessionController::class, 'addCourseExam']);
    Route::post('/{id}/courses/{courseExamId}/evaluators', [ExamSessionController::class, 'assignEvaluators']);

    // Registrations under session
    Route::get('/{id}/registrations', [ExamRegistrationController::class, 'index']);
    Route::post('/{id}/registrations', [ExamRegistrationController::class, 'registerStudent']);
    Route::post('/{id}/roll-numbers', [ExamRegistrationController::class, 'generateRollNumbers']);
    Route::post('/{id}/hall-tickets', [ExamRegistrationController::class, 'generateHallTickets']);
    Route::post('/{id}/check-eligibility', [ExamRegistrationController::class, 'checkEligibility']);

    // Results under session
    Route::get('/{id}/results', [ExamResultController::class, 'index']);
    Route::post('/{id}/compute-results', [ExamResultController::class, 'computeSessionResults']);
    Route::post('/{id}/publish-results', [ExamResultController::class, 'publishSessionResults']);
});

// Mark Entry
Route::prefix('course-exams')->group(function () {
    Route::get('/{courseExamId}/roster', [ExamMarkEntryController::class, 'roster']);
    Route::post('/{courseExamId}/marks/draft', [ExamMarkEntryController::class, 'saveDraft']);
    Route::post('/{courseExamId}/marks/submit', [ExamMarkEntryController::class, 'submitRoster']);
    Route::post('/{courseExamId}/marks/finalize', [ExamMarkEntryController::class, 'finalizeRoster']);

    // Moderation
    Route::post('/{courseExamId}/moderation', [ExamModerationController::class, 'apply']);
    Route::get('/{courseExamId}/moderation/history', [ExamModerationController::class, 'history']);
});

// Post-Finalization Corrections
Route::prefix('corrections')->group(function () {
    Route::get('/', [ExamCorrectionController::class, 'index']);
    Route::post('/entries/{markEntryId}/request', [ExamCorrectionController::class, 'requestCorrection']);
    Route::post('/{correctionId}/approve', [ExamCorrectionController::class, 'approve']);
    Route::post('/{correctionId}/reject', [ExamCorrectionController::class, 'reject']);
});

// Revaluations
Route::prefix('revaluations')->group(function () {
    Route::get('/', [ExamRevaluationController::class, 'index']);
    Route::post('/apply', [ExamRevaluationController::class, 'apply']);
    Route::post('/{id}/process', [ExamRevaluationController::class, 'process']);
});

// Student Portal
Route::prefix('student')->group(function () {
    Route::get('/results', [StudentExamPortalController::class, 'results']);
    Route::get('/hall-ticket/{registrationId}', [StudentExamPortalController::class, 'hallTicket']);
});
