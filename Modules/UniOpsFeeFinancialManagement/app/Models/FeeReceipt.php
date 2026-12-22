<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\ReceiptStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeReceipt extends Model
{
    protected $table = 'fee_receipts';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'fee_payment_id',
        'receipt_number',
        'receipt_date',
        'total_amount',
        'currency',
        'status',
        'student_snapshot',
        'payment_snapshot',
        'issued_by',
    ];

    protected $casts = [
        'receipt_date' => 'datetime',
        'total_amount' => 'decimal:2',
        'status' => ReceiptStatus::class,
        'student_snapshot' => 'array',
        'payment_snapshot' => 'array',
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class, 'fee_payment_id');
    }

    public function issuedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
