<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsExaminationAssessment\Enums\AssessmentComponentType;
use Modules\UniOpsExaminationAssessment\Exceptions\InvalidMarkException;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentComponent;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentScheme;

class AssessmentSchemeService
{
    public function createScheme(int $organizationId, array $data): ExamAssessmentScheme
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $scheme = ExamAssessmentScheme::create([
                'organization_id' => $organizationId,
                'regulation_id' => $data['regulation_id'],
                'course_id' => $data['course_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'version' => $data['version'] ?? 1,
                'pass_percentage' => $data['pass_percentage'] ?? 40.00,
                'status' => ($data['is_active'] ?? true) ? 'ACTIVE' : ($data['status'] ?? 'RETIRED'),
                'metadata' => $data['metadata'] ?? null,
            ]);

            if (! empty($data['components'])) {
                $seq = 1;
                foreach ($data['components'] as $compData) {
                    $this->addComponent($scheme, $compData, $seq++);
                }
            }

            return $scheme;
        });
    }

    public function addComponent(ExamAssessmentScheme $scheme, array $data, int $sequence = 1): ExamAssessmentComponent
    {
        $compType = $data['component_type'] instanceof AssessmentComponentType
            ? $data['component_type']
            : AssessmentComponentType::from(strtoupper((string) $data['component_type']));

        return ExamAssessmentComponent::create([
            'assessment_scheme_id' => $scheme->id,
            'code' => $data['code'],
            'name' => $data['name'],
            'component_type' => $compType,
            'max_marks' => $data['max_marks'],
            'min_pass_marks' => $data['min_pass_marks'] ?? ($data['passing_marks'] ?? null),
            'weightage' => $data['weightage'] ?? ($data['weightage_percentage'] ?? 0.0),
            'sequence' => $data['sequence'] ?? $sequence,
            'is_mandatory' => $data['is_mandatory'] ?? true,
            'co_target_tags' => $data['co_target_tags'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    public function validateSchemeWeightage(ExamAssessmentScheme $scheme): bool
    {
        $totalWeight = (float) $scheme->components()->sum('weightage');
        if (abs($totalWeight - 100.00) > 0.01) {
            throw new InvalidMarkException("Total component weightage must equal 100%. Current total: {$totalWeight}%.");
        }

        return true;
    }

    public function getEffectiveScheme(int $organizationId, int $regulationId, ?int $courseId = null): ?ExamAssessmentScheme
    {
        if ($courseId) {
            $courseScheme = ExamAssessmentScheme::where('organization_id', $organizationId)
                ->where('regulation_id', $regulationId)
                ->where('course_id', $courseId)
                ->where('status', 'ACTIVE')
                ->latest('version')
                ->first();

            if ($courseScheme) {
                return $courseScheme;
            }
        }

        return ExamAssessmentScheme::where('organization_id', $organizationId)
            ->where('regulation_id', $regulationId)
            ->whereNull('course_id')
            ->where('status', 'ACTIVE')
            ->latest('version')
            ->first();
    }
}
