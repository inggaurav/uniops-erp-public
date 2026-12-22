<?php

use App\Providers\AppServiceProvider;
use App\Providers\ModuleLoaderServiceProvider;
use App\Providers\MrFoxServiceProvider;
use App\Providers\SettingsServiceProvider;
use Modules\UniOpsAcademicsAttendance\Providers\UniOpsAcademicsAttendanceServiceProvider;
use Modules\UniOpsCommunicationNotification\Providers\UniOpsCommunicationNotificationServiceProvider;
use Modules\UniOpsCrmAdmissions\Providers\UniOpsCrmAdmissionsServiceProvider;
use Modules\UniOpsCurriculumRegulation\Providers\UniOpsCurriculumRegulationServiceProvider;
use Modules\UniOpsDocumentManagement\Providers\UniOpsDocumentManagementServiceProvider;
use Modules\UniOpsExaminationAssessment\Providers\UniOpsExaminationAssessmentServiceProvider;
use Modules\UniOpsFeeFinancialManagement\Providers\UniOpsFeeFinancialManagementServiceProvider;
use Modules\UniOpsInstitutionalHierarchy\Providers\UniOpsInstitutionalHierarchyServiceProvider;
use Modules\UniOpsSecurityRbac\Providers\UniOpsSecurityRbacServiceProvider;
use Modules\UniOpsStudentLifecycle\Providers\UniOpsStudentLifecycleServiceProvider;
use Modules\UniOpsTimetableScheduling\Providers\UniOpsTimetableSchedulingServiceProvider;
use NunoMaduro\Collision\Adapters\Laravel\CollisionServiceProvider;

return [
    AppServiceProvider::class,
    ModuleLoaderServiceProvider::class,
    SettingsServiceProvider::class,
    MrFoxServiceProvider::class,
    CollisionServiceProvider::class,
    UniOpsInstitutionalHierarchyServiceProvider::class,
    UniOpsSecurityRbacServiceProvider::class,
    UniOpsCommunicationNotificationServiceProvider::class,
    UniOpsDocumentManagementServiceProvider::class,
    UniOpsCurriculumRegulationServiceProvider::class,
    UniOpsStudentLifecycleServiceProvider::class,
    UniOpsTimetableSchedulingServiceProvider::class,
    UniOpsFeeFinancialManagementServiceProvider::class,
    UniOpsCrmAdmissionsServiceProvider::class,
    UniOpsAcademicsAttendanceServiceProvider::class,
    UniOpsExaminationAssessmentServiceProvider::class,
];
