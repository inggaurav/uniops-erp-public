<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\SlotType;

class TtTimeSlot extends Model
{
    protected $table = 'tt_time_slots';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'sequence' => 'integer',
        'slot_type' => SlotType::class,
    ];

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

    public function durationMinutes(): int
    {
        $start = strtotime((string) $this->start_time);
        $end = strtotime((string) $this->end_time);

        return (int) (($end - $start) / 60);
    }
}
