<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentScheme;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Services\ExamSessionService;

class ExamSessionController extends BaseExamController
{
    public function __construct(
        protected ExamSessionService $sessionService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $campusId = $request->filled('campus_id') ? (int) $request->input('campus_id') : null;
        $this->checkPermission($request, 'exam.sessions.view', $campusId);
        $orgId = $this->getTenantOrgId($request->user());

        $query = ExamExamSession::query()
            ->with(['courseExams'])
            ->where('organization_id', $orgId);

        if ($campusId !== null) {
            $query->where('campus_id', $campusId);
        }
        if ($request->filled('academic_year')) {
            $query->where('academic_year', (string) $request->input('academic_year'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $sessions = $query->orderBy('start_date', 'desc')->paginate($this->clampPerPage($request));

        if ($request->wantsJson()) {
            return response()->json($sessions);
        }

        return Inertia::render('Examinations/Admin/Sessions/Index', [
            'sessions' => $sessions,
            'filters' => $request->only(['campus_id', 'academic_year', 'status']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $campusId = (int) $request->input('campus_id');
        $this->checkPermission($request, 'exam.sessions.manage', $campusId);
        $orgId = $this->getTenantOrgId($request->user());

        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'session_code' => 'required|string|max:50',
            'session_name' => 'required|string|max:200',
            'session_type' => 'required|string',
            'academic_year' => 'required|string|max:20',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'registration_start_date' => 'nullable|date',
            'registration_end_date' => 'nullable|date',
            'metadata' => 'nullable|array',
        ]);

        $session = $this->sessionService->createSession($orgId, $validated);

        return response()->json([
            'message' => 'Exam session created successfully.',
            'session' => $session,
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $session = ExamExamSession::with(['courseExams.assessmentScheme'])->findOrFail($id);
        $this->checkPermission($request, 'exam.sessions.view', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        return response()->json($session);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $session = ExamExamSession::findOrFail($id);
        $this->checkPermission($request, 'exam.sessions.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'status' => 'required|string',
        ]);

        $status = ExamSessionStatus::from($validated['status']);
        $updated = $this->sessionService->updateSessionStatus($session, $status, $request->user()?->id);

        return response()->json([
            'message' => 'Exam session status updated.',
            'session' => $updated,
        ]);
    }

    public function addCourseExam(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.sessions.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'course_id' => 'required|integer',
            'assessment_scheme_id' => 'required|integer',
            'exam_date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'required|string',
            'room_id' => 'nullable|integer',
            'evaluator_ids' => 'nullable|array',
            'evaluator_ids.*' => 'integer',
            'max_marks' => 'nullable|numeric',
            'passing_marks' => 'nullable|numeric',
        ]);

        if (isset($validated['assessment_scheme_id'])) {
            $scheme = ExamAssessmentScheme::findOrFail($validated['assessment_scheme_id']);
            $this->assertTenantOwnership($scheme, $this->getTenantOrgId($request->user()));
        }

        $courseExam = $this->sessionService->addCourseExam($session, $validated);

        return response()->json([
            'message' => 'Course exam added to session.',
            'course_exam' => $courseExam,
        ], 201);
    }

    public function assignEvaluators(Request $request, int $sessionId, int $courseExamId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.sessions.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $courseExam = ExamCourseExam::where('exam_session_id', $sessionId)->findOrFail($courseExamId);

        $validated = $request->validate([
            'evaluator_ids' => 'required|array',
            'evaluator_ids.*' => 'integer',
        ]);

        $updated = $this->sessionService->assignEvaluators($courseExam, $validated['evaluator_ids']);

        return response()->json([
            'message' => 'Evaluators assigned successfully.',
            'course_exam' => $updated,
        ]);
    }
}
