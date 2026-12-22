<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsTimetableScheduling\Enums\SessionType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;

class TtScheduledSession extends Model
{
    protected $table = 'tt_scheduled_sessions';

    protected $guarded = ['id'];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_recurring' => 'boolean',
        'specific_date' => 'date',
        'session_type' => SessionType::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::updating(function (self $model) {
            if ($model->schedulePlan && $model->schedulePlan->isImmutable()) {
                throw new TimetableLifecycleException("Cannot modify scheduled session belonging to published or archived plan [{$model->schedulePlan->code}].");
            }
        });

        static::deleting(function (self $model) {
            if ($model->schedulePlan && $model->schedulePlan->isImmutable()) {
                throw new TimetableLifecycleException("Cannot delete scheduled session belonging to published or archived plan [{$model->schedulePlan->code}].");
            }
        });
    }

    public function schedulePlan(): BelongsTo
    {
        return $this->belongsTo(TtSchedulePlan::class, 'schedule_plan_id');
    }

    public function courseDelivery(): BelongsTo
    {
        return $this->belongsTo(TtCourseDelivery::class, 'course_delivery_id');
    }

    public function sessionRequirement(): BelongsTo
    {
        return $this->belongsTo(TtSessionRequirement::class, 'session_requirement_id');
    }

    public function studentGroup(): BelongsTo
    {
        return $this->belongsTo(TtStudentGroup::class, 'student_group_id');
    }

    public function teachingResource(): BelongsTo
    {
        return $this->belongsTo(TtTeachingResource::class, 'teaching_resource_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(TtRoom::class, 'room_id');
    }

    public function constraintOverride(): BelongsTo
    {
        return $this->belongsTo(TtConstraintOverride::class, 'override_id');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(TtSessionException::class, 'scheduled_session_id');
    }

    public function durationMinutes(): int
    {
        $start = strtotime((string) $this->start_time);
        $end = strtotime((string) $this->end_time);

        return (int) (($end - $start) / 60);
    }
}
