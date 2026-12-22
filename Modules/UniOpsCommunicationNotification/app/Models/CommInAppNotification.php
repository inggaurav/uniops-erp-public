<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommInAppNotification extends Model
{
    protected $table = 'comm_in_app_notifications';

    protected $fillable = [
        'uuid',
        'user_id',
        'dispatch_id',
        'delivery_id',
        'title',
        'body',
        'category',
        'related_entity_type',
        'related_entity_id',
        'action_url',
        'read_at',
        'metadata',
        'organization_id',
        'workspace_id',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'read_at' => 'datetime',
        'metadata' => 'array',
        'organization_id' => 'integer',
        'workspace_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (CommInAppNotification $notification) {
            if (empty($notification->uuid)) {
                $notification->uuid = (string) Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(CommDispatch::class, 'dispatch_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(CommDelivery::class, 'delivery_id');
    }

    public function markAsRead(): void
    {
        if (is_null($this->read_at)) {
            $this->update(['read_at' => now()]);
        }
    }
}
