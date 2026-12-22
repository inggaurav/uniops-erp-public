<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Enums\SessionType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtSessionRequirement extends Model
{
    protected $table = 'tt_session_requirements';

    protected $guarded = ['id'];

    protected $casts = [
        'duration_minutes' => 'integer',
        'occurrences_per_week' => 'integer',
        'required_features' => 'array',
        'session_type' => SessionType::class,
        'required_room_type' => RoomType::class,
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $model) {
            $hasPublished = TtScheduledSession::query()
                ->where('session_requirement_id', $model->id)
                ->whereHas('schedulePlan', fn ($q) => $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']))
                ->exists();
            if ($hasPublished) {
                throw new TimetableValidationException(
                    'Cannot delete session requirement referenced by an active or historical published schedule plan.'
                );
            }
        });
    }

    public function courseDelivery(): BelongsTo
    {
        return $this->belongsTo(TtCourseDelivery::class, 'course_delivery_id');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'session_requirement_id');
    }
}
