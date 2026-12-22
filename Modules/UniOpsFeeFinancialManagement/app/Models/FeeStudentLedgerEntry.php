<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeStudentLedgerEntry extends Model
{
    protected $table = 'fee_student_ledger_entries';

    protected $fillable = [
        'uuid',
        'organization_id',
        'campus_id',
        'student_id',
        'entry_type',
        'reference_type',
        'reference_id',
        'entry_date',
        'debit_amount',
        'credit_amount',
        'running_balance',
        'description',
        'metadata',
    ];

    protected $casts = [
        'entry_type' => LedgerEntryType::class,
        'entry_date' => 'datetime',
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'running_balance' => 'decimal:2',
        'metadata' => 'array',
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
}
