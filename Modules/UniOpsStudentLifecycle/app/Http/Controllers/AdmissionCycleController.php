<?php

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Services\AdmissionCycleService;

class AdmissionCycleController extends Controller
{
    public function __construct(protected AdmissionCycleService $cycleService) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = (int) $request->user()->current_organization_id;
        $cycles = StudAdmissionCycle::where('organization_id', $orgId)
            ->with(['offerings.program', 'offerings.campus'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($cycles);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = (int) $request->user()->current_organization_id;

        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'academic_year' => 'required|string|max:30',
            'intake_term' => 'nullable|string|max:50',
            'application_open_at' => 'nullable|date',
            'application_close_at' => 'nullable|date',
            'admission_start_at' => 'nullable|date',
            'admission_end_at' => 'nullable|date',
            'status' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $cycle = $this->cycleService->createCycle(
            organizationId: $orgId,
            code: $validated['code'],
            name: $validated['name'],
            academicYear: $validated['academic_year'],
            intakeTerm: $validated['intake_term'] ?? 'Fall',
            applicationOpenAt: isset($validated['application_open_at']) ? new \DateTime($validated['application_open_at']) : null,
            applicationCloseAt: isset($validated['application_close_at']) ? new \DateTime($validated['application_close_at']) : null,
            admissionStartAt: isset($validated['admission_start_at']) ? new \DateTime($validated['admission_start_at']) : null,
            admissionEndAt: isset($validated['admission_end_at']) ? new \DateTime($validated['admission_end_at']) : null,
            status: $validated['status'] ?? 'DRAFT',
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($cycle, 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = (int) $request->user()->current_organization_id;
        $cycle = StudAdmissionCycle::where('organization_id', $orgId)
            ->with(['offerings.program', 'offerings.campus'])
            ->findOrFail($id);

        return response()->json($cycle);
    }

    public function storeOffering(Request $request, int $cycleId): JsonResponse
    {
        $orgId = (int) $request->user()->current_organization_id;
        $cycle = StudAdmissionCycle::where('organization_id', $orgId)->findOrFail($cycleId);

        $validated = $request->validate([
            'program_id' => 'required|integer',
            'program_offering_id' => 'nullable|integer',
            'campus_id' => 'nullable|integer',
            'capacity' => 'nullable|integer|min:1',
            'application_limit' => 'nullable|integer|min:1',
            'admission_category' => 'nullable|string|max:100',
            'application_fee' => 'nullable|numeric|min:0',
            'open_from' => 'nullable|date',
            'open_until' => 'nullable|date',
            'eligibility_criteria' => 'nullable|array',
            'metadata' => 'nullable|array',
        ]);

        $program = CurrProgram::where('organization_id', $orgId)->findOrFail($validated['program_id']);
        $progOffering = isset($validated['program_offering_id'])
            ? CurrProgramOffering::where('organization_id', $orgId)->find($validated['program_offering_id'])
            : null;
        $campus = isset($validated['campus_id'])
            ? Campus::where('organization_id', $orgId)->find($validated['campus_id'])
            : null;

        $offering = $this->cycleService->createOffering(
            cycle: $cycle,
            program: $program,
            programOffering: $progOffering,
            campus: $campus,
            capacity: $validated['capacity'] ?? 60,
            applicationLimit: $validated['application_limit'] ?? null,
            admissionCategory: $validated['admission_category'] ?? null,
            applicationFee: isset($validated['application_fee']) ? (float) $validated['application_fee'] : null,
            openFrom: isset($validated['open_from']) ? new \DateTime($validated['open_from']) : null,
            openUntil: isset($validated['open_until']) ? new \DateTime($validated['open_until']) : null,
            eligibilityCriteria: $validated['eligibility_criteria'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($offering, 201);
    }
}
