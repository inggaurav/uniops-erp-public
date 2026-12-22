<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionType;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeConcession extends Model
{
    protected $table = 'fee_concessions';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'fee_student_assignment_id',
        'fee_head_id',
        'concession_type',
        'scheme_name',
        'sanctioning_authority',
        'reference_number',
        'calculation_type',
        'percentage',
        'amount',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected $casts = [
        'concession_type' => ConcessionType::class,
        'status' => ConcessionStatus::class,
        'percentage' => 'decimal:2',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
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

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(FeeStudentAssignment::class, 'fee_student_assignment_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
