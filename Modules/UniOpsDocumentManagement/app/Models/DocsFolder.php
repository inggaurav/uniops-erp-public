<?php

namespace Modules\UniOpsDocumentManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class DocsFolder extends Model
{
    use SoftDeletes;

    protected $table = 'docs_folders';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'name',
        'description',
        'parent_id',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function ($folder) {
            if (empty($folder->uuid)) {
                $folder->uuid = (string) Str::uuid();
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DocsDocument::class, 'folder_id');
    }
}
