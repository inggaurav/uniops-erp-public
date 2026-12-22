<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocsAuditTrail extends Model
{
    public $timestamps = false;

    protected $table = 'docs_audit_trails';

    protected $fillable = [
        'organization_id',
        'workspace_id',
        'document_id',
        'version_id',
        'user_id',
        'action',
        'ip_address',
        'user_agent',
        'payload',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocsDocument::class, 'document_id');
    }
}
