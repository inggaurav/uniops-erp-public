<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceMarkingController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceReportController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadAttendanceSessionController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\AcadEnrolmentController;
use Modules\UniOpsAcademicsAttendance\Http\Controllers\StudentAttendanceController;

Route::prefix('academics')->group(function () {
    Route::get('/enrolments', [AcadEnrolmentController::class, 'index'])->name('academics.enrolments.index');
    Route::get('/sessions', [AcadAttendanceSessionController::class, 'index'])->name('academics.sessions.index');
    Route::get('/sessions/{session}/mark', [AcadAttendanceMarkingController::class, 'roster'])->name('academics.sessions.mark');
    Route::get('/reports', [AcadAttendanceReportController::class, 'index'])->name('academics.reports.index');
});

Route::prefix('student/attendance')->group(function () {
    Route::get('/', [StudentAttendanceController::class, 'overview'])->name('student.attendance.overview');
    Route::get('/course/{courseDeliveryId}', [StudentAttendanceController::class, 'courseDrilldown'])->name('student.attendance.drilldown');
});
