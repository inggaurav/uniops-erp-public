<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;
use Modules\UniOpsExaminationAssessment\Services\ExamEligibilityService;
use Modules\UniOpsExaminationAssessment\Services\ExamRegistrationService;

class ExamRegistrationController extends BaseExamController
{
    public function __construct(
        protected ExamRegistrationService $registrationService,
        protected ExamEligibilityService $eligibilityService
    ) {}

    public function index(Request $request, int $sessionId): Response|JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.registrations.view', (int) $session->campus_id);
        $orgId = $this->getTenantOrgId($request->user());
        $this->assertTenantOwnership($session, $orgId);

        $query = ExamStudentRegistration::query()
            ->with(['courseExam', 'courseExam.course'])
            ->where('organization_id', $orgId)
            ->where('exam_session_id', $sessionId);

        if ($request->filled('course_exam_id')) {
            $query->where('course_exam_id', (int) $request->input('course_exam_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        $registrations = $query->paginate($this->clampPerPage($request));

        if ($request->wantsJson()) {
            return response()->json($registrations);
        }

        return Inertia::render('Examinations/Admin/Registrations/Index', [
            'session' => $session,
            'registrations' => $registrations,
            'filters' => $request->only(['course_exam_id', 'status', 'student_id']),
        ]);
    }

    public function registerStudent(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.registrations.manage', (int) $session->campus_id);
        $orgId = $this->getTenantOrgId($request->user());
        $this->assertTenantOwnership($session, $orgId);

        $validated = $request->validate([
            'student_id' => 'required|integer',
            'course_exam_id' => 'required|integer',
            'attempt_type' => 'nullable|string',
        ]);

        $courseExam = $session->courseExams()->findOrFail($validated['course_exam_id']);
        $registration = $this->registrationService->registerStudent(
            $session,
            $courseExam,
            (int) $validated['student_id'],
            $validated['attempt_type'] ?? null
        );

        return response()->json([
            'message' => 'Student registered successfully for examination.',
            'registration' => $registration,
        ], 201);
    }

    public function generateRollNumbers(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.registrations.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $prefix = $request->input('prefix', 'EX');
        $count = $this->registrationService->generateRollNumbers($session, (string) $prefix);

        return response()->json([
            'message' => "Generated anonymous roll numbers for {$count} student registrations.",
            'count' => $count,
        ]);
    }

    public function generateHallTickets(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.registrations.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $count = $this->registrationService->generateHallTickets($session);

        return response()->json([
            'message' => "Issued {$count} hall tickets.",
            'count' => $count,
        ]);
    }

    public function checkEligibility(Request $request, int $sessionId): JsonResponse
    {
        $session = ExamExamSession::findOrFail($sessionId);
        $this->checkPermission($request, 'exam.registrations.manage', (int) $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'student_id' => 'required|integer',
            'course_id' => 'required|integer',
        ]);

        $result = $this->eligibilityService->evaluateEligibility(
            (int) $session->organization_id,
            (int) $session->campus_id,
            (int) $validated['student_id'],
            (int) $validated['course_id'],
            $sessionId
        );

        return response()->json($result);
    }
}
