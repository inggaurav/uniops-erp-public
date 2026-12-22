<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DocsShare extends Model
{
    protected $table = 'docs_shares';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'document_id',
        'version_id',
        'token_hash',
        'password_hash',
        'is_allow_download',
        'max_downloads',
        'download_count',
        'expires_at',
        'revoked_at',
        'created_by',
    ];

    protected $casts = [
        'is_allow_download' => 'boolean',
        'max_downloads' => 'integer',
        'download_count' => 'integer',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function ($share) {
            if (empty($share->uuid)) {
                $share->uuid = (string) Str::uuid();
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocsDocument::class, 'document_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocsDocumentVersion::class, 'version_id');
    }

    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_downloads !== null && $this->download_count >= $this->max_downloads) {
            return false;
        }

        if ($this->document === null || $this->document->trashed()) {
            return false;
        }

        return true;
    }
}
