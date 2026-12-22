<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsExaminationAssessment\Enums\CourseExamStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;

class ExamCourseExam extends Model
{
    protected $table = 'exam_course_exams';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'exam_session_id',
        'course_id',
        'course_delivery_id',
        'regulation_id',
        'regulation_term_id',
        'assessment_scheme_id',
        'exam_date',
        'start_time',
        'end_time',
        'room_id',
        'max_marks',
        'status',
        'evaluator_user_id',
        'moderator_user_id',
        'lock_version',
        'metadata',
    ];

    protected $casts = [
        'status' => CourseExamStatus::class,
        'exam_date' => 'date',
        'max_marks' => 'decimal:2',
        'lock_version' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($exam) {
            if (empty($exam->uuid)) {
                $exam->uuid = (string) Str::uuid();
            }
        });
    }

    public function getEvaluatorIdsAttribute(): array
    {
        $meta = $this->metadata ?? [];
        if (! empty($meta['evaluator_ids'])) {
            return (array) $meta['evaluator_ids'];
        }

        return $this->evaluator_user_id ? [(int) $this->evaluator_user_id] : [];
    }

    public function setEvaluatorIdsAttribute(array $ids): void
    {
        $meta = $this->metadata ?? [];
        $meta['evaluator_ids'] = array_values(array_map('intval', $ids));
        $this->metadata = $meta;
        if (! empty($ids)) {
            $this->evaluator_user_id = (int) $ids[0];
        }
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

    public function assessmentScheme(): BelongsTo
    {
        return $this->belongsTo(ExamAssessmentScheme::class, 'assessment_scheme_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(TtRoom::class, 'room_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_user_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_user_id');
    }

    public function studentRegistrations(): HasMany
    {
        return $this->hasMany(ExamStudentRegistration::class, 'course_exam_id');
    }

    public function markEntries(): HasMany
    {
        return $this->hasMany(ExamMarkEntry::class, 'course_exam_id');
    }

    public function moderations(): HasMany
    {
        return $this->hasMany(ExamModeration::class, 'course_exam_id');
    }
}
