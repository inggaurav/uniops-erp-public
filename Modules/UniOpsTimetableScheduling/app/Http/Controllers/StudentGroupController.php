<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Services\StudentGroupService;

class StudentGroupController extends Controller
{
    public function __construct(
        protected StudentGroupService $groupService
    ) {}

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

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $groups = TtStudentGroup::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->when($request->filled('scheduling_period_id'), fn ($q) => $q->where('scheduling_period_id', $request->input('scheduling_period_id')))
            ->with(['parentGroup', 'childGroups'])
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($groups);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'program_id' => 'nullable|integer',
            'program_offering_id' => 'nullable|integer',
            'regulation_id' => 'nullable|integer',
            'regulation_term_id' => 'nullable|integer',
            'scheduling_period_id' => 'nullable|integer',
            'parent_group_id' => 'nullable|integer',
            'group_type' => 'nullable|string|max:30',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'expected_strength' => 'nullable|integer|min:0',
        ]);

        try {
            $group = $this->groupService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($group, 201);
        } catch (TimetableValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $group = TtStudentGroup::query()
            ->where('organization_id', $orgId)
            ->with(['parentGroup', 'childGroups'])
            ->find($id);

        if (! $group) {
            return response()->json(['message' => 'Student group not found.'], 404);
        }

        return response()->json($group);
    }
}
