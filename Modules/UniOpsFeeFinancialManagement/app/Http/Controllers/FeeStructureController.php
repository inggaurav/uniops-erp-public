<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructure;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructureVersion;
use Modules\UniOpsFeeFinancialManagement\Services\FeeStructureService;

class FeeStructureController extends BaseFeeController
{
    public function __construct(
        protected FeeStructureService $structureService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $structures = FeeStructure::where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->when($request->filled('academic_year'), fn ($q) => $q->where('academic_year', $request->input('academic_year')))
            ->with(['versions.components.head'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($structures);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $structure = FeeStructure::with(['versions.components.head'])->findOrFail($id);
        $this->assertTenantOwnership($structure, $orgId);

        return response()->json($structure);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'nullable|integer',
            'program_id' => 'nullable|integer',
            'program_offering_id' => 'nullable|integer',
            'regulation_id' => 'nullable|integer',
            'academic_year' => 'required|string|max:20',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'description' => 'nullable|string',
        ]);

        $structure = $this->structureService->createStructure($orgId, $validated, $request->user());

        return response()->json($structure, 201);
    }

    public function createVersion(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $structure = FeeStructure::findOrFail($id);
        $this->assertTenantOwnership($structure, $orgId);

        $validated = $request->validate([
            'components' => 'required|array|min:1',
            'components.*.fee_head_id' => 'required|integer',
            'components.*.amount' => 'required|numeric|min:0',
            'components.*.domicile_tier' => 'nullable|string',
            'components.*.installment_sequence' => 'nullable|integer|min:1',
            'components.*.due_date' => 'nullable|date',
            'version_data' => 'nullable|array',
        ]);

        $version = $this->structureService->createVersion(
            $structure,
            $validated['components'],
            $validated['version_data'] ?? [],
            $request->user()
        );

        return response()->json($version, 201);
    }

    public function publishVersion(int $id, int $versionId, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $structure = FeeStructure::findOrFail($id);
        $this->assertTenantOwnership($structure, $orgId);

        $version = FeeStructureVersion::where('fee_structure_id', $structure->id)
            ->where('id', $versionId)
            ->firstOrFail();

        $published = $this->structureService->publishVersion($version, $request->user());

        return response()->json($published);
    }
}
