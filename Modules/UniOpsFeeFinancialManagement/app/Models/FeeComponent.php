<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\DomicileTier;

class FeeComponent extends Model
{
    protected $table = 'fee_components';

    protected $fillable = [
        'uuid',
        'fee_structure_version_id',
        'fee_head_id',
        'domicile_tier',
        'quota_category',
        'installment_sequence',
        'due_date',
        'due_day_offset',
        'amount',
        'is_optional',
    ];

    protected $casts = [
        'domicile_tier' => DomicileTier::class,
        'installment_sequence' => 'integer',
        'due_date' => 'date',
        'due_day_offset' => 'integer',
        'amount' => 'decimal:2',
        'is_optional' => 'boolean',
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

    public function version(): BelongsTo
    {
        return $this->belongsTo(FeeStructureVersion::class, 'fee_structure_version_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }
}
