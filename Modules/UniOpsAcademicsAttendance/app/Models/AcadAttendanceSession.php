<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;

class AcadAttendanceSession extends Model
{
    use SoftDeletes;

    protected $table = 'acad_attendance_sessions';

    protected $guarded = ['id'];

    protected $casts = [
        'session_date' => 'date:Y-m-d',
        'finalized_at' => 'datetime',
        'is_makeup' => 'boolean',
        'total_enrolled' => 'integer',
        'total_present' => 'integer',
        'total_absent' => 'integer',
        'total_late' => 'integer',
        'total_excused' => 'integer',
        'lock_version' => 'integer',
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

    public function isFinalized(): bool
    {
        return $this->status === 'FINALIZED';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function courseDelivery(): BelongsTo
    {
        return $this->belongsTo(TtCourseDelivery::class, 'course_delivery_id');
    }

    public function scheduledSession(): BelongsTo
    {
        return $this->belongsTo(TtScheduledSession::class, 'scheduled_session_id');
    }

    public function teachingResource(): BelongsTo
    {
        return $this->belongsTo(TtTeachingResource::class, 'teaching_resource_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(TtRoom::class, 'room_id');
    }

    public function conductedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by_user_id');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AcadAttendanceRecord::class, 'attendance_session_id');
    }

    public function attendanceCorrections(): HasMany
    {
        return $this->hasMany(AcadAttendanceCorrection::class, 'attendance_session_id');
    }
}
