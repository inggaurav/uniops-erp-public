<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsStudentLifecycle\Enums\QualificationType;

class StudApplicantQualification extends Model
{
    protected $table = 'stud_applicant_qualifications';

    protected $fillable = [
        'applicant_id',
        'qualification_type',
        'board_or_university',
        'institution_name',
        'year_of_passing',
        'maximum_marks',
        'marks_obtained',
        'percentage',
        'cgpa',
        'cgpa_scale',
        'result_status',
        'document_id',
        'metadata',
    ];

    protected $casts = [
        'qualification_type' => QualificationType::class,
        'year_of_passing' => 'integer',
        'maximum_marks' => 'decimal:2',
        'marks_obtained' => 'decimal:2',
        'percentage' => 'decimal:2',
        'cgpa' => 'decimal:2',
        'cgpa_scale' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(StudApplicant::class, 'applicant_id');
    }
}
