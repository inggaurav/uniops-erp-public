<?php

namespace App\Providers;

use App\Contracts\AssistantProviderContract;
use App\Contracts\MessengerTransportContract;
use App\Services\Assistant\LocalAssistantProvider;
use App\Services\CacheMessengerTransport;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MessengerTransportContract::class, CacheMessengerTransport::class);
        $this->app->bind(AssistantProviderContract::class, LocalAssistantProvider::class);
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/account-reference.php'));

        if (is_dir(base_path('Modules/UniOpsInstitutionalHierarchy/database/migrations'))) {
            $this->loadMigrationsFrom(base_path('Modules/UniOpsInstitutionalHierarchy/database/migrations'));
        }

        if (is_dir(base_path('Modules/UniOpsSecurityRbac/database/migrations'))) {
            $this->loadMigrationsFrom(base_path('Modules/UniOpsSecurityRbac/database/migrations'));
        }

        if (is_dir(base_path('Modules/UniOpsCommunicationNotification/database/migrations'))) {
            $this->loadMigrationsFrom(base_path('Modules/UniOpsCommunicationNotification/database/migrations'));
        }

        if (is_dir(base_path('Modules/UniOpsDocumentManagement/database/migrations'))) {
            $this->loadMigrationsFrom(base_path('Modules/UniOpsDocumentManagement/database/migrations'));
        }
    }
}
