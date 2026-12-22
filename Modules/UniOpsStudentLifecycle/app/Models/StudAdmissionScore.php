<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsStudentLifecycle\Enums\ScoreType;

class StudAdmissionScore extends Model
{
    protected $table = 'stud_admission_scores';

    protected $fillable = [
        'application_id',
        'score_type',
        'registration_number',
        'score',
        'percentile',
        'rank',
        'category_rank',
        'exam_year',
        'document_id',
        'verified_status',
        'metadata',
    ];

    protected $casts = [
        'score_type' => ScoreType::class,
        'score' => 'decimal:2',
        'percentile' => 'decimal:3',
        'rank' => 'integer',
        'category_rank' => 'integer',
        'exam_year' => 'integer',
        'metadata' => 'array',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
    }
}
