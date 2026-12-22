<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudAdmissionDocumentRequirement extends Model
{
    protected $table = 'stud_admission_document_requirements';

    protected $fillable = [
        'organization_id',
        'admission_offering_id',
        'document_type_key',
        'required',
        'required_before_submission',
        'required_before_offer',
        'required_before_enrolment',
        'expiry_required',
        'verification_required',
        'metadata',
    ];

    protected $casts = [
        'required' => 'boolean',
        'required_before_submission' => 'boolean',
        'required_before_offer' => 'boolean',
        'required_before_enrolment' => 'boolean',
        'expiry_required' => 'boolean',
        'verification_required' => 'boolean',
        'metadata' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionOffering::class, 'admission_offering_id');
    }
}
