<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\FeeStructureStatus;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;

class FeeStructure extends Model
{
    use SoftDeletes;

    protected $table = 'fee_structures';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'program_id',
        'program_offering_id',
        'regulation_id',
        'academic_year',
        'code',
        'name',
        'description',
        'status',
        'created_by',
        'approved_by',
    ];

    protected $casts = [
        'status' => FeeStructureStatus::class,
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

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FeeStructureVersion::class, 'fee_structure_id');
    }

    public function latestPublishedVersion()
    {
        return $this->versions()
            ->where('status', 'PUBLISHED')
            ->orderByDesc('version_number')
            ->first();
    }
}
