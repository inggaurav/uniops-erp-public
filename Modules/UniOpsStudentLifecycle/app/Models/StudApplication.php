<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;

class StudApplication extends Model
{
    protected $table = 'stud_applications';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'applicant_id',
        'admission_cycle_id',
        'admission_offering_id',
        'application_number',
        'status',
        'submitted_at',
        'source_channel',
        'current_stage',
        'decision_status',
        'metadata',
    ];

    protected $casts = [
        'status' => ApplicationStatus::class,
        'submitted_at' => 'datetime',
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

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(StudApplicant::class, 'applicant_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionCycle::class, 'admission_cycle_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionOffering::class, 'admission_offering_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(StudAdmissionScore::class, 'application_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudApplicationDocument::class, 'application_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(StudApplicationReview::class, 'application_id')->orderBy('reviewed_at');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(StudAdmissionOffer::class, 'application_id');
    }

    public function activeOffer(): HasOne
    {
        return $this->hasOne(StudAdmissionOffer::class, 'application_id')->latestOfMany();
    }

    public function student(): HasOne
    {
        return $this->hasOne(StudStudent::class, 'source_application_id');
    }

    public function isSubmitted(): bool
    {
        return ! in_array($this->status, [ApplicationStatus::DRAFT, ApplicationStatus::WITHDRAWN, ApplicationStatus::CANCELLED]);
    }
}
