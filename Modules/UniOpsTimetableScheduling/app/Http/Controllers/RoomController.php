<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Services\RoomService;

class RoomController extends Controller
{
    public function __construct(
        protected RoomService $roomService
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

        $rooms = TtRoom::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->with('features')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($rooms);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'building' => 'nullable|string|max:100',
            'floor' => 'nullable|string|max:20',
            'room_type' => 'nullable|string|max:30',
            'capacity' => 'required|integer|min:0',
            'is_accessible' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'feature_ids' => 'nullable|array',
        ]);

        try {
            $room = $this->roomService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($room, 201);
        } catch (TimetableValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $room = TtRoom::query()
            ->where('organization_id', $orgId)
            ->with('features')
            ->find($id);

        if (! $room) {
            return response()->json(['message' => 'Room not found.'], 404);
        }

        return response()->json($room);
    }
}
