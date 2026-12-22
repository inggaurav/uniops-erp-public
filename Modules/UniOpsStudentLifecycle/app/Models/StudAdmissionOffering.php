<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferingStatus;

class StudAdmissionOffering extends Model
{
    protected $table = 'stud_admission_offerings';

    protected $fillable = [
        'uuid',
        'organization_id',
        'admission_cycle_id',
        'program_id',
        'program_offering_id',
        'campus_id',
        'capacity',
        'application_limit',
        'admission_category',
        'application_fee',
        'status',
        'open_from',
        'open_until',
        'eligibility_criteria',
        'metadata',
    ];

    protected $casts = [
        'status' => AdmissionOfferingStatus::class,
        'capacity' => 'integer',
        'application_limit' => 'integer',
        'application_fee' => 'decimal:2',
        'open_from' => 'datetime',
        'open_until' => 'datetime',
        'eligibility_criteria' => 'array',
        'metadata' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionCycle::class, 'admission_cycle_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function programOffering(): BelongsTo
    {
        return $this->belongsTo(CurrProgramOffering::class, 'program_offering_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function documentRequirements(): HasMany
    {
        return $this->hasMany(StudAdmissionDocumentRequirement::class, 'admission_offering_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(StudApplication::class, 'admission_offering_id');
    }

    public function isOpen(): bool
    {
        if ($this->status !== AdmissionOfferingStatus::OPEN) {
            return false;
        }

        if ($this->cycle && ! $this->cycle->isOpen()) {
            return false;
        }

        $now = now();

        if ($this->open_from && $now->isBefore($this->open_from)) {
            return false;
        }

        if ($this->open_until && $now->isAfter($this->open_until)) {
            return false;
        }

        return true;
    }
}
