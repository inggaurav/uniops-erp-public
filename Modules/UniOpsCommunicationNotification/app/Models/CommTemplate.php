<?php

namespace Modules\UniOpsCommunicationNotification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommTemplate extends Model
{
    protected $table = 'comm_templates';

    protected $fillable = [
        'key',
        'name',
        'description',
        'owning_module',
        'is_critical',
        'is_active',
        'merge_field_schema',
        'metadata',
        'organization_id',
        'workspace_id',
    ];

    protected $casts = [
        'is_critical' => 'boolean',
        'is_active' => 'boolean',
        'merge_field_schema' => 'array',
        'metadata' => 'array',
        'organization_id' => 'integer',
        'workspace_id' => 'integer',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(CommTemplateVersion::class, 'template_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(CommDispatch::class, 'template_id');
    }

    public function getVersion(int $version, string $channel, string $locale = 'en'): ?CommTemplateVersion
    {
        return $this->versions()
            ->where('version', $version)
            ->where('channel', $channel)
            ->where(function ($query) use ($locale) {
                $query->where('locale', $locale)
                    ->orWhere('locale', 'en');
            })
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->first();
    }

    public function getLatestVersion(string $channel, string $locale = 'en'): ?CommTemplateVersion
    {
        return $this->versions()
            ->where('channel', $channel)
            ->where(function ($query) use ($locale) {
                $query->where('locale', $locale)
                    ->orWhere('locale', 'en');
            })
            ->orderByDesc('version')
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->first();
    }
}
