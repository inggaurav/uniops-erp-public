<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsTimetableScheduling\Enums\SlotType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Models\TtTimeSlot;

class TimetableGenerationService
{
    public function __construct(
        protected TimetableConflictService $conflictService
    ) {}

    /**
     * Run deterministic auto-scheduling on a draft plan.
     *
     * @return array{
     *     allocated_count: int,
     *     unscheduled_demands: array<int, array<string, mixed>>,
     *     success: bool
     * }
     */
    public function generate(TtSchedulePlan $plan, ?int $userId = null): array
    {
        if ($plan->isImmutable()) {
            throw new TimetableLifecycleException('Cannot auto-schedule an immutable schedule plan.');
        }

        return DB::transaction(function () use ($plan) {
            // Concurrency guard: lock the schedule plan row
            $lockedPlan = TtSchedulePlan::query()
                ->where('id', $plan->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedPlan || $lockedPlan->isImmutable()) {
                throw new TimetableConcurrencyException('Schedule plan status changed during generation attempt.');
            }

            // Remove existing uncommitted draft sessions in this plan
            TtScheduledSession::query()
                ->where('schedule_plan_id', $lockedPlan->id)
                ->delete();

            // Fetch available time slots sorted deterministically
            $teachingSlots = TtTimeSlot::query()
                ->where('campus_id', $lockedPlan->campus_id)
                ->where('is_active', true)
                ->where('slot_type', SlotType::TEACHING)
                ->orderBy('sequence')
                ->orderBy('start_time')
                ->get();

            // Available teaching days (e.g. 1 to 5: Mon to Fri)
            $period = $lockedPlan->schedulingPeriod;
            $workingDays = $period?->working_days ?? [1, 2, 3, 4, 5];
            sort($workingDays);

            // Fetch campus rooms sorted deterministically
            $rooms = TtRoom::query()
                ->where('campus_id', $lockedPlan->campus_id)
                ->where('is_active', true)
                ->orderBy('capacity', 'desc')
                ->orderBy('id')
                ->get();

            // Fetch course deliveries in this scheduling period
            $deliveries = TtCourseDelivery::query()
                ->where('scheduling_period_id', $lockedPlan->scheduling_period_id)
                ->where('campus_id', $lockedPlan->campus_id)
                ->where('status', 'ACTIVE')
                ->with(['sessionRequirements', 'programOffering'])
                ->orderBy('id')
                ->get();

            // Student groups in this period
            $groups = TtStudentGroup::query()
                ->where('campus_id', $lockedPlan->campus_id)
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            // Instructors
            $instructors = TtTeachingResource::query()
                ->where('campus_id', $lockedPlan->campus_id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $allocatedCount = 0;
            $unscheduledDemands = [];

            // Sort requirements: labs first (harder constraints), then lectures
            $requirementsQueue = [];
            foreach ($deliveries as $delivery) {
                // Find matching student group for this delivery (by program_offering_id or section)
                $matchingGroup = $groups->first(function ($g) use ($delivery) {
                    return $g->program_offering_id === $delivery->program_offering_id;
                }) ?? $groups->first();

                if (! $matchingGroup) {
                    continue;
                }

                // Default instructor: first instructor in campus (for demonstration / testing)
                $instructor = $instructors->first();

                foreach ($delivery->sessionRequirements as $req) {
                    for ($occ = 1; $occ <= $req->occurrences_per_week; $occ++) {
                        $requirementsQueue[] = [
                            'delivery' => $delivery,
                            'requirement' => $req,
                            'group' => $matchingGroup,
                            'instructor' => $instructor,
                            'occurrence_index' => $occ,
                            'is_lab' => $req->session_type->isLabOrPractical(),
                        ];
                    }
                }
            }

            // Stable sort: labs first, then by delivery ID
            usort($requirementsQueue, function ($a, $b) {
                if ($a['is_lab'] !== $b['is_lab']) {
                    return $a['is_lab'] ? -1 : 1;
                }

                return $a['delivery']->id <=> $b['delivery']->id;
            });

            // Allocate each requirement
            foreach ($requirementsQueue as $item) {
                $delivery = $item['delivery'];
                $req = $item['requirement'];
                $group = $item['group'];
                $instructor = $item['instructor'];

                $allocated = false;

                // Iterate working days, slots, and rooms deterministically
                foreach ($workingDays as $day) {
                    if ($allocated) {
                        break;
                    }

                    foreach ($teachingSlots as $slot) {
                        if ($allocated) {
                            break;
                        }

                        foreach ($rooms as $room) {
                            // Check compatibility
                            if ($req->required_room_type && $room->room_type !== $req->required_room_type) {
                                continue;
                            }
                            if ($req->session_type->isLabOrPractical() && ! $room->room_type->isLabType()) {
                                continue;
                            }
                            if ($room->capacity > 0 && $group->expected_strength > $room->capacity) {
                                continue;
                            }

                            $proposed = [
                                'room_id' => $room->id,
                                'teaching_resource_id' => $instructor?->id,
                                'student_group_id' => $group->id,
                                'day_of_week' => (int) $day,
                                'start_time' => (string) $slot->start_time,
                                'end_time' => (string) $slot->end_time,
                                'session_type' => $req->session_type,
                                'expected_strength' => $group->expected_strength,
                            ];

                            $conflicts = $this->conflictService->detectConflicts($lockedPlan, $proposed);
                            if (empty($conflicts)) {
                                TtScheduledSession::query()->create([
                                    'schedule_plan_id' => $lockedPlan->id,
                                    'course_delivery_id' => $delivery->id,
                                    'session_requirement_id' => $req->id,
                                    'student_group_id' => $group->id,
                                    'teaching_resource_id' => $instructor?->id,
                                    'room_id' => $room->id,
                                    'day_of_week' => (int) $day,
                                    'start_time' => $slot->start_time,
                                    'end_time' => $slot->end_time,
                                    'session_type' => $req->session_type,
                                    'is_recurring' => true,
                                ]);

                                $allocatedCount++;
                                $allocated = true;
                                break;
                            }
                        }
                    }
                }

                if (! $allocated) {
                    $unscheduledDemands[] = [
                        'delivery_id' => $delivery->id,
                        'delivery_code' => $delivery->delivery_code,
                        'session_type' => $req->session_type->value,
                        'occurrence' => $item['occurrence_index'],
                        'reason' => 'No conflict-free room/slot available.',
                    ];
                }
            }

            $lockedPlan->generation_mode = 'AUTO';
            $lockedPlan->increment('lock_version');

            return [
                'allocated_count' => $allocatedCount,
                'unscheduled_demands' => $unscheduledDemands,
                'success' => empty($unscheduledDemands),
            ];
        });
    }
}
