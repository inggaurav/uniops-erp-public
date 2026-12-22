<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class AcadAttendanceCorrection extends Model
{
    protected $table = 'acad_attendance_corrections';

    protected $guarded = ['id'];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'metadata' => 'array',
    ];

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

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AcadAttendanceRecord::class, 'attendance_record_id');
    }

    public function attendanceSession(): BelongsTo
    {
        return $this->belongsTo(AcadAttendanceSession::class, 'attendance_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
