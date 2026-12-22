<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Enums\ExceptionType;
use Modules\UniOpsTimetableScheduling\Events\SessionCancelled;
use Modules\UniOpsTimetableScheduling\Events\SessionRescheduled;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConflictException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtSessionException;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Services\SchedulePlanService;

class ScheduledSessionController extends Controller
{
    public function __construct(
        protected SchedulePlanService $planService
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

        $sessions = TtScheduledSession::query()
            ->whereHas('schedulePlan', fn ($q) => $q->where('organization_id', $orgId))
            ->when($request->filled('schedule_plan_id'), fn ($q) => $q->where('schedule_plan_id', $request->input('schedule_plan_id')))
            ->when($request->filled('room_id'), fn ($q) => $q->where('room_id', $request->input('room_id')))
            ->when($request->filled('student_group_id'), fn ($q) => $q->where('student_group_id', $request->input('student_group_id')))
            ->when($request->filled('teaching_resource_id'), fn ($q) => $q->where('teaching_resource_id', $request->input('teaching_resource_id')))
            ->with(['courseDelivery.course', 'studentGroup', 'room', 'teachingResource'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->paginate($perPage);

        return response()->json($sessions);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'schedule_plan_id' => 'required|integer',
            'course_delivery_id' => 'required|integer',
            'session_requirement_id' => 'nullable|integer',
            'student_group_id' => 'required|integer',
            'teaching_resource_id' => 'nullable|integer',
            'room_id' => 'nullable|integer',
            'day_of_week' => 'required|integer|between:0,6',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'session_type' => 'nullable|string',
            'is_recurring' => 'nullable|boolean',
            'lock_version' => 'nullable|integer',
        ]);

        $plan = TtSchedulePlan::query()
            ->where('organization_id', $orgId)
            ->find($validated['schedule_plan_id']);

        if (! $plan) {
            return response()->json(['message' => 'Schedule plan not found.'], 404);
        }

        try {
            $session = $this->planService->addSession($plan, $validated);

            return response()->json($session, 201);
        } catch (TimetableConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'conflicts' => $e->getConflicts(),
            ], 422);
        } catch (TimetableConcurrencyException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $session = TtScheduledSession::query()
            ->whereHas('schedulePlan', fn ($q) => $q->where('organization_id', $orgId))
            ->find($id);

        if (! $session) {
            return response()->json(['message' => 'Scheduled session not found.'], 404);
        }

        $validated = $request->validate([
            'room_id' => 'nullable|integer',
            'teaching_resource_id' => 'nullable|integer',
            'day_of_week' => 'nullable|integer|between:0,6',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i',
            'expected_updated_at' => 'nullable|string',
        ]);

        try {
            $updated = $this->planService->updateSession($session, $validated);

            return response()->json($updated);
        } catch (TimetableConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'conflicts' => $e->getConflicts(),
            ], 422);
        } catch (TimetableConcurrencyException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $session = TtScheduledSession::query()
            ->whereHas('schedulePlan', fn ($q) => $q->where('organization_id', $orgId))
            ->find($id);

        if (! $session) {
            return response()->json(['message' => 'Scheduled session not found.'], 404);
        }

        try {
            $this->planService->removeSession($session);

            return response()->json(['message' => 'Session removed.']);
        } catch (TimetableLifecycleException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function exceptions(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $session = TtScheduledSession::query()
            ->whereHas('schedulePlan', fn ($q) => $q->where('organization_id', $orgId))
            ->find($id);

        if (! $session) {
            return response()->json(['message' => 'Scheduled session not found.'], 404);
        }

        $exceptions = $session->exceptions()->with(['replacementRoom', 'replacementResource'])->get();

        return response()->json($exceptions);
    }

    public function addException(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $session = TtScheduledSession::query()
            ->whereHas('schedulePlan', fn ($q) => $q->where('organization_id', $orgId))
            ->with('schedulePlan')
            ->find($id);

        if (! $session) {
            return response()->json(['message' => 'Scheduled session not found.'], 404);
        }

        $validated = $request->validate([
            'exception_date' => 'required|date',
            'exception_type' => 'required|string',
            'replacement_room_id' => 'nullable|integer',
            'replacement_resource_id' => 'nullable|integer',
            'replacement_start_time' => 'nullable|date_format:H:i',
            'replacement_end_time' => 'nullable|date_format:H:i',
            'reason' => 'nullable|string',
        ]);

        $campusId = (int) $session->schedulePlan->campus_id;

        // Verify replacement room belongs to the same campus
        if (! empty($validated['replacement_room_id'])) {
            $room = TtRoom::find($validated['replacement_room_id']);
            if (! $room || (int) $room->campus_id !== $campusId || (int) $room->organization_id !== $orgId) {
                return response()->json(['message' => 'Replacement room belongs to a different campus or organization.'], 422);
            }
        }

        // Verify replacement resource belongs to the same campus
        if (! empty($validated['replacement_resource_id'])) {
            $resource = TtTeachingResource::find($validated['replacement_resource_id']);
            if (! $resource || (int) $resource->campus_id !== $campusId || (int) $resource->organization_id !== $orgId) {
                return response()->json(['message' => 'Replacement resource belongs to a different campus or organization.'], 422);
            }
        }

        $exception = TtSessionException::query()->updateOrCreate(
            [
                'scheduled_session_id' => $session->id,
                'exception_date' => $validated['exception_date'],
            ],
            [
                'exception_type' => $validated['exception_type'],
                'replacement_room_id' => $validated['replacement_room_id'] ?? null,
                'replacement_resource_id' => $validated['replacement_resource_id'] ?? null,
                'replacement_start_time' => $validated['replacement_start_time'] ?? null,
                'replacement_end_time' => $validated['replacement_end_time'] ?? null,
                'reason' => $validated['reason'] ?? null,
                'created_by' => $request->user()?->id,
            ]
        );

        if ($validated['exception_type'] === ExceptionType::CANCELLED->value) {
            SessionCancelled::dispatch($session, $exception);
        } else {
            SessionRescheduled::dispatch($session, $exception);
        }

        return response()->json($exception, 201);
    }
}
