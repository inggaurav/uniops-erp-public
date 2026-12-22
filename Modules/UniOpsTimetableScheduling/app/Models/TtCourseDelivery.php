<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\DeliveryMode;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtCourseDelivery extends Model
{
    use SoftDeletes;

    protected $table = 'tt_course_deliveries';

    protected $guarded = ['id'];

    protected $casts = [
        'expected_strength' => 'integer',
        'metadata' => 'array',
        'delivery_mode' => DeliveryMode::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::deleting(function (self $model) {
            if ($model->isForceDeleting()) {
                $hasPublished = TtScheduledSession::query()
                    ->where('course_delivery_id', $model->id)
                    ->whereHas('schedulePlan', fn ($q) => $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']))
                    ->exists();
                if ($hasPublished) {
                    throw new TimetableValidationException(
                        "Cannot delete course delivery {$model->delivery_code} referenced by an active or historical published schedule plan."
                    );
                }
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function programOffering(): BelongsTo
    {
        return $this->belongsTo(CurrProgramOffering::class, 'program_offering_id');
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function regulationTerm(): BelongsTo
    {
        return $this->belongsTo(CurrRegulationTerm::class, 'regulation_term_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(CurrCourse::class, 'course_id');
    }

    public function schedulingPeriod(): BelongsTo
    {
        return $this->belongsTo(TtSchedulingPeriod::class, 'scheduling_period_id');
    }

    public function sessionRequirements(): HasMany
    {
        return $this->hasMany(TtSessionRequirement::class, 'course_delivery_id');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'course_delivery_id');
    }
}
