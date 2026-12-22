<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrTermCourse extends Model
{
    protected $table = 'curr_term_courses';

    protected $fillable = [
        'regulation_term_id',
        'course_id',
        'sequence',
        'is_mandatory',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'is_mandatory' => 'boolean',
    ];

    public function term(): BelongsTo
    {
        return $this->belongsTo(CurrRegulationTerm::class, 'regulation_term_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }
}
