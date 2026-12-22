<?php

namespace Modules\UniOpsInstitutionalHierarchy\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsInstitutionalHierarchy\Services\InstitutionalHierarchyService;
use Tests\TestCase;

class InstitutionalHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_institutional_hierarchy_full_tree_creation_and_traversal(): void
    {
        $owner = User::create([
            'name' => 'Chancellor Admin',
            'email' => 'admin@trust.edu',
            'password' => bcrypt('secret123'),
        ]);

        $org = Organization::create([
            'name' => 'State Education Trust',
            'slug' => 'state-education-trust',
            'owner_id' => $owner->id,
        ]);
        $workspace = Workspace::create([
            'organization_id' => $org->id,
            'name' => 'North Campus Operations',
            'slug' => 'north-campus-operations',
            'created_by' => $owner->id,
        ]);

        $service = app(InstitutionalHierarchyService::class);

        // 1. Create Top-level University / Trust
        $university = $service->createUniversity([
            'organization_id' => $org->id,
            'name' => 'Apex Global University',
            'code' => 'AGU',
            'legal_name' => 'Apex Global University Higher Education Trust',
            'country' => 'India',
            'state' => 'Delhi',
            'city' => 'New Delhi',
        ]);

        $this->assertDatabaseHas('inst_universities', [
            'id' => $university->id,
            'code' => 'AGU',
            'name' => 'Apex Global University',
        ]);

        // 2. Create Campus
        $campus = $service->createCampus($university, [
            'workspace_id' => $workspace->id,
            'name' => 'North Metropolitan Campus',
            'code' => 'NMC',
            'location_type' => 'main',
            'city' => 'New Delhi',
        ]);

        $this->assertDatabaseHas('inst_campuses', [
            'id' => $campus->id,
            'university_id' => $university->id,
            'code' => 'NMC',
        ]);

        // 3. Create Faculty / School
        $faculty = $service->createFaculty($campus, [
            'name' => 'School of Engineering & Technology',
            'code' => 'SOET',
            'dean_name' => 'Dr. Robert Oppenheimer',
            'dean_email' => 'dean.soet@agu.edu',
        ]);

        $this->assertDatabaseHas('inst_faculties', [
            'id' => $faculty->id,
            'campus_id' => $campus->id,
            'university_id' => $university->id,
            'code' => 'SOET',
        ]);

        // 4. Create Department
        $department = $service->createDepartment($faculty, [
            'name' => 'Computer Science and Artificial Intelligence',
            'code' => 'CSAI',
            'head_of_department' => 'Dr. Alan Turing',
            'hod_email' => 'hod.csai@agu.edu',
        ]);

        $this->assertDatabaseHas('inst_departments', [
            'id' => $department->id,
            'faculty_id' => $faculty->id,
            'campus_id' => $campus->id,
            'university_id' => $university->id,
            'code' => 'CSAI',
        ]);

        // 5. Test Hierarchical Tree Retrieval
        $tree = $service->getInstitutionalTree($university->id);
        $this->assertNotNull($tree);
        $this->assertCount(1, $tree->campuses);
        $this->assertSame('NMC', $tree->campuses->first()->code);
        $this->assertCount(1, $tree->campuses->first()->faculties);
        $this->assertSame('SOET', $tree->campuses->first()->faculties->first()->code);
        $this->assertCount(1, $tree->campuses->first()->faculties->first()->departments);
        $this->assertSame('CSAI', $tree->campuses->first()->faculties->first()->departments->first()->code);

        // 6. Test Campus Hierarchy
        $campusHierarchy = $service->getCampusHierarchy($campus->id);
        $this->assertNotNull($campusHierarchy);
        $this->assertSame('AGU', $campusHierarchy->university->code);
    }
}
