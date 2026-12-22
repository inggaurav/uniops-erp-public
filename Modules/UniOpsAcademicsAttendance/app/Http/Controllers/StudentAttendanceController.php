<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCalculationService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class StudentAttendanceController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected AttendanceCalculationService $calculationService
    ) {}

    protected function resolveStudent(Request $request): StudStudent
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $orgId = $this->getTenantOrgId($user);

        // 1. Direct student user mapping
        $student = StudStudent::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $orgId)
            ->first();

        // 2. Staff / Advisor preview with permission
        if (! $student && $request->filled('student_id')) {
            $this->checkPermission($request, 'attendance.reports.view');
            $student = StudStudent::query()
                ->where('id', (int) $request->input('student_id'))
                ->where('organization_id', $orgId)
                ->first();
        }

        if (! $student) {
            abort(404, 'Student profile not found.');
        }

        return $student;
    }

    public function overview(Request $request): Response|JsonResponse
    {
        $student = $this->resolveStudent($request);

        $enrolments = AcadStudentEnrolment::query()
            ->with(['course', 'courseDelivery', 'regulationTerm'])
            ->where('student_id', $student->id)
            ->where('status', 'ENROLLED')
            ->get();

        $courses = [];
        $totalConductedAll = 0;
        $totalAttendedAll = 0;

        foreach ($enrolments as $enrolment) {
            $calc = $this->calculationService->calculateStudentCourseAttendance($student->id, $enrolment->course_delivery_id);
            $calc['course_code'] = $enrolment->course?->code ?? 'N/A';
            $calc['course_name'] = $enrolment->course?->name ?? 'N/A';
            $calc['delivery_code'] = $enrolment->courseDelivery?->delivery_code ?? 'N/A';
            $calc['term_name'] = $enrolment->regulationTerm?->name ?? 'N/A';

            $courses[] = $calc;
            $totalConductedAll += $calc['total_conducted'];
            $totalAttendedAll += $calc['attended_sessions'];
        }

        $overallPercentage = $totalConductedAll > 0
            ? round(($totalAttendedAll / $totalConductedAll) * 100, 2)
            : 100.00;

        $payload = [
            'student' => $student,
            'overall_percentage' => $overallPercentage,
            'total_conducted' => $totalConductedAll,
            'total_attended' => $totalAttendedAll,
            'courses' => $courses,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Academics/Student/AttendanceOverview', $payload);
    }

    public function courseDrilldown(Request $request, int $courseDeliveryId): Response|JsonResponse
    {
        $student = $this->resolveStudent($request);
        $orgId = $this->getTenantOrgId($request->user());

        $delivery = TtCourseDelivery::with('course')
            ->where('id', $courseDeliveryId)
            ->where('organization_id', $orgId)
            ->firstOrFail();

        $summary = $this->calculationService->calculateStudentCourseAttendance($student->id, $courseDeliveryId);

        // Get session history with records
        $sessions = AcadAttendanceSession::query()
            ->where('course_delivery_id', $courseDeliveryId)
            ->whereIn('status', ['CONDUCTED', 'FINALIZED'])
            ->orderBy('session_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->get();

        $sessionIds = $sessions->pluck('id')->toArray();
        $records = AcadAttendanceRecord::query()
            ->whereIn('attendance_session_id', $sessionIds)
            ->where('student_id', $student->id)
            ->get()
            ->keyBy('attendance_session_id');

        $history = $sessions->map(function ($session) use ($records) {
            $rec = $records->get($session->id);

            return [
                'session_id' => $session->id,
                'session_date' => $session->session_date->format('Y-m-d'),
                'start_time' => $session->start_time,
                'end_time' => $session->end_time,
                'session_type' => $session->session_type,
                'session_topic' => $session->session_topic,
                'status' => $rec ? $rec->status : 'ABSENT',
                'remarks' => $rec?->remarks,
                'is_makeup' => $session->is_makeup,
            ];
        });

        $payload = [
            'student' => $student,
            'delivery' => $delivery,
            'summary' => $summary,
            'history' => $history,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Academics/Student/CourseDrilldown', $payload);
    }
}
