<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommTemplateVersion extends Model
{
    protected $table = 'comm_template_versions';

    protected $fillable = [
        'template_id',
        'version',
        'channel',
        'locale',
        'subject',
        'body',
        'action_url',
        'metadata',
    ];

    protected $casts = [
        'version' => 'integer',
        'metadata' => 'array',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(CommTemplate::class, 'template_id');
    }
}
