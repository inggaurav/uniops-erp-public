<?php

namespace Modules\UniOpsCurriculumRegulation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumSecurityException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;

class CurriculumRegulationController extends Controller
{
    public function __construct(
        protected CurriculumService $curriculumService
    ) {}

    public function show(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $regulation = CurrRegulation::with(['program', 'gradingScheme.bands', 'terms.courses', 'requirementGroups.courses'])
            ->where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $regulation) {
            return response()->json(['error' => 'Academic regulation not found or access denied.'], 404);
        }

        return response()->json($regulation);
    }

    public function store(Request $request, string $programUuid): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'total_required_credits' => 'required|numeric|min:0',
            'grading_scheme_id' => 'nullable|integer|exists:curr_grading_schemes,id',
            'catalog_year' => 'nullable|integer',
            'admission_year_from' => 'nullable|integer',
            'admission_year_to' => 'nullable|integer',
            'effective_from' => 'nullable|date',
            'effective_until' => 'nullable|date',
            'metadata' => 'nullable|array',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $program = CurrProgram::where('uuid', $programUuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $program) {
            return response()->json(['error' => 'Academic programme not found or access denied.'], 404);
        }

        try {
            $regulation = $this->curriculumService->createRegulation(
                program: $program,
                code: $validated['code'],
                name: $validated['name'],
                totalRequiredCredits: (float) $validated['total_required_credits'],
                gradingSchemeId: $validated['grading_scheme_id'] ?? null,
                catalogYear: isset($validated['catalog_year']) ? (int) $validated['catalog_year'] : null,
                admissionYearFrom: isset($validated['admission_year_from']) ? (int) $validated['admission_year_from'] : null,
                admissionYearTo: isset($validated['admission_year_to']) ? (int) $validated['admission_year_to'] : null,
                effectiveFrom: isset($validated['effective_from']) ? new \DateTime($validated['effective_from']) : null,
                effectiveUntil: isset($validated['effective_until']) ? new \DateTime($validated['effective_until']) : null,
                metadata: $validated['metadata'] ?? []
            );

            return response()->json([
                'message' => 'Regulation draft created successfully.',
                'regulation' => $regulation,
            ], 201);
        } catch (CurriculumValidationException|CurriculumSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function approve(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'approval_reference' => 'nullable|string|max:255',
            'approval_document_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $regulation = CurrRegulation::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $regulation) {
            return response()->json(['error' => 'Regulation not found or access denied.'], 404);
        }

        $approved = $this->curriculumService->approveRegulation(
            regulation: $regulation,
            approvedBy: (int) $user->id,
            approvalReference: $validated['approval_reference'] ?? null,
            approvalDocumentId: $validated['approval_document_id'] ?? null
        );

        return response()->json([
            'message' => 'Regulation approved successfully.',
            'regulation' => $approved,
        ]);
    }

    public function activate(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $regulation = CurrRegulation::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $regulation) {
            return response()->json(['error' => 'Regulation not found or access denied.'], 404);
        }

        $activated = $this->curriculumService->activateRegulation($regulation);

        return response()->json([
            'message' => 'Regulation activated successfully.',
            'regulation' => $activated,
        ]);
    }

    public function structure(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $regulation = CurrRegulation::where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $regulation) {
            return response()->json(['error' => 'Regulation not found or access denied.'], 404);
        }

        $tree = $this->curriculumService->getCurriculumTree($regulation);

        return response()->json($tree);
    }

    protected function getTenantOrgId($user): int
    {
        if (! $user) {
            return 0;
        }

        if (isset($user->current_organization_id)) {
            return (int) $user->current_organization_id;
        }

        return (int) ($user->organizations()->first()?->id ?? 0);
    }
}
