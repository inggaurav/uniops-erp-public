<?php

namespace Modules\UniOpsSecurityRbac\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsSecurityRbac\Contracts\NoDuesDisciplinaryGateContract;
use Modules\UniOpsSecurityRbac\Contracts\ScopeResolverInterface;
use Modules\UniOpsSecurityRbac\Services\HierarchyScopeResolver;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Modules\UniOpsSecurityRbac\Services\NoDuesDisciplinaryContributor;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;
use Modules\UniOpsSecurityRbac\Services\SecurityAuditService;

class UniOpsSecurityRbacServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(ScopeResolverInterface::class, HierarchyScopeResolver::class);
        $this->app->singleton(SecurityAuditService::class);
        $this->app->singleton(InstitutionalAuthorizationService::class);
        $this->app->singleton(NoDuesDisciplinaryGateContract::class, NoDuesDisciplinaryContributor::class);
    }

    public function boot(): void
    {
        $migrationPath = __DIR__.'/../../database/migrations';
        if (is_dir($migrationPath)) {
            $this->loadMigrationsFrom($migrationPath);
        }

        // Register default permissions for core modules
        $this->app->make(PermissionRegistry::class)->registerDefaultPermissions();

        // Register global gate interceptor
        Gate::before(function ($user, string $ability, array $arguments = []) {
            /** @var InstitutionalAuthorizationService $authService */
            $authService = app(InstitutionalAuthorizationService::class);

            if ($authService->isSuperAdmin($user)) {
                return true;
            }

            // If scope argument is provided, evaluate role x scope
            if (! empty($arguments)) {
                $target = $arguments[0] ?? null;

                return $authService->can($user, $ability, $target);
            }

            // Fall back to active session/context check
            return $authService->canInActiveContext($user, $ability);
        });
    }
}
