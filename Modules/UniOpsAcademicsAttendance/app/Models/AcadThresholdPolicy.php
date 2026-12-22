<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;

class AcadThresholdPolicy extends Model
{
    use SoftDeletes;

    protected $table = 'acad_threshold_policies';

    protected $guarded = ['id'];

    protected $casts = [
        'min_attendance_percentage' => 'decimal:2',
        'warning_threshold' => 'decimal:2',
        'is_active' => 'boolean',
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

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }
}
