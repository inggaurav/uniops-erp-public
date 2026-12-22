<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtRoom extends Model
{
    use SoftDeletes;

    protected $table = 'tt_rooms';

    protected $guarded = ['id'];

    protected $casts = [
        'capacity' => 'integer',
        'is_accessible' => 'boolean',
        'is_active' => 'boolean',
        'metadata' => 'array',
        'room_type' => RoomType::class,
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
                    ->where('room_id', $model->id)
                    ->whereHas('schedulePlan', fn ($q) => $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']))
                    ->exists();
                if ($hasPublished) {
                    throw new TimetableValidationException(
                        "Cannot delete room {$model->code} referenced by an active or historical published schedule plan."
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

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(
            TtRoomFeature::class,
            'tt_room_feature_assignments',
            'room_id',
            'feature_id'
        )->withTimestamps();
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'room_id');
    }
}
