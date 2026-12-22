<?php

declare(strict_types=1);

use App\Http\Controllers\UniOpsModuleSectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('uniops')->name('uniops.')->group(function () {
    Route::get('/institutional/{section}', [UniOpsModuleSectionController::class, 'institutional'])
        ->whereIn('section', ['universities', 'campuses', 'faculties', 'departments'])
        ->name('institutional');
    Route::get('/curriculum/{section}', [UniOpsModuleSectionController::class, 'curriculum'])
        ->whereIn('section', ['programs', 'offerings', 'regulations', 'courses', 'grading'])
        ->name('curriculum');
    Route::get('/students/{section}', [UniOpsModuleSectionController::class, 'students'])
        ->whereIn('section', ['cycles'])
        ->name('students');
    Route::get('/fees/{section}', [UniOpsModuleSectionController::class, 'fees'])
        ->whereIn('section', ['categories', 'heads', 'structures', 'invoices', 'payments', 'receipts'])
        ->name('fees');
    Route::get('/timetable/{section}', [UniOpsModuleSectionController::class, 'timetable'])
        ->whereIn('section', ['periods', 'time-slots', 'rooms', 'resources', 'sessions'])
        ->name('timetable');
    Route::get('/documents/{section}', [UniOpsModuleSectionController::class, 'documents'])
        ->whereIn('section', ['documents', 'folders', 'shares'])
        ->name('documents');
    Route::get('/communications/{section}', [UniOpsModuleSectionController::class, 'communications'])
        ->whereIn('section', ['templates', 'dispatches', 'deliveries', 'in-app'])
        ->name('communications');
    Route::get('/security/{section}', [UniOpsModuleSectionController::class, 'security'])
        ->whereIn('section', ['role-assignments', 'permissions', 'audit'])
        ->name('security');
});
