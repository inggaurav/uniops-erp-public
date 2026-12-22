<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsStudentLifecycle\Enums\EntryType;
use Modules\UniOpsStudentLifecycle\Enums\StudentStatus;

class StudStudent extends Model
{
    use SoftDeletes;

    protected $table = 'stud_students';

    protected $fillable = [
        'uuid',
        'organization_id',
        'student_number',
        'user_id',
        'applicant_id',
        'source_application_id',
        'admission_offer_id',
        'program_id',
        'program_offering_id',
        'regulation_id',
        'admission_cycle_id',
        'admission_date',
        'current_status',
        'entry_type',
        'entry_term_sequence',
        'university_id',
        'campus_id',
        'faculty_id',
        'department_id',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'gender',
        'primary_email',
        'primary_phone',
        'metadata',
    ];

    protected $casts = [
        'admission_date' => 'date',
        'date_of_birth' => 'date',
        'current_status' => StudentStatus::class,
        'entry_type' => EntryType::class,
        'entry_term_sequence' => 'integer',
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

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(StudApplicant::class, 'applicant_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'source_application_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionOffer::class, 'admission_offer_id');
    }

    public function admission(): HasOne
    {
        return $this->hasOne(StudAdmission::class, 'student_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(CurrProgram::class, 'program_id');
    }

    public function programOffering(): BelongsTo
    {
        return $this->belongsTo(CurrProgramOffering::class, 'program_offering_id');
    }

    /**
     * Authoritative, permanent regulation binding.
     * Never derived dynamically from latest/active regulation.
     */
    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionCycle::class, 'admission_cycle_id');
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class, 'university_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'faculty_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(StudGuardian::class, 'stud_student_guardians', 'student_id', 'guardian_id')
            ->withPivot(['relationship_type', 'is_primary', 'is_emergency_contact', 'can_receive_academic_updates', 'can_receive_financial_updates', 'portal_invitation_status'])
            ->withTimestamps();
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(StudAddress::class, 'owner_id')->where('owner_type', 'student');
    }
}
