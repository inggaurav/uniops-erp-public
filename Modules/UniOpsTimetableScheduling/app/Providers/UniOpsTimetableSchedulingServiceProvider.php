<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;
use Modules\UniOpsTimetableScheduling\Services\AvailabilityService;
use Modules\UniOpsTimetableScheduling\Services\CourseDeliveryService;
use Modules\UniOpsTimetableScheduling\Services\RoomService;
use Modules\UniOpsTimetableScheduling\Services\SchedulePlanService;
use Modules\UniOpsTimetableScheduling\Services\SchedulingPeriodService;
use Modules\UniOpsTimetableScheduling\Services\SessionRequirementService;
use Modules\UniOpsTimetableScheduling\Services\StudentGroupService;
use Modules\UniOpsTimetableScheduling\Services\TeachingResourceService;
use Modules\UniOpsTimetableScheduling\Services\TimetableConflictService;
use Modules\UniOpsTimetableScheduling\Services\TimetableGenerationService;
use Modules\UniOpsTimetableScheduling\Services\TimetablePermissionContributor;
use Modules\UniOpsTimetableScheduling\Services\TimetablePublicationService;
use Modules\UniOpsTimetableScheduling\Services\TimetableReadService;

class UniOpsTimetableSchedulingServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsTimetableScheduling';

    public function register(): void
    {
        $this->app->singleton(SchedulingPeriodService::class);
        $this->app->singleton(RoomService::class);
        $this->app->singleton(StudentGroupService::class);
        $this->app->singleton(CourseDeliveryService::class);
        $this->app->singleton(TeachingResourceService::class);
        $this->app->singleton(AvailabilityService::class);
        $this->app->singleton(SessionRequirementService::class);
        $this->app->singleton(TimetableConflictService::class);
        $this->app->singleton(SchedulePlanService::class);
        $this->app->singleton(TimetableGenerationService::class);
        $this->app->singleton(TimetablePublicationService::class);
        $this->app->singleton(TimetableReadService::class);

        $this->app->alias(SchedulePlanService::class, 'uniops.timetable');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->registerRoutes();
        $this->registerRbacPermissions();
        $this->registerCommunicationTemplates();
        $this->registerDocumentTypes();
    }

    protected function registerRoutes(): void
    {
        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api/v1/timetable')
                ->middleware(['api'])
                ->group(__DIR__.'/../../routes/api.php');
        }
    }

    public function registerRbacPermissions(): void
    {
        try {
            if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
                /** @var PermissionRegistry $registry */
                $registry = $this->app->make(PermissionRegistry::class);
                $contributor = new TimetablePermissionContributor;
                $registry->register('uniops-timetable-scheduling', $contributor->uniOpsPermissions());
            }
        } catch (\Throwable $e) {
            // Non-blocking during early boot / testing
        }
    }

    public function registerCommunicationTemplates(): void
    {
        try {
            if (class_exists(TemplateRegistry::class) && $this->app->bound(TemplateRegistry::class)) {
                /** @var TemplateRegistry $templateRegistry */
                $templateRegistry = $this->app->make(TemplateRegistry::class);
                $templateRegistry->register('uniops-timetable-scheduling', [
                    'timetable.published' => [
                        'name' => 'Timetable Published Notification',
                        'description' => 'Notifies students and instructors when a timetable is published',
                        'is_critical' => false,
                        'merge_field_schema' => [
                            'recipient_name' => 'string',
                            'plan_name' => 'string',
                            'academic_year' => 'string',
                        ],
                        'channels' => [
                            'in_app' => [
                                'subject' => 'Timetable Published',
                                'body' => 'Timetable {{plan_name}} ({{academic_year}}) has been published.',
                            ],
                        ],
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            // Non-blocking
        }
    }

    public function registerDocumentTypes(): void
    {
        try {
            if (class_exists(DocumentTypeRegistry::class) && $this->app->bound(DocumentTypeRegistry::class)) {
                /** @var DocumentTypeRegistry $docRegistry */
                $docRegistry = $this->app->make(DocumentTypeRegistry::class);
                $docRegistry->register('timetable.pdf', [
                    'name' => 'Official Timetable Schedule Chart',
                    'category' => 'ACADEMIC',
                    'is_required' => false,
                ]);
            }
        } catch (\Throwable $e) {
            // Non-blocking
        }
    }
}
