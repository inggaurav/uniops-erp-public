<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\ConflictType;
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConflictException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtConstraintOverride;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;

class SchedulePlanService
{
    public function __construct(
        protected TimetableConflictService $conflictService
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtSchedulePlan
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        $period = TtSchedulingPeriod::query()->find($data['scheduling_period_id'] ?? null);
        if (! $period || (int) $period->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Scheduling period belongs to a foreign organization.');
        }
        if ((int) $period->campus_id !== $campusId) {
            throw new TimetableValidationException('Scheduling period campus mismatch.');
        }

        return TtSchedulePlan::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'scheduling_period_id' => $period->id,
            'code' => $data['code'],
            'name' => $data['name'],
            'version' => (int) ($data['version'] ?? 1),
            'status' => SchedulePlanStatus::DRAFT,
            'generation_mode' => $data['generation_mode'] ?? 'MANUAL',
            'created_by' => $data['created_by'] ?? null,
            'lock_version' => 0,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Manually add a scheduled session to a draft/validated plan with conflict checking.
     *
     * @param  array<string, mixed>  $sessionData
     */
    public function addSession(TtSchedulePlan $plan, array $sessionData): TtScheduledSession
    {
        if ($plan->isImmutable()) {
            throw new TimetableLifecycleException("Cannot modify published or archived schedule plan {$plan->code}.");
        }

        return DB::transaction(function () use ($plan, $sessionData) {
            // Lock the plan row for update
            /** @var TtSchedulePlan $lockedPlan */
            $lockedPlan = TtSchedulePlan::query()->where('id', $plan->id)->lockForUpdate()->first() ?? $plan;
            if ($lockedPlan->isImmutable()) {
                throw new TimetableLifecycleException("Cannot modify published or archived schedule plan {$lockedPlan->code}.");
            }

            // Optimistic / version check
            $expectedLockVersion = $sessionData['lock_version'] ?? null;
            if ($expectedLockVersion !== null && (int) $expectedLockVersion !== (int) $lockedPlan->lock_version) {
                throw new TimetableConcurrencyException('Schedule plan was modified by another user. Please reload.');
            }

            // Lock physical and human resources to prevent parallel race conditions
            if (! empty($sessionData['room_id'])) {
                TtRoom::query()->where('id', (int) $sessionData['room_id'])->lockForUpdate()->first();
            }
            if (! empty($sessionData['teaching_resource_id'])) {
                TtTeachingResource::query()->where('id', (int) $sessionData['teaching_resource_id'])->lockForUpdate()->first();
            }
            if (! empty($sessionData['student_group_id'])) {
                $group = TtStudentGroup::query()->where('id', (int) $sessionData['student_group_id'])->lockForUpdate()->first();
                if ($group && $group->parent_group_id) {
                    TtStudentGroup::query()->where('id', $group->parent_group_id)->lockForUpdate()->first();
                }
            }

            // Normalize start and end times
            $normalizedStart = TimetableConflictService::normalizeTime($sessionData['start_time']);
            $normalizedEnd = TimetableConflictService::normalizeTime($sessionData['end_time']);
            $sessionData['start_time'] = $normalizedStart;
            $sessionData['end_time'] = $normalizedEnd;

            // Conflict check
            $conflicts = $this->conflictService->detectConflicts($lockedPlan, $sessionData);
            $overrideId = null;

            if (! empty($conflicts)) {
                $allowOverride = ! empty($sessionData['force']) || ! empty($sessionData['override']);
                if ($allowOverride) {
                    // Check for non-overridable constraints (e.g. campus mismatch, published plan immutability)
                    foreach ($conflicts as $conflict) {
                        if ($conflict['type'] === ConflictType::CAMPUS_MISMATCH->value) {
                            throw new TimetableSecurityException('Campus mismatch cannot be overridden.');
                        }
                    }

                    $reason = trim((string) ($sessionData['override_reason'] ?? $sessionData['reason'] ?? ''));
                    if ($reason === '') {
                        throw new TimetableValidationException('A valid non-empty reason is required for constraint overrides.');
                    }

                    $actorId = Auth::id() ?? ($sessionData['actor_id'] ?? null);

                    $override = TtConstraintOverride::query()->create([
                        'organization_id' => $lockedPlan->organization_id,
                        'schedule_plan_id' => $lockedPlan->id,
                        'override_type' => $conflicts[0]['type'],
                        'reason' => $reason,
                        'actor_id' => $actorId,
                        'approved_by' => $actorId,
                        'original_conflict_details' => $conflicts,
                    ]);
                    $overrideId = $override->id;
                } else {
                    $firstMsg = $conflicts[0]['message'] ?? 'Conflict detected when allocating session.';
                    throw new TimetableConflictException($firstMsg, $conflicts);
                }
            }

            // Create session
            $session = TtScheduledSession::query()->create([
                'schedule_plan_id' => $lockedPlan->id,
                'course_delivery_id' => $sessionData['course_delivery_id'],
                'session_requirement_id' => $sessionData['session_requirement_id'] ?? null,
                'student_group_id' => $sessionData['student_group_id'],
                'teaching_resource_id' => $sessionData['teaching_resource_id'] ?? null,
                'room_id' => $sessionData['room_id'] ?? null,
                'day_of_week' => (int) $sessionData['day_of_week'],
                'start_time' => $normalizedStart,
                'end_time' => $normalizedEnd,
                'session_type' => $sessionData['session_type'] ?? 'LECTURE',
                'is_recurring' => (bool) ($sessionData['is_recurring'] ?? true),
                'specific_date' => $sessionData['specific_date'] ?? null,
                'override_id' => $overrideId,
            ]);

            // Increment plan lock version
            $lockedPlan->increment('lock_version');
            $plan->lock_version = $lockedPlan->lock_version;

            return $session;
        });
    }

    /**
     * Update an existing session with concurrency guard and conflict check.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSession(TtScheduledSession $session, array $data): TtScheduledSession
    {
        $plan = $session->schedulePlan;
        if ($plan && $plan->isImmutable()) {
            throw new TimetableLifecycleException('Cannot modify session in an immutable schedule plan.');
        }

        // Stale update check via updated_at or lock_version
        if (isset($data['expected_updated_at'])) {
            $expectedTimestamp = strtotime((string) $data['expected_updated_at']);
            $currentTimestamp = $session->updated_at->getTimestamp();
            if ($expectedTimestamp < $currentTimestamp) {
                throw new TimetableConcurrencyException('Session was updated by another administrator.');
            }
        }

        return DB::transaction(function () use ($session, $data) {
            $lockedSession = TtScheduledSession::query()->where('id', $session->id)->lockForUpdate()->first() ?? $session;
            $plan = $lockedSession->schedulePlan;
            if ($plan && $plan->isImmutable()) {
                throw new TimetableLifecycleException('Cannot modify session in an immutable schedule plan.');
            }

            /** @var TtSchedulePlan $lockedPlan */
            $lockedPlan = TtSchedulePlan::query()->where('id', $plan->id)->lockForUpdate()->first() ?? $plan;

            $proposed = array_merge([
                'room_id' => $lockedSession->room_id,
                'teaching_resource_id' => $lockedSession->teaching_resource_id,
                'student_group_id' => $lockedSession->student_group_id,
                'day_of_week' => $lockedSession->day_of_week,
                'start_time' => $lockedSession->start_time,
                'end_time' => $lockedSession->end_time,
                'session_type' => $lockedSession->session_type,
                'exclude_session_id' => $lockedSession->id,
            ], $data);

            if (! empty($proposed['room_id'])) {
                TtRoom::query()->where('id', (int) $proposed['room_id'])->lockForUpdate()->first();
            }
            if (! empty($proposed['teaching_resource_id'])) {
                TtTeachingResource::query()->where('id', (int) $proposed['teaching_resource_id'])->lockForUpdate()->first();
            }
            if (! empty($proposed['student_group_id'])) {
                $group = TtStudentGroup::query()->where('id', (int) $proposed['student_group_id'])->lockForUpdate()->first();
                if ($group && $group->parent_group_id) {
                    TtStudentGroup::query()->where('id', $group->parent_group_id)->lockForUpdate()->first();
                }
            }

            $proposed['start_time'] = TimetableConflictService::normalizeTime((string) $proposed['start_time']);
            $proposed['end_time'] = TimetableConflictService::normalizeTime((string) $proposed['end_time']);

            $conflicts = $this->conflictService->detectConflicts($lockedPlan, $proposed);
            if (! empty($conflicts)) {
                $firstMsg = $conflicts[0]['message'] ?? 'Conflict detected when updating session.';
                throw new TimetableConflictException($firstMsg, $conflicts);
            }

            $lockedSession->update($data);
            $lockedPlan->increment('lock_version');

            return $lockedSession;
        });
    }

    /**
     * Remove a session from a plan.
     */
    public function removeSession(TtScheduledSession $session): void
    {
        $plan = $session->schedulePlan;
        if ($plan && $plan->isImmutable()) {
            throw new TimetableLifecycleException('Cannot remove session from an immutable schedule plan.');
        }

        DB::transaction(function () use ($session, $plan) {
            $lockedSession = TtScheduledSession::query()->where('id', $session->id)->lockForUpdate()->first() ?? $session;
            $lockedPlan = TtSchedulePlan::query()->where('id', $plan->id)->lockForUpdate()->first() ?? $plan;
            if ($lockedPlan->isImmutable()) {
                throw new TimetableLifecycleException('Cannot remove session from an immutable schedule plan.');
            }

            $lockedSession->delete();
            $lockedPlan->increment('lock_version');
        });
    }

    /**
     * Validate plan completeness against course delivery session requirements.
     *
     * @return array{valid: bool, deficits: array<int, mixed>, excess: array<int, mixed>, conflicts: array<int, mixed>}
     */
    public function validatePlan(TtSchedulePlan $plan): array
    {
        $deficits = [];
        $excess = [];

        // Check each course delivery in this scheduling period
        $deliveries = TtCourseDelivery::query()
            ->where('scheduling_period_id', $plan->scheduling_period_id)
            ->where('campus_id', $plan->campus_id)
            ->where('status', 'ACTIVE')
            ->with('sessionRequirements')
            ->get();

        foreach ($deliveries as $delivery) {
            foreach ($delivery->sessionRequirements as $req) {
                // Occurrences must strictly match session type AND minimum required duration
                $actualSessions = TtScheduledSession::query()
                    ->where('schedule_plan_id', $plan->id)
                    ->where('course_delivery_id', $delivery->id)
                    ->where('session_type', $req->session_type)
                    ->get();

                $validSessions = $actualSessions->filter(function ($s) use ($req) {
                    if ($req->duration_minutes > 0) {
                        return $s->durationMinutes() >= $req->duration_minutes;
                    }

                    return true;
                });

                $actualOccurrences = $validSessions->count();

                if ($actualOccurrences < $req->occurrences_per_week) {
                    $deficits[] = [
                        'delivery_id' => $delivery->id,
                        'delivery_code' => $delivery->delivery_code,
                        'session_type' => $req->session_type->value,
                        'required' => $req->occurrences_per_week,
                        'actual' => $actualOccurrences,
                        'shortfall' => $req->occurrences_per_week - $actualOccurrences,
                    ];
                } elseif ($actualOccurrences > $req->occurrences_per_week) {
                    $excess[] = [
                        'delivery_id' => $delivery->id,
                        'delivery_code' => $delivery->delivery_code,
                        'session_type' => $req->session_type->value,
                        'required' => $req->occurrences_per_week,
                        'actual' => $actualOccurrences,
                    ];
                }
            }
        }

        $isValid = empty($deficits);

        if ($isValid && $plan->status === SchedulePlanStatus::DRAFT) {
            $plan->status = SchedulePlanStatus::VALIDATED;
            $plan->save();
        }

        return [
            'valid' => $isValid,
            'deficits' => $deficits,
            'excess' => $excess,
            'conflicts' => [],
        ];
    }
}
