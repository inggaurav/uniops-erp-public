<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Models;

use App\Models\CrmDeal;
use App\Models\CrmLead;
use App\Models\Organization;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class CrmAdmDealApplication extends Model
{
    protected $table = 'crm_adm_deal_applications';

    protected $fillable = [
        'uuid',
        'organization_id',
        'workspace_id',
        'deal_id',
        'application_id',
        'applicant_id',
        'admission_cycle_id',
        'lead_id',
        'current_funnel_stage',
        'stage_synced_at',
        'metadata',
    ];

    protected $casts = [
        'current_funnel_stage' => AdmissionsFunnelStage::class,
        'stage_synced_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function boot()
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

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(CrmDeal::class, 'deal_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(StudApplicant::class, 'applicant_id');
    }

    public function admissionCycle(): BelongsTo
    {
        return $this->belongsTo(StudAdmissionCycle::class, 'admission_cycle_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }
}
