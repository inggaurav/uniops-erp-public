<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCalculationService;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCorrectionService;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceMarkingService;
use Modules\UniOpsAcademicsAttendance\Services\CourseEnrolmentService;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsAcademicsAttendanceServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsAcademicsAttendance';

    public function register(): void
    {
        $this->app->singleton(CourseEnrolmentService::class);
        $this->app->singleton(AttendanceCalculationService::class);
        $this->app->singleton(AttendanceMarkingService::class);
        $this->app->singleton(AttendanceCorrectionService::class);

        $this->app->alias(AttendanceCalculationService::class, 'uniops.academics.attendance');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->registerRoutes();
        $this->registerRbacPermissions();
        $this->registerCommunicationTemplates();
    }

    protected function registerRoutes(): void
    {
        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api/v1/uniops/academics')
                ->middleware(['api', 'auth:sanctum'])
                ->group(__DIR__.'/../../routes/api.php');
        }

        if (file_exists(__DIR__.'/../../routes/web.php')) {
            Route::middleware(['web', 'auth'])
                ->group(__DIR__.'/../../routes/web.php');
        }
    }

    protected function registerRbacPermissions(): void
    {
        if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
            try {
                $registry = $this->app->make(PermissionRegistry::class);
                $permissions = [
                    ['name' => 'academics.enrolment.view', 'display_name' => 'View student course enrolments and rosters'],
                    ['name' => 'academics.enrolment.manage', 'display_name' => 'Add, drop, and manage course enrolments'],
                    ['name' => 'attendance.session.view', 'display_name' => 'View attendance sessions and diary notes'],
                    ['name' => 'attendance.session.manage', 'display_name' => 'Create and modify attendance sessions'],
                    ['name' => 'attendance.record.mark', 'display_name' => 'Mark and submit class attendance'],
                    ['name' => 'attendance.record.finalize', 'display_name' => 'Finalize attendance sessions'],
                    ['name' => 'attendance.correction.request', 'display_name' => 'Request post-finalization attendance correction'],
                    ['name' => 'attendance.correction.approve', 'display_name' => 'Approve or reject attendance corrections'],
                    ['name' => 'attendance.threshold.manage', 'display_name' => 'Manage attendance policy thresholds'],
                    ['name' => 'attendance.reports.view', 'display_name' => 'View attendance summary and defaulter reports'],
                    ['name' => 'attendance.student.view', 'display_name' => 'View personal student attendance dashboard'],
                ];

                $registry->register('uniops-academics-attendance', $permissions);
            } catch (\Throwable) {
                // Safe boot if permission registry table not ready
            }
        }
    }

    protected function registerCommunicationTemplates(): void
    {
        if (class_exists(TemplateRegistry::class) && $this->app->bound(TemplateRegistry::class)) {
            try {
                $registry = $this->app->make(TemplateRegistry::class);
                $registry->register('attendance.defaulter_alert', [
                    'title' => 'Attendance Shortage Alert',
                    'channels' => ['email', 'sms', 'in_app'],
                    'variables' => ['student_name', 'course_name', 'current_percentage', 'min_threshold'],
                ]);
            } catch (\Throwable) {
                // Safe fallback
            }
        }
    }
}
