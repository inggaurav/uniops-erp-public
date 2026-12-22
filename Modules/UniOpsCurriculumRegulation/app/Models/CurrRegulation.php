<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;

class CurrRegulation extends Model
{
    use SoftDeletes;

    protected $table = 'curr_regulations';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'program_id',
        'grading_scheme_id',
        'code',
        'name',
        'catalog_year',
        'admission_year_from',
        'admission_year_to',
        'effective_from',
        'effective_until',
        'status',
        'total_required_credits',
        'minimum_duration',
        'maximum_duration',
        'approved_at',
        'approved_by',
        'approval_reference',
        'approval_document_id',
        'metadata',
    ];

    protected $casts = [
        'status' => RegulationStatus::class,
        'catalog_year' => 'integer',
        'admission_year_from' => 'integer',
        'admission_year_to' => 'integer',
        'effective_from' => 'date',
        'effective_until' => 'date',
        'total_required_credits' => 'decimal:2',
        'minimum_duration' => 'integer',
        'maximum_duration' => 'integer',
        'approved_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($reg) {
            if (empty($reg->uuid)) {
                $reg->uuid = (string) Str::uuid();
            }
        });
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(CurrGradingScheme::class, 'grading_scheme_id');
    }

    public function terms(): HasMany
    {
        return $this->hasMany(CurrRegulationTerm::class, 'regulation_id')->orderBy('sequence');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(CurrCourse::class, 'regulation_id');
    }

    public function requirementGroups(): HasMany
    {
        return $this->hasMany(CurrRequirementGroup::class, 'regulation_id');
    }

    public function isImmutable(): bool
    {
        return in_array($this->status, [RegulationStatus::APPROVED, RegulationStatus::ACTIVE, RegulationStatus::SUPERSEDED, RegulationStatus::RETIRED], true);
    }
}
