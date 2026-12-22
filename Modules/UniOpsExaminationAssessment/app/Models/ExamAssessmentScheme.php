<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;

class ExamAssessmentScheme extends Model
{
    protected $table = 'exam_assessment_schemes';

    protected $fillable = [
        'uuid',
        'organization_id',
        'regulation_id',
        'course_id',
        'code',
        'name',
        'version',
        'pass_percentage',
        'status',
        'metadata',
    ];

    protected $casts = [
        'version' => 'integer',
        'pass_percentage' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function getIsActiveAttribute(): bool
    {
        return ($this->status ?? 'ACTIVE') === 'ACTIVE';
    }

    public function setIsActiveAttribute($value): void
    {
        $this->attributes['status'] = $value ? 'ACTIVE' : 'RETIRED';
    }

    protected static function booted(): void
    {
        static::creating(function ($scheme) {
            if (empty($scheme->uuid)) {
                $scheme->uuid = (string) Str::uuid();
            }
        });
    }

    public function getTotalWeightageAttribute(): float
    {
        return (float) $this->components()->sum('weightage');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(ExamAssessmentComponent::class, 'assessment_scheme_id')->orderBy('sequence');
    }
}
