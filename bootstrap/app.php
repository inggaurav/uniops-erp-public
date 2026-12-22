<?php

use App\Console\Commands\AccountingConcurrencyProbeCommand;
use App\Console\Commands\CreateDemoWorkspaceCommand;
use App\Console\Commands\InstallBusinessOs;
use App\Console\Commands\ReconcileFinancialBalancesCommand;
use App\Console\Commands\ReconcileInventoryCommand;
use App\Console\Commands\SalesProcurementConcurrencyProbeCommand;
use App\Http\Middleware\CheckModuleStatus;
use App\Http\Middleware\EnsureAccountPermission;
use App\Http\Middleware\EnsureApiModuleAccess;
use App\Http\Middleware\EnsureApiWorkspace;
use App\Http\Middleware\EnsureFinancialIdempotency;
use App\Http\Middleware\EnsurePosPermission;
use App\Http\Middleware\EnsureProductServicePermission;
use App\Http\Middleware\EnsureTenantContext;
use App\Http\Middleware\EnsureWorkspaceModuleAccess;
use App\Http\Middleware\EnsureWorkspacePermission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Installed;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\RestrictPortalUsers;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand;

require_once __DIR__.'/../app/helpers.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/extended-surface.php'));
            Route::middleware('web')->group(base_path('routes/uniops-modules.php'));
        },
    )
    ->withCommands([
        InstallBusinessOs::class,
        CreateDemoWorkspaceCommand::class,
        ReconcileFinancialBalancesCommand::class,
        ReconcileInventoryCommand::class,
        AccountingConcurrencyProbeCommand::class,
        SalesProcurementConcurrencyProbeCommand::class,
        TestCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            RequestId::class,
            Installed::class,
            EnsureTenantContext::class,
            RestrictPortalUsers::class,
            EnsureWorkspaceModuleAccess::class,
            EnsureAccountPermission::class,
            EnsureProductServicePermission::class,
            EnsurePosPermission::class,
            EnsureFinancialIdempotency::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->api(append: [RequestId::class]);

        $middleware->alias([
            'module.status' => CheckModuleStatus::class,
            'api.workspace' => EnsureApiWorkspace::class,
            'api.module' => EnsureApiModuleAccess::class,
            'account.permission' => EnsureAccountPermission::class,
            'product_service.permission' => EnsureProductServicePermission::class,
            'pos.permission' => EnsurePosPermission::class,
            'workspace.permission' => EnsureWorkspacePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
