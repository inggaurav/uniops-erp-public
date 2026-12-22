<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Enums\SchedulingPeriodStatus;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Modules\UniOpsTimetableScheduling\Services\SchedulingPeriodService;

class SchedulingPeriodController extends Controller
{
    public function __construct(
        protected SchedulingPeriodService $periodService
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

        $query = TtSchedulingPeriod::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->orderBy('id', 'desc');

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'academic_year' => 'nullable|string|max:20',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'timezone' => 'nullable|string|max:50',
            'working_days' => 'nullable|array',
        ]);

        try {
            $period = $this->periodService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($period, 201);
        } catch (TimetableValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $period = TtSchedulingPeriod::query()
            ->where('organization_id', $orgId)
            ->find($id);

        if (! $period) {
            return response()->json(['message' => 'Scheduling period not found.'], 404);
        }

        return response()->json($period);
    }

    public function transition(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $period = TtSchedulingPeriod::query()
            ->where('organization_id', $orgId)
            ->find($id);

        if (! $period) {
            return response()->json(['message' => 'Scheduling period not found.'], 404);
        }

        $validated = $request->validate([
            'status' => 'required|string',
        ]);

        try {
            $target = SchedulingPeriodStatus::from($validated['status']);
            $period = $this->periodService->transition($period, $target);

            return response()->json($period);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
