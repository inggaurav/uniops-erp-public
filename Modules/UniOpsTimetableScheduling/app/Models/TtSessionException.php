<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsTimetableScheduling\Enums\ExceptionType;

class TtSessionException extends Model
{
    protected $table = 'tt_session_exceptions';

    protected $guarded = ['id'];

    protected $casts = [
        'exception_date' => 'date',
        'exception_type' => ExceptionType::class,
    ];

    public function scheduledSession(): BelongsTo
    {
        return $this->belongsTo(TtScheduledSession::class, 'scheduled_session_id');
    }

    public function replacementRoom(): BelongsTo
    {
        return $this->belongsTo(TtRoom::class, 'replacement_room_id');
    }

    public function replacementResource(): BelongsTo
    {
        return $this->belongsTo(TtTeachingResource::class, 'replacement_resource_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
