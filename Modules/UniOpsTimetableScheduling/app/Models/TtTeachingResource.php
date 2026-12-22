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
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtTeachingResource extends Model
{
    use SoftDeletes;

    protected $table = 'tt_teaching_resources';

    protected $guarded = ['id'];

    protected $casts = [
        'max_daily_sessions' => 'integer',
        'max_consecutive_slots' => 'integer',
        'max_weekly_minutes' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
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
                $hasPublished = TtScheduledSession::query()
                    ->where('teaching_resource_id', $model->id)
                    ->whereHas('schedulePlan', fn ($q) => $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']))
                    ->exists();
                if ($hasPublished) {
                    throw new TimetableValidationException(
                        "Cannot delete teaching resource {$model->name} referenced by an active or historical published schedule plan."
                    );
                }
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(TtResourceAvailability::class, 'teaching_resource_id');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'teaching_resource_id');
    }
}
