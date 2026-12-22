<?php

namespace Modules\UniOpsCurriculumRegulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CurrGradingScheme extends Model
{
    protected $table = 'curr_grading_schemes';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'code',
        'name',
        'description',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function ($scheme) {
            if (empty($scheme->uuid)) {
                $scheme->uuid = (string) Str::uuid();
            }
        });
    }

    public function bands(): HasMany
    {
        return $this->hasMany(CurrGradeBand::class, 'scheme_id')->orderBy('sequence');
    }

    public function regulations(): HasMany
    {
        return $this->hasMany(CurrRegulation::class, 'grading_scheme_id');
    }
}
