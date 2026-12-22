<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class StudApplicant extends Model
{
    protected $table = 'stud_applicants';

    protected $fillable = [
        'uuid',
        'organization_id',
        'user_id',
        'first_name',
        'middle_name',
        'last_name',
        'preferred_name',
        'date_of_birth',
        'gender',
        'primary_email',
        'primary_phone',
        'alternate_email',
        'alternate_phone',
        'nationality',
        'country_of_residence',
        'blood_group',
        'government_id_type',
        'government_id_number',
        'metadata',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'government_id_number' => 'encrypted',
        'metadata' => 'array',
    ];

    protected $hidden = [
        'government_id_number',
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

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(StudApplication::class, 'applicant_id');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(StudApplicantQualification::class, 'applicant_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(StudAddress::class, 'owner_id')->where('owner_type', 'applicant');
    }
}
