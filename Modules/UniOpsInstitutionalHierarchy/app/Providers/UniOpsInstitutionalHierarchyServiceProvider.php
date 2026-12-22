<?php

namespace Modules\UniOpsInstitutionalHierarchy\Providers;

use Illuminate\Support\ServiceProvider;

class UniOpsInstitutionalHierarchyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $migrationPath = __DIR__.'/../../database/migrations';
        if (is_dir($migrationPath)) {
            $this->loadMigrationsFrom($migrationPath);
        }
    }
}
