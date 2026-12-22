<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradeBand;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsExaminationAssessment\Enums\CourseResultStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class ExamCourseResult extends Model
{
    protected $table = 'exam_course_results';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'exam_session_id',
        'student_id',
        'course_id',
        'course_delivery_id',
        'regulation_id',
        'regulation_term_id',
        'student_registration_id',
        'attempt_number',
        'total_internal_marks',
        'total_external_marks',
        'total_marks',
        'total_max_marks',
        'percentage',
        'grade_band_id',
        'letter_grade',
        'grade_points',
        'credits_earned',
        'result_status',
        'is_finalized',
        'is_published',
        'finalized_at',
        'finalized_by_user_id',
        'published_at',
        'published_by_user_id',
        'lock_version',
        'metadata',
    ];

    protected $casts = [
        'result_status' => CourseResultStatus::class,
        'attempt_number' => 'integer',
        'total_internal_marks' => 'decimal:2',
        'total_external_marks' => 'decimal:2',
        'total_marks' => 'decimal:2',
        'total_max_marks' => 'decimal:2',
        'percentage' => 'decimal:2',
        'grade_points' => 'decimal:2',
        'credits_earned' => 'decimal:2',
        'is_finalized' => 'boolean',
        'is_published' => 'boolean',
        'finalized_at' => 'datetime',
        'published_at' => 'datetime',
        'lock_version' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($result) {
            if (empty($result->uuid)) {
                $result->uuid = (string) Str::uuid();
            }
        });
    }

    public function getIsPassAttribute(): bool
    {
        return $this->result_status === CourseResultStatus::PASS || (is_string($this->result_status) && strtoupper($this->result_status) === 'PASS');
    }

    public function getTotalScaledMarksAttribute(): float
    {
        return (float) $this->total_marks;
    }

    public function getGradeLetterAttribute(): string
    {
        return (string) $this->letter_grade;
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function courseDelivery(): BelongsTo
    {
        return $this->belongsTo(TtCourseDelivery::class, 'course_delivery_id');
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function regulationTerm(): BelongsTo
    {
        return $this->belongsTo(CurrRegulationTerm::class, 'regulation_term_id');
    }

    public function studentRegistration(): BelongsTo
    {
        return $this->belongsTo(ExamStudentRegistration::class, 'student_registration_id');
    }

    public function gradeBand(): BelongsTo
    {
        return $this->belongsTo(CurrGradeBand::class, 'grade_band_id');
    }

    public function courseExam(): BelongsTo
    {
        return $this->belongsTo(ExamCourseExam::class, 'course_id', 'course_id');
    }

    public function revaluations(): HasMany
    {
        return $this->hasMany(ExamRevaluation::class, 'course_result_id');
    }
}
