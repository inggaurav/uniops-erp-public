<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeSequence extends Model
{
    protected $table = 'fee_sequences';

    protected $fillable = [
        'organization_id',
        'sequence_type',
        'prefix',
        'academic_year',
        'current_number',
        'padding_digits',
        'reset_frequency',
    ];

    protected $casts = [
        'current_number' => 'integer',
        'padding_digits' => 'integer',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
