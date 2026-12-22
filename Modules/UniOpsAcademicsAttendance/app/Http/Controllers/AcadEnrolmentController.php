<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsAcademicsAttendance\Services\CourseEnrolmentService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AcadEnrolmentController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected CourseEnrolmentService $enrolmentService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $this->checkPermission($request, 'academics.enrolment.view', $request->filled('campus_id') ? (int) $request->input('campus_id') : null);

        $orgId = $this->getTenantOrgId($request->user());

        $query = AcadStudentEnrolment::query()
            ->with(['student', 'course', 'courseDelivery', 'regulationTerm'])
            ->where('organization_id', $orgId);

        if ($request->filled('campus_id')) {
            $query->where('campus_id', (int) $request->input('campus_id'));
        }

        if ($request->filled('course_delivery_id')) {
            $query->where('course_delivery_id', (int) $request->input('course_delivery_id'));
        }

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $enrolments = $query->latest('id')->paginate($this->clampPerPage($request, 25));

        if ($request->wantsJson()) {
            return response()->json($enrolments);
        }

        return Inertia::render('Academics/Enrolments/Index', [
            'enrolments' => $enrolments,
            'filters' => $request->only(['campus_id', 'course_delivery_id', 'student_id', 'status']),
            'campuses' => Campus::query()->where('organization_id', $orgId)->get(['id', 'name', 'code']),
            'deliveries' => TtCourseDelivery::query()->where('organization_id', $orgId)->get(['id', 'delivery_code', 'section_code']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'student_id' => 'required|integer',
            'course_delivery_id' => 'required|integer',
            'enrolment_type' => 'nullable|string|in:REGULAR,BACKLOG,AUDIT,ELECTIVE,REPEAT',
            'student_group_id' => 'nullable|integer',
        ]);

        $this->checkPermission($request, 'academics.enrolment.manage', (int) $validated['campus_id']);

        $orgId = $this->getTenantOrgId($request->user());

        $enrolment = $this->enrolmentService->enrolStudent(
            $orgId,
            (int) $validated['campus_id'],
            (int) $validated['student_id'],
            (int) $validated['course_delivery_id'],
            $validated['enrolment_type'] ?? 'REGULAR',
            isset($validated['student_group_id']) ? (int) $validated['student_group_id'] : null,
            (int) $request->user()->id
        );

        return response()->json([
            'message' => 'Student enrolled successfully.',
            'enrolment' => $enrolment->load(['student', 'course', 'courseDelivery']),
        ], 201);
    }

    public function batch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'course_delivery_id' => 'required|integer',
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'integer',
            'enrolment_type' => 'nullable|string|in:REGULAR,BACKLOG,AUDIT,ELECTIVE,REPEAT',
            'student_group_id' => 'nullable|integer',
        ]);

        $this->checkPermission($request, 'academics.enrolment.manage', (int) $validated['campus_id']);

        $orgId = $this->getTenantOrgId($request->user());

        $result = $this->enrolmentService->batchEnrol(
            $orgId,
            (int) $validated['campus_id'],
            (int) $validated['course_delivery_id'],
            $validated['student_ids'],
            $validated['enrolment_type'] ?? 'REGULAR',
            isset($validated['student_group_id']) ? (int) $validated['student_group_id'] : null,
            (int) $request->user()->id
        );

        return response()->json([
            'message' => "Batch enrolment completed. {$result['enrolled_count']} enrolled, {$result['skipped_count']} skipped.",
            'result' => $result,
        ]);
    }

    public function drop(Request $request, AcadStudentEnrolment $enrolment): JsonResponse
    {
        $this->checkPermission($request, 'academics.enrolment.manage', $enrolment->campus_id);
        $this->assertTenantOwnership($enrolment, $this->getTenantOrgId($request->user()));

        $reason = $request->input('reason');
        $updated = $this->enrolmentService->dropEnrolment($enrolment, $reason);

        return response()->json([
            'message' => 'Enrolment dropped successfully.',
            'enrolment' => $updated,
        ]);
    }

    public function withdraw(Request $request, AcadStudentEnrolment $enrolment): JsonResponse
    {
        $this->checkPermission($request, 'academics.enrolment.manage', $enrolment->campus_id);
        $this->assertTenantOwnership($enrolment, $this->getTenantOrgId($request->user()));

        $reason = $request->input('reason');
        $updated = $this->enrolmentService->withdrawEnrolment($enrolment, $reason);

        return response()->json([
            'message' => 'Enrolment withdrawn successfully.',
            'enrolment' => $updated,
        ]);
    }
}
