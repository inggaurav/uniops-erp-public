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
use Modules\UniOpsAcademicsAttendance\Services\AttendanceMarkingService;

class AcadAttendanceMarkingController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected AttendanceMarkingService $markingService
    ) {}

    public function roster(Request $request, AcadAttendanceSession $session): Response|JsonResponse
    {
        $this->checkPermission($request, 'attendance.session.view', $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        $orgId = (int) $session->organization_id;

        // Active enrolments
        $enrolments = AcadStudentEnrolment::query()
            ->with('student')
            ->where('organization_id', $orgId)
            ->where('course_delivery_id', $session->course_delivery_id)
            ->where('status', 'ENROLLED')
            ->orderBy('id')
            ->get();

        // Existing records for this session
        $records = AcadAttendanceRecord::query()
            ->where('attendance_session_id', $session->id)
            ->get()
            ->keyBy('student_id');

        $roster = $enrolments->map(function ($enrolment) use ($records) {
            $rec = $records->get($enrolment->student_id);

            return [
                'student_id' => $enrolment->student_id,
                'student_number' => $enrolment->student?->student_number,
                'full_name' => $enrolment->student?->full_name,
                'status' => $rec ? $rec->status : 'PRESENT',
                'remarks' => $rec ? $rec->remarks : null,
                'record_id' => $rec?->id,
            ];
        });

        if ($request->wantsJson()) {
            return response()->json([
                'session' => $session->load(['courseDelivery.course', 'room']),
                'roster' => $roster,
            ]);
        }

        return Inertia::render('Academics/Faculty/MarkAttendance', [
            'session' => $session->load(['courseDelivery.course', 'room']),
            'roster' => $roster,
        ]);
    }

    public function mark(Request $request, AcadAttendanceSession $session): JsonResponse
    {
        $this->checkPermission($request, 'attendance.record.mark', $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));
        $this->assertFacultyAssignment($request, $session);

        $validated = $request->validate([
            'records' => 'required|array|min:1',
            'records.*.student_id' => 'required|integer',
            'records.*.status' => 'required|string|in:PRESENT,ABSENT,LATE,EXCUSED',
            'records.*.remarks' => 'nullable|string|max:255',
            'entry_mode' => 'nullable|string|in:MANUAL,BIOMETRIC,QR_SCAN,SYSTEM',
        ]);

        $updatedSession = $this->markingService->markAttendance(
            $session,
            $validated['records'],
            (int) $request->user()->id,
            $validated['entry_mode'] ?? 'MANUAL'
        );

        return response()->json([
            'message' => 'Attendance marked successfully.',
            'session' => $updatedSession,
        ]);
    }

    public function finalize(Request $request, AcadAttendanceSession $session): JsonResponse
    {
        $this->checkPermission($request, 'attendance.record.finalize', $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));
        $this->assertFacultyAssignment($request, $session);

        $finalized = $this->markingService->finalizeSession(
            $session,
            (int) $request->user()->id
        );

        return response()->json([
            'message' => 'Attendance session finalized and locked.',
            'session' => $finalized,
        ]);
    }
}
