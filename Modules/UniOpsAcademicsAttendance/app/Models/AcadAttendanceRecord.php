<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class AcadAttendanceRecord extends Model
{
    protected $table = 'acad_attendance_records';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function attendanceSession(): BelongsTo
    {
        return $this->belongsTo(AcadAttendanceSession::class, 'attendance_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function courseEnrolment(): BelongsTo
    {
        return $this->belongsTo(AcadStudentEnrolment::class, 'course_enrolment_id');
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by_user_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AcadAttendanceCorrection::class, 'attendance_record_id');
    }
}
