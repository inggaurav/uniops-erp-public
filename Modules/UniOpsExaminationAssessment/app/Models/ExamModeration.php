<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;

class ExamModeration extends Model
{
    protected $table = 'exam_moderations';

    protected $fillable = [
        'organization_id',
        'campus_id',
        'exam_session_id',
        'course_exam_id',
        'assessment_component_id',
        'scaling_delta',
        'reason',
        'moderator_user_id',
        'status',
        'applied_at',
    ];

    protected $casts = [
        'scaling_delta' => 'decimal:2',
        'applied_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamExamSession::class, 'exam_session_id');
    }

    public function courseExam(): BelongsTo
    {
        return $this->belongsTo(ExamCourseExam::class, 'course_exam_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(ExamAssessmentComponent::class, 'assessment_component_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_user_id');
    }
}
