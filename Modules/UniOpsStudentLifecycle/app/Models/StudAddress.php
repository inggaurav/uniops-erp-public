<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsStudentLifecycle\Enums\AddressType;

class StudAddress extends Model
{
    protected $table = 'stud_addresses';

    protected $fillable = [
        'organization_id',
        'owner_type',
        'owner_id',
        'type',
        'address_line_1',
        'address_line_2',
        'city',
        'district',
        'state',
        'postal_code',
        'country',
        'is_primary',
    ];

    protected $casts = [
        'type' => AddressType::class,
        'is_primary' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
