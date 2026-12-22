<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsStudentLifecycle\Enums\ReviewDecision;

class StudApplicationReview extends Model
{
    protected $table = 'stud_application_reviews';

    protected $fillable = [
        'application_id',
        'reviewer_id',
        'stage',
        'decision',
        'score',
        'notes',
        'metadata',
        'reviewed_at',
    ];

    protected $casts = [
        'decision' => ReviewDecision::class,
        'score' => 'decimal:2',
        'reviewed_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
