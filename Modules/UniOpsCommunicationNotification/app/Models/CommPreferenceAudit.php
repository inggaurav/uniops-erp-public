<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;

class CommPreferenceAudit extends Model
{
    protected $table = 'comm_preference_audits';

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'recipient_type',
        'recipient_id',
        'channel',
        'category',
        'old_value',
        'new_value',
        'changed_by_user_id',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'organization_id' => 'integer',
        'old_value' => 'boolean',
        'new_value' => 'boolean',
        'changed_by_user_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
