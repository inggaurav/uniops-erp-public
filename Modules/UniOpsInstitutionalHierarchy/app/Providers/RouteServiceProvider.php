<?php

namespace Modules\UniOpsInstitutionalHierarchy\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'UniOpsInstitutionalHierarchy';

    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        $this->mapApiRoutes();
        $this->mapWebRoutes();
    }

    protected function mapWebRoutes(): void
    {
        $path = __DIR__.'/../../routes/web.php';
        if (file_exists($path)) {
            Route::middleware('web')->group($path);
        }
    }

    protected function mapApiRoutes(): void
    {
        $path = __DIR__.'/../../routes/api.php';
        if (file_exists($path)) {
            Route::middleware('api')->prefix('api')->name('api.')->group($path);
        }
    }
}
