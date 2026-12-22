<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;

class DocsDocumentTypeRegistration extends Model
{
    protected $table = 'docs_document_type_registrations';

    protected $fillable = [
        'type_key',
        'module_alias',
        'name',
        'description',
        'allowed_mime_types',
        'max_size_kb',
        'requires_verification',
        'retention_days',
        'metadata_schema',
        'registered_at',
    ];

    protected $casts = [
        'allowed_mime_types' => 'array',
        'metadata_schema' => 'array',
        'requires_verification' => 'boolean',
        'registered_at' => 'datetime',
    ];
}
