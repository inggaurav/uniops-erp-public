<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionCycleStatus;

class StudAdmissionCycle extends Model
{
    protected $table = 'stud_admission_cycles';

    protected $fillable = [
        'uuid',
        'organization_id',
        'code',
        'name',
        'academic_year',
        'intake_term',
        'application_open_at',
        'application_close_at',
        'admission_start_at',
        'admission_end_at',
        'status',
        'metadata',
    ];

    protected $casts = [
        'status' => AdmissionCycleStatus::class,
        'application_open_at' => 'datetime',
        'application_close_at' => 'datetime',
        'admission_start_at' => 'datetime',
        'admission_end_at' => 'datetime',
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

    public function offerings(): HasMany
    {
        return $this->hasMany(StudAdmissionOffering::class, 'admission_cycle_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(StudApplication::class, 'admission_cycle_id');
    }

    public function isOpen(): bool
    {
        if ($this->status !== AdmissionCycleStatus::OPEN) {
            return false;
        }

        $now = now();

        if ($this->application_open_at && $now->isBefore($this->application_open_at)) {
            return false;
        }

        if ($this->application_close_at && $now->isAfter($this->application_close_at)) {
            return false;
        }

        return true;
    }
}
