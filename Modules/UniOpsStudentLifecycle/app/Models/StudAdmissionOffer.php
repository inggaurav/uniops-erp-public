<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferStatus;

class StudAdmissionOffer extends Model
{
    protected $table = 'stud_admission_offers';

    protected $fillable = [
        'uuid',
        'organization_id',
        'application_id',
        'offer_number',
        'program_id',
        'program_offering_id',
        'regulation_id',
        'offered_at',
        'expires_at',
        'status',
        'accepted_at',
        'declined_at',
        'issued_by',
        'conditions',
        'metadata',
    ];

    protected $casts = [
        'status' => AdmissionOfferStatus::class,
        'offered_at' => 'datetime',
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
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

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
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

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function admission(): HasOne
    {
        return $this->hasOne(StudAdmission::class, 'offer_id');
    }

    public function isExpired(): bool
    {
        if ($this->status === AdmissionOfferStatus::EXPIRED) {
            return true;
        }

        if ($this->expires_at && now()->isAfter($this->expires_at)) {
            return true;
        }

        return false;
    }
}
