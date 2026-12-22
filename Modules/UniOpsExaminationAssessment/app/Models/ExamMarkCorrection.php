<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ExamMarkCorrection extends Model
{
    protected $table = 'exam_mark_corrections';

    protected $fillable = [
        'organization_id',
        'campus_id',
        'mark_entry_id',
        'student_id',
        'course_id',
        'assessment_component_id',
        'old_score',
        'new_score',
        'old_special_status',
        'new_special_status',
        'reason',
        'requested_by_user_id',
        'approved_by_user_id',
        'status',
        'review_notes',
        'reviewed_at',
    ];

    protected $casts = [
        'old_score' => 'decimal:2',
        'new_score' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function markEntry(): BelongsTo
    {
        return $this->belongsTo(ExamMarkEntry::class, 'mark_entry_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(ExamAssessmentComponent::class, 'assessment_component_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
