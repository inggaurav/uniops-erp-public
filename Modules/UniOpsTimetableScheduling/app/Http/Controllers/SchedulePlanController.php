<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Services\SchedulePlanService;
use Modules\UniOpsTimetableScheduling\Services\TimetableGenerationService;
use Modules\UniOpsTimetableScheduling\Services\TimetablePublicationService;

class SchedulePlanController extends Controller
{
    public function __construct(
        protected SchedulePlanService $planService,
        protected TimetableGenerationService $generationService,
        protected TimetablePublicationService $publicationService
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

        $plans = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->when($request->filled('scheduling_period_id'), fn ($q) => $q->where('scheduling_period_id', $request->input('scheduling_period_id')))
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        return response()->json($plans);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'scheduling_period_id' => 'required|integer',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'version' => 'nullable|integer',
            'generation_mode' => 'nullable|string',
        ]);

        try {
            $plan = $this->planService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($plan, 201);
        } catch (TimetableValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->with(['scheduledSessions.courseDelivery.course', 'scheduledSessions.room', 'scheduledSessions.studentGroup'])
            ->find($id);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        return response()->json($plan);
    }

    public function generate(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->find($id);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        try {
            $result = $this->generationService->generate($plan, $request->user()?->id);

            return response()->json($result);
        } catch (TimetableConcurrencyException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function validatePlan(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->find($id);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        $result = $this->planService->validatePlan($plan);

        return response()->json($result);
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->find($id);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        try {
            $published = $this->publicationService->publish($plan, $request->user()?->id);

            return response()->json($published);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
