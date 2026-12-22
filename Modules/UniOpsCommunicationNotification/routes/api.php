<?php

use Illuminate\Support\Facades\Route;
use Modules\UniOpsCommunicationNotification\Http\Controllers\InAppNotificationController;
use Modules\UniOpsCommunicationNotification\Http\Controllers\ProviderWebhookController;
use Modules\UniOpsCommunicationNotification\Http\Controllers\RecipientPreferenceController;

Route::prefix('v1/communications')->group(function () {
    // Authenticated notification and preference routes
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('notifications', [InAppNotificationController::class, 'index']);
        Route::post('notifications/{uuid}/read', [InAppNotificationController::class, 'markAsRead']);
        Route::post('notifications/read-all', [InAppNotificationController::class, 'markAllAsRead']);

        Route::get('preferences', [RecipientPreferenceController::class, 'index']);
        Route::post('preferences', [RecipientPreferenceController::class, 'update']);
    });

    // Public signed provider webhook endpoint
    Route::post('webhooks/{provider}', [ProviderWebhookController::class, 'handle']);
});
