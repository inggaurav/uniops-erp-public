<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;

class CurrProgramOffering extends Model
{
    protected $table = 'curr_program_offerings';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'program_id',
        'campus_id',
        'department_id',
        'status',
        'valid_from',
        'valid_until',
        'capacity',
        'metadata',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_until' => 'date',
        'capacity' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($offering) {
            if (empty($offering->uuid)) {
                $offering->uuid = (string) Str::uuid();
            }
        });
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
