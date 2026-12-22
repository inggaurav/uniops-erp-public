<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Services\TeachingResourceService;

class TeachingResourceController extends Controller
{
    public function __construct(
        protected TeachingResourceService $resourceService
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

        $resources = TtTeachingResource::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->with('availabilities')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($resources);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'user_id' => 'nullable|integer',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'email' => 'nullable|email|max:200',
            'max_daily_sessions' => 'nullable|integer|min:0',
            'max_consecutive_slots' => 'nullable|integer|min:0',
            'max_weekly_minutes' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            $resource = $this->resourceService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($resource, 201);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }
}
