<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Enums\PrerequisiteType;

class CurrCoursePrerequisite extends Model
{
    protected $table = 'curr_course_prerequisites';

    protected $fillable = [
        'course_id',
        'prerequisite_course_id',
        'type',
        'minimum_grade',
        'minimum_grade_points',
        'metadata',
    ];

    protected $casts = [
        'type' => PrerequisiteType::class,
        'minimum_grade_points' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function prerequisiteCourse(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'prerequisite_course_id');
    }
}
