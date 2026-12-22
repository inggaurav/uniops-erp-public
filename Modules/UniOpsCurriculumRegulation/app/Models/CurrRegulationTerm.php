<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CurrRegulationTerm extends Model
{
    protected $table = 'curr_regulation_terms';

    protected $fillable = [
        'regulation_id',
        'sequence',
        'code',
        'name',
        'term_type',
        'minimum_credits',
        'maximum_credits',
        'metadata',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'minimum_credits' => 'decimal:2',
        'maximum_credits' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(CurrCourse::class, 'curr_term_courses', 'regulation_term_id', 'course_id')
            ->withPivot(['sequence', 'is_mandatory'])
            ->withTimestamps()
            ->orderByPivot('sequence');
    }
}
