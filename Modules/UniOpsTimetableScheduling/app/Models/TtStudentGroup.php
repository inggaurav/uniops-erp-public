<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\StudentGroupType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;

class TtStudentGroup extends Model
{
    protected $table = 'tt_student_groups';

    protected $guarded = ['id'];

    protected $casts = [
        'expected_strength' => 'integer',
        'metadata' => 'array',
        'group_type' => StudentGroupType::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::deleting(function (self $model) {
            $hasPublished = TtScheduledSession::query()
                ->where('student_group_id', $model->id)
                ->whereHas('schedulePlan', fn ($q) => $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']))
                ->exists();
            if ($hasPublished) {
                throw new TimetableValidationException(
                    "Cannot delete student group {$model->name} referenced by an active or historical published schedule plan."
                );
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

    public function schedulingPeriod(): BelongsTo
    {
        return $this->belongsTo(TtSchedulingPeriod::class, 'scheduling_period_id');
    }

    public function parentGroup(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_group_id');
    }

    public function childGroups(): HasMany
    {
        return $this->hasMany(self::class, 'parent_group_id');
    }

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(TtScheduledSession::class, 'student_group_id');
    }

    /**
     * Check whether this group conflicts with another group under parent/child semantics.
     * Rule: Parent conflicts with all its descendants; siblings are disjoint unless identical.
     */
    public function conflictsWithGroup(self $other): bool
    {
        if ($this->id === $other->id) {
            return true;
        }

        // Check if $other is an ancestor of $this
        $current = $this->parentGroup;
        while ($current) {
            if ($current->id === $other->id) {
                return true;
            }
            $current = $current->parentGroup;
        }

        // Check if $this is an ancestor of $other
        $current = $other->parentGroup;
        while ($current) {
            if ($current->id === $this->id) {
                return true;
            }
            $current = $current->parentGroup;
        }

        return false;
    }
}
