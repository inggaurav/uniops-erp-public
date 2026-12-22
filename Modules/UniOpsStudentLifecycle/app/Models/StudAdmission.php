<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsStudentLifecycle\Enums\EntryType;

class StudAdmission extends Model
{
    protected $table = 'stud_admissions';

    protected $fillable = [
        'organization_id',
        'admission_number',
        'student_id',
        'application_id',
        'offer_id',
        'program_id',
        'program_offering_id',
        'regulation_id',
        'admission_cycle_id',
        'admission_date',
        'admission_category',
        'entry_type',
        'entry_term_sequence',
        'approved_by',
        'metadata',
    ];

    protected $casts = [
        'admission_date' => 'date',
        'entry_type' => EntryType::class,
        'entry_term_sequence' => 'integer',
        'metadata' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionOffer::class, 'offer_id');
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

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionCycle::class, 'admission_cycle_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
