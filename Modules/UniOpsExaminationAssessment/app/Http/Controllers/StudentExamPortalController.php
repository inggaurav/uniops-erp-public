<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Enums\CourseResultStatus;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;

class StudentExamPortalController extends BaseExamController
{
    public function results(Request $request): Response|JsonResponse
    {
        $this->checkPermission($request, 'exam.portal.view');
        $orgId = $this->getTenantOrgId($request->user());
        $user = $request->user();

        $studentId = $user->student_id ?? ($user->student->id ?? $user->id);

        // Fetch only PUBLISHED results to prevent leaking draft or unapproved results
        $results = ExamCourseResult::query()
            ->with(['courseExam.course', 'courseExam.examSession'])
            ->where('organization_id', $orgId)
            ->where('student_id', $studentId)
            ->where('status', CourseResultStatus::PUBLISHED->value)
            ->orderBy('created_at', 'desc')
            ->get();

        $registrations = ExamStudentRegistration::query()
            ->with(['courseExam.course', 'examSession'])
            ->where('organization_id', $orgId)
            ->where('student_id', $studentId)
            ->orderBy('created_at', 'desc')
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'results' => $results,
                'registrations' => $registrations,
            ]);
        }

        return Inertia::render('Examinations/Student/Results', [
            'results' => $results,
            'registrations' => $registrations,
        ]);
    }

    public function hallTicket(Request $request, int $registrationId): JsonResponse
    {
        $this->checkPermission($request, 'exam.portal.view');
        $orgId = $this->getTenantOrgId($request->user());

        $registration = ExamStudentRegistration::with(['courseExam.course', 'examSession'])->findOrFail($registrationId);
        $this->assertTenantOwnership($registration, $orgId);
        $this->assertStudentOwnership($request, (int) $registration->student_id);

        if (! $registration->is_hall_ticket_issued) {
            abort(403, 'Hall ticket has not been issued yet for this examination.');
        }

        return response()->json([
            'hall_ticket_number' => $registration->hall_ticket_number,
            'roll_number' => $registration->anonymous_roll_number,
            'course' => $registration->courseExam?->course,
            'exam_date' => $registration->courseExam?->exam_date,
            'start_time' => $registration->courseExam?->start_time,
            'end_time' => $registration->courseExam?->end_time,
            'session' => $registration->examSession,
        ]);
    }
}
