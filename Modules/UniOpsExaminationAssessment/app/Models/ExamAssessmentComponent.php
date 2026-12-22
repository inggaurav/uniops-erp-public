<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\UniOpsExaminationAssessment\Enums\AssessmentComponentType;

class ExamAssessmentComponent extends Model
{
    protected $table = 'exam_assessment_components';

    protected $fillable = [
        'assessment_scheme_id',
        'code',
        'name',
        'component_type',
        'max_marks',
        'min_pass_marks',
        'weightage',
        'sequence',
        'is_mandatory',
        'co_target_tags',
        'metadata',
    ];

    protected $casts = [
        'component_type' => AssessmentComponentType::class,
        'max_marks' => 'decimal:2',
        'min_pass_marks' => 'decimal:2',
        'weightage' => 'decimal:2',
        'sequence' => 'integer',
        'is_mandatory' => 'boolean',
        'co_target_tags' => 'array',
        'metadata' => 'array',
    ];

    public function getWeightagePercentageAttribute(): float
    {
        return (float) $this->weightage;
    }

    public function setWeightagePercentageAttribute($value): void
    {
        $this->attributes['weightage'] = $value;
    }

    public function getPassingMarksAttribute(): ?float
    {
        return $this->min_pass_marks !== null ? (float) $this->min_pass_marks : null;
    }

    public function setPassingMarksAttribute($value): void
    {
        $this->attributes['min_pass_marks'] = $value;
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(ExamAssessmentScheme::class, 'assessment_scheme_id');
    }

    public function markEntries(): HasMany
    {
        return $this->hasMany(ExamMarkEntry::class, 'assessment_component_id');
    }
}
