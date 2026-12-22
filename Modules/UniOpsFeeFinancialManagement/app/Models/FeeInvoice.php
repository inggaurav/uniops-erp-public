<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeInvoice extends Model
{
    use SoftDeletes;

    protected $table = 'fee_invoices';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'fee_student_assignment_id',
        'fee_structure_version_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'currency',
        'subtotal_amount',
        'concession_amount',
        'fine_amount',
        'total_payable',
        'paid_amount',
        'refunded_amount',
        'outstanding_amount',
        'status',
        'financial_basis_snapshot',
        'lock_version',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal_amount' => 'decimal:2',
        'concession_amount' => 'decimal:2',
        'fine_amount' => 'decimal:2',
        'total_payable' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
        'status' => InvoiceStatus::class,
        'financial_basis_snapshot' => 'array',
        'lock_version' => 'integer',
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

    public function structureVersion(): BelongsTo
    {
        return $this->belongsTo(FeeStructureVersion::class, 'fee_structure_version_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeInvoiceItem::class, 'fee_invoice_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FeePaymentAllocation::class, 'fee_invoice_id');
    }

    public function fines(): HasMany
    {
        return $this->hasMany(FeeFine::class, 'fee_invoice_id');
    }
}
