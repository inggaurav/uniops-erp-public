<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Models;

use App\Models\CrmStage;
use App\Models\Organization;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;

class CrmAdmFunnelStage extends Model
{
    protected $table = 'crm_adm_funnel_stages';

    protected $fillable = [
        'organization_id',
        'workspace_id',
        'stage_id',
        'funnel_stage',
        'is_terminal',
        'position',
        'description',
    ];

    protected $casts = [
        'funnel_stage' => AdmissionsFunnelStage::class,
        'is_terminal' => 'boolean',
        'position' => 'integer',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function crmStage(): BelongsTo
    {
        return $this->belongsTo(CrmStage::class, 'stage_id');
    }
}
