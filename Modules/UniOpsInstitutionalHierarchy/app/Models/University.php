<?php

namespace Modules\UniOpsInstitutionalHierarchy\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class University extends Model
{
    use HasFactory;

    protected $table = 'inst_universities';

    protected $fillable = [
        'organization_id',
        'name',
        'code',
        'legal_name',
        'trust_name',
        'country',
        'state',
        'city',
        'address',
        'parent_id',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class, 'university_id');
    }

    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class, 'university_id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'university_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }
}
