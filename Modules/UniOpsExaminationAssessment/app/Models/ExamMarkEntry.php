<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsExaminationAssessment\Enums\ExamSpecialStatus;
use Modules\UniOpsExaminationAssessment\Enums\MarkEntryStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ExamMarkEntry extends Model
{
    protected $table = 'exam_mark_entries';

    protected $fillable = [
        'organization_id',
        'campus_id',
        'exam_session_id',
        'course_exam_id',
        'student_registration_id',
        'student_id',
        'course_id',
        'assessment_component_id',
        'attempt_number',
        'raw_score',
        'moderated_score',
        'final_score',
        'special_status',
        'entry_status',
        'entered_by_user_id',
        'verified_by_user_id',
        'submitted_at',
        'finalized_at',
        'lock_version',
        'remarks',
    ];

    protected $casts = [
        'special_status' => ExamSpecialStatus::class,
        'entry_status' => MarkEntryStatus::class,
        'raw_score' => 'decimal:2',
        'moderated_score' => 'decimal:2',
        'final_score' => 'decimal:2',
        'attempt_number' => 'integer',
        'lock_version' => 'integer',
        'submitted_at' => 'datetime',
        'finalized_at' => 'datetime',
    ];

    public function getMarksObtainedAttribute(): ?float
    {
        return $this->final_score !== null ? (float) $this->final_score : null;
    }

    public function setMarksObtainedAttribute($value): void
    {
        $this->attributes['final_score'] = $value;
        if (! isset($this->attributes['raw_score']) || $this->attributes['raw_score'] === null) {
            $this->attributes['raw_score'] = $value;
        }
    }

    public function getRawMarksAttribute(): ?float
    {
        return $this->raw_score !== null ? (float) $this->raw_score : null;
    }

    public function getModeratedMarksAttribute(): ?float
    {
        return $this->moderated_score !== null ? (float) $this->moderated_score : null;
    }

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

    public function studentRegistration(): BelongsTo
    {
        return $this->belongsTo(ExamStudentRegistration::class, 'student_registration_id');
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

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by_user_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(ExamMarkCorrection::class, 'mark_entry_id');
    }
}
