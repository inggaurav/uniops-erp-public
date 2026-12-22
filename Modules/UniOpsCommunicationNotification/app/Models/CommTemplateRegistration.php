<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;

class CommTemplateRegistration extends Model
{
    protected $table = 'comm_template_registrations';

    protected $fillable = [
        'template_key',
        'module_alias',
        'registered_at',
        'metadata',
    ];

    protected $casts = [
        'registered_at' => 'datetime',
        'metadata' => 'array',
    ];
}
