<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Student\StudentAnnouncementsController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Student\StudentDashboardController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Student\StudentFeesController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Student\StudentProgramController;
use Modules\UniOpsStudentLifecycle\Http\Controllers\Student\StudentTimetableController;
use Modules\UniOpsStudentLifecycle\Http\Middleware\EnsureStudent;

Route::middleware(['web', 'auth', EnsureStudent::class])
    ->prefix('student')
    ->name('uniops.student.')
    ->group(function () {
        Route::get('/', [StudentDashboardController::class, 'dashboard'])->name('home');
        Route::get('/dashboard', [StudentDashboardController::class, 'dashboard'])->name('dashboard');
        Route::get('/profile', [StudentDashboardController::class, 'profile'])->name('profile');

        Route::get('/fees', [StudentFeesController::class, 'index'])->name('fees.index');
        Route::get('/fees/{id}', [StudentFeesController::class, 'show'])->name('fees.show');

        Route::get('/timetable', [StudentTimetableController::class, 'index'])->name('timetable.index');

        Route::get('/program', [StudentProgramController::class, 'index'])->name('program.index');

        Route::get('/announcements', [StudentAnnouncementsController::class, 'index'])->name('announcements.index');
        Route::post('/announcements/{uuid}/read', [StudentAnnouncementsController::class, 'markRead'])->name('announcements.read');
    });
