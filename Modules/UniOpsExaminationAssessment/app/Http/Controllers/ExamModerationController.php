<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Services\ModerationService;

class ExamModerationController extends BaseExamController
{
    public function __construct(
        protected ModerationService $moderationService
    ) {}

    public function apply(Request $request, int $courseExamId): JsonResponse
    {
        $courseExam = ExamCourseExam::findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.moderation.apply', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'assessment_component_id' => 'required|integer',
            'moderation_type' => 'required|string',
            'scaling_factor' => 'nullable|numeric|min:0.01',
            'grace_marks' => 'nullable|numeric|min:0',
            'reason' => 'required|string|max:500',
        ]);

        $moderation = $this->moderationService->applyModeration(
            $courseExam,
            $validated,
            (int) $request->user()?->id
        );

        return response()->json([
            'message' => 'Moderation applied successfully without silent overwriting.',
            'moderation' => $moderation,
        ], 201);
    }

    public function history(Request $request, int $courseExamId): JsonResponse
    {
        $courseExam = ExamCourseExam::with(['moderations.component'])->findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.schemes.view', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));

        return response()->json($courseExam->moderations);
    }
}
