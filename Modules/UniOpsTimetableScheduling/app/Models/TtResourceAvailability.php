<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\AvailabilityType;

class TtResourceAvailability extends Model
{
    protected $table = 'tt_resource_availability';

    protected $guarded = ['id'];

    protected $casts = [
        'day_of_week' => 'integer',
        'effective_date' => 'date',
        'expiry_date' => 'date',
        'availability_type' => AvailabilityType::class,
    ];

    public function teachingResource(): BelongsTo
    {
        return $this->belongsTo(TtTeachingResource::class, 'teaching_resource_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
