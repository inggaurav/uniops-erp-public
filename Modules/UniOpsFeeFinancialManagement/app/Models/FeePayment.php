<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentMode;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeePayment extends Model
{
    protected $table = 'fee_payments';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'payment_number',
        'payment_mode',
        'provider',
        'provider_reference',
        'amount',
        'allocated_amount',
        'unallocated_amount',
        'refunded_amount',
        'currency',
        'status',
        'transaction_date',
        'gateway_payload',
        'reconciled',
        'reconciled_at',
        'remarks',
        'lock_version',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'allocated_amount' => 'decimal:2',
        'unallocated_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'payment_mode' => PaymentMode::class,
        'status' => PaymentStatus::class,
        'transaction_date' => 'datetime',
        'gateway_payload' => 'array',
        'reconciled' => 'boolean',
        'reconciled_at' => 'datetime',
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

    public function allocations(): HasMany
    {
        return $this->hasMany(FeePaymentAllocation::class, 'fee_payment_id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(FeeReceipt::class, 'fee_payment_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(FeeRefund::class, 'fee_payment_id');
    }
}
