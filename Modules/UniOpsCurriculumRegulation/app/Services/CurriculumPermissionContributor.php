<?php

namespace Modules\UniOpsCurriculumRegulation\Services;

class CurriculumPermissionContributor
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'curriculum.programs.view' => [
                'name' => 'View Academic Programmes',
                'description' => 'View institutional degree and diploma programmes',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.programs.create' => [
                'name' => 'Create Academic Programmes',
                'description' => 'Establish new academic degree programmes',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.programs.update' => [
                'name' => 'Update Academic Programmes',
                'description' => 'Modify programme attributes and offerings',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.regulations.view' => [
                'name' => 'View Regulations',
                'description' => 'Inspect academic regulation schemes and curricula',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.regulations.create' => [
                'name' => 'Create Regulations',
                'description' => 'Draft new regulation versions for programmes',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.regulations.update' => [
                'name' => 'Update Draft Regulations',
                'description' => 'Edit curriculum structures in draft regulations',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.regulations.approve' => [
                'name' => 'Approve Regulations',
                'description' => 'Approve academic board reviewed regulations',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.regulations.activate' => [
                'name' => 'Activate Regulations',
                'description' => 'Activate regulations for student cohort admission',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.courses.view' => [
                'name' => 'View Regulation Courses',
                'description' => 'View regulation-scoped courses and syllabi',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.courses.create' => [
                'name' => 'Create Regulation Courses',
                'description' => 'Add course definitions to draft regulations',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.courses.update' => [
                'name' => 'Update Regulation Courses',
                'description' => 'Edit course details before regulation approval',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.requirements.view' => [
                'name' => 'View Requirement Groups',
                'description' => 'Inspect degree credit requirement baskets',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.requirements.manage' => [
                'name' => 'Manage Requirement Groups',
                'description' => 'Configure core and elective credit baskets',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.grading.view' => [
                'name' => 'View Grading Schemes',
                'description' => 'View grade-point scales and score bands',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.grading.manage' => [
                'name' => 'Manage Grading Schemes',
                'description' => 'Create and configure regulation grading schemes',
                'category' => 'Curriculum & Regulations',
            ],
            'curriculum.audit.view' => [
                'name' => 'View Curriculum Audit',
                'description' => 'Inspect academic regulation version changes',
                'category' => 'Curriculum & Regulations',
            ],
        ];
    }
}
