<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceMarkingService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AcadAttendanceSessionController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected AttendanceMarkingService $markingService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $this->checkPermission($request, 'attendance.session.view', $request->filled('campus_id') ? (int) $request->input('campus_id') : null);

        $orgId = $this->getTenantOrgId($request->user());

        $query = AcadAttendanceSession::query()
            ->with(['courseDelivery.course', 'room', 'teachingResource', 'conductedBy'])
            ->where('organization_id', $orgId);

        if ($request->filled('campus_id')) {
            $query->where('campus_id', (int) $request->input('campus_id'));
        }

        if ($request->filled('course_delivery_id')) {
            $query->where('course_delivery_id', (int) $request->input('course_delivery_id'));
        }

        if ($request->filled('session_date')) {
            $query->whereDate('session_date', (string) $request->input('session_date'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $sessions = $query->orderBy('session_date', 'desc')
            ->orderBy('start_time', 'asc')
            ->paginate($this->clampPerPage($request, 25));

        if ($request->wantsJson()) {
            return response()->json($sessions);
        }

        return Inertia::render('Academics/Faculty/Index', [
            'sessions' => $sessions,
            'filters' => $request->only(['campus_id', 'course_delivery_id', 'session_date', 'status']),
            'campuses' => Campus::query()->where('organization_id', $orgId)->get(['id', 'name', 'code']),
            'deliveries' => TtCourseDelivery::query()->where('organization_id', $orgId)->get(['id', 'delivery_code', 'section_code']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'course_delivery_id' => 'required|integer',
            'session_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'session_type' => 'nullable|string|in:LECTURE,TUTORIAL,PRACTICAL,EXTRA_CLASS,REMEDIAL',
            'scheduled_session_id' => 'nullable|integer',
            'teaching_resource_id' => 'nullable|integer',
            'room_id' => 'nullable|integer',
            'is_makeup' => 'nullable|boolean',
            'session_topic' => 'nullable|string|max:255',
        ]);

        $this->checkPermission($request, 'attendance.session.manage', (int) $validated['campus_id']);

        $orgId = $this->getTenantOrgId($request->user());

        $session = $this->markingService->getOrCreateSession(
            $orgId,
            (int) $validated['campus_id'],
            (int) $validated['course_delivery_id'],
            $validated['session_date'],
            $validated['start_time'],
            $validated['end_time'],
            isset($validated['scheduled_session_id']) ? (int) $validated['scheduled_session_id'] : null,
            isset($validated['teaching_resource_id']) ? (int) $validated['teaching_resource_id'] : null,
            isset($validated['room_id']) ? (int) $validated['room_id'] : null,
            $validated['session_type'] ?? 'LECTURE',
            (int) $request->user()->id,
            (bool) ($validated['is_makeup'] ?? false),
            $validated['session_topic'] ?? null
        );

        return response()->json([
            'message' => 'Attendance session ready.',
            'session' => $session->load(['courseDelivery.course', 'room']),
        ], 201);
    }

    public function show(Request $request, AcadAttendanceSession $session): JsonResponse
    {
        $this->checkPermission($request, 'attendance.session.view', $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));

        return response()->json([
            'session' => $session->load([
                'courseDelivery.course',
                'room',
                'teachingResource',
                'conductedBy',
                'attendanceRecords.student',
            ]),
        ]);
    }

    public function diary(Request $request, AcadAttendanceSession $session): JsonResponse
    {
        $this->checkPermission($request, 'attendance.session.manage', $session->campus_id);
        $this->assertTenantOwnership($session, $this->getTenantOrgId($request->user()));
        $this->assertFacultyAssignment($request, $session);

        $validated = $request->validate([
            'session_topic' => 'nullable|string|max:255',
            'diary_notes' => 'nullable|string',
        ]);

        $session->update([
            'session_topic' => $validated['session_topic'] ?? $session->session_topic,
            'diary_notes' => $validated['diary_notes'] ?? $session->diary_notes,
        ]);

        return response()->json([
            'message' => 'Session diary updated successfully.',
            'session' => $session,
        ]);
    }
}
