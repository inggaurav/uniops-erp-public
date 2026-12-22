<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsExaminationAssessment\Contracts\AssessmentOutcomeContract;
use Modules\UniOpsExaminationAssessment\Contracts\FinalizedCourseResultContract;
use Modules\UniOpsExaminationAssessment\Contracts\InternalMarksSubmittedGate;
use Modules\UniOpsExaminationAssessment\Contracts\StudentExamEligibilityContract;
use Modules\UniOpsExaminationAssessment\Services\AssessmentSchemeService;
use Modules\UniOpsExaminationAssessment\Services\ExamEligibilityService;
use Modules\UniOpsExaminationAssessment\Services\ExamRegistrationService;
use Modules\UniOpsExaminationAssessment\Services\ExamSessionService;
use Modules\UniOpsExaminationAssessment\Services\MarkCorrectionService;
use Modules\UniOpsExaminationAssessment\Services\MarkEntryService;
use Modules\UniOpsExaminationAssessment\Services\ModerationService;
use Modules\UniOpsExaminationAssessment\Services\ResultComputationService;
use Modules\UniOpsExaminationAssessment\Services\RevaluationService;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsExaminationAssessmentServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsExaminationAssessment';

    public function register(): void
    {
        $this->app->singleton(AssessmentSchemeService::class);
        $this->app->singleton(ExamSessionService::class);
        $this->app->singleton(ExamRegistrationService::class);
        $this->app->singleton(ExamEligibilityService::class);
        $this->app->singleton(MarkEntryService::class);
        $this->app->singleton(ModerationService::class);
        $this->app->singleton(MarkCorrectionService::class);
        $this->app->singleton(ResultComputationService::class);
        $this->app->singleton(RevaluationService::class);

        // Contract bindings
        $this->app->bind(StudentExamEligibilityContract::class, ExamEligibilityService::class);
        $this->app->bind(FinalizedCourseResultContract::class, ResultComputationService::class);
        $this->app->bind(AssessmentOutcomeContract::class, ResultComputationService::class);
        $this->app->bind(InternalMarksSubmittedGate::class, MarkEntryService::class);

        $this->app->alias(ExamSessionService::class, 'uniops.examination.session');
        $this->app->alias(ResultComputationService::class, 'uniops.examination.results');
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
            Route::prefix('api/v1/uniops/exams')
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
                    ['name' => 'exam.schemes.view', 'display_name' => 'View assessment schemes and components'],
                    ['name' => 'exam.schemes.manage', 'display_name' => 'Create and modify assessment schemes and components'],
                    ['name' => 'exam.sessions.view', 'display_name' => 'View exam sessions and course schedules'],
                    ['name' => 'exam.sessions.manage', 'display_name' => 'Create and configure exam sessions and schedules'],
                    ['name' => 'exam.registrations.view', 'display_name' => 'View student exam registrations and hall tickets'],
                    ['name' => 'exam.registrations.manage', 'display_name' => 'Manage student exam registrations and eligibility'],
                    ['name' => 'exam.marks.enter', 'display_name' => 'Enter draft component marks for students'],
                    ['name' => 'exam.marks.submit', 'display_name' => 'Submit completed mark rosters for review'],
                    ['name' => 'exam.marks.finalize', 'display_name' => 'Lock and finalize mark rosters'],
                    ['name' => 'exam.moderation.apply', 'display_name' => 'Apply statistical moderation and grace marks'],
                    ['name' => 'exam.corrections.request', 'display_name' => 'Request post-finalization mark corrections'],
                    ['name' => 'exam.corrections.approve', 'display_name' => 'Approve or reject post-finalization mark corrections'],
                    ['name' => 'exam.results.compute', 'display_name' => 'Compute GPA, CGPA, and letter grades'],
                    ['name' => 'exam.results.publish', 'display_name' => 'Publish finalized course and semester results'],
                    ['name' => 'exam.revaluation.apply', 'display_name' => 'Apply for answer script revaluation'],
                    ['name' => 'exam.revaluation.process', 'display_name' => 'Process and finalize revaluation mark changes'],
                    ['name' => 'exam.portal.view', 'display_name' => 'Access student examination dashboard and grade card'],
                ];

                $registry->register('uniops-examination-assessment', $permissions);
            } catch (\Throwable) {
                // Fallback if permission registry table not yet migrated
            }
        }
    }

    protected function registerCommunicationTemplates(): void
    {
        if (class_exists(TemplateRegistry::class) && $this->app->bound(TemplateRegistry::class)) {
            try {
                $registry = $this->app->make(TemplateRegistry::class);
                $registry->register('exam.hall_ticket_released', [
                    'title' => 'Exam Hall Ticket Released',
                    'channels' => ['email', 'sms', 'in_app'],
                    'variables' => ['student_name', 'session_code', 'exam_start_date', 'download_url'],
                ]);
                $registry->register('exam.results_published', [
                    'title' => 'Examination Results Published',
                    'channels' => ['email', 'sms', 'in_app'],
                    'variables' => ['student_name', 'session_name', 'gpa', 'portal_url'],
                ]);
            } catch (\Throwable) {
                // Safe fallback
            }
        }
    }
}
