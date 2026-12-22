<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommDeliveryAttempt extends Model
{
    protected $table = 'comm_delivery_attempts';

    public $timestamps = false;

    protected $fillable = [
        'delivery_id',
        'attempt_number',
        'provider',
        'provider_message_id',
        'status',
        'http_status_code',
        'error_category',
        'error_message',
        'response_payload',
        'created_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'http_status_code' => 'integer',
        'response_payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(CommDelivery::class, 'delivery_id');
    }
}
