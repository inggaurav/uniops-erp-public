<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCalculationService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AcadAttendanceReportController extends BaseAcademicsAttendanceController
{
    public function __construct(
        protected AttendanceCalculationService $calculationService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $this->checkPermission($request, 'attendance.reports.view', $request->filled('campus_id') ? (int) $request->input('campus_id') : null);

        $orgId = $this->getTenantOrgId($request->user());
        $deliveryId = $request->filled('course_delivery_id') ? (int) $request->input('course_delivery_id') : null;

        $defaulters = [];
        $selectedDelivery = null;

        if ($deliveryId) {
            $selectedDelivery = TtCourseDelivery::with('course')->find($deliveryId);
            if ($selectedDelivery && $selectedDelivery->organization_id === $orgId) {
                $defaulters = $this->calculationService->getCourseDefaulterList($deliveryId);
            } else {
                $selectedDelivery = null;
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'defaulters' => $defaulters,
                'delivery' => $selectedDelivery,
            ]);
        }

        return Inertia::render('Academics/Reports/AttendanceSummary', [
            'defaulters' => $defaulters,
            'selectedDelivery' => $selectedDelivery,
            'filters' => $request->only(['course_delivery_id', 'campus_id']),
            'campuses' => Campus::query()->where('organization_id', $orgId)->get(['id', 'name', 'code']),
            'deliveries' => TtCourseDelivery::query()->where('organization_id', $orgId)->get(['id', 'delivery_code', 'section_code']),
        ]);
    }

    public function defaulters(Request $request, int $courseDeliveryId): JsonResponse
    {
        $delivery = TtCourseDelivery::findOrFail($courseDeliveryId);
        $this->assertTenantOwnership($delivery, $this->getTenantOrgId($request->user()));
        $this->checkPermission($request, 'attendance.reports.view', $delivery->campus_id);

        $threshold = $request->filled('threshold') ? (float) $request->input('threshold') : null;
        $defaulters = $this->calculationService->getCourseDefaulterList($courseDeliveryId, $threshold);

        return response()->json([
            'course_delivery_id' => $courseDeliveryId,
            'defaulters' => $defaulters,
            'count' => count($defaulters),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => 'required|integer',
            'course_delivery_id' => 'nullable|integer',
            'regulation_term_id' => 'nullable|integer',
        ]);

        $campusId = null;
        if (! empty($validated['course_delivery_id'])) {
            $delivery = TtCourseDelivery::find((int) $validated['course_delivery_id']);
            if ($delivery) {
                $this->assertTenantOwnership($delivery, $this->getTenantOrgId($request->user()));
                $campusId = $delivery->campus_id;
            }
        }

        $this->checkPermission($request, 'attendance.reports.view', $campusId);

        if (! empty($validated['course_delivery_id'])) {
            $result = $this->calculationService->calculateStudentCourseAttendance(
                (int) $validated['student_id'],
                (int) $validated['course_delivery_id']
            );
        } elseif (! empty($validated['regulation_term_id'])) {
            $result = $this->calculationService->calculateStudentTermSummary(
                (int) $validated['student_id'],
                (int) $validated['regulation_term_id']
            );
        } else {
            return response()->json(['error' => 'Either course_delivery_id or regulation_term_id is required.'], 422);
        }

        return response()->json($result);
    }
}
