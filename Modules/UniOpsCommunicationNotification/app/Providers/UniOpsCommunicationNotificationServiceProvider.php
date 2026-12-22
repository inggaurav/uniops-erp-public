<?php

namespace Modules\UniOpsCommunicationNotification\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCommunicationNotification\Contracts\CommunicationDispatcherInterface;
use Modules\UniOpsCommunicationNotification\Contracts\PushProviderInterface;
use Modules\UniOpsCommunicationNotification\Contracts\SmsProviderInterface;
use Modules\UniOpsCommunicationNotification\Services\Channels\EmailChannel;
use Modules\UniOpsCommunicationNotification\Services\Channels\InAppChannel;
use Modules\UniOpsCommunicationNotification\Services\Channels\PushChannel;
use Modules\UniOpsCommunicationNotification\Services\Channels\SmsChannel;
use Modules\UniOpsCommunicationNotification\Services\CommunicationPermissionContributor;
use Modules\UniOpsCommunicationNotification\Services\CommunicationService;
use Modules\UniOpsCommunicationNotification\Services\PlaceholderResolver;
use Modules\UniOpsCommunicationNotification\Services\PreferenceManager;
use Modules\UniOpsCommunicationNotification\Services\Providers\FakePushProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\FakeSmsProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\NullPushProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\NullSmsProvider;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsCommunicationNotification\Services\WebhookProcessor;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsCommunicationNotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PlaceholderResolver::class);
        $this->app->singleton(TemplateRegistry::class);
        $this->app->singleton(PreferenceManager::class);
        $this->app->singleton(WebhookProcessor::class);

        // SMS Provider Binding
        $this->app->singleton(SmsProviderInterface::class, function ($app) {
            $configuredProvider = config('services.sms.provider', $app->environment('testing') ? 'fake' : 'null');
            if ($configuredProvider === 'fake' || $app->environment('testing')) {
                return $app->make(FakeSmsProvider::class);
            }

            return $app->make(NullSmsProvider::class);
        });

        // Push Provider Binding
        $this->app->singleton(PushProviderInterface::class, function ($app) {
            $configuredProvider = config('services.push.provider', $app->environment('testing') ? 'fake' : 'null');
            if ($configuredProvider === 'fake' || $app->environment('testing')) {
                return $app->make(FakePushProvider::class);
            }

            return $app->make(NullPushProvider::class);
        });

        // Channel singletons
        $this->app->singleton('uniops.communication.channel.email', EmailChannel::class);
        $this->app->singleton('uniops.communication.channel.sms', SmsChannel::class);
        $this->app->singleton('uniops.communication.channel.in_app', InAppChannel::class);
        $this->app->singleton('uniops.communication.channel.push', PushChannel::class);

        // Core Dispatcher
        $this->app->singleton(CommunicationDispatcherInterface::class, CommunicationService::class);
        $this->app->alias(CommunicationDispatcherInterface::class, 'uniops.communication');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api')->middleware('api')->group(__DIR__.'/../../routes/api.php');
        }

        // Register permissions into Module 20 if available
        $this->registerRbacPermissions();
    }

    protected function registerRbacPermissions(): void
    {
        if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
            try {
                /** @var PermissionRegistry $rbacRegistry */
                $rbacRegistry = $this->app->make(PermissionRegistry::class);
                $contributor = new CommunicationPermissionContributor;
                $rbacRegistry->register(
                    module: 'uniops-communication-notification-engine',
                    permissions: $contributor->uniOpsPermissions()
                );
            } catch (\Throwable $e) {
                // Ignore boot exception if migrations have not run yet
            }
        }
    }
}
