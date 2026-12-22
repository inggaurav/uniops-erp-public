<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class CurrRequirementGroup extends Model
{
    protected $table = 'curr_requirement_groups';

    protected $fillable = [
        'uuid',
        'regulation_id',
        'code',
        'name',
        'type',
        'minimum_courses',
        'maximum_courses',
        'minimum_credits',
        'maximum_credits',
        'selection_rule',
        'metadata',
    ];

    protected $casts = [
        'minimum_courses' => 'integer',
        'maximum_courses' => 'integer',
        'minimum_credits' => 'decimal:2',
        'maximum_credits' => 'decimal:2',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($group) {
            if (empty($group->uuid)) {
                $group->uuid = (string) Str::uuid();
            }
        });
    }

    public function regulation(): BelongsTo
    {
        return $this->belongsTo(CurrRegulation::class, 'regulation_id');
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(CurrCourse::class, 'curr_requirement_group_courses', 'requirement_group_id', 'course_id')
            ->withPivot(['is_mandatory'])
            ->withTimestamps();
    }
}
