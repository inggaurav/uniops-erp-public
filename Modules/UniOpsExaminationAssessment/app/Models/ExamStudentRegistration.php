<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsExaminationAssessment\Enums\ExamAttemptType;
use Modules\UniOpsExaminationAssessment\Enums\ExamRegistrationStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class ExamStudentRegistration extends Model
{
    protected $table = 'exam_student_registrations';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'exam_session_id',
        'course_exam_id',
        'student_id',
        'course_id',
        'course_delivery_id',
        'regulation_id',
        'regulation_term_id',
        'attempt_number',
        'attempt_type',
        'registration_status',
        'eligibility_reasons',
        'roll_mask_code',
        'lock_version',
    ];

    protected $casts = [
        'attempt_type' => ExamAttemptType::class,
        'registration_status' => ExamRegistrationStatus::class,
        'attempt_number' => 'integer',
        'eligibility_reasons' => 'array',
        'lock_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function ($reg) {
            if (empty($reg->uuid)) {
                $reg->uuid = (string) Str::uuid();
            }
        });
    }

    public function getStatusAttribute(): string
    {
        return $this->registration_status instanceof ExamRegistrationStatus
            ? $this->registration_status->value
            : (string) ($this->registration_status ?? 'REGISTERED');
    }

    public function setStatusAttribute($value): void
    {
        $this->attributes['registration_status'] = $value instanceof ExamRegistrationStatus ? $value->value : $value;
    }

    public function getAnonymousRollNumberAttribute(): ?string
    {
        return $this->roll_mask_code;
    }

    public function setAnonymousRollNumberAttribute($value): void
    {
        $this->attributes['roll_mask_code'] = $value;
    }

    public function getHallTicketNumberAttribute(): ?string
    {
        return $this->roll_mask_code ? 'HT-'.$this->roll_mask_code : null;
    }

    public function getIsHallTicketIssuedAttribute(): bool
    {
        return ! empty($this->roll_mask_code);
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

    public function markEntries(): HasMany
    {
        return $this->hasMany(ExamMarkEntry::class, 'student_registration_id');
    }

    public function courseResult(): HasOne
    {
        return $this->hasOne(ExamCourseResult::class, 'student_registration_id');
    }
}
