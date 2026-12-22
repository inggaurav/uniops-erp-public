<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\SlotType;
use Modules\UniOpsTimetableScheduling\Models\TtTimeSlot;

class TimeSlotController extends Controller
{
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

        $slots = TtTimeSlot::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->orderBy('sequence')
            ->orderBy('start_time')
            ->paginate($perPage);

        return response()->json($slots);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'scheduling_period_id' => 'nullable|integer',
            'code' => 'required|string|max:30',
            'label' => 'required|string|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'slot_type' => 'nullable|string',
            'sequence' => 'nullable|integer',
        ]);

        if (strtotime($validated['start_time']) >= strtotime($validated['end_time'])) {
            return response()->json(['message' => 'start_time must be strictly before end_time.'], 422);
        }

        $campus = Campus::query()->find($validated['campus_id']);
        if (! $campus || (int) $campus->organization_id !== $orgId) {
            return response()->json(['message' => 'Campus not found or foreign.'], 403);
        }

        $slotType = isset($validated['slot_type']) ? SlotType::from($validated['slot_type']) : SlotType::TEACHING;

        $slot = TtTimeSlot::query()->create([
            'organization_id' => $orgId,
            'campus_id' => $campus->id,
            'scheduling_period_id' => $validated['scheduling_period_id'] ?? null,
            'code' => $validated['code'],
            'label' => $validated['label'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'slot_type' => $slotType,
            'sequence' => (int) ($validated['sequence'] ?? 0),
            'is_active' => true,
        ]);

        return response()->json($slot, 201);
    }
}
