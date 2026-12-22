<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;
use Modules\UniOpsTimetableScheduling\Events\TimetablePublished;
use Modules\UniOpsTimetableScheduling\Events\TimetableRevised;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;

class TimetablePublicationService
{
    public function __construct(
        protected TimetableConflictService $conflictService
    ) {}

    /**
     * Publish a schedule plan atomically, superseding any prior published plan.
     */
    public function publish(TtSchedulePlan $plan, ?int $approverId = null): TtSchedulePlan
    {
        if ($plan->status === SchedulePlanStatus::PUBLISHED) {
            return $plan; // Idempotent
        }

        if (! in_array($plan->status, [SchedulePlanStatus::VALIDATED, SchedulePlanStatus::APPROVED, SchedulePlanStatus::DRAFT], true)) {
            throw new TimetableLifecycleException("Cannot publish schedule plan in {$plan->status->value} status.");
        }

        return DB::transaction(function () use ($plan, $approverId) {
            // Lock target plan
            /** @var TtSchedulePlan $lockedPlan */
            $lockedPlan = TtSchedulePlan::query()->where('id', $plan->id)->lockForUpdate()->first() ?? $plan;
            if ($lockedPlan->status === SchedulePlanStatus::PUBLISHED) {
                return $lockedPlan;
            }

            // Find and lock any existing published plan in the same period and campus
            $existingPublishedPlans = TtSchedulePlan::query()
                ->where('campus_id', $lockedPlan->campus_id)
                ->where('scheduling_period_id', $lockedPlan->scheduling_period_id)
                ->where('status', SchedulePlanStatus::PUBLISHED)
                ->where('id', '!=', $lockedPlan->id)
                ->lockForUpdate()
                ->get();

            foreach ($existingPublishedPlans as $existingPublished) {
                $existingPublished->status = SchedulePlanStatus::SUPERSEDED;
                $existingPublished->save();
                $lockedPlan->supersedes_plan_id = $existingPublished->id;
            }

            // Mark plan as PUBLISHED
            $lockedPlan->status = SchedulePlanStatus::PUBLISHED;
            $lockedPlan->published_at = now();
            $lockedPlan->approved_by = $approverId;
            $lockedPlan->save();

            $plan->status = SchedulePlanStatus::PUBLISHED;
            $plan->published_at = $lockedPlan->published_at;
            $plan->approved_by = $approverId;

            TimetablePublished::dispatch($lockedPlan);

            return $lockedPlan;
        });
    }

    /**
     * Create an editable revision from an already published or superseded plan.
     */
    public function createRevision(TtSchedulePlan $sourcePlan, string $newCode, ?int $userId = null): TtSchedulePlan
    {
        return DB::transaction(function () use ($sourcePlan, $newCode, $userId) {
            $maxVersion = TtSchedulePlan::query()
                ->where('campus_id', $sourcePlan->campus_id)
                ->where('scheduling_period_id', $sourcePlan->scheduling_period_id)
                ->max('version') ?? 1;

            $revision = TtSchedulePlan::query()->create([
                'organization_id' => $sourcePlan->organization_id,
                'campus_id' => $sourcePlan->campus_id,
                'scheduling_period_id' => $sourcePlan->scheduling_period_id,
                'code' => $newCode,
                'name' => $sourcePlan->name.' (Rev '.($maxVersion + 1).')',
                'version' => $maxVersion + 1,
                'status' => SchedulePlanStatus::DRAFT,
                'generation_mode' => 'MANUAL',
                'created_by' => $userId,
                'supersedes_plan_id' => $sourcePlan->id,
                'lock_version' => 0,
            ]);

            // Clone sessions from source plan
            $sessions = TtScheduledSession::query()
                ->where('schedule_plan_id', $sourcePlan->id)
                ->get();

            foreach ($sessions as $session) {
                TtScheduledSession::query()->create([
                    'schedule_plan_id' => $revision->id,
                    'course_delivery_id' => $session->course_delivery_id,
                    'session_requirement_id' => $session->session_requirement_id,
                    'student_group_id' => $session->student_group_id,
                    'teaching_resource_id' => $session->teaching_resource_id,
                    'room_id' => $session->room_id,
                    'day_of_week' => $session->day_of_week,
                    'start_time' => $session->start_time,
                    'end_time' => $session->end_time,
                    'session_type' => $session->session_type,
                    'is_recurring' => $session->is_recurring,
                ]);
            }

            TimetableRevised::dispatch($revision, $sourcePlan);

            return $revision;
        });
    }
}
