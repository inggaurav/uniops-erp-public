<?php

use Illuminate\Support\Facades\Route;
use Modules\UniOpsDocumentManagement\Http\Controllers\DocumentController;
use Modules\UniOpsDocumentManagement\Http\Controllers\PublicDocumentShareController;

Route::prefix('v1/documents')->group(function () {
    // Public Document Sharing Endpoint (Token verified)
    Route::get('shared/{token}', [PublicDocumentShareController::class, 'show']);

    // Authenticated Document Management Routes
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [DocumentController::class, 'index']);
        Route::post('/', [DocumentController::class, 'upload']);
        Route::get('{uuid}/download', [DocumentController::class, 'download']);
        Route::post('{uuid}/versions', [DocumentController::class, 'uploadVersion']);
        Route::post('{uuid}/share', [DocumentController::class, 'share']);
        Route::post('versions/{versionUuid}/verify', [DocumentController::class, 'verify']);
        Route::post('versions/{versionUuid}/reject', [DocumentController::class, 'reject']);
        Route::get('lockers/{lockerType}', [DocumentController::class, 'locker']);
    });
});
