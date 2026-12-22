<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceCorrectionController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceMarkingController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceReportController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceSessionController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadEnrolmentController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\StudentAttendanceController;

Route::prefix('enrolments')->group(function () {
    Route::get('/', [AcadEnrolmentController::class, 'index']);
    Route::post('/', [AcadEnrolmentController::class, 'store']);
    Route::post('/batch', [AcadEnrolmentController::class, 'batch']);
    Route::post('/{enrolment}/drop', [AcadEnrolmentController::class, 'drop']);
    Route::post('/{enrolment}/withdraw', [AcadEnrolmentController::class, 'withdraw']);
});

Route::prefix('sessions')->group(function () {
    Route::get('/', [AcadAttendanceSessionController::class, 'index']);
    Route::post('/', [AcadAttendanceSessionController::class, 'store']);
    Route::get('/{session}', [AcadAttendanceSessionController::class, 'show']);
    Route::put('/{session}/diary', [AcadAttendanceSessionController::class, 'diary']);
    Route::get('/{session}/roster', [AcadAttendanceMarkingController::class, 'roster']);
    Route::post('/{session}/mark', [AcadAttendanceMarkingController::class, 'mark']);
    Route::post('/{session}/finalize', [AcadAttendanceMarkingController::class, 'finalize']);
});

Route::prefix('corrections')->group(function () {
    Route::get('/', [AcadAttendanceCorrectionController::class, 'index']);
    Route::post('/', [AcadAttendanceCorrectionController::class, 'store']);
    Route::post('/{correction}/approve', [AcadAttendanceCorrectionController::class, 'approve']);
    Route::post('/{correction}/reject', [AcadAttendanceCorrectionController::class, 'reject']);
});

Route::prefix('reports')->group(function () {
    Route::get('/summary', [AcadAttendanceReportController::class, 'index']);
    Route::get('/defaulters/{courseDeliveryId}', [AcadAttendanceReportController::class, 'defaulters']);
});

Route::prefix('student')->group(function () {
    Route::get('/overview', [StudentAttendanceController::class, 'overview']);
    Route::get('/course/{courseDeliveryId}', [StudentAttendanceController::class, 'courseDrilldown']);
});
