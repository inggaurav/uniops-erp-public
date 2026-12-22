<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CommDelivery extends Model
{
    protected $table = 'comm_deliveries';

    protected $fillable = [
        'uuid',
        'dispatch_id',
        'channel',
        'status',
        'destination',
        'rendered_subject',
        'rendered_body',
        'attempts_count',
        'last_attempt_at',
        'delivered_at',
        'failed_at',
        'error_category',
        'error_message',
        'metadata',
    ];

    protected $casts = [
        'attempts_count' => 'integer',
        'last_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (CommDelivery $delivery) {
            if (empty($delivery->uuid)) {
                $delivery->uuid = (string) Str::uuid();
            }
        });
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(CommDispatch::class, 'dispatch_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CommDeliveryAttempt::class, 'delivery_id');
    }
}
