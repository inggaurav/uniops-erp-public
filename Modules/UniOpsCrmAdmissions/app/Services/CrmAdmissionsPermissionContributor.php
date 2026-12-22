<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Services;

class CrmAdmissionsPermissionContributor
{
    /**
     * @return array<string, array{name: string, description: string, category: string}>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'crm_admissions.funnel.view' => [
                'name' => 'View Admissions Funnel',
                'description' => 'View CRM deals mapped to admissions funnel stages',
                'category' => 'CRM Admissions',
            ],
            'crm_admissions.funnel.manage' => [
                'name' => 'Manage Admissions Funnel',
                'description' => 'Configure pipeline stages and admissions funnel transitions',
                'category' => 'CRM Admissions',
            ],
            'crm_admissions.deal_link.manage' => [
                'name' => 'Link Deals and Applications',
                'description' => 'Link CRM deals to Student Lifecycle admissions applications',
                'category' => 'CRM Admissions',
            ],
            'crm_admissions.stage.transition' => [
                'name' => 'Transition Funnel Stages',
                'description' => 'Advance or reject admissions deals across funnel stages',
                'category' => 'CRM Admissions',
            ],
            'crm_admissions.loss.record' => [
                'name' => 'Record Loss & Dropouts',
                'description' => 'Log deal loss reasons, categories, and applicant dropout analytics',
                'category' => 'CRM Admissions',
            ],
        ];
    }
}
