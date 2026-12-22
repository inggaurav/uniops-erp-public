<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsStudentLifecycle\Enums\GuardianRelationship;

class StudGuardian extends Model
{
    protected $table = 'stud_guardians';

    protected $fillable = [
        'uuid',
        'organization_id',
        'name',
        'relationship',
        'email',
        'phone',
        'alternate_phone',
        'occupation',
        'user_id',
        'metadata',
    ];

    protected $casts = [
        'relationship' => GuardianRelationship::class,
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(StudStudent::class, 'stud_student_guardians', 'guardian_id', 'student_id')
            ->withPivot(['relationship_type', 'is_primary', 'is_emergency_contact', 'can_receive_academic_updates', 'can_receive_financial_updates', 'portal_invitation_status'])
            ->withTimestamps();
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(StudAddress::class, 'owner_id')->where('owner_type', 'guardian');
    }
}
