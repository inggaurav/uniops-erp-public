<?php

namespace Modules\UniOpsStudentLifecycle\Services;

class StudentPermissionContributor
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPermissions(): array
    {
        return $this->uniOpsPermissions();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'admissions.cycles.view' => [
                'name' => 'View Admission Cycles',
                'description' => 'View admission intake cycles',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.cycles.manage' => [
                'name' => 'Manage Admission Cycles',
                'description' => 'Create and configure admission intake cycles',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offerings.view' => [
                'name' => 'View Admission Offerings',
                'description' => 'View admission offerings',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offerings.manage' => [
                'name' => 'Manage Admission Offerings',
                'description' => 'Create and configure admission offerings',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applicants.view' => [
                'name' => 'View Applicants',
                'description' => 'View applicant master records',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applicants.create' => [
                'name' => 'Create Applicants',
                'description' => 'Create applicant records',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applicants.manage' => [
                'name' => 'Manage Applicants',
                'description' => 'Manage applicant profile and qualifications',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applications.view' => [
                'name' => 'View Applications',
                'description' => 'View admission applications',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applications.create' => [
                'name' => 'Create Applications',
                'description' => 'Submit admission applications',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applications.update' => [
                'name' => 'Update Applications',
                'description' => 'Update admission application details',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.applications.review' => [
                'name' => 'Review Applications',
                'description' => 'Conduct application reviews and evaluate eligibility',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.eligibility.evaluate' => [
                'name' => 'Evaluate Eligibility',
                'description' => 'Run automated eligibility evaluations',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offers.view' => [
                'name' => 'View Admission Offers',
                'description' => 'View admission offers',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offers.issue' => [
                'name' => 'Issue Admission Offers',
                'description' => 'Issue official admission offers',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offers.cancel' => [
                'name' => 'Cancel Admission Offers',
                'description' => 'Cancel or decline admission offers',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'admissions.offers.accept' => [
                'name' => 'Accept Admission Offers',
                'description' => 'Accept admission offers',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.view' => [
                'name' => 'View Students',
                'description' => 'View student master records and profiles',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.create' => [
                'name' => 'Create Students',
                'description' => 'Directly enroll or convert applicants to students',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.update' => [
                'name' => 'Update Students',
                'description' => 'Update student profile details',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.status.manage' => [
                'name' => 'Manage Student Status',
                'description' => 'Change student enrollment and academic status',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.guardians.view' => [
                'name' => 'View Guardians',
                'description' => 'View student guardian details',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.guardians.manage' => [
                'name' => 'Manage Guardians',
                'description' => 'Manage student guardian links and permissions',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.documents.view' => [
                'name' => 'View Student Documents',
                'description' => 'View student digital locker and admission documents',
                'category' => 'Admissions & Student Lifecycle',
            ],
            'students.audit.view' => [
                'name' => 'View Student Audit Logs',
                'description' => 'View student lifecycle audit events',
                'category' => 'Admissions & Student Lifecycle',
            ],
        ];
    }
}
