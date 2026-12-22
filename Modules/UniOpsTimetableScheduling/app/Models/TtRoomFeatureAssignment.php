<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TtRoomFeatureAssignment extends Model
{
    protected $table = 'tt_room_feature_assignments';

    protected $guarded = ['id'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(TtRoom::class, 'room_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(TtRoomFeature::class, 'feature_id');
    }
}
