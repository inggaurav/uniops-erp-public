<?php

use Illuminate\Support\Facades\Route;
use Modules\UniOpsInstitutionalHierarchy\Http\Controllers\UniOpsInstitutionalHierarchyController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('uniopsinstitutionalhierarchies', UniOpsInstitutionalHierarchyController::class)->names('uniopsinstitutionalhierarchy');
});
