<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsDocumentManagement\Enums\ScanStatus;
use Modules\UniOpsDocumentManagement\Enums\VerificationStatus;

class DocsDocumentVersion extends Model
{
    protected $table = 'docs_document_versions';

    protected $fillable = [
        'uuid',
        'document_id',
        'version_number',
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'extension',
        'size_bytes',
        'sha256',
        'uploaded_by',
        'scan_status',
        'scan_result',
        'verification_status',
        'verified_by',
        'verified_at',
        'verification_note',
        'rejection_reason',
        'metadata',
    ];

    protected $casts = [
        'scan_status' => ScanStatus::class,
        'verification_status' => VerificationStatus::class,
        'scan_result' => 'array',
        'metadata' => 'array',
        'verified_at' => 'datetime',
        'size_bytes' => 'integer',
        'version_number' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function ($ver) {
            if (empty($ver->uuid)) {
                $ver->uuid = (string) Str::uuid();
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocsDocument::class, 'document_id');
    }
}
