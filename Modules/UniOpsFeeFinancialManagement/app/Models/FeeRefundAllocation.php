<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class FeeRefundAllocation extends Model
{
    protected $table = 'fee_refund_allocations';

    protected $fillable = [
        'uuid',
        'fee_refund_id',
        'fee_invoice_id',
        'fee_invoice_item_id',
        'allocated_amount',
    ];

    protected $casts = [
        'allocated_amount' => 'decimal:2',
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

    public function refund(): BelongsTo
    {
        return $this->belongsTo(FeeRefund::class, 'fee_refund_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(FeeInvoiceItem::class, 'fee_invoice_item_id');
    }
}
