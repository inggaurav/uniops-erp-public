<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FeeInvoiceItem extends Model
{
    protected $table = 'fee_invoice_items';

    protected $fillable = [
        'uuid',
        'fee_invoice_id',
        'fee_head_id',
        'fee_component_id',
        'description',
        'original_amount',
        'concession_amount',
        'net_amount',
        'paid_amount',
        'refunded_amount',
        'outstanding_amount',
        'sequence',
    ];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'concession_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
        'sequence' => 'integer',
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(FeeComponent::class, 'fee_component_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FeePaymentAllocation::class, 'fee_invoice_item_id');
    }
}
