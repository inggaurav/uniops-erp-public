<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceCorrection;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCorrectionService;

class AcadAttendanceCorrectionController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected AttendanceCorrectionService $correctionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $campusId = $request->filled('campus_id') ? (int) $request->input('campus_id') : null;
        $this->checkPermission($request, 'attendance.correction.approve', $campusId);

        $orgId = $this->getTenantOrgId($request->user());

        $query = AcadAttendanceCorrection::query()
            ->with(['student', 'attendanceSession.courseDelivery.course', 'requester', 'reviewer'])
            ->where('organization_id', $orgId);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('session_id')) {
            $query->where('attendance_session_id', (int) $request->input('session_id'));
        }

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        $corrections = $query->latest('id')->paginate($this->clampPerPage($request, 25));

        return response()->json($corrections);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'attendance_record_id' => 'required|integer',
            'new_status' => 'required|string|in:PRESENT,ABSENT,LATE,EXCUSED',
            'reason' => 'required|string|min:5',
        ]);

        $record = AcadAttendanceRecord::with('attendanceSession')->findOrFail((int) $validated['attendance_record_id']);
        $this->assertTenantOwnership($record, $this->getTenantOrgId($request->user()));

        $campusId = $record->attendanceSession?->campus_id;
        $this->checkPermission($request, 'attendance.correction.request', $campusId);

        $correction = $this->correctionService->requestCorrection(
            $record,
            $validated['new_status'],
            $validated['reason'],
            (int) $request->user()->id
        );

        return response()->json([
            'message' => 'Attendance correction request submitted.',
            'correction' => $correction,
        ], 201);
    }

    public function approve(Request $request, AcadAttendanceCorrection $correction): JsonResponse
    {
        $campusId = $correction->campus_id ?? $correction->attendanceSession?->campus_id;
        $this->checkPermission($request, 'attendance.correction.approve', $campusId);
        $this->assertTenantOwnership($correction, $this->getTenantOrgId($request->user()));

        $approved = $this->correctionService->approveCorrection(
            $correction,
            (int) $request->user()->id,
            $request->input('review_notes')
        );

        return response()->json([
            'message' => 'Attendance correction approved and record updated.',
            'correction' => $approved,
        ]);
    }

    public function reject(Request $request, AcadAttendanceCorrection $correction): JsonResponse
    {
        $campusId = $correction->campus_id ?? $correction->attendanceSession?->campus_id;
        $this->checkPermission($request, 'attendance.correction.approve', $campusId);
        $this->assertTenantOwnership($correction, $this->getTenantOrgId($request->user()));

        $rejected = $this->correctionService->rejectCorrection(
            $correction,
            (int) $request->user()->id,
            $request->input('review_notes')
        );

        return response()->json([
            'message' => 'Attendance correction rejected.',
            'correction' => $rejected,
        ]);
    }
}
