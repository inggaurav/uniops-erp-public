<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;

class CommRecipientPreference extends Model
{
    protected $table = 'comm_recipient_preferences';

    protected $fillable = [
        'recipient_type',
        'recipient_id',
        'channel',
        'category',
        'is_enabled',
        'organization_id',
        'workspace_id',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'organization_id' => 'integer',
        'workspace_id' => 'integer',
    ];
}
