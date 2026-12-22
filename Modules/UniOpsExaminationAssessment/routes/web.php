<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamMarkEntryController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamRegistrationController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamResultController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamSchemeController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\ExamSessionController;
use Modules\UniOpsExaminationAssessment\Http\Controllers\StudentExamPortalController;

Route::prefix('examinations')->group(function () {
    // Admin routes
    Route::get('/schemes', [ExamSchemeController::class, 'index'])->name('exams.schemes.index');
    Route::get('/sessions', [ExamSessionController::class, 'index'])->name('exams.sessions.index');
    Route::get('/sessions/{id}/registrations', [ExamRegistrationController::class, 'index'])->name('exams.registrations.index');
    Route::get('/sessions/{id}/results', [ExamResultController::class, 'index'])->name('exams.results.index');

    // Faculty routes
    Route::get('/mark-entry/{courseExamId}', [ExamMarkEntryController::class, 'roster'])->name('exams.marks.entry');

    // Student routes
    Route::get('/student/portal', [StudentExamPortalController::class, 'results'])->name('exams.student.portal');
});
