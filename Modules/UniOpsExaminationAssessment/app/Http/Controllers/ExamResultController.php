<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Services\ResultComputationService;

class ExamResultController extends BaseExamController
{
    public function __construct(
        protected ResultComputationService $resultService
    ) {}

    public function index(Request $request, int $sessionId): Response|JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.results.compute', (int) $session->campus_id);
        $orgId = $this->getTenantOrgId($request->user());
        $this->assertTenantOwnership($session, $orgId);

        $query = ExamCourseResult::query()
            ->with(['courseExam.course', 'studentRegistration'])
            ->where('organization_id', $orgId)
            ->where('exam_session_id', $sessionId);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('grade_letter')) {
            $query->where('grade_letter', (string) $request->input('grade_letter'));
        }

        $results = $query->paginate($this->clampPerPage($request));

        if ($request->wantsJson()) {
            return response()->json($results);
        }

        return Inertia::render('Examinations/Admin/Results/Index', [
            'session' => $session,
            'results' => $results,
            'filters' => $request->only(['status', 'grade_letter']),
        ]);
    }

    public function computeSessionResults(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.results.compute', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $computedCount = $this->resultService->computeSessionResults($session, (int) $request->user()?->id);

        return response()->json([
            'message' => "Computed and finalized results for {$computedCount} course results in session.",
            'count' => $computedCount,
        ]);
    }

    public function publishSessionResults(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.results.publish', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $publishedCount = $this->resultService->publishSessionResults($session, (int) $request->user()?->id);

        return response()->json([
            'message' => "Published {$publishedCount} course results for student access.",
            'count' => $publishedCount,
        ]);
    }
}
