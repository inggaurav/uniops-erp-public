<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Enums\GradeResultType;

class CurrGradeBand extends Model
{
    protected $table = 'curr_grade_bands';

    protected $fillable = [
        'scheme_id',
        'letter_grade',
        'grade_points',
        'minimum_score',
        'maximum_score',
        'result_type',
        'description',
        'sequence',
    ];

    protected $casts = [
        'grade_points' => 'decimal:2',
        'minimum_score' => 'decimal:2',
        'maximum_score' => 'decimal:2',
        'result_type' => GradeResultType::class,
        'sequence' => 'integer',
    ];

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(CurrGradingScheme::class, 'scheme_id');
    }
}
