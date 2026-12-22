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
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;

class TtSchedulePlan extends Model
{
    use SoftDeletes;

    protected $table = 'tt_schedule_plans';

    protected $guarded = ['id'];

    protected $casts = [
        'version' => 'integer',
        'lock_version' => 'integer',
        'published_at' => 'datetime',
        'metadata' => 'array',
        'status' => SchedulePlanStatus::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function schedulingPeriod(): BelongsTo
    {
        return $this->belongsTo(TtSchedulingPeriod::class, 'scheduling_period_id');
    }

    public function supersedesPlan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_plan_id');
    }

    public function supersededBy(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_plan_id');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'schedule_plan_id');
    }

    public function constraintOverrides(): HasMany
    {
        return $this->hasMany(TtConstraintOverride::class, 'schedule_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isImmutable(): bool
    {
        return $this->status->isImmutable();
    }
}
