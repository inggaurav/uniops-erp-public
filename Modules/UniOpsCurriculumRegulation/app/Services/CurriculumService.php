<?php

namespace Modules\UniOpsCurriculumRegulation\Services;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsCurriculumRegulation\Enums\CourseType;
use Modules\UniOpsCurriculumRegulation\Enums\EquivalenceType;
use Modules\UniOpsCurriculumRegulation\Enums\GradeResultType;
use Modules\UniOpsCurriculumRegulation\Enums\PrerequisiteType;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumNotFoundException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumSecurityException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourseEquivalence;
use Modules\UniOpsCurriculumRegulation\Models\CurrCoursePrerequisite;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradeBand;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsCurriculumRegulation\Models\CurrRequirementGroup;
use Modules\UniOpsCurriculumRegulation\Models\CurrRequirementGroupCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrTermCourse;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;

class CurriculumService
{
    public function __construct(
        protected PrerequisiteGraphValidator $prerequisiteValidator,
        protected RegulationResolutionService $resolutionService
    ) {}

    /**
     * Create an academic programme within trusted institutional hierarchy.
     */
    public function createProgram(
        string $code,
        string $name,
        int $organizationId,
        ?int $workspaceId = null,
        ?int $universityId = null,
        ?int $facultyId = null,
        ?int $departmentId = null,
        ?string $shortName = null,
        string $awardType = 'bachelor',
        string $level = 'undergraduate',
        int $durationValue = 4,
        string $durationUnit = 'years',
        int $defaultSemesters = 8,
        ?float $totalRequiredCredits = null,
        array $metadata = []
    ): CurrProgram {
        // Validate institutional hierarchy relationships if models exist
        $this->validateInstitutionalHierarchy($organizationId, $universityId, $facultyId, $departmentId);

        return CurrProgram::create([
            'organization_id' => $organizationId,
            'workspace_id' => $workspaceId,
            'university_id' => $universityId,
            'faculty_id' => $facultyId,
            'department_id' => $departmentId,
            'code' => $code,
            'name' => $name,
            'short_name' => $shortName,
            'award_type' => $awardType,
            'level' => $level,
            'duration_value' => $durationValue,
            'duration_unit' => $durationUnit,
            'default_semesters' => $defaultSemesters,
            'total_required_credits' => $totalRequiredCredits,
            'status' => 'active',
            'metadata' => $metadata,
        ]);
    }

    /**
     * Offer a programme at a specific campus with hierarchy integrity.
     */
    public function createProgramOffering(
        CurrProgram $program,
        int $campusId,
        ?int $departmentId = null,
        ?int $capacity = null,
        array $metadata = []
    ): CurrProgramOffering {
        if (class_exists(Campus::class)) {
            $campus = Campus::find($campusId);
            if (! $campus || (int) $campus->organization_id !== (int) $program->organization_id) {
                throw new CurriculumValidationException('Campus does not exist or belongs to another organization.');
            }

            // University boundary check if both programme and campus declare university
            if ($program->university_id !== null && $campus->university_id !== null && (int) $program->university_id !== (int) $campus->university_id) {
                throw new CurriculumValidationException('Campus does not belong to the programme university hierarchy.');
            }
        }

        if ($departmentId !== null && class_exists(Department::class)) {
            $dept = Department::find($departmentId);
            if (! $dept || (int) $dept->organization_id !== (int) $program->organization_id) {
                throw new CurriculumValidationException('Offering department belongs to another organization.');
            }
            if ($dept->campus_id !== null && (int) $dept->campus_id !== (int) $campusId) {
                throw new CurriculumValidationException('Offering department does not belong to the specified campus.');
            }
        }

        return CurrProgramOffering::create([
            'organization_id' => $program->organization_id,
            'workspace_id' => $program->workspace_id,
            'program_id' => $program->id,
            'campus_id' => $campusId,
            'department_id' => $departmentId,
            'capacity' => $capacity,
            'status' => 'active',
            'metadata' => $metadata,
        ]);
    }

    /**
     * Create a regulation / scheme under an academic programme.
     */
    public function createRegulation(
        CurrProgram $program,
        string $code,
        string $name,
        float $totalRequiredCredits,
        ?int $gradingSchemeId = null,
        ?int $catalogYear = null,
        ?int $admissionYearFrom = null,
        ?int $admissionYearTo = null,
        ?DateTimeInterface $effectiveFrom = null,
        ?DateTimeInterface $effectiveUntil = null,
        array $metadata = []
    ): CurrRegulation {
        if ($admissionYearFrom !== null && $admissionYearTo !== null && $admissionYearFrom > $admissionYearTo) {
            throw new CurriculumValidationException('Admission start year cannot exceed admission end year.');
        }

        return CurrRegulation::create([
            'organization_id' => $program->organization_id,
            'workspace_id' => $program->workspace_id,
            'program_id' => $program->id,
            'grading_scheme_id' => $gradingSchemeId,
            'code' => $code,
            'name' => $name,
            'total_required_credits' => $totalRequiredCredits,
            'catalog_year' => $catalogYear,
            'admission_year_from' => $admissionYearFrom,
            'admission_year_to' => $admissionYearTo,
            'effective_from' => $effectiveFrom,
            'effective_until' => $effectiveUntil,
            'status' => RegulationStatus::DRAFT,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Create a curricular term (e.g. Semester 1).
     */
    public function createRegulationTerm(
        CurrRegulation $regulation,
        int $sequence,
        string $code,
        string $name,
        string $termType = 'semester',
        float $minimumCredits = 0.0,
        ?float $maximumCredits = null,
        array $metadata = []
    ): CurrRegulationTerm {
        $this->assertRegulationEditable($regulation);

        if ($maximumCredits !== null && $minimumCredits > $maximumCredits) {
            throw new CurriculumValidationException('Term minimum credits cannot exceed maximum credits.');
        }

        return CurrRegulationTerm::create([
            'regulation_id' => $regulation->id,
            'sequence' => $sequence,
            'code' => $code,
            'name' => $name,
            'term_type' => $termType,
            'minimum_credits' => $minimumCredits,
            'maximum_credits' => $maximumCredits,
            'metadata' => $metadata,
        ]);
    }

    public function updateRegulationTerm(CurrRegulationTerm $term, array $attributes): CurrRegulationTerm
    {
        $this->assertRegulationEditable($term->regulation()->first());
        $term->update($attributes);

        return $term->fresh();
    }

    public function deleteRegulationTerm(CurrRegulationTerm $term): void
    {
        $this->assertRegulationEditable($term->regulation()->first());
        $term->delete();
    }

    /**
     * Add a regulation-scoped course.
     */
    public function addCourse(
        CurrRegulation $regulation,
        string $code,
        string $title,
        float $credits,
        CourseType|string $courseType = CourseType::CORE,
        float $lectureHours = 0.0,
        float $tutorialHours = 0.0,
        float $practicalHours = 0.0,
        float $selfStudyHours = 0.0,
        ?string $shortTitle = null,
        ?string $syllabusVersion = null,
        ?string $syllabusReference = null,
        ?int $syllabusDocumentId = null,
        array $metadata = []
    ): CurrCourse {
        $this->assertRegulationEditable($regulation);

        if ($credits < 0) {
            throw new CurriculumValidationException('Course credits cannot be negative.');
        }

        $typeVal = $courseType instanceof CourseType ? $courseType : CourseType::from($courseType);

        return CurrCourse::create([
            'regulation_id' => $regulation->id,
            'code' => $code,
            'title' => $title,
            'short_title' => $shortTitle,
            'course_type' => $typeVal,
            'credits' => $credits,
            'lecture_hours' => $lectureHours,
            'tutorial_hours' => $tutorialHours,
            'practical_hours' => $practicalHours,
            'self_study_hours' => $selfStudyHours,
            'syllabus_version' => $syllabusVersion,
            'syllabus_reference' => $syllabusReference,
            'syllabus_document_id' => $syllabusDocumentId,
            'is_active' => true,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Update a regulation-scoped course (protected against active regulation mutation).
     */
    public function updateCourse(CurrCourse $course, array $attributes): CurrCourse
    {
        $this->assertRegulationEditable($course->regulation()->first());

        if (isset($attributes['credits']) && (float) $attributes['credits'] < 0) {
            throw new CurriculumValidationException('Course credits cannot be negative.');
        }

        $course->update($attributes);

        return $course->fresh();
    }

    public function deleteCourse(CurrCourse $course): void
    {
        $this->assertRegulationEditable($course->regulation()->first());
        $course->delete();
    }

    /**
     * Add a requirement basket group (e.g. Program Core, Elective Basket).
     */
    public function addRequirementGroup(
        CurrRegulation $regulation,
        string $code,
        string $name,
        string $type = 'mandatory',
        float $minimumCredits = 0.0,
        ?float $maximumCredits = null,
        ?int $minimumCourses = null,
        ?int $maximumCourses = null,
        ?string $selectionRule = null,
        array $metadata = []
    ): CurrRequirementGroup {
        $this->assertRegulationEditable($regulation);

        if ($maximumCredits !== null && $minimumCredits > $maximumCredits) {
            throw new CurriculumValidationException('Group minimum credits cannot exceed maximum credits.');
        }

        return CurrRequirementGroup::create([
            'regulation_id' => $regulation->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'minimum_credits' => $minimumCredits,
            'maximum_credits' => $maximumCredits,
            'minimum_courses' => $minimumCourses,
            'maximum_courses' => $maximumCourses,
            'selection_rule' => $selectionRule,
            'metadata' => $metadata,
        ]);
    }

    public function updateRequirementGroup(CurrRequirementGroup $group, array $attributes): CurrRequirementGroup
    {
        $this->assertRegulationEditable($group->regulation()->first());
        $group->update($attributes);

        return $group->fresh();
    }

    public function deleteRequirementGroup(CurrRequirementGroup $group): void
    {
        $this->assertRegulationEditable($group->regulation()->first());
        $group->delete();
    }

    /**
     * Attach a course to a requirement group.
     */
    public function addCourseToRequirementGroup(
        CurrRequirementGroup $group,
        CurrCourse $course,
        bool $isMandatory = false
    ): CurrRequirementGroupCourse {
        $this->assertRegulationEditable($group->regulation()->first());

        if ($group->regulation_id !== $course->regulation_id) {
            throw new CurriculumValidationException('Course and Requirement Group must belong to the same regulation.');
        }

        return CurrRequirementGroupCourse::firstOrCreate(
            ['requirement_group_id' => $group->id, 'course_id' => $course->id],
            ['is_mandatory' => $isMandatory]
        );
    }

    public function removeCourseFromRequirementGroup(CurrRequirementGroup $group, CurrCourse $course): void
    {
        $this->assertRegulationEditable($group->regulation()->first());
        CurrRequirementGroupCourse::where('requirement_group_id', $group->id)
            ->where('course_id', $course->id)
            ->delete();
    }

    /**
     * Place a course into a curricular term.
     */
    public function assignCourseToTerm(
        CurrRegulationTerm $term,
        CurrCourse $course,
        int $sequence = 1,
        bool $isMandatory = true
    ): CurrTermCourse {
        $this->assertRegulationEditable($term->regulation()->first());

        if ($term->regulation_id !== $course->regulation_id) {
            throw new CurriculumValidationException('Course and Term must belong to the same regulation.');
        }

        return CurrTermCourse::firstOrCreate(
            ['regulation_term_id' => $term->id, 'course_id' => $course->id],
            ['sequence' => $sequence, 'is_mandatory' => $isMandatory]
        );
    }

    public function removeCourseFromTerm(CurrRegulationTerm $term, CurrCourse $course): void
    {
        $this->assertRegulationEditable($term->regulation()->first());
        CurrTermCourse::where('regulation_term_id', $term->id)
            ->where('course_id', $course->id)
            ->delete();
    }

    /**
     * Add a prerequisite with cycle and tenant validation.
     */
    public function addPrerequisite(
        CurrCourse $course,
        CurrCourse $prerequisiteCourse,
        PrerequisiteType|string $type = PrerequisiteType::PREREQUISITE,
        ?string $minimumGrade = null,
        ?float $minimumGradePoints = null
    ): CurrCoursePrerequisite {
        $this->assertRegulationEditable($course->regulation()->first());

        // Enforce cycle, tenant, and cross-regulation validation
        $this->prerequisiteValidator->assertNoCycle($course, $prerequisiteCourse);

        $typeVal = $type instanceof PrerequisiteType ? $type : PrerequisiteType::from($type);

        return CurrCoursePrerequisite::firstOrCreate(
            [
                'course_id' => $course->id,
                'prerequisite_course_id' => $prerequisiteCourse->id,
                'type' => $typeVal,
            ],
            [
                'minimum_grade' => $minimumGrade,
                'minimum_grade_points' => $minimumGradePoints,
            ]
        );
    }

    public function deletePrerequisite(CurrCoursePrerequisite $prerequisite): void
    {
        $this->assertRegulationEditable($prerequisite->course->regulation()->first());
        $prerequisite->delete();
    }

    /**
     * Explicitly map course equivalence / substitution across regulations.
     */
    public function addCourseEquivalence(
        CurrCourse $sourceCourse,
        CurrCourse $targetCourse,
        EquivalenceType|string $type = EquivalenceType::EQUIVALENT,
        ?DateTimeInterface $effectiveFrom = null,
        ?string $notes = null
    ): CurrCourseEquivalence {
        // Self-equivalence prevention
        if ($sourceCourse->id === $targetCourse->id) {
            throw new CurriculumValidationException('A course cannot be mapped as equivalent to itself.');
        }

        // Cross-organization prevention
        $sourceOrg = $sourceCourse->regulation?->organization_id;
        $targetOrg = $targetCourse->regulation?->organization_id;
        if ($sourceOrg !== null && $targetOrg !== null && (int) $sourceOrg !== (int) $targetOrg) {
            throw new CurriculumValidationException('Course equivalence cannot span across different organizations.');
        }

        $typeVal = $type instanceof EquivalenceType ? $type : EquivalenceType::from($type);

        return CurrCourseEquivalence::firstOrCreate(
            [
                'source_course_id' => $sourceCourse->id,
                'target_course_id' => $targetCourse->id,
                'equivalence_type' => $typeVal,
            ],
            [
                'effective_from' => $effectiveFrom,
                'notes' => $notes,
            ]
        );
    }

    /**
     * Create a grading scheme with validation.
     */
    public function createGradingScheme(
        int $organizationId,
        string $code,
        string $name,
        ?string $description = null,
        bool $isDefault = false,
        ?int $workspaceId = null
    ): CurrGradingScheme {
        return CurrGradingScheme::create([
            'organization_id' => $organizationId,
            'workspace_id' => $workspaceId,
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'is_default' => $isDefault,
        ]);
    }

    /**
     * Add a grade band with score overlap validation.
     */
    public function addGradeBand(
        CurrGradingScheme $scheme,
        string $letterGrade,
        float $gradePoints,
        float $minScore,
        float $maxScore,
        GradeResultType|string $resultType = GradeResultType::PASS,
        ?string $description = null,
        int $sequence = 1
    ): CurrGradeBand {
        if ($gradePoints < 0) {
            throw new CurriculumValidationException('Grade points cannot be negative.');
        }

        if ($minScore > $maxScore) {
            throw new CurriculumValidationException('Minimum score cannot exceed maximum score.');
        }

        // Check for overlapping score ranges in the same scheme
        $existingBands = CurrGradeBand::where('scheme_id', $scheme->id)->get();
        foreach ($existingBands as $band) {
            $bMin = (float) $band->minimum_score;
            $bMax = (float) $band->maximum_score;

            // Check if [$minScore, $maxScore] overlaps [$bMin, $bMax]
            if (max($minScore, $bMin) <= min($maxScore, $bMax)) {
                throw new CurriculumValidationException(
                    "Score range [{$minScore} - {$maxScore}] for grade [{$letterGrade}] overlaps with existing grade [{$band->letter_grade}] range [{$bMin} - {$bMax}]."
                );
            }
        }

        $typeVal = $resultType instanceof GradeResultType ? $resultType : GradeResultType::from($resultType);

        return CurrGradeBand::create([
            'scheme_id' => $scheme->id,
            'letter_grade' => $letterGrade,
            'grade_points' => $gradePoints,
            'minimum_score' => $minScore,
            'maximum_score' => $maxScore,
            'result_type' => $typeVal,
            'description' => $description,
            'sequence' => $sequence,
        ]);
    }

    /**
     * Approve a regulation scheme.
     */
    public function approveRegulation(
        CurrRegulation $regulation,
        int $approvedBy,
        ?string $approvalReference = null,
        ?int $approvalDocumentId = null
    ): CurrRegulation {
        $regulation->update([
            'status' => RegulationStatus::APPROVED,
            'approved_by' => $approvedBy,
            'approved_at' => now(),
            'approval_reference' => $approvalReference,
            'approval_document_id' => $approvalDocumentId,
        ]);

        return $regulation->fresh();
    }

    /**
     * Activate a regulation scheme with concurrency locking and precise cohort overlap supersede logic.
     */
    public function activateRegulation(CurrRegulation $regulation): CurrRegulation
    {
        return DB::transaction(function () use ($regulation) {
            // Pessimistic lock on parent programme row to serialize concurrent activations
            $program = CurrProgram::where('id', $regulation->program_id)->lockForUpdate()->first();
            if (! $program) {
                throw new CurriculumNotFoundException('Parent programme not found.');
            }

            // Validate regulation structure before activation
            $validation = $this->validateRegulationStructure($regulation);
            if (! $validation['is_valid']) {
                $errList = implode(' ', $validation['errors']);
                throw new CurriculumValidationException("Cannot activate invalid regulation: {$errList}");
            }

            $regFrom = $regulation->admission_year_from;
            $regTo = $regulation->admission_year_to;

            // Find other ACTIVE regulations under this program that overlap with this cohort range
            $activeRegulations = CurrRegulation::where('program_id', $regulation->program_id)
                ->where('id', '!=', $regulation->id)
                ->where('status', RegulationStatus::ACTIVE)
                ->get();

            foreach ($activeRegulations as $other) {
                $oFrom = $other->admission_year_from;
                $oTo = $other->admission_year_to;

                $overlaps = true;
                if ($regFrom !== null && $oTo !== null && $regFrom > $oTo) {
                    $overlaps = false;
                }
                if ($regTo !== null && $oFrom !== null && $regTo < $oFrom) {
                    $overlaps = false;
                }

                if ($overlaps) {
                    // Supersede only genuinely overlapping active regulations
                    $other->update(['status' => RegulationStatus::SUPERSEDED]);
                }
            }

            $regulation->update(['status' => RegulationStatus::ACTIVE]);

            return $regulation->fresh();
        });
    }

    /**
     * Resolve course definition under a specific regulation.
     */
    public function resolveCourseUnderRegulation(int $regulationId, string $courseCode): ?CurrCourse
    {
        return CurrCourse::where('regulation_id', $regulationId)
            ->where('code', $courseCode)
            ->first();
    }

    /**
     * Find an equivalent course definition across regulations.
     */
    public function findEquivalentCourse(CurrCourse $sourceCourse, ?int $targetRegulationId = null): ?CurrCourse
    {
        $query = CurrCourseEquivalence::with('targetCourse')
            ->where('source_course_id', $sourceCourse->id);

        if ($targetRegulationId !== null) {
            $query->whereHas('targetCourse', fn ($q) => $q->where('regulation_id', $targetRegulationId));
        }

        $equiv = $query->first();

        return $equiv?->targetCourse;
    }

    /**
     * Get complete structured curriculum tree for a regulation.
     */
    public function getCurriculumTree(CurrRegulation $regulation): array
    {
        $reg = $regulation->load([
            'program',
            'gradingScheme.bands',
            'terms.courses.prerequisites.prerequisiteCourse',
            'requirementGroups.courses',
            'courses',
        ]);

        return [
            'program' => [
                'id' => $reg->program->id,
                'code' => $reg->program->code,
                'name' => $reg->program->name,
                'award_type' => $reg->program->award_type->value ?? $reg->program->award_type,
                'level' => $reg->program->level->value ?? $reg->program->level,
            ],
            'regulation' => [
                'id' => $reg->id,
                'code' => $reg->code,
                'name' => $reg->name,
                'status' => $reg->status->value ?? $reg->status,
                'total_required_credits' => (float) $reg->total_required_credits,
                'catalog_year' => $reg->catalog_year,
                'admission_year_from' => $reg->admission_year_from,
                'admission_year_to' => $reg->admission_year_to,
            ],
            'terms' => $reg->terms->map(fn ($term) => [
                'id' => $term->id,
                'sequence' => $term->sequence,
                'code' => $term->code,
                'name' => $term->name,
                'minimum_credits' => (float) $term->minimum_credits,
                'maximum_credits' => (float) $term->maximum_credits,
                'courses' => $term->courses->map(fn ($c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'title' => $c->title,
                    'credits' => (float) $c->credits,
                    'course_type' => $c->course_type->value ?? $c->course_type,
                    'is_mandatory' => (bool) ($c->pivot->is_mandatory ?? true),
                    'prerequisites' => $c->prerequisites->map(fn ($p) => [
                        'prerequisite_course_id' => $p->prerequisite_course_id,
                        'code' => $p->prerequisiteCourse->code ?? null,
                        'type' => $p->type->value ?? $p->type,
                    ]),
                ]),
            ]),
            'requirement_groups' => $reg->requirementGroups->map(fn ($g) => [
                'id' => $g->id,
                'code' => $g->code,
                'name' => $g->name,
                'type' => $g->type,
                'minimum_credits' => (float) $g->minimum_credits,
                'maximum_credits' => (float) $g->maximum_credits,
                'courses' => $g->courses->map(fn ($c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'title' => $c->title,
                    'credits' => (float) $c->credits,
                ]),
            ]),
            'grading_scheme' => $reg->gradingScheme ? [
                'code' => $reg->gradingScheme->code,
                'name' => $reg->gradingScheme->name,
                'bands' => $reg->gradingScheme->bands->map(fn ($b) => [
                    'letter_grade' => $b->letter_grade,
                    'grade_points' => (float) $b->grade_points,
                    'result_type' => $b->result_type->value ?? $b->result_type,
                ]),
            ] : null,
        ];
    }

    /**
     * Validate regulation structure and credit distribution.
     */
    public function validateRegulationStructure(CurrRegulation $regulation): array
    {
        $errors = [];
        $reg = $regulation->load(['terms.courses', 'courses', 'requirementGroups.courses']);

        $totalCourseCredits = (float) $reg->courses->sum('credits');
        if ((float) $reg->total_required_credits > 0 && $totalCourseCredits < (float) $reg->total_required_credits) {
            $errors[] = "Total course credits defined ({$totalCourseCredits}) is less than required regulation credits ({$reg->total_required_credits}).";
        }

        if ($reg->terms->isEmpty()) {
            $errors[] = 'Regulation does not define any curricular terms.';
        }

        foreach ($reg->terms as $term) {
            if ($term->maximum_credits !== null && (float) $term->minimum_credits > (float) $term->maximum_credits) {
                $errors[] = "Term [{$term->code}] minimum credits ({$term->minimum_credits}) exceeds maximum ({$term->maximum_credits}).";
            }
        }

        foreach ($reg->requirementGroups as $group) {
            $availableCredits = (float) $group->courses->sum('credits');
            $availableCourses = $group->courses->count();

            if ((float) $group->minimum_credits > 0 && $group->minimum_credits > $availableCredits) {
                $errors[] = "Requirement group [{$group->code}] minimum credits ({$group->minimum_credits}) exceeds available course credits ({$availableCredits}).";
            }

            if ($group->minimum_courses !== null && $group->minimum_courses > $availableCourses) {
                $errors[] = "Requirement group [{$group->code}] minimum courses ({$group->minimum_courses}) exceeds available courses count ({$availableCourses}).";
            }
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors,
            'total_courses' => $reg->courses->count(),
            'total_course_credits' => $totalCourseCredits,
            'total_required_credits' => (float) $reg->total_required_credits,
        ];
    }

    protected function assertRegulationEditable(CurrRegulation $regulation): void
    {
        $reg = $regulation->fresh() ?? $regulation;
        if ($reg->isImmutable()) {
            throw new CurriculumSecurityException(
                "Regulation [{$reg->code}] has status [{$reg->status->value}] and cannot be modified in-place."
            );
        }
    }

    protected function validateInstitutionalHierarchy(
        int $organizationId,
        ?int $universityId,
        ?int $facultyId,
        ?int $departmentId
    ): void {
        if ($universityId !== null && class_exists(University::class)) {
            $uni = University::find($universityId);
            if (! $uni || (int) $uni->organization_id !== (int) $organizationId) {
                throw new CurriculumValidationException('University does not belong to the given organization.');
            }
        }

        if ($facultyId !== null && class_exists(Faculty::class)) {
            $fac = Faculty::find($facultyId);
            if (! $fac || (int) $fac->organization_id !== (int) $organizationId) {
                throw new CurriculumValidationException('Faculty does not belong to the given organization.');
            }
        }

        if ($departmentId !== null && class_exists(Department::class)) {
            $dept = Department::find($departmentId);
            if (! $dept || (int) $dept->organization_id !== (int) $organizationId) {
                throw new CurriculumValidationException('Department does not belong to the given organization.');
            }
        }
    }
}
