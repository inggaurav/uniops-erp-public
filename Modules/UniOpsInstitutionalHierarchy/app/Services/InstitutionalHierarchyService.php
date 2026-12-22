<?php

namespace Modules\UniOpsInstitutionalHierarchy\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;

class InstitutionalHierarchyService
{
    /**
     * Create a University / Trust.
     */
    public function createUniversity(array $data): University
    {
        return DB::transaction(function () use ($data) {
            return University::create($data);
        });
    }

    /**
     * Create a Campus under a University.
     */
    public function createCampus(University $university, array $data): Campus
    {
        return DB::transaction(function () use ($university, $data) {
            $data['university_id'] = $university->id;
            $data['organization_id'] = $data['organization_id'] ?? $university->organization_id;

            return Campus::create($data);
        });
    }

    /**
     * Create a Faculty / School under a Campus.
     */
    public function createFaculty(Campus $campus, array $data): Faculty
    {
        return DB::transaction(function () use ($campus, $data) {
            $data['campus_id'] = $campus->id;
            $data['university_id'] = $campus->university_id;
            $data['organization_id'] = $data['organization_id'] ?? $campus->organization_id;
            $data['workspace_id'] = $data['workspace_id'] ?? $campus->workspace_id;

            return Faculty::create($data);
        });
    }

    /**
     * Create a Department under a Faculty.
     */
    public function createDepartment(Faculty $faculty, array $data): Department
    {
        return DB::transaction(function () use ($faculty, $data) {
            $data['faculty_id'] = $faculty->id;
            $data['campus_id'] = $faculty->campus_id;
            $data['university_id'] = $faculty->university_id;
            $data['organization_id'] = $data['organization_id'] ?? $faculty->organization_id;
            $data['workspace_id'] = $data['workspace_id'] ?? $faculty->workspace_id;

            return Department::create($data);
        });
    }

    /**
     * Retrieve the complete hierarchical organization tree for a University.
     */
    public function getInstitutionalTree(int $universityId): ?University
    {
        return University::with([
            'campuses' => function ($query) {
                $query->with([
                    'faculties' => function ($fQuery) {
                        $fQuery->with('departments');
                    },
                ]);
            },
        ])->find($universityId);
    }

    /**
     * Retrieve the full hierarchy under a specific Campus.
     */
    public function getCampusHierarchy(int $campusId): ?Campus
    {
        return Campus::with([
            'university',
            'faculties.departments',
        ])->find($campusId);
    }
}
