<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Enums\CourseType;

class CurrCourse extends Model
{
    use SoftDeletes;

    protected $table = 'curr_courses';

    protected $fillable = [
        'uuid',
        'regulation_id',
        'code',
        'title',
        'short_title',
        'course_type',
        'credits',
        'lecture_hours',
        'tutorial_hours',
        'practical_hours',
        'self_study_hours',
        'syllabus_version',
        'syllabus_reference',
        'syllabus_document_id',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'course_type' => CourseType::class,
        'credits' => 'decimal:2',
        'lecture_hours' => 'decimal:2',
        'tutorial_hours' => 'decimal:2',
        'practical_hours' => 'decimal:2',
        'self_study_hours' => 'decimal:2',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($course) {
            if (empty($course->uuid)) {
                $course->uuid = (string) Str::uuid();
            }
        });
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(CurrRegulationTerm::class, 'curr_term_courses', 'course_id', 'regulation_term_id')
            ->withPivot(['sequence', 'is_mandatory'])
            ->withTimestamps();
    }

    public function requirementGroups(): BelongsToMany
    {
        return $this->belongsToMany(CurrRequirementGroup::class, 'curr_requirement_group_courses', 'course_id', 'requirement_group_id')
            ->withPivot(['is_mandatory'])
            ->withTimestamps();
    }

    public function prerequisites(): HasMany
    {
        return $this->hasMany(CurrCoursePrerequisite::class, 'course_id');
    }

    public function prerequisiteFor(): HasMany
    {
        return $this->hasMany(CurrCoursePrerequisite::class, 'prerequisite_course_id');
    }

    public function equivalences(): HasMany
    {
        return $this->hasMany(CurrCourseEquivalence::class, 'source_course_id');
    }
}
