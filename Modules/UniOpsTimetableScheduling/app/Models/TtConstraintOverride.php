<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\UniOpsTimetableScheduling\Enums\ConflictType;

class TtConstraintOverride extends Model
{
    protected $table = 'tt_constraint_overrides';

    protected $guarded = ['id'];

    protected $casts = [
        'original_conflict_details' => 'array',
        'override_type' => ConflictType::class,
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function schedulePlan(): BelongsTo
    {
        return $this->belongsTo(TtSchedulePlan::class, 'schedule_plan_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'override_id');
    }
}
