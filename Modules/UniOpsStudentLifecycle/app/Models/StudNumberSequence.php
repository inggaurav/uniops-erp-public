<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use Illuminate\Database\Eloquent\Model;

class StudNumberSequence extends Model
{
    protected $table = 'stud_number_sequences';

    protected $fillable = [
        'organization_id',
        'sequence_type',
        'scope_key',
        'sequence_year',
        'current_value',
    ];

    protected $casts = [
        'organization_id' => 'integer',
        'sequence_year' => 'integer',
        'current_value' => 'integer',
    ];
}
