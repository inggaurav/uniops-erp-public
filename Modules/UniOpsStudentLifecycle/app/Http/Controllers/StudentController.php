<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Models\StudGuardian;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsStudentLifecycle\Services\StudentService;

class StudentController extends BaseStudentLifecycleController
{
    public function __construct(protected StudentService $studentService) {}

    public function index(Request $request): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $filters = $request->only(['student_number', 'name', 'email', 'program_id', 'regulation_id', 'campus_id', 'status']);
        $perPage = (int) $request->input('per_page', 15);

        $students = $this->studentService->searchStudents($orgId, $filters, $perPage);

        return response()->json($students);
    }

    public function indexWeb(Request $request): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $query = StudStudent::where('organization_id', $orgId)
            ->with(['program', 'regulation', 'campus', 'admission']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('student_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('primary_email', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('current_status', $status);
        }

        $students = $query->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('UniOps/StudentLifecycle/Students', [
            'students' => $students,
            'filters' => $request->only(['search', 'status']),
            'canManage' => true,
        ]);
    }

    public function showWeb(Request $request, int $id): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $student = StudStudent::where('organization_id', $orgId)
            ->with(['program', 'regulation', 'campus', 'admission', 'guardians.guardian', 'addresses'])
            ->findOrFail($id);

        return Inertia::render('UniOps/StudentLifecycle/StudentDetail', [
            'student' => $student,
            'canManage' => true,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $student = StudStudent::where('organization_id', $orgId)
            ->with(['program', 'regulation', 'campus', 'admission', 'guardians', 'addresses'])
            ->findOrFail($id);

        return response()->json($student);
    }

    public function updateProfile(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $student = StudStudent::where('organization_id', $orgId)->findOrFail($id);

        $validated = $request->validate([
            'first_name' => 'nullable|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'primary_email' => 'nullable|email|max:150',
            'primary_phone' => 'nullable|string|max:50',
            'metadata' => 'nullable|array',
        ]);

        $updated = $this->studentService->updateStudentProfile($student, $validated);

        return response()->json($updated);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $student = StudStudent::where('organization_id', $orgId)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|string',
            'reason' => 'nullable|string|max:255',
        ]);

        $updated = $this->studentService->updateStudentStatus(
            student: $student,
            status: $validated['status'],
            reason: $validated['reason'] ?? null
        );

        return response()->json($updated);
    }

    public function linkGuardian(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $student = StudStudent::where('organization_id', $orgId)->findOrFail($id);

        $validated = $request->validate([
            'guardian_id' => 'required|integer',
            'relationship_type' => 'nullable|string|max:50',
            'is_primary' => 'nullable|boolean',
            'is_emergency_contact' => 'nullable|boolean',
            'can_receive_academic_updates' => 'nullable|boolean',
            'can_receive_financial_updates' => 'nullable|boolean',
        ]);

        $guardian = StudGuardian::where('organization_id', $orgId)->findOrFail($validated['guardian_id']);

        $link = $this->studentService->linkGuardianToStudent(
            student: $student,
            guardian: $guardian,
            relationshipType: $validated['relationship_type'] ?? 'GUARDIAN',
            isPrimary: $validated['is_primary'] ?? false,
            isEmergencyContact: $validated['is_emergency_contact'] ?? false,
            canReceiveAcademicUpdates: $validated['can_receive_academic_updates'] ?? true,
            canReceiveFinancialUpdates: $validated['can_receive_financial_updates'] ?? true
        );

        return response()->json($link, 201);
    }
}
