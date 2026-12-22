<?php

namespace Modules\UniOpsDocumentManagement\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsDocumentManagement\Contracts\DocumentScannerInterface;
use Modules\UniOpsDocumentManagement\Services\DocumentPermissionContributor;
use Modules\UniOpsDocumentManagement\Services\DocumentService;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsDocumentManagement\Services\Scanner\FakeDocumentScanner;
use Modules\UniOpsDocumentManagement\Services\Scanner\NullDocumentScanner;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsDocumentManagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DocumentTypeRegistry::class);

        $this->app->singleton(DocumentScannerInterface::class, function ($app) {
            $configured = config('services.documents.scanner', $app->environment('testing') ? 'fake' : 'null');
            if ($configured === 'fake' || $app->environment('testing')) {
                return $app->make(FakeDocumentScanner::class);
            }

            return $app->make(NullDocumentScanner::class);
        });

        $this->app->singleton(DocumentService::class);
        $this->app->alias(DocumentService::class, 'uniops.documents');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api')->middleware('api')->group(__DIR__.'/../../routes/api.php');
        }

        $this->registerRbacPermissions();
    }

    protected function registerRbacPermissions(): void
    {
        if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
            try {
                /** @var PermissionRegistry $rbacRegistry */
                $rbacRegistry = $this->app->make(PermissionRegistry::class);
                $contributor = new DocumentPermissionContributor;
                $rbacRegistry->register(
                    module: 'uniops-document-management',
                    permissions: $contributor->uniOpsPermissions()
                );
            } catch (\Throwable $e) {
                // Ignore boot exception if tables do not exist yet
            }
        }
    }
}
