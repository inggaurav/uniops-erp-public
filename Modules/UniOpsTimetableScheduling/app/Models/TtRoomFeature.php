<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TtRoomFeature extends Model
{
    protected $table = 'tt_room_features';

    protected $guarded = ['id'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(
            TtRoom::class,
            'tt_room_feature_assignments',
            'feature_id',
            'room_id'
        )->withTimestamps();
    }
}
