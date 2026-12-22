<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CommDispatch extends Model
{
    protected $table = 'comm_dispatches';

    protected $fillable = [
        'uuid',
        'template_id',
        'template_key',
        'template_version',
        'recipient_type',
        'recipient_id',
        'recipient_email',
        'recipient_phone',
        'recipient_push_token',
        'merge_data',
        'idempotency_key',
        'is_mandatory',
        'status',
        'scheduled_at',
        'organization_id',
        'workspace_id',
        'created_by_id',
    ];

    protected $casts = [
        'template_version' => 'integer',
        'merge_data' => 'array',
        'is_mandatory' => 'boolean',
        'scheduled_at' => 'datetime',
        'organization_id' => 'integer',
        'workspace_id' => 'integer',
        'created_by_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (CommDispatch $dispatch) {
            if (empty($dispatch->uuid)) {
                $dispatch->uuid = (string) Str::uuid();
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CommTemplate::class, 'template_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(CommDelivery::class, 'dispatch_id');
    }
}
