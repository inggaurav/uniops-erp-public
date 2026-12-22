<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCrmAdmissions\Services\AdmissionsFunnelService;
use Modules\UniOpsCrmAdmissions\Services\CrmAdmissionsPermissionContributor;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsCrmAdmissionsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsCrmAdmissions';

    public function register(): void
    {
        $this->app->singleton(AdmissionsFunnelService::class);
        $this->app->singleton(CrmAdmissionsPermissionContributor::class);

        $this->app->alias(AdmissionsFunnelService::class, 'uniops.crm.funnel');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->registerRoutes();
        $this->registerRbacPermissions();
    }

    protected function registerRoutes(): void
    {
        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api/v1/crm-admissions')
                ->middleware(['api'])
                ->group(__DIR__.'/../../routes/api.php');
        }

        if (file_exists(__DIR__.'/../../routes/web.php')) {
            Route::middleware(['web'])
                ->group(__DIR__.'/../../routes/web.php');
        }
    }

    protected function registerRbacPermissions(): void
    {
        if (! class_exists(PermissionRegistry::class) || ! $this->app->bound(PermissionRegistry::class)) {
            return;
        }

        try {
            /** @var PermissionRegistry $registry */
            $registry = $this->app->make(PermissionRegistry::class);
            $contributor = $this->app->make(CrmAdmissionsPermissionContributor::class);

            foreach ($contributor->uniOpsPermissions() as $slug => $meta) {
                $registry->registerPermission($slug, $meta['name'], $meta['description'], $meta['category']);
            }
        } catch (\Throwable) {
            // Gracefully ignore during initial install or when tables do not exist
        }
    }
}
