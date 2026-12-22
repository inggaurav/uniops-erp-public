<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Models;

use App\Models\CrmDeal;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;

class CrmAdmStageTransitionLog extends Model
{
    protected $table = 'crm_adm_stage_transition_logs';

    protected $fillable = [
        'organization_id',
        'workspace_id',
        'deal_id',
        'from_stage',
        'to_stage',
        'transitioned_by',
        'notes',
    ];

    protected $casts = [
        'from_stage' => AdmissionsFunnelStage::class,
        'to_stage' => AdmissionsFunnelStage::class,
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(CrmDeal::class, 'deal_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transitioned_by');
    }
}
