<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\VersionStatus;

class FeeStructureVersion extends Model
{
    protected $table = 'fee_structure_versions';

    protected $fillable = [
        'uuid',
        'fee_structure_id',
        'version_number',
        'status',
        'currency',
        'effective_from',
        'effective_to',
        'published_at',
        'published_by',
        'notes',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'status' => VersionStatus::class,
        'effective_from' => 'date',
        'effective_to' => 'date',
        'published_at' => 'datetime',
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

    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    public function publishedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function components(): HasMany
    {
        return $this->hasMany(FeeComponent::class, 'fee_structure_version_id');
    }
}
