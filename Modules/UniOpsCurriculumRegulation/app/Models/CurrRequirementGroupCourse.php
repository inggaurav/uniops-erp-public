<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrRequirementGroupCourse extends Model
{
    protected $table = 'curr_requirement_group_courses';

    protected $fillable = [
        'requirement_group_id',
        'course_id',
        'is_mandatory',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
    ];

    public function requirementGroup(): BelongsTo
    {
        return $this->belongsTo(CurrRequirementGroup::class, 'requirement_group_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }
}
