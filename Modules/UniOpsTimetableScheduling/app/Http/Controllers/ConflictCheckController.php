<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Services\TimetableConflictService;

class ConflictCheckController extends Controller
{
    public function __construct(
        protected TimetableConflictService $conflictService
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

    public function check(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'schedule_plan_id' => 'required|integer',
            'room_id' => 'nullable|integer',
            'teaching_resource_id' => 'nullable|integer',
            'student_group_id' => 'required|integer',
            'day_of_week' => 'required|integer|between:0,6',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'session_type' => 'nullable|string',
            'expected_strength' => 'nullable|integer',
            'exclude_session_id' => 'nullable|integer',
        ]);

        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->find($validated['schedule_plan_id']);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        $conflicts = $this->conflictService->detectConflicts($plan, $validated);

        return response()->json([
            'has_conflicts' => ! empty($conflicts),
            'conflict_count' => count($conflicts),
            'conflicts' => $conflicts,
        ]);
    }
}
