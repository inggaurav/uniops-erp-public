<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionType;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;

class ExamExamSession extends Model
{
    use SoftDeletes;

    protected $table = 'exam_exam_sessions';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'academic_year',
        'session_code',
        'session_name',
        'session_type',
        'start_date',
        'end_date',
        'status',
        'published_at',
        'published_by',
        'finalized_at',
        'finalized_by',
        'lock_version',
        'created_by',
        'metadata',
    ];

    protected $casts = [
        'session_type' => ExamSessionType::class,
        'status' => ExamSessionStatus::class,
        'start_date' => 'date',
        'end_date' => 'date',
        'published_at' => 'datetime',
        'finalized_at' => 'datetime',
        'lock_version' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($session) {
            if (empty($session->uuid)) {
                $session->uuid = (string) Str::uuid();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function courseExams(): HasMany
    {
        return $this->hasMany(ExamCourseExam::class, 'exam_session_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamStudentRegistration::class, 'exam_session_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(ExamCourseResult::class, 'exam_session_id');
    }
}
