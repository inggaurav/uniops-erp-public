<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudStudentGuardian extends Model
{
    protected $table = 'stud_student_guardians';

    protected $fillable = [
        'student_id',
        'guardian_id',
        'relationship_type',
        'is_primary',
        'is_emergency_contact',
        'can_receive_academic_updates',
        'can_receive_financial_updates',
        'portal_invitation_status',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_emergency_contact' => 'boolean',
        'can_receive_academic_updates' => 'boolean',
        'can_receive_financial_updates' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(StudGuardian::class, 'guardian_id');
    }
}
