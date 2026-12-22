<?php

namespace Modules\UniOpsCurriculumRegulation\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumPermissionContributor;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;
use Modules\UniOpsCurriculumRegulation\Services\PrerequisiteGraphValidator;
use Modules\UniOpsCurriculumRegulation\Services\RegulationResolutionService;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;

class UniOpsCurriculumRegulationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PrerequisiteGraphValidator::class);
        $this->app->singleton(RegulationResolutionService::class);
        $this->app->singleton(CurriculumService::class);
        $this->app->alias(CurriculumService::class, 'uniops.curriculum');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        if (file_exists(__DIR__.'/../../routes/api.php')) {
            Route::prefix('api')->middleware('api')->group(__DIR__.'/../../routes/api.php');
        }

        $this->registerOptionalDocumentTypes();
        $this->registerRbacPermissions();
    }

    public function registerOptionalDocumentTypes(): void
    {
        if (class_exists(DocumentTypeRegistry::class) && $this->app->bound(DocumentTypeRegistry::class)) {
            try {
                /** @var DocumentTypeRegistry $docRegistry */
                $docRegistry = $this->app->make(DocumentTypeRegistry::class);
                $docRegistry->register('uniops-curriculum-regulation', [
                    'curriculum.syllabus' => [
                        'name' => 'Course Syllabus Document',
                        'description' => 'Official approved syllabus document for regulation course',
                        'allowed_mime_types' => ['application/pdf'],
                        'max_size_kb' => 15360,
                        'requires_verification' => true,
                    ],
                    'curriculum.regulation_document' => [
                        'name' => 'Academic Regulation Document',
                        'description' => 'Full statutory regulation and scheme document',
                        'allowed_mime_types' => ['application/pdf'],
                        'max_size_kb' => 20480,
                        'requires_verification' => true,
                    ],
                    'curriculum.board_approval' => [
                        'name' => 'Academic Board Approval Minutes',
                        'description' => 'Board of Studies approval resolution document',
                        'allowed_mime_types' => ['application/pdf'],
                        'max_size_kb' => 10240,
                        'requires_verification' => true,
                    ],
                ]);
            } catch (\Throwable $e) {
                // Ignore during pre-migration early boot
            }
        }
    }

    protected function registerRbacPermissions(): void
    {
        if (class_exists(PermissionRegistry::class) && $this->app->bound(PermissionRegistry::class)) {
            try {
                /** @var PermissionRegistry $rbacRegistry */
                $rbacRegistry = $this->app->make(PermissionRegistry::class);
                $contributor = new CurriculumPermissionContributor;
                $rbacRegistry->register(
                    module: 'uniops-curriculum-regulation',
                    permissions: $contributor->uniOpsPermissions()
                );
            } catch (\Throwable $e) {
                // Ignore boot exception if tables do not exist yet
            }
        }
    }
}
