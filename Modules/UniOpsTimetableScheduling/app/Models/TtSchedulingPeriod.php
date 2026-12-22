<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsTimetableScheduling\Enums\SchedulingPeriodStatus;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtSchedulingPeriod extends Model
{
    use SoftDeletes;

    protected $table = 'tt_scheduling_periods';

    protected $guarded = ['id'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'published_at' => 'datetime',
        'working_days' => 'array',
        'metadata' => 'array',
        'status' => SchedulingPeriodStatus::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::deleting(function (self $model) {
            if ($model->isForceDeleting()) {
                $hasPublished = TtSchedulePlan::query()
                    ->where('scheduling_period_id', $model->id)
                    ->whereIn('status', ['PUBLISHED', 'SUPERSEDED'])
                    ->exists();
                if ($hasPublished) {
                    throw new TimetableValidationException(
                        "Cannot delete scheduling period {$model->code} referenced by an active or historical published schedule plan."
                    );
                }
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function timeSlots(): HasMany
    {
        return $this->hasMany(TtTimeSlot::class, 'scheduling_period_id');
    }

    public function studentGroups(): HasMany
    {
        return $this->hasMany(TtStudentGroup::class, 'scheduling_period_id');
    }

    public function courseDeliveries(): HasMany
    {
        return $this->hasMany(TtCourseDelivery::class, 'scheduling_period_id');
    }

    public function schedulePlans(): HasMany
    {
        return $this->hasMany(TtSchedulePlan::class, 'scheduling_period_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
