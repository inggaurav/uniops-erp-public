<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Enums\EquivalenceType;

class CurrCourseEquivalence extends Model
{
    protected $table = 'curr_course_equivalences';

    protected $fillable = [
        'source_course_id',
        'target_course_id',
        'equivalence_type',
        'effective_from',
        'notes',
    ];

    protected $casts = [
        'equivalence_type' => EquivalenceType::class,
        'effective_from' => 'date',
    ];

    public function sourceCourse(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'source_course_id');
    }

    public function targetCourse(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'target_course_id');
    }
}
