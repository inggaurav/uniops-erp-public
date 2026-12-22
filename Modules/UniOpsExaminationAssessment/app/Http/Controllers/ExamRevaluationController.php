<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamRevaluation;
use Modules\UniOpsExaminationAssessment\Services\RevaluationService;

class ExamRevaluationController extends BaseExamController
{
    public function __construct(
        protected RevaluationService $revaluationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->checkPermission($request, 'exam.revaluation.process');
        $orgId = $this->getTenantOrgId($request->user());

        $query = ExamRevaluation::query()
            ->with(['courseResult.courseExam.course', 'reviewer'])
            ->where('organization_id', $orgId);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $revaluations = $query->orderBy('created_at', 'desc')->paginate($this->clampPerPage($request));

        return response()->json($revaluations);
    }

    public function apply(Request $request): JsonResponse
    {
        $this->checkPermission($request, 'exam.revaluation.apply');
        $orgId = $this->getTenantOrgId($request->user());

        $validated = $request->validate([
            'course_result_id' => 'required|integer',
            'reason' => 'required|string|max:500',
            'fee_transaction_id' => 'nullable|string|max:100',
        ]);

        $result = ExamCourseResult::findOrFail($validated['course_result_id']);
        $this->assertTenantOwnership($result, $orgId);
        $this->assertStudentOwnership($request, (int) $result->student_id);

        $reval = $this->revaluationService->applyRevaluation(
            $result,
            $validated['reason'],
            $validated['fee_transaction_id'] ?? null
        );

        return response()->json([
            'message' => 'Revaluation applied successfully.',
            'revaluation' => $reval,
        ], 201);
    }

    public function process(Request $request, int $revaluationId): JsonResponse
    {
        $this->checkPermission($request, 'exam.revaluation.process');
        $orgId = $this->getTenantOrgId($request->user());

        $reval = ExamRevaluation::findOrFail($revaluationId);
        $this->assertTenantOwnership($reval, $orgId);

        $validated = $request->validate([
            'revised_marks' => 'required|numeric|min:0',
            'reviewer_remarks' => 'nullable|string|max:500',
        ]);

        $updated = $this->revaluationService->processRevaluation(
            $reval,
            (float) $validated['revised_marks'],
            (int) $request->user()?->id,
            $validated['reviewer_remarks'] ?? null
        );

        return response()->json([
            'message' => 'Revaluation processed and course result updated if score improved.',
            'revaluation' => $updated,
        ]);
    }
}
