<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsDocumentManagement\Enums\DocumentStatus;
use Modules\UniOpsDocumentManagement\Enums\DocumentVisibility;

class DocsDocument extends Model
{
    use SoftDeletes;

    protected $table = 'docs_documents';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'owner_type',
        'owner_id',
        'folder_id',
        'document_type',
        'category',
        'title',
        'description',
        'visibility',
        'status',
        'current_version_id',
        'created_by',
        'updated_by',
        'retention_until',
        'expires_at',
        'metadata',
    ];

    protected $casts = [
        'visibility' => DocumentVisibility::class,
        'status' => DocumentStatus::class,
        'retention_until' => 'datetime',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($doc) {
            if (empty($doc->uuid)) {
                $doc->uuid = (string) Str::uuid();
            }
        });
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocsFolder::class, 'folder_id');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocsDocumentVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocsDocumentVersion::class, 'document_id')->orderByDesc('version_number');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocsShare::class, 'document_id');
    }

    public function auditTrails(): HasMany
    {
        return $this->hasMany(DocsAuditTrail::class, 'document_id');
    }

    public function scopeExpiringSoon(Builder $query, int $days = 30): Builder
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '>=', now())
            ->where('expires_at', '<=', now()->addDays($days));
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '<', now());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
