<?php

namespace Modules\UniOpsCurriculumRegulation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumSecurityException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;

class CurriculumProgramController extends Controller
{
    public function __construct(
        protected CurriculumService $curriculumService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $query = CurrProgram::with(['regulations', 'offerings'])
            ->where('organization_id', $orgId);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->get('department_id'));
        }

        if ($request->has('faculty_id')) {
            $query->where('faculty_id', $request->get('faculty_id'));
        }

        if ($request->has('search')) {
            $term = $request->get('search');
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('code', 'like', "%{$term}%");
            });
        }

        $programs = $query->paginate((int) $request->get('per_page', 20));

        return response()->json($programs);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'short_name' => 'nullable|string|max:100',
            'university_id' => 'nullable|integer',
            'faculty_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'award_type' => 'nullable|string',
            'level' => 'nullable|string',
            'duration_value' => 'nullable|integer|min:1',
            'duration_unit' => 'nullable|string',
            'default_semesters' => 'nullable|integer|min:1',
            'total_required_credits' => 'nullable|numeric|min:0',
            'metadata' => 'nullable|array',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);
        $workspaceId = $user->current_workspace_id ?? $user->workspaces()->first()?->id ?? null;

        try {
            $program = $this->curriculumService->createProgram(
                code: $validated['code'],
                name: $validated['name'],
                organizationId: $orgId,
                workspaceId: $workspaceId,
                universityId: $validated['university_id'] ?? null,
                facultyId: $validated['faculty_id'] ?? null,
                departmentId: $validated['department_id'] ?? null,
                shortName: $validated['short_name'] ?? null,
                awardType: $validated['award_type'] ?? 'bachelor',
                level: $validated['level'] ?? 'undergraduate',
                durationValue: (int) ($validated['duration_value'] ?? 4),
                durationUnit: $validated['duration_unit'] ?? 'years',
                defaultSemesters: (int) ($validated['default_semesters'] ?? 8),
                totalRequiredCredits: isset($validated['total_required_credits']) ? (float) $validated['total_required_credits'] : null,
                metadata: $validated['metadata'] ?? []
            );

            return response()->json([
                'message' => 'Academic programme created successfully.',
                'program' => $program,
            ], 201);
        } catch (CurriculumValidationException|CurriculumSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $program = CurrProgram::with(['regulations.terms.courses', 'offerings'])
            ->where('uuid', $uuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $program) {
            return response()->json(['error' => 'Academic programme not found or access denied.'], 404);
        }

        return response()->json($program);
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
