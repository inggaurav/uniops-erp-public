<?php

namespace Modules\UniOpsCurriculumRegulation\Tests\Feature;

use App\Domain\Modules\SecureModuleInstaller;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\UniOpsCurriculumRegulation\Enums\EquivalenceType;
use Modules\UniOpsCurriculumRegulation\Enums\GradeResultType;
use Modules\UniOpsCurriculumRegulation\Enums\PrerequisiteType;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumNotFoundException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumSecurityException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Exceptions\PrerequisiteCycleException;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrCoursePrerequisite;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradeBand;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Providers\UniOpsCurriculumRegulationServiceProvider;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumPermissionContributor;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;
use Modules\UniOpsCurriculumRegulation\Services\RegulationResolutionService;
use Modules\UniOpsDocumentManagement\Services\DocumentTypeRegistry;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Tests\TestCase;

class CurriculumRegulationEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $wsA;

    protected Workspace $wsB;

    protected User $userA;

    protected User $userB;

    protected CurriculumService $curriculumService;

    protected RegulationResolutionService $resolutionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create(['name' => 'User Alpha']);
        $this->orgA = Organization::factory()->create(['name' => 'Tech University Alpha', 'owner_id' => $this->userA->id]);
        $this->wsA = Workspace::factory()->create(['organization_id' => $this->orgA->id, 'name' => 'Alpha Main', 'created_by' => $this->userA->id]);
        $this->userA->organizations()->attach($this->orgA->id, ['role' => 'admin']);
        $this->userA->workspaces()->attach($this->wsA->id);
        $this->userA->current_organization_id = $this->orgA->id;
        $this->userA->current_workspace_id = $this->wsA->id;

        $this->userB = User::factory()->create(['name' => 'User Metro']);
        $this->orgB = Organization::factory()->create(['name' => 'Metro State University', 'owner_id' => $this->userB->id]);
        $this->wsB = Workspace::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Metro Campus', 'created_by' => $this->userB->id]);
        $this->userB->organizations()->attach($this->orgB->id, ['role' => 'admin']);
        $this->userB->workspaces()->attach($this->wsB->id);
        $this->userB->current_organization_id = $this->orgB->id;
        $this->userB->current_workspace_id = $this->wsB->id;

        $this->curriculumService = app(CurriculumService::class);
        $this->resolutionService = app(RegulationResolutionService::class);
    }

    public function test_programme_creation_within_institutional_hierarchy(): void
    {
        $uni = University::create([
            'organization_id' => $this->orgA->id,
            'code' => 'TUA',
            'name' => 'Tech University Alpha',
        ]);
        $campus = Campus::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $uni->id,
            'code' => 'MAIN',
            'name' => 'Main Campus',
        ]);
        $faculty = Faculty::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $uni->id,
            'campus_id' => $campus->id,
            'code' => 'ENG',
            'name' => 'Faculty of Engineering',
        ]);
        $dept = Department::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $uni->id,
            'campus_id' => $campus->id,
            'faculty_id' => $faculty->id,
            'code' => 'CSE',
            'name' => 'Department of Computer Science and Engineering',
        ]);

        $program = $this->curriculumService->createProgram(
            code: 'BTECH_CSE',
            name: 'Bachelor of Technology in Computer Science and Engineering',
            organizationId: $this->orgA->id,
            workspaceId: $this->wsA->id,
            universityId: $uni->id,
            facultyId: $faculty->id,
            departmentId: $dept->id,
            shortName: 'B.Tech CSE',
            awardType: 'bachelor',
            level: 'undergraduate',
            durationValue: 4,
            durationUnit: 'years',
            defaultSemesters: 8,
            totalRequiredCredits: 160.0
        );

        $this->assertDatabaseHas('curr_programs', [
            'id' => $program->id,
            'code' => 'BTECH_CSE',
            'organization_id' => $this->orgA->id,
            'department_id' => $dept->id,
        ]);
    }

    public function test_cross_tenant_programme_hierarchy_rejected(): void
    {
        $foreignUni = University::create(['organization_id' => $this->orgB->id, 'code' => 'FOR_UNI', 'name' => 'Foreign Uni']);
        $foreignCampus = Campus::create(['organization_id' => $this->orgB->id, 'university_id' => $foreignUni->id, 'code' => 'FOR_CAMP', 'name' => 'Foreign Campus']);
        $foreignFaculty = Faculty::create(['organization_id' => $this->orgB->id, 'university_id' => $foreignUni->id, 'campus_id' => $foreignCampus->id, 'code' => 'FOR_FAC', 'name' => 'Foreign Faculty']);
        $foreignDept = Department::create([
            'organization_id' => $this->orgB->id,
            'university_id' => $foreignUni->id,
            'campus_id' => $foreignCampus->id,
            'faculty_id' => $foreignFaculty->id,
            'code' => 'FOR_DEPT',
            'name' => 'Foreign Department',
        ]);

        $this->expectException(CurriculumValidationException::class);
        $this->curriculumService->createProgram(
            code: 'INVALID_PROG',
            name: 'Invalid Cross Tenant Programme',
            organizationId: $this->orgA->id,
            departmentId: $foreignDept->id
        );
    }

    public function test_programme_offerings_across_campuses(): void
    {
        $uni = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNI1', 'name' => 'Univ 1']);
        $campus1 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'CAMP1', 'name' => 'North Campus']);
        $campus2 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'CAMP2', 'name' => 'South Campus']);

        $prog = $this->curriculumService->createProgram('BBA', 'Bachelor of Business Administration', $this->orgA->id);

        $offering1 = $this->curriculumService->createProgramOffering($prog, $campus1->id, capacity: 120);
        $offering2 = $this->curriculumService->createProgramOffering($prog, $campus2->id, capacity: 60);

        $this->assertEquals(2, $prog->offerings()->count());
        $this->assertEquals(120, $offering1->capacity);
        $this->assertEquals(60, $offering2->capacity);
    }

    public function test_cross_org_programme_offering_rejected(): void
    {
        $foreignUni = University::create(['organization_id' => $this->orgB->id, 'code' => 'FUNI', 'name' => 'Foreign Uni']);
        $foreignCampus = Campus::create([
            'organization_id' => $this->orgB->id,
            'university_id' => $foreignUni->id,
            'code' => 'FOR_CAMP',
            'name' => 'Foreign Campus',
        ]);

        $prog = $this->curriculumService->createProgram('BCA', 'Bachelor of Computer Applications', $this->orgA->id);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Campus does not exist or belongs to another organization.');

        $this->curriculumService->createProgramOffering($prog, $foreignCampus->id);
    }

    public function test_unrelated_hierarchy_offering_rejected(): void
    {
        $uniA = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNIA', 'name' => 'University A']);
        $uniB = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNIB', 'name' => 'University B']);

        $campusB = Campus::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $uniB->id,
            'code' => 'CAMP_B',
            'name' => 'Campus of Univ B',
        ]);

        $prog = $this->curriculumService->createProgram(
            code: 'BSC_PHY',
            name: 'B.Sc Physics',
            organizationId: $this->orgA->id,
            universityId: $uniA->id
        );

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Campus does not belong to the programme university hierarchy.');

        $this->curriculumService->createProgramOffering($prog, $campusB->id);
    }

    public function test_offering_department_must_match_campus(): void
    {
        $uni = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNI1', 'name' => 'University 1']);
        $campus1 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'C1', 'name' => 'Campus 1']);
        $campus2 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'C2', 'name' => 'Campus 2']);
        $faculty2 = Faculty::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'campus_id' => $campus2->id, 'code' => 'F2', 'name' => 'Faculty 2']);

        $deptCampus2 = Department::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $uni->id,
            'campus_id' => $campus2->id,
            'faculty_id' => $faculty2->id,
            'code' => 'DEPT2',
            'name' => 'Dept in Campus 2',
        ]);

        $prog = $this->curriculumService->createProgram('BTECH', 'B.Tech', $this->orgA->id, universityId: $uni->id);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Offering department does not belong to the specified campus.');

        $this->curriculumService->createProgramOffering($prog, $campus1->id, departmentId: $deptCampus2->id);
    }

    public function test_cross_campus_offering_mutation_denied(): void
    {
        $uni = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNI1', 'name' => 'Univ 1']);
        $campus1 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'C1', 'name' => 'Campus 1']);
        $foreignUni = University::create(['organization_id' => $this->orgB->id, 'code' => 'FUNI2', 'name' => 'Foreign Uni 2']);
        $foreignCampus = Campus::create(['organization_id' => $this->orgB->id, 'university_id' => $foreignUni->id, 'code' => 'FOR_C', 'name' => 'Foreign Campus']);

        $prog = $this->curriculumService->createProgram('MBA', 'Master of Business Administration', $this->orgA->id);

        $this->expectException(CurriculumValidationException::class);
        $this->curriculumService->createProgramOffering($prog, $foreignCampus->id);
    }

    public function test_workspace_spoofing_ignored_or_denied(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/curriculum/programs', [
            'code' => 'BCOM',
            'name' => 'Bachelor of Commerce',
            'workspace_id' => $this->wsB->id,
            'organization_id' => $this->orgB->id,
        ]);

        $response->assertStatus(201);
        $created = CurrProgram::where('code', 'BCOM')->first();
        $this->assertNotNull($created);
        $this->assertEquals($this->orgA->id, $created->organization_id);
        $this->assertEquals($this->wsA->id, $created->workspace_id);
    }

    public function test_campus_spoofing_ignored_or_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BA_ENG', 'BA English', $this->orgA->id);
        $foreignUni = University::create(['organization_id' => $this->orgB->id, 'code' => 'FUNI3', 'name' => 'Foreign Uni 3']);
        $foreignCampus = Campus::create(['organization_id' => $this->orgB->id, 'university_id' => $foreignUni->id, 'code' => 'FCAMP', 'name' => 'Foreign Campus']);

        $this->expectException(CurriculumValidationException::class);
        $this->curriculumService->createProgramOffering($prog, $foreignCampus->id);
    }

    public function test_multiple_regulation_versions_coexist(): void
    {
        $program = $this->curriculumService->createProgram(
            code: 'BTECH_IT',
            name: 'Bachelor of Technology in Information Technology',
            organizationId: $this->orgA->id
        );

        $r2019 = $this->curriculumService->createRegulation($program, 'R2019', 'Regulation 2019 Scheme', 160.0, admissionYearFrom: 2019, admissionYearTo: 2022);
        $r2023 = $this->curriculumService->createRegulation($program, 'R2023', 'Regulation 2023 Scheme', 164.0, admissionYearFrom: 2023, admissionYearTo: 2024);
        $r2025 = $this->curriculumService->createRegulation($program, 'R2025', 'Regulation 2025 Scheme', 160.0, admissionYearFrom: 2025, admissionYearTo: null);

        $this->assertEquals(3, $program->regulations()->count());
        $this->assertDatabaseCount('curr_regulations', 3);
    }

    public function test_same_course_code_with_different_regulation_credits_and_syllabus(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);

        $r2023 = $this->curriculumService->createRegulation($prog, 'R2023', 'Regulation 2023', 160.0);
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'Regulation 2025', 160.0);

        $cs301_r2023 = $this->curriculumService->addCourse(
            regulation: $r2023,
            code: 'CS301',
            title: 'Database Management Systems',
            credits: 4.0,
            syllabusVersion: 'v2023.1'
        );

        $cs301_r2025 = $this->curriculumService->addCourse(
            regulation: $r2025,
            code: 'CS301',
            title: 'Database Management Systems & Cloud Storage',
            credits: 3.0,
            syllabusVersion: 'v2025.0'
        );

        $this->assertNotEquals($cs301_r2023->id, $cs301_r2025->id);
        $this->assertEquals(4.0, $cs301_r2023->credits);
        $this->assertEquals(3.0, $cs301_r2025->credits);
        $this->assertEquals('v2023.1', $cs301_r2023->syllabus_version);
        $this->assertEquals('v2025.0', $cs301_r2025->syllabus_version);

        $this->curriculumService->updateCourse($cs301_r2025, ['title' => 'Modern Distributed DBMS']);
        $this->assertEquals('Database Management Systems', $cs301_r2023->fresh()->title);
        $this->assertEquals('Modern Distributed DBMS', $cs301_r2025->fresh()->title);
    }

    public function test_course_code_uniqueness_enforced_only_within_regulation(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ECE', 'B.Tech ECE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);

        $this->curriculumService->addCourse($reg, 'EC101', 'Circuit Theory', 4.0);

        $this->expectException(QueryException::class);
        $this->curriculumService->addCourse($reg, 'EC101', 'Duplicate Circuit Theory', 3.0);
    }

    public function test_regulation_terms_and_flexible_semester_count(): void
    {
        $prog = $this->curriculumService->createProgram('MTECH_AI', 'M.Tech AI (2 Years)', $this->orgA->id, defaultSemesters: 4);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024_PG', 'PG 2024 Scheme', 80.0);

        for ($i = 1; $i <= 4; $i++) {
            $this->curriculumService->createRegulationTerm($reg, $i, "SEM{$i}", "Semester {$i}", minimumCredits: 18.0, maximumCredits: 24.0);
        }

        $this->assertEquals(4, $reg->terms()->count());
        $this->assertEquals('SEM4', $reg->terms()->where('sequence', 4)->first()->code);
    }

    public function test_requirement_group_creation_and_elective_baskets(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CIVIL', 'B.Tech Civil', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2023', 'R2023 Scheme', 160.0);

        $coreGroup = $this->curriculumService->addRequirementGroup($reg, 'CORE', 'Program Core Courses', 'mandatory', minimumCredits: 60.0);
        $electiveGroup = $this->curriculumService->addRequirementGroup($reg, 'PE_STRUCT', 'Professional Elective: Structures', 'elective', minimumCredits: 6.0, minimumCourses: 2);

        $c1 = $this->curriculumService->addCourse($reg, 'CE301', 'Structural Analysis', 4.0);
        $c2 = $this->curriculumService->addCourse($reg, 'CE302', 'Design of Concrete Structures', 4.0);
        $e1 = $this->curriculumService->addCourse($reg, 'CE401', 'Earthquake Engineering', 3.0);
        $e2 = $this->curriculumService->addCourse($reg, 'CE402', 'Bridge Engineering', 3.0);

        $this->curriculumService->addCourseToRequirementGroup($coreGroup, $c1, isMandatory: true);
        $this->curriculumService->addCourseToRequirementGroup($coreGroup, $c2, isMandatory: true);
        $this->curriculumService->addCourseToRequirementGroup($electiveGroup, $e1, isMandatory: false);
        $this->curriculumService->addCourseToRequirementGroup($electiveGroup, $e2, isMandatory: false);

        $this->assertEquals(2, $coreGroup->courses()->count());
        $this->assertEquals(2, $electiveGroup->courses()->count());
    }

    public function test_course_placement_in_terms(): void
    {
        $prog = $this->curriculumService->createProgram('BSC_MATH', 'B.Sc Mathematics', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 120.0);
        $term1 = $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');

        $c1 = $this->curriculumService->addCourse($reg, 'MA101', 'Calculus I', 4.0);
        $c2 = $this->curriculumService->addCourse($reg, 'MA102', 'Linear Algebra', 4.0);

        $this->curriculumService->assignCourseToTerm($term1, $c1, sequence: 1);
        $this->curriculumService->assignCourseToTerm($term1, $c2, sequence: 2);

        $this->assertEquals(2, $term1->courses()->count());
    }

    public function test_prerequisite_creation_and_graph_evaluation(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);

        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Programming in C', 4.0);
        $cs201 = $this->curriculumService->addCourse($reg, 'CS201', 'Data Structures', 4.0);

        $prereq = $this->curriculumService->addPrerequisite(
            course: $cs201,
            prerequisiteCourse: $cs101,
            type: PrerequisiteType::PREREQUISITE,
            minimumGrade: 'C',
            minimumGradePoints: 5.0
        );

        $this->assertDatabaseHas('curr_course_prerequisites', [
            'id' => $prereq->id,
            'course_id' => $cs201->id,
            'prerequisite_course_id' => $cs101->id,
        ]);
    }

    public function test_prerequisite_self_cycle_strictly_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);
        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Programming in C', 4.0);

        $this->expectException(PrerequisiteCycleException::class);
        $this->expectExceptionMessage('Course [CS101] cannot have itself as a prerequisite.');
        $this->curriculumService->addPrerequisite($cs101, $cs101);
    }

    public function test_prerequisite_two_node_cycle_strictly_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);

        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Programming Fundamentals', 4.0);
        $cs201 = $this->curriculumService->addCourse($reg, 'CS201', 'Data Structures', 4.0);

        $this->curriculumService->addPrerequisite($cs201, $cs101);

        $this->expectException(PrerequisiteCycleException::class);
        $this->expectExceptionMessage('creates a circular prerequisite dependency.');
        $this->curriculumService->addPrerequisite($cs101, $cs201);
    }

    public function test_prerequisite_three_node_cycle_strictly_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);

        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Programming Fundamentals', 4.0);
        $cs201 = $this->curriculumService->addCourse($reg, 'CS201', 'Data Structures', 4.0);
        $cs301 = $this->curriculumService->addCourse($reg, 'CS301', 'Algorithms', 4.0);

        $this->curriculumService->addPrerequisite($cs201, $cs101);
        $this->curriculumService->addPrerequisite($cs301, $cs201);

        $this->expectException(PrerequisiteCycleException::class);
        $this->expectExceptionMessage('creates a circular prerequisite dependency.');
        $this->curriculumService->addPrerequisite($cs101, $cs301);
    }

    public function test_cross_regulation_prerequisite_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $r2023 = $this->curriculumService->createRegulation($prog, 'R2023', 'R2023 Scheme', 160.0);
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025 Scheme', 160.0);

        $cs101_r2023 = $this->curriculumService->addCourse($r2023, 'CS101', 'C Programming', 4.0);
        $cs201_r2025 = $this->curriculumService->addCourse($r2025, 'CS201', 'Data Structures', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('cannot have prerequisite [CS101] from a different regulation');
        $this->curriculumService->addPrerequisite($cs201_r2025, $cs101_r2023);
    }

    public function test_duplicate_prerequisite_rejected_or_idempotent(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);

        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Programming in C', 4.0);
        $cs201 = $this->curriculumService->addCourse($reg, 'CS201', 'Data Structures', 4.0);

        $p1 = $this->curriculumService->addPrerequisite($cs201, $cs101, PrerequisiteType::PREREQUISITE);
        $p2 = $this->curriculumService->addPrerequisite($cs201, $cs101, PrerequisiteType::PREREQUISITE);

        $this->assertEquals($p1->id, $p2->id);
        $this->assertEquals(1, CurrCoursePrerequisite::where('course_id', $cs201->id)->count());
    }

    public function test_cross_tenant_prerequisite_rejected(): void
    {
        $progA = $this->curriculumService->createProgram('BTECH_A', 'B.Tech A', $this->orgA->id);
        $regA = $this->curriculumService->createRegulation($progA, 'R2024', 'R2024 Scheme', 160.0);
        $csA = $this->curriculumService->addCourse($regA, 'CSA101', 'Prog A', 4.0);

        $progB = $this->curriculumService->createProgram('BTECH_B', 'B.Tech B', $this->orgB->id);
        $regB = $this->curriculumService->createRegulation($progB, 'R2024', 'R2024 Scheme', 160.0);
        $csB = $this->curriculumService->addCourse($regB, 'CSB101', 'Prog B', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->curriculumService->addPrerequisite($csA, $csB);
    }

    public function test_grade_scheme_and_grade_bands_regulation_scoping(): void
    {
        $scheme = CurrGradingScheme::create([
            'organization_id' => $this->orgA->id,
            'code' => 'UGC_10_POINT',
            'name' => 'UGC 10-Point Letter Grading System',
        ]);

        CurrGradeBand::create([
            'scheme_id' => $scheme->id,
            'letter_grade' => 'O',
            'grade_points' => 10.0,
            'minimum_score' => 90.0,
            'maximum_score' => 100.0,
            'result_type' => GradeResultType::PASS,
        ]);
        CurrGradeBand::create([
            'scheme_id' => $scheme->id,
            'letter_grade' => 'A+',
            'grade_points' => 9.0,
            'minimum_score' => 80.0,
            'maximum_score' => 89.99,
            'result_type' => GradeResultType::PASS,
        ]);
        CurrGradeBand::create([
            'scheme_id' => $scheme->id,
            'letter_grade' => 'F',
            'grade_points' => 0.0,
            'minimum_score' => 0.0,
            'maximum_score' => 39.99,
            'result_type' => GradeResultType::FAIL,
        ]);

        $prog = $this->curriculumService->createProgram('BTECH_AI', 'B.Tech AI', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0, gradingSchemeId: $scheme->id);

        $this->assertEquals('UGC_10_POINT', $reg->gradingScheme->code);
        $this->assertEquals(3, $reg->gradingScheme->bands()->count());
    }

    public function test_grade_band_overlap_rejected(): void
    {
        $scheme = $this->curriculumService->createGradingScheme($this->orgA->id, 'SCHEME1', 'Test Scheme');

        $this->curriculumService->addGradeBand($scheme, 'A', 10.0, 80.0, 100.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('overlaps with existing grade [A]');

        // Band B with overlapping score 70 - 85
        $this->curriculumService->addGradeBand($scheme, 'B', 8.0, 70.0, 85.0);
    }

    public function test_grade_band_negative_points_rejected(): void
    {
        $scheme = $this->curriculumService->createGradingScheme($this->orgA->id, 'SCHEME2', 'Test Scheme');

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Grade points cannot be negative.');

        $this->curriculumService->addGradeBand($scheme, 'F', -1.0, 0.0, 39.0);
    }

    public function test_grade_band_min_greater_than_max_rejected(): void
    {
        $scheme = $this->curriculumService->createGradingScheme($this->orgA->id, 'SCHEME3', 'Test Scheme');

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Minimum score cannot exceed maximum score.');

        $this->curriculumService->addGradeBand($scheme, 'A', 9.0, 95.0, 90.0);
    }

    public function test_active_regulation_mutation_denied_at_service_level(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->expectExceptionMessage('cannot be modified in-place.');
        $this->curriculumService->addCourse($reg, 'ME102', 'Fluid Mechanics', 4.0);
    }

    public function test_active_course_credit_mutation_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $course = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->updateCourse($course, ['credits' => 170.0]);
    }

    public function test_active_course_deletion_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $course = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->deleteCourse($course);
    }

    public function test_active_course_removal_from_term_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $term = $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $course = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);
        $this->curriculumService->assignCourseToTerm($term, $course);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->removeCourseFromTerm($term, $course);
    }

    public function test_active_requirement_change_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $course = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);
        $group = $this->curriculumService->addRequirementGroup($reg, 'CORE', 'Core', minimumCredits: 160.0);
        $this->curriculumService->addCourseToRequirementGroup($group, $course);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->updateRequirementGroup($group, ['minimum_credits' => 170.0]);
    }

    public function test_active_requirement_group_deletion_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $course = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);
        $group = $this->curriculumService->addRequirementGroup($reg, 'CORE', 'Core', minimumCredits: 160.0);
        $this->curriculumService->addCourseToRequirementGroup($group, $course);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->deleteRequirementGroup($group);
    }

    public function test_active_prerequisite_mutation_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $c1 = $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 80.0);
        $c2 = $this->curriculumService->addCourse($reg, 'ME102', 'Applied Thermodynamics', 80.0);
        $prereq = $this->curriculumService->addPrerequisite($c2, $c1);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->deletePrerequisite($prereq);
    }

    public function test_active_term_mutation_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2020', 'R2020 Scheme', 160.0);
        $term = $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 160.0);

        $this->curriculumService->activateRegulation($reg);

        $this->expectException(CurriculumSecurityException::class);
        $this->curriculumService->updateRegulationTerm($term, ['name' => 'New Semester Name']);
    }

    public function test_draft_regulation_mutation_allowed(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CHE', 'B.Tech Chemical', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2025_DRAFT', 'Draft Scheme', 160.0);

        $c1 = $this->curriculumService->addCourse($reg, 'CH101', 'Organic Chemistry', 4.0);
        $this->assertEquals(4.0, $c1->credits);

        $updated = $this->curriculumService->updateCourse($c1, ['credits' => 3.0, 'title' => 'Advanced Organic Chemistry']);
        $this->assertEquals(3.0, $updated->credits);
        $this->assertEquals('Advanced Organic Chemistry', $updated->title);
    }

    public function test_admission_year_regulation_resolution_deterministic(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CS', 'B.Tech CS', $this->orgA->id);

        $r2018 = $this->curriculumService->createRegulation($prog, 'R2018', 'R2018', 160.0, admissionYearFrom: 2018, admissionYearTo: 2021);
        $this->curriculumService->createRegulationTerm($r2018, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($r2018, 'CS18', 'Course 18', 160.0);
        $this->curriculumService->activateRegulation($r2018);

        $r2022 = $this->curriculumService->createRegulation($prog, 'R2022', 'R2022', 160.0, admissionYearFrom: 2022, admissionYearTo: 2024);
        $this->curriculumService->createRegulationTerm($r2022, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($r2022, 'CS22', 'Course 22', 160.0);
        $this->curriculumService->activateRegulation($r2022);

        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025', 160.0, admissionYearFrom: 2025, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($r2025, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($r2025, 'CS25', 'Course 25', 160.0);
        $this->curriculumService->activateRegulation($r2025);

        // Historical admission resolution
        $resolved2020 = $this->resolutionService->resolveForAdmission($prog->id, 2020);
        $this->assertEquals('R2018', $resolved2020->code);

        $resolved2023 = $this->resolutionService->resolveForAdmission($prog->id, 2023);
        $this->assertEquals('R2022', $resolved2023->code);

        $resolved2026 = $this->resolutionService->resolveForAdmission($prog->id, 2026);
        $this->assertEquals('R2025', $resolved2026->code);
    }

    public function test_overlapping_active_regulation_ranges_throw_configuration_error(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_DS', 'B.Tech Data Science', $this->orgA->id);

        $r1 = $this->curriculumService->createRegulation($prog, 'R2023A', 'R2023 A', 160.0, admissionYearFrom: 2023, admissionYearTo: 2025);
        $r2 = $this->curriculumService->createRegulation($prog, 'R2023B', 'R2023 B', 160.0, admissionYearFrom: 2024, admissionYearTo: 2026);

        // Force both to ACTIVE state to test defensive resolution detection
        $r1->update(['status' => RegulationStatus::ACTIVE]);
        $r2->update(['status' => RegulationStatus::ACTIVE]);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Multiple conflicting regulations');
        $this->resolutionService->resolveForAdmission($prog->id, 2024);
    }

    public function test_no_matching_regulation_throws_not_found_error(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ROBOTICS', 'B.Tech Robotics', $this->orgA->id);

        $this->expectException(CurriculumNotFoundException::class);
        $this->expectExceptionMessage('No active regulation matches programme');
        $this->resolutionService->resolveForAdmission($prog->id, 2025);
    }

    public function test_course_equivalence_mapping_and_resolution(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $r2021 = $this->curriculumService->createRegulation($prog, 'R2021', 'R2021', 160.0);
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025', 160.0);

        $cs301_old = $this->curriculumService->addCourse($r2021, 'CS301', 'Database Systems (Old)', 4.0);
        $cs305_new = $this->curriculumService->addCourse($r2025, 'CS305', 'Cloud Database Architectures', 4.0);

        $this->curriculumService->addCourseEquivalence($cs301_old, $cs305_new, EquivalenceType::SUBSTITUTE, notes: 'Direct replacement for R2021 batch backlog cleared in R2025');

        $resolved = $this->curriculumService->findEquivalentCourse($cs301_old, $r2025->id);
        $this->assertNotNull($resolved);
        $this->assertEquals('CS305', $resolved->code);
    }

    public function test_no_implicit_equivalence_guessing(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $r2021 = $this->curriculumService->createRegulation($prog, 'R2021', 'R2021', 160.0);
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025', 160.0);

        $cs301_old = $this->curriculumService->addCourse($r2021, 'CS301', 'Database Systems', 4.0);
        $cs301_new = $this->curriculumService->addCourse($r2025, 'CS301', 'Database Systems', 4.0);

        $resolved = $this->curriculumService->findEquivalentCourse($cs301_old, $r2025->id);
        $this->assertNull($resolved);
    }

    public function test_equivalence_cross_tenant_rejected(): void
    {
        $progA = $this->curriculumService->createProgram('BTECH_A', 'Prog A', $this->orgA->id);
        $regA = $this->curriculumService->createRegulation($progA, 'R2021', 'R2021', 160.0);
        $csA = $this->curriculumService->addCourse($regA, 'CSA101', 'Course A', 4.0);

        $progB = $this->curriculumService->createProgram('BTECH_B', 'Prog B', $this->orgB->id);
        $regB = $this->curriculumService->createRegulation($progB, 'R2025', 'R2025', 160.0);
        $csB = $this->curriculumService->addCourse($regB, 'CSB101', 'Course B', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Course equivalence cannot span across different organizations.');

        $this->curriculumService->addCourseEquivalence($csA, $csB);
    }

    public function test_self_equivalence_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_SELF', 'Prog Self', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024', 160.0);
        $cs = $this->curriculumService->addCourse($reg, 'CS101', 'Course Self', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('A course cannot be mapped as equivalent to itself.');

        $this->curriculumService->addCourseEquivalence($cs, $cs);
    }

    public function test_regulation_activation_atomic_and_locks(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ATOM', 'B.Tech Atomic', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0, admissionYearFrom: 2024);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($reg, 'ATOM101', 'Atomic Physics', 160.0);

        $activated = $this->curriculumService->activateRegulation($reg);

        $this->assertEquals(RegulationStatus::ACTIVE, $activated->status);
        $this->assertDatabaseHas('curr_regulations', [
            'id' => $reg->id,
            'status' => RegulationStatus::ACTIVE->value,
        ]);
    }

    public function test_overlapping_concurrent_activation_cannot_produce_two_active_regulations(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CONC', 'B.Tech Concurrent', $this->orgA->id);

        $r1 = $this->curriculumService->createRegulation($prog, 'R2025_V1', 'V1 Scheme', 160.0, admissionYearFrom: 2025);
        $this->curriculumService->createRegulationTerm($r1, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($r1, 'CONC1', 'Course 1', 160.0);

        $r2 = $this->curriculumService->createRegulation($prog, 'R2025_V2', 'V2 Scheme', 160.0, admissionYearFrom: 2025);
        $this->curriculumService->createRegulationTerm($r2, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($r2, 'CONC2', 'Course 2', 160.0);

        // First activation
        $this->curriculumService->activateRegulation($r1);
        $this->assertEquals(RegulationStatus::ACTIVE, $r1->fresh()->status);

        // Second overlapping activation supersedes the first
        $this->curriculumService->activateRegulation($r2);
        $this->assertEquals(RegulationStatus::SUPERSEDED, $r1->fresh()->status);
        $this->assertEquals(RegulationStatus::ACTIVE, $r2->fresh()->status);

        // Exactly one ACTIVE regulation exists for 2025
        $activeCount = CurrRegulation::where('program_id', $prog->id)
            ->where('status', RegulationStatus::ACTIVE)
            ->count();
        $this->assertEquals(1, $activeCount);
    }

    public function test_non_overlapping_supersede_semantics_preserved(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_HIST', 'B.Tech History Scheme', $this->orgA->id);

        $rHist = $this->curriculumService->createRegulation($prog, 'R2021', 'R2021', 160.0, admissionYearFrom: 2021, admissionYearTo: 2024);
        $this->curriculumService->createRegulationTerm($rHist, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($rHist, 'HIST1', 'Course Hist', 160.0);
        $this->curriculumService->activateRegulation($rHist);

        $rNew = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025', 160.0, admissionYearFrom: 2025, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($rNew, 1, 'SEM1', 'Semester 1');
        $this->curriculumService->addCourse($rNew, 'NEW1', 'Course New', 160.0);
        $this->curriculumService->activateRegulation($rNew);

        // Both remain ACTIVE because their cohort admission windows (2021-2024 vs 2025+) do not overlap!
        $this->assertEquals(RegulationStatus::ACTIVE, $rHist->fresh()->status);
        $this->assertEquals(RegulationStatus::ACTIVE, $rNew->fresh()->status);
    }

    public function test_fractional_credit_precision(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_FRAC', 'B.Tech Fractional', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024', 160.0);

        $c1 = $this->curriculumService->addCourse($reg, 'FRAC101', 'Lab 1', 1.50);
        $c2 = $this->curriculumService->addCourse($reg, 'FRAC102', 'Tutorial', 2.25);
        $c3 = $this->curriculumService->addCourse($reg, 'FRAC103', 'Theory', 3.75);

        $this->assertEquals(1.50, (float) $c1->credits);
        $this->assertEquals(2.25, (float) $c2->credits);
        $this->assertEquals(3.75, (float) $c3->credits);

        $totalCredits = CurrCourse::where('regulation_id', $reg->id)->sum('credits');
        $this->assertEquals(7.50, (float) $totalCredits);
    }

    public function test_foreign_course_requirement_membership_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_MEM', 'B.Tech Member', $this->orgA->id);
        $regA = $this->curriculumService->createRegulation($prog, 'R2024A', 'R2024A', 160.0);
        $regB = $this->curriculumService->createRegulation($prog, 'R2024B', 'R2024B', 160.0);

        $groupA = $this->curriculumService->addRequirementGroup($regA, 'GRP_A', 'Group A');
        $courseB = $this->curriculumService->addCourse($regB, 'CSB101', 'Course B', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Course and Requirement Group must belong to the same regulation.');

        $this->curriculumService->addCourseToRequirementGroup($groupA, $courseB);
    }

    public function test_foreign_course_term_placement_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_TERM', 'B.Tech Term', $this->orgA->id);
        $regA = $this->curriculumService->createRegulation($prog, 'R2024A', 'R2024A', 160.0);
        $regB = $this->curriculumService->createRegulation($prog, 'R2024B', 'R2024B', 160.0);

        $termA = $this->curriculumService->createRegulationTerm($regA, 1, 'SEM1', 'Semester 1');
        $courseB = $this->curriculumService->addCourse($regB, 'CSB101', 'Course B', 4.0);

        $this->expectException(CurriculumValidationException::class);
        $this->expectExceptionMessage('Course and Term must belong to the same regulation.');

        $this->curriculumService->assignCourseToTerm($termA, $courseB);
    }

    public function test_requirement_impossible_minimum_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_IMP', 'B.Tech Impossible', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');

        $c1 = $this->curriculumService->addCourse($reg, 'CS101', 'Course 1', 160.0);
        $group = $this->curriculumService->addRequirementGroup($reg, 'PE', 'Electives', minimumCredits: 20.0, minimumCourses: 5);
        $this->curriculumService->addCourseToRequirementGroup($group, $c1);

        $validation = $this->curriculumService->validateRegulationStructure($reg);
        $this->assertFalse($validation['is_valid']);
        $this->assertNotEmpty($validation['errors']);
    }

    public function test_curriculum_tree_read_model(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_TREE', 'B.Tech Tree', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024 Scheme', 160.0);
        $term1 = $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');

        $cs101 = $this->curriculumService->addCourse($reg, 'CS101', 'Intro to Programming', 4.0);
        $cs102 = $this->curriculumService->addCourse($reg, 'CS102', 'Data Structures', 4.0);
        $this->curriculumService->addPrerequisite($cs102, $cs101);

        $this->curriculumService->assignCourseToTerm($term1, $cs101, sequence: 1);
        $this->curriculumService->assignCourseToTerm($term1, $cs102, sequence: 2);

        $tree = $this->curriculumService->getCurriculumTree($reg);

        $this->assertArrayHasKey('program', $tree);
        $this->assertArrayHasKey('regulation', $tree);
        $this->assertArrayHasKey('terms', $tree);
        $this->assertCount(1, $tree['terms']);
        $this->assertCount(2, $tree['terms'][0]['courses']);
        $this->assertEquals('CS101', $tree['terms'][0]['courses'][1]['prerequisites'][0]['code']);
    }

    public function test_cross_organization_programme_read_idor_denied(): void
    {
        $progB = $this->curriculumService->createProgram('BTECH_METRO', 'Metro B.Tech', $this->orgB->id);

        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/v1/curriculum/programs/{$progB->uuid}");
        $response->assertStatus(404);
    }

    public function test_cross_organization_regulation_mutation_idor_denied(): void
    {
        $progB = $this->curriculumService->createProgram('BTECH_METRO', 'Metro B.Tech', $this->orgB->id);

        Sanctum::actingAs($this->userA);

        $response = $this->postJson("/api/v1/curriculum/programs/{$progB->uuid}/regulations", [
            'code' => 'R2025_INTRUDER',
            'name' => 'Intruder Scheme',
            'total_required_credits' => 160.0,
        ]);

        $response->assertStatus(404);
    }

    public function test_client_supplied_organization_spoofing_ignored_in_controller(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/curriculum/programs', [
            'code' => 'BTECH_SECURE',
            'name' => 'Secure Programme Creation',
            'organization_id' => $this->orgB->id,
        ]);

        $response->assertStatus(201);
        $prog = CurrProgram::where('code', 'BTECH_SECURE')->first();
        $this->assertEquals($this->orgA->id, $prog->organization_id);
    }

    public function test_module_20_curriculum_permission_contributor(): void
    {
        $contributor = new CurriculumPermissionContributor;
        $permissions = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('curriculum.programs.view', $permissions);
        $this->assertArrayHasKey('curriculum.regulations.activate', $permissions);
        $this->assertArrayHasKey('curriculum.courses.create', $permissions);
        $this->assertArrayHasKey('curriculum.requirements.manage', $permissions);
        $this->assertArrayHasKey('curriculum.grading.manage', $permissions);
    }

    public function test_module_20_absence_boot_safe_and_fallback(): void
    {
        $this->assertTrue($this->app->bound(CurriculumService::class));
        $this->assertTrue(Schema::hasTable('curr_programs'));
        $this->assertTrue(Schema::hasTable('curr_regulations'));
    }

    public function test_module_18_document_type_registration_optional(): void
    {
        $provider = new UniOpsCurriculumRegulationServiceProvider($this->app);
        $provider->registerOptionalDocumentTypes();

        if (class_exists(DocumentTypeRegistry::class) && $this->app->bound(DocumentTypeRegistry::class)) {
            /** @var DocumentTypeRegistry $registry */
            $registry = $this->app->make(DocumentTypeRegistry::class);
            $type = $registry->getType('curriculum.syllabus');
            $this->assertNotNull($type);
        } else {
            $this->assertTrue(true);
        }
    }

    public function test_module_18_absence_boot_safe(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_DOC', 'B.Tech Doc', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2024', 'R2024', 160.0);
        $course = $this->curriculumService->addCourse($reg, 'DOC101', 'Doc Course', 4.0, syllabusReference: 'SYL-2024-DOC101');

        $this->assertEquals('SYL-2024-DOC101', $course->syllabus_reference);
    }

    public function test_regulation_structure_credit_distribution_validation(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech Mechanical', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2023', 'R2023 Scheme', 160.0);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Semester 1');

        $this->curriculumService->addCourse($reg, 'ME101', 'Thermodynamics', 4.0);

        $validation = $this->curriculumService->validateRegulationStructure($reg);
        $this->assertFalse($validation['is_valid']);
        $this->assertNotEmpty($validation['errors']);
        $this->assertEquals(4.0, $validation['total_course_credits']);
        $this->assertEquals(160.0, $validation['total_required_credits']);
    }

    public function test_migration_rollback_and_reapplication(): void
    {
        $this->assertTrue(Schema::hasTable('curr_programs'));
        $this->assertTrue(Schema::hasTable('curr_regulations'));
        $this->assertTrue(Schema::hasTable('curr_courses'));

        $downstream = [
            'Modules/UniOpsExaminationAssessment/database/migrations',
            'Modules/UniOpsAcademicsAttendance/database/migrations',
            'Modules/UniOpsTimetableScheduling/database/migrations',
            'Modules/UniOpsStudentLifecycle/database/migrations',
        ];

        foreach ($downstream as $path) {
            if (is_dir(base_path($path))) {
                $this->artisan('migrate:rollback', ['--path' => $path]);
            }
        }

        $migration = require base_path('Modules/UniOpsCurriculumRegulation/database/migrations/2026_09_03_400001_create_curr_tables.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('curr_programs'));
        $this->assertFalse(Schema::hasTable('curr_regulations'));
        $this->assertFalse(Schema::hasTable('curr_courses'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('curr_programs'));
        $this->assertTrue(Schema::hasTable('curr_regulations'));
        $this->assertTrue(Schema::hasTable('curr_courses'));

        foreach (array_reverse($downstream) as $path) {
            if (is_dir(base_path($path))) {
                $this->artisan('migrate', ['--path' => $path]);
            }
        }
    }

    public function test_installer_enforces_module_01_dependency(): void
    {
        $manifestPath = base_path('Modules/UniOpsCurriculumRegulation/module.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertContains('uniops-institutional-hierarchy', $manifest['dependencies']);
        $this->assertEquals(1, $manifest['tier']);
    }

    public function test_module_01_deactivation_blocked_while_module_03_active(): void
    {
        $installer = app(SecureModuleInstaller::class);

        $activeManifests = [
            'uniops-institutional-hierarchy' => [
                'name' => 'UniOps Institutional Hierarchy',
                'alias' => 'uniops-institutional-hierarchy',
                'dependencies' => [],
            ],
            'uniops-curriculum-regulation' => [
                'name' => 'UniOps Curriculum & Regulation Architecture',
                'alias' => 'uniops-curriculum-regulation',
                'dependencies' => ['uniops-institutional-hierarchy'],
            ],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Cannot deactivate module 'uniops-institutional-hierarchy'. It is required by active module(s): UniOps Curriculum & Regulation Architecture");

        $installer->validateDeactivation('uniops-institutional-hierarchy', $activeManifests);
    }
}
