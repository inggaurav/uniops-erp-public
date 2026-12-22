<?php

use Illuminate\Support\Facades\Route;
use Modules\UniOpsCurriculumRegulation\Http\Controllers\CurriculumCourseController;
use Modules\UniOpsCurriculumRegulation\Http\Controllers\CurriculumProgramController;
use Modules\UniOpsCurriculumRegulation\Http\Controllers\CurriculumRegulationController;

Route::prefix('v1/curriculum')->middleware(['auth:sanctum'])->group(function () {
    // Programmes
    Route::get('programs', [CurriculumProgramController::class, 'index']);
    Route::post('programs', [CurriculumProgramController::class, 'store']);
    Route::get('programs/{uuid}', [CurriculumProgramController::class, 'show']);

    // Regulations
    Route::post('programs/{programUuid}/regulations', [CurriculumRegulationController::class, 'store']);
    Route::get('regulations/{uuid}', [CurriculumRegulationController::class, 'show']);
    Route::get('regulations/{uuid}/structure', [CurriculumRegulationController::class, 'structure']);
    Route::post('regulations/{uuid}/approve', [CurriculumRegulationController::class, 'approve']);
    Route::post('regulations/{uuid}/activate', [CurriculumRegulationController::class, 'activate']);

    // Regulation-Scoped Courses
    Route::post('regulations/{regulationUuid}/courses', [CurriculumCourseController::class, 'store']);
});
