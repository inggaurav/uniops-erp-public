<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;

class TimetableReadService
{
    /**
     * Get active weekly timetable for a room.
     *
     * @return Collection<int, TtScheduledSession>
     */
    public function getRoomTimetable(TtRoom $room, ?int $planId = null): Collection
    {
        return TtScheduledSession::query()
            ->when($planId, fn ($q) => $q->where('schedule_plan_id', $planId))
            ->when(! $planId, function ($q) use ($room) {
                $q->whereHas('schedulePlan', function ($planQuery) use ($room) {
                    $planQuery->where('campus_id', $room->campus_id)
                        ->where('status', SchedulePlanStatus::PUBLISHED);
                });
            })
            ->where('room_id', $room->id)
            ->with(['courseDelivery.course', 'studentGroup', 'teachingResource', 'exceptions'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Get active weekly timetable for an instructor.
     *
     * @return Collection<int, TtScheduledSession>
     */
    public function getInstructorTimetable(TtTeachingResource $resource, ?int $planId = null): Collection
    {
        return TtScheduledSession::query()
            ->when($planId, fn ($q) => $q->where('schedule_plan_id', $planId))
            ->when(! $planId, function ($q) use ($resource) {
                $q->whereHas('schedulePlan', function ($planQuery) use ($resource) {
                    $planQuery->where('campus_id', $resource->campus_id)
                        ->where('status', SchedulePlanStatus::PUBLISHED);
                });
            })
            ->where('teaching_resource_id', $resource->id)
            ->with(['courseDelivery.course', 'studentGroup', 'room', 'exceptions'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Get active weekly timetable for a student group.
     *
     * @return Collection<int, TtScheduledSession>
     */
    public function getGroupTimetable(TtStudentGroup $group, ?int $planId = null): Collection
    {
        return TtScheduledSession::query()
            ->when($planId, fn ($q) => $q->where('schedule_plan_id', $planId))
            ->when(! $planId, function ($q) use ($group) {
                $q->whereHas('schedulePlan', function ($planQuery) use ($group) {
                    $planQuery->where('campus_id', $group->campus_id)
                        ->where('status', SchedulePlanStatus::PUBLISHED);
                });
            })
            ->where('student_group_id', $group->id)
            ->with(['courseDelivery.course', 'teachingResource', 'room', 'exceptions'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Calculate scheduled weekly contact minutes for an instructor.
     */
    public function calculateWeeklyMinutes(TtTeachingResource $resource, int $planId): int
    {
        $sessions = TtScheduledSession::query()
            ->where('schedule_plan_id', $planId)
            ->where('teaching_resource_id', $resource->id)
            ->get();

        $totalMinutes = 0;
        foreach ($sessions as $session) {
            $totalMinutes += $session->durationMinutes();
        }

        return $totalMinutes;
    }
}
