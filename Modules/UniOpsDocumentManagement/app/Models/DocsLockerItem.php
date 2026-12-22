<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class DocsLockerItem extends Model
{
    protected $table = 'docs_locker_items';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'locker_type',
        'holder_type',
        'holder_id',
        'document_id',
        'document_type',
        'tag',
        'is_verified',
        'metadata',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($item) {
            if (empty($item->uuid)) {
                $item->uuid = (string) Str::uuid();
            }
        });
    }

    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocsDocument::class, 'document_id');
    }
}
