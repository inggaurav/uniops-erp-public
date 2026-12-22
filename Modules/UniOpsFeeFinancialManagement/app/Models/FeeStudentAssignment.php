<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeStudentAssignment extends Model
{
    protected $table = 'fee_student_assignments';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'fee_structure_version_id',
        'academic_year',
        'semester_sequence',
        'status',
        'total_amount',
        'total_concession',
        'net_payable',
        'total_paid',
        'total_refunded',
        'outstanding_amount',
        'notes',
    ];

    protected $casts = [
        'semester_sequence' => 'integer',
        'total_amount' => 'decimal:2',
        'total_concession' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'total_paid' => 'decimal:2',
        'total_refunded' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
    ];

    protected static function boot(): void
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
        return $this->belongsTo(Organization::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudStudent::class, 'student_id');
    }

    public function structureVersion(): BelongsTo
    {
        return $this->belongsTo(FeeStructureVersion::class, 'fee_structure_version_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(FeeInvoice::class, 'fee_student_assignment_id');
    }

    public function concessions(): HasMany
    {
        return $this->hasMany(FeeConcession::class, 'fee_student_assignment_id');
    }
}
