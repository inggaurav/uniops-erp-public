<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsTimetableScheduling\Http\Controllers\ConflictCheckController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\CourseDeliveryController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\RoomController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\ScheduledSessionController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\SchedulePlanController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\SchedulingPeriodController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\StudentGroupController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\TeachingResourceController;
use Modules\UniOpsTimetableScheduling\Http\Controllers\TimeSlotController;

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('scheduling-periods', [SchedulingPeriodController::class, 'index']);
    Route::post('scheduling-periods', [SchedulingPeriodController::class, 'store']);
    Route::get('scheduling-periods/{id}', [SchedulingPeriodController::class, 'show']);
    Route::post('scheduling-periods/{id}/transition', [SchedulingPeriodController::class, 'transition']);

    Route::get('time-slots', [TimeSlotController::class, 'index']);
    Route::post('time-slots', [TimeSlotController::class, 'store']);

    Route::get('rooms', [RoomController::class, 'index']);
    Route::post('rooms', [RoomController::class, 'store']);
    Route::get('rooms/{id}', [RoomController::class, 'show']);

    Route::get('student-groups', [StudentGroupController::class, 'index']);
    Route::post('student-groups', [StudentGroupController::class, 'store']);
    Route::get('student-groups/{id}', [StudentGroupController::class, 'show']);

    Route::get('course-deliveries', [CourseDeliveryController::class, 'index']);
    Route::post('course-deliveries', [CourseDeliveryController::class, 'store']);
    Route::get('course-deliveries/{id}', [CourseDeliveryController::class, 'show']);

    Route::get('teaching-resources', [TeachingResourceController::class, 'index']);
    Route::post('teaching-resources', [TeachingResourceController::class, 'store']);

    Route::get('schedule-plans', [SchedulePlanController::class, 'index']);
    Route::post('schedule-plans', [SchedulePlanController::class, 'store']);
    Route::get('schedule-plans/{id}', [SchedulePlanController::class, 'show']);
    Route::post('schedule-plans/{id}/generate', [SchedulePlanController::class, 'generate']);
    Route::post('schedule-plans/{id}/validate', [SchedulePlanController::class, 'validatePlan']);
    Route::post('schedule-plans/{id}/publish', [SchedulePlanController::class, 'publish']);

    Route::get('scheduled-sessions', [ScheduledSessionController::class, 'index']);
    Route::post('scheduled-sessions', [ScheduledSessionController::class, 'store']);
    Route::patch('scheduled-sessions/{id}', [ScheduledSessionController::class, 'update']);
    Route::delete('scheduled-sessions/{id}', [ScheduledSessionController::class, 'destroy']);
    Route::get('scheduled-sessions/{id}/exceptions', [ScheduledSessionController::class, 'exceptions']);
    Route::post('scheduled-sessions/{id}/exceptions', [ScheduledSessionController::class, 'addException']);

    Route::post('conflicts/check', [ConflictCheckController::class, 'check']);
});
