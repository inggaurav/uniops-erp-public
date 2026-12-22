<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsExaminationAssessment\Enums\RevaluationStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ExamRevaluation extends Model
{
    protected $table = 'exam_revaluations';

    protected $fillable = [
        'organization_id',
        'campus_id',
        'course_result_id',
        'student_id',
        'course_id',
        'original_marks',
        'original_grade',
        'revalued_marks',
        'revalued_grade',
        'assigned_evaluator_id',
        'reason',
        'status',
        'approved_by_user_id',
        'remarks',
        'reviewed_at',
    ];

    protected $casts = [
        'status' => RevaluationStatus::class,
        'original_marks' => 'decimal:2',
        'revalued_marks' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function getIsScoreChangedAttribute(): bool
    {
        return $this->revalued_marks !== null && (float) $this->revalued_marks > (float) $this->original_marks;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function courseResult(): BelongsTo
    {
        return $this->belongsTo(ExamCourseResult::class, 'course_result_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function assignedEvaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_evaluator_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
