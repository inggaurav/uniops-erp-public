<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsTimetableScheduling\Enums\AvailabilityType;
use Modules\UniOpsTimetableScheduling\Enums\ConflictType;
use Modules\UniOpsTimetableScheduling\Enums\SessionType;
use Modules\UniOpsTimetableScheduling\Enums\SlotType;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Models\TtTimeSlot;

class TimetableConflictService
{
    /**
     * Normalize time strings (H:i, H:i:s, H:i:s.000) to standard H:i:s.
     */
    public static function normalizeTime(string $time): string
    {
        $time = trim($time);
        if (str_contains($time, '.')) {
            $parts = explode('.', $time);
            $time = $parts[0];
        }
        $ts = strtotime($time);
        if ($ts === false) {
            return $time;
        }

        return date('H:i:s', $ts);
    }

    /**
     * Check if intervals are adjacent (sharing a boundary without overlapping).
     */
    public static function areAdjacent(string $start1, string $end1, string $start2, string $end2): bool
    {
        $e1 = self::normalizeTime($end1);
        $s1 = self::normalizeTime($start1);
        $e2 = self::normalizeTime($end2);
        $s2 = self::normalizeTime($start2);

        return $e1 === $s2 || $e2 === $s1;
    }

    /**
     * Detect all conflicts for a proposed session in a schedule plan.
     *
     * @param  array{
     *     room_id?: int|null,
     *     teaching_resource_id?: int|null,
     *     student_group_id: int,
     *     day_of_week: int,
     *     start_time: string,
     *     end_time: string,
     *     session_type?: SessionType|string,
     *     expected_strength?: int,
     *     exclude_session_id?: int|null,
     *     required_features?: array<int|string>|null,
     *     specific_date?: string|null
     * }  $proposed
     * @return array<int, array{type: string, message: string, details?: array<string, mixed>}>
     */
    public function detectConflicts(TtSchedulePlan $plan, array $proposed): array
    {
        $conflicts = [];
        $dayOfWeek = (int) $proposed['day_of_week'];
        $startTime = self::normalizeTime($proposed['start_time']);
        $endTime = self::normalizeTime($proposed['end_time']);
        $excludeId = $proposed['exclude_session_id'] ?? null;

        $sessionType = $proposed['session_type'] ?? SessionType::LECTURE;
        if (is_string($sessionType)) {
            $sessionType = SessionType::from($sessionType);
        }

        // 1. Time validity: end must be strictly after start
        if (strtotime($startTime) >= strtotime($endTime)) {
            $conflicts[] = [
                'type' => ConflictType::WORKING_HOURS->value,
                'message' => 'Session end time must be strictly after start time.',
            ];
        }

        // 2. Working days validation from scheduling period
        $period = $plan->schedulingPeriod;
        if ($period && ! empty($period->working_days)) {
            $workingDays = is_array($period->working_days)
                ? $period->working_days
                : json_decode((string) $period->working_days, true);
            if (is_array($workingDays) && ! in_array($dayOfWeek, array_map('intval', $workingDays), true)) {
                $conflicts[] = [
                    'type' => ConflictType::WORKING_HOURS->value,
                    'message' => "Day {$dayOfWeek} is not an active working day for scheduling period {$period->code}.",
                    'details' => ['day_of_week' => $dayOfWeek, 'working_days' => $workingDays],
                ];
            }
        }

        // 3. Specific date range validation
        if (! empty($proposed['specific_date']) && $period) {
            $specDate = date('Y-m-d', strtotime((string) $proposed['specific_date']));
            $pStart = date('Y-m-d', strtotime((string) $period->start_date));
            $pEnd = date('Y-m-d', strtotime((string) $period->end_date));
            if ($specDate < $pStart || $specDate > $pEnd) {
                $conflicts[] = [
                    'type' => ConflictType::WORKING_HOURS->value,
                    'message' => "Specific date {$specDate} is outside scheduling period date range ({$pStart} to {$pEnd}).",
                    'details' => ['specific_date' => $specDate, 'start_date' => $pStart, 'end_date' => $pEnd],
                ];
            }
        }

        // 4. Room Double-Booking, Features, and Capacity
        $roomId = isset($proposed['room_id']) ? (int) $proposed['room_id'] : null;
        if ($roomId) {
            $room = TtRoom::query()->find($roomId);
            if ($room) {
                // Tenant and Campus scoping checks (sanitize message to prevent leaking foreign entity names)
                if ((int) $room->organization_id !== (int) $plan->organization_id) {
                    $conflicts[] = [
                        'type' => ConflictType::CAMPUS_MISMATCH->value,
                        'message' => 'The specified room is invalid or inaccessible.',
                    ];
                } elseif ((int) $room->campus_id !== (int) $plan->campus_id) {
                    $conflicts[] = [
                        'type' => ConflictType::CAMPUS_MISMATCH->value,
                        'message' => "Room {$room->code} belongs to a different campus.",
                    ];
                }

                // Overlap check with other sessions in the same plan
                $overlappingRoomSession = TtScheduledSession::query()
                    ->where('schedule_plan_id', $plan->id)
                    ->where('room_id', $roomId)
                    ->where('day_of_week', $dayOfWeek)
                    ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                    ->where(function ($q) use ($startTime, $endTime) {
                        $q->where('start_time', '<', $endTime)
                            ->where('end_time', '>', $startTime);
                    })
                    ->first();

                if ($overlappingRoomSession) {
                    $conflicts[] = [
                        'type' => ConflictType::ROOM_CONFLICT->value,
                        'message' => "Room is already booked on day {$dayOfWeek} between {$overlappingRoomSession->start_time} and {$overlappingRoomSession->end_time}.",
                        'details' => ['conflicting_session_id' => $overlappingRoomSession->id],
                    ];
                }

                // Room Capacity Check
                $group = TtStudentGroup::query()->find($proposed['student_group_id']);
                $strength = $proposed['expected_strength'] ?? ($group?->expected_strength ?? 0);
                if ($room->capacity > 0 && $strength > $room->capacity) {
                    $conflicts[] = [
                        'type' => ConflictType::ROOM_CAPACITY->value,
                        'message' => "Room capacity ({$room->capacity}) is less than expected group strength ({$strength}).",
                        'details' => ['capacity' => $room->capacity, 'required' => $strength],
                    ];
                }

                // Room Type Compatibility Check
                if (! $room->room_type->isCompatibleWith($sessionType)) {
                    $conflicts[] = [
                        'type' => ConflictType::ROOM_TYPE_MISMATCH->value,
                        'message' => "Room type {$room->room_type->value} is incompatible with session type {$sessionType->value}.",
                        'details' => ['room_type' => $room->room_type->value, 'session_type' => $sessionType->value],
                    ];
                }

                // Room Feature Requirements Check
                if (! empty($proposed['required_features']) && is_array($proposed['required_features'])) {
                    $assignedFeatureIds = $room->features()->pluck('tt_room_features.id')->all();
                    $assignedFeatureCodes = $room->features()->pluck('tt_room_features.code')->all();

                    foreach ($proposed['required_features'] as $reqFeat) {
                        $hasFeat = in_array($reqFeat, $assignedFeatureIds, true)
                            || in_array((string) $reqFeat, $assignedFeatureCodes, true)
                            || in_array((int) $reqFeat, $assignedFeatureIds, true);
                        if (! $hasFeat) {
                            $conflicts[] = [
                                'type' => ConflictType::ROOM_FEATURE_MISMATCH->value,
                                'message' => "Room {$room->code} lacks required feature: {$reqFeat}.",
                                'details' => ['missing_feature' => $reqFeat],
                            ];
                        }
                    }
                }
            }
        }

        // 5. Instructor Double-Booking, Availability, and Workload Limits
        $resourceId = isset($proposed['teaching_resource_id']) ? (int) $proposed['teaching_resource_id'] : null;
        if ($resourceId) {
            $resource = TtTeachingResource::query()->find($resourceId);
            if ($resource) {
                // Tenant and Campus scoping checks (sanitize message to prevent leaking foreign names)
                if ((int) $resource->organization_id !== (int) $plan->organization_id) {
                    $conflicts[] = [
                        'type' => ConflictType::CAMPUS_MISMATCH->value,
                        'message' => 'The specified teaching resource is invalid or inaccessible.',
                    ];
                } elseif ((int) $resource->campus_id !== (int) $plan->campus_id) {
                    $conflicts[] = [
                        'type' => ConflictType::CAMPUS_MISMATCH->value,
                        'message' => "Teaching resource {$resource->name} belongs to a different campus.",
                    ];
                }

                // Double booking in same plan
                $overlappingResourceSession = TtScheduledSession::query()
                    ->where('schedule_plan_id', $plan->id)
                    ->where('teaching_resource_id', $resourceId)
                    ->where('day_of_week', $dayOfWeek)
                    ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                    ->where(function ($q) use ($startTime, $endTime) {
                        $q->where('start_time', '<', $endTime)
                            ->where('end_time', '>', $startTime);
                    })
                    ->first();

                if ($overlappingResourceSession) {
                    $conflicts[] = [
                        'type' => ConflictType::INSTRUCTOR_CONFLICT->value,
                        'message' => "Instructor is already booked on day {$dayOfWeek} between {$overlappingResourceSession->start_time} and {$overlappingResourceSession->end_time}.",
                        'details' => ['conflicting_session_id' => $overlappingResourceSession->id],
                    ];
                }

                // Check unavailable slots in TtResourceAvailability with effective/expiry and campus checks
                $today = date('Y-m-d');
                $isUnavailable = $resource->availabilities()
                    ->where('day_of_week', $dayOfWeek)
                    ->where('availability_type', AvailabilityType::UNAVAILABLE)
                    ->where(function ($q) use ($plan) {
                        $q->whereNull('campus_id')->orWhere('campus_id', $plan->campus_id);
                    })
                    ->where(function ($q) use ($today) {
                        $q->where(fn ($sub) => $sub->whereNull('effective_date')->orWhere('effective_date', '<=', $today))
                            ->where(fn ($sub) => $sub->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today));
                    })
                    ->where(function ($q) use ($startTime, $endTime) {
                        $q->where('start_time', '<', $endTime)
                            ->where('end_time', '>', $startTime);
                    })
                    ->exists();

                if ($isUnavailable) {
                    $conflicts[] = [
                        'type' => ConflictType::INSTRUCTOR_UNAVAILABLE->value,
                        'message' => "Instructor has marked day {$dayOfWeek} {$startTime}-{$endTime} as unavailable.",
                    ];
                }

                // Max daily sessions check
                if ($resource->max_daily_sessions !== null && $resource->max_daily_sessions > 0) {
                    $dailyCount = TtScheduledSession::query()
                        ->where('schedule_plan_id', $plan->id)
                        ->where('teaching_resource_id', $resourceId)
                        ->where('day_of_week', $dayOfWeek)
                        ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                        ->count();

                    if ($dailyCount >= $resource->max_daily_sessions) {
                        $conflicts[] = [
                            'type' => ConflictType::MAX_DAILY_EXCEEDED->value,
                            'message' => "Instructor has reached max daily session limit of {$resource->max_daily_sessions}.",
                            'details' => ['max_daily_sessions' => $resource->max_daily_sessions, 'current_count' => $dailyCount],
                        ];
                    }
                }

                // Max weekly minutes check
                if ($resource->max_weekly_minutes !== null && $resource->max_weekly_minutes > 0) {
                    $weeklySessions = TtScheduledSession::query()
                        ->where('schedule_plan_id', $plan->id)
                        ->where('teaching_resource_id', $resourceId)
                        ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                        ->get();

                    $existingWeeklyMinutes = 0;
                    foreach ($weeklySessions as $s) {
                        $existingWeeklyMinutes += $s->durationMinutes();
                    }

                    $proposedMinutes = (int) ((strtotime($endTime) - strtotime($startTime)) / 60);
                    if (($existingWeeklyMinutes + $proposedMinutes) > $resource->max_weekly_minutes) {
                        $conflicts[] = [
                            'type' => ConflictType::MAX_WEEKLY_EXCEEDED->value,
                            'message' => "Instructor exceeds weekly workload limit of {$resource->max_weekly_minutes} minutes.",
                            'details' => ['max_weekly_minutes' => $resource->max_weekly_minutes, 'total_minutes' => $existingWeeklyMinutes + $proposedMinutes],
                        ];
                    }
                }

                // Max consecutive slots check
                if ($resource->max_consecutive_slots !== null && $resource->max_consecutive_slots > 0) {
                    $daySessions = TtScheduledSession::query()
                        ->where('schedule_plan_id', $plan->id)
                        ->where('teaching_resource_id', $resourceId)
                        ->where('day_of_week', $dayOfWeek)
                        ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                        ->get();

                    $allDayIntervals = [];
                    foreach ($daySessions as $s) {
                        $allDayIntervals[] = [
                            'start' => self::normalizeTime((string) $s->start_time),
                            'end' => self::normalizeTime((string) $s->end_time),
                        ];
                    }
                    $allDayIntervals[] = ['start' => $startTime, 'end' => $endTime];
                    usort($allDayIntervals, fn ($a, $b) => strcmp($a['start'], $b['start']));

                    $maxConsecutive = 1;
                    $currentConsecutive = 1;
                    for ($i = 1; $i < count($allDayIntervals); $i++) {
                        if ($allDayIntervals[$i - 1]['end'] === $allDayIntervals[$i]['start']) {
                            $currentConsecutive++;
                            $maxConsecutive = max($maxConsecutive, $currentConsecutive);
                        } else {
                            $currentConsecutive = 1;
                        }
                    }

                    if ($maxConsecutive > $resource->max_consecutive_slots) {
                        $conflicts[] = [
                            'type' => ConflictType::MAX_CONSECUTIVE_EXCEEDED->value,
                            'message' => "Instructor has reached max consecutive session limit of {$resource->max_consecutive_slots}.",
                            'details' => ['max_consecutive_slots' => $resource->max_consecutive_slots, 'consecutive_count' => $maxConsecutive],
                        ];
                    }
                }
            }
        }

        // 6. Student Group Double-Booking & Parent/Child Hierarchy
        $groupId = (int) $proposed['student_group_id'];
        $group = TtStudentGroup::query()->find($groupId);
        if ($group) {
            // Tenant and Campus scoping checks (sanitized message)
            if ((int) $group->organization_id !== (int) $plan->organization_id) {
                $conflicts[] = [
                    'type' => ConflictType::CAMPUS_MISMATCH->value,
                    'message' => 'The specified student group is invalid or inaccessible.',
                ];
            } elseif ((int) $group->campus_id !== (int) $plan->campus_id) {
                $conflicts[] = [
                    'type' => ConflictType::CAMPUS_MISMATCH->value,
                    'message' => "Student group {$group->name} belongs to a different campus.",
                ];
            }

            // Find all sessions in this plan on the same day and overlapping time
            $overlappingGroupSessions = TtScheduledSession::query()
                ->where('schedule_plan_id', $plan->id)
                ->where('day_of_week', $dayOfWeek)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->where(function ($q) use ($startTime, $endTime) {
                    $q->where('start_time', '<', $endTime)
                        ->where('end_time', '>', $startTime);
                })
                ->with('studentGroup')
                ->get();

            foreach ($overlappingGroupSessions as $existingSession) {
                $existingGroup = $existingSession->studentGroup;
                if (! $existingGroup) {
                    continue;
                }

                if ($existingGroup->id === $group->id) {
                    $conflicts[] = [
                        'type' => ConflictType::GROUP_CONFLICT->value,
                        'message' => "Student group {$group->name} already has a session at this time.",
                        'details' => ['conflicting_session_id' => $existingSession->id],
                    ];
                    break;
                } elseif ($group->conflictsWithGroup($existingGroup)) {
                    $conflicts[] = [
                        'type' => ConflictType::PARENT_GROUP_CONFLICT->value,
                        'message' => "Student group {$group->name} has a hierarchical parent/child conflict with group {$existingGroup->name}.",
                        'details' => [
                            'conflicting_session_id' => $existingSession->id,
                            'existing_group_id' => $existingGroup->id,
                        ],
                    ];
                    break;
                }
            }
        }

        // 7. Non-Teaching Slot Conflict (BREAK / RESERVED)
        $nonTeachingSlot = TtTimeSlot::query()
            ->where('campus_id', $plan->campus_id)
            ->where('is_active', true)
            ->whereIn('slot_type', [SlotType::BREAK, SlotType::RESERVED, SlotType::FACULTY_MEETING])
            ->where(function ($q) use ($startTime, $endTime) {
                $q->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            })
            ->first();

        if ($nonTeachingSlot) {
            $conflicts[] = [
                'type' => ConflictType::NON_TEACHING_SLOT->value,
                'message' => "Session overlaps with a non-teaching slot ({$nonTeachingSlot->label}: {$nonTeachingSlot->start_time}-{$nonTeachingSlot->end_time}).",
                'details' => ['slot_code' => $nonTeachingSlot->code, 'slot_type' => $nonTeachingSlot->slot_type->value],
            ];
        }

        return $conflicts;
    }
}
