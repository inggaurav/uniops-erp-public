<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Enums\AwardType;
use Modules\UniOpsCurriculumRegulation\Enums\ProgramLevel;

class CurrProgram extends Model
{
    use SoftDeletes;

    protected $table = 'curr_programs';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'university_id',
        'faculty_id',
        'department_id',
        'code',
        'name',
        'short_name',
        'award_type',
        'level',
        'duration_value',
        'duration_unit',
        'default_semesters',
        'total_required_credits',
        'status',
        'valid_from',
        'valid_until',
        'metadata',
    ];

    protected $casts = [
        'award_type' => AwardType::class,
        'level' => ProgramLevel::class,
        'duration_value' => 'integer',
        'default_semesters' => 'integer',
        'total_required_credits' => 'decimal:2',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($prog) {
            if (empty($prog->uuid)) {
                $prog->uuid = (string) Str::uuid();
            }
        });
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(CurrProgramOffering::class, 'program_id');
    }

    public function regulations(): HasMany
    {
        return $this->hasMany(CurrRegulation::class, 'program_id')->orderByDesc('created_at');
    }
}
