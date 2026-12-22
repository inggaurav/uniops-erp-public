<?php

namespace Modules\UniOpsStudentLifecycle\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;
use Modules\UniOpsStudentLifecycle\Services\AdmissionCycleService;
use Modules\UniOpsStudentLifecycle\Services\AdmissionOfferService;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationDocumentRequirementService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationLifecycleService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\ApplicationService;
use Modules\UniOpsStudentLifecycle\Services\EligibilityEvaluationService;
use Modules\UniOpsStudentLifecycle\Services\OfferNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\StudentAdmissionService;
use Modules\UniOpsStudentLifecycle\Services\StudentNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\StudentPermissionContributor;
use Modules\UniOpsStudentLifecycle\Services\StudentService;

class UniOpsStudentLifecycleServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'UniOpsStudentLifecycle';

    protected string $moduleNameLower = 'uniopsstudentlifecycle';

    public function register(): void
    {
        $this->app->singleton(ApplicationNumberGenerator::class);
        $this->app->singleton(OfferNumberGenerator::class);
        $this->app->singleton(StudentNumberGenerator::class);
        $this->app->singleton(EligibilityEvaluationService::class);
        $this->app->singleton(ApplicationDocumentRequirementService::class);

        $this->app->singleton(AdmissionCycleService::class);
        $this->app->singleton(ApplicantService::class);
        $this->app->singleton(ApplicationService::class);
        $this->app->singleton(ApplicationLifecycleService::class);
        $this->app->singleton(AdmissionOfferService::class);
        $this->app->singleton(StudentAdmissionService::class);
        $this->app->singleton(StudentService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->registerRoutes();
        $this->registerRbacPermissions();
        $this->registerOptionalDocumentTypes();
    }

    protected function registerRoutes(): void
    {
        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api/v1')
                ->middleware(['api'])
                ->group(__DIR__.'/../../routes/api.php');
        }

        if (file_exists(__DIR__.'/../../routes/web.php')) {
            $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');
        }

        if (file_exists(__DIR__.'/../../routes/apply.php')) {
            $this->loadRoutesFrom(__DIR__.'/../../routes/apply.php');
        }

        if (file_exists(__DIR__.'/../../routes/student.php')) {
            $this->loadRoutesFrom(__DIR__.'/../../routes/student.php');
        }
    }

    public function registerRbacPermissions(): void
    {
        try {
            if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
                /** @var PermissionRegistry $registry */
                $registry = $this->app->make(PermissionRegistry::class);
                $contributor = new StudentPermissionContributor;
                $registry->register('uniops-student-lifecycle-admissions', $contributor->uniOpsPermissions());
            }
        } catch (\Throwable $e) {
            // Non-blocking if RBAC module is not initialized
        }
    }

    public function registerOptionalDocumentTypes(): void
    {
        try {
            if (class_exists(DocumentTypeRegistry::class) && $this->app->bound(DocumentTypeRegistry::class)) {
                /** @var DocumentTypeRegistry $registry */
                $registry = $this->app->make(DocumentTypeRegistry::class);
                $registry->register('uniops-student-lifecycle-admissions', [
                    'admissions.photo' => [
                        'name' => 'Applicant Passport Photograph',
                        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
                        'max_size_kb' => 2048,
                        'requires_verification' => true,
                    ],
                    'admissions.signature' => [
                        'name' => 'Applicant Signature Scan',
                        'allowed_mime_types' => ['image/jpeg', 'image/png'],
                        'max_size_kb' => 1024,
                        'requires_verification' => true,
                    ],
                    'admissions.identity_document' => [
                        'name' => 'Government Identity Proof',
                        'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
                        'max_size_kb' => 5120,
                        'requires_verification' => true,
                    ],
                    'admissions.class_10_marksheet' => [
                        'name' => 'Secondary (Class 10) Marksheet / Certificate',
                        'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
                        'max_size_kb' => 10240,
                        'requires_verification' => true,
                    ],
                    'admissions.class_12_marksheet' => [
                        'name' => 'Higher Secondary (Class 12) Marksheet',
                        'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
                        'max_size_kb' => 10240,
                        'requires_verification' => true,
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            // Non-blocking if Document Management module is not initialized
        }
    }
}
