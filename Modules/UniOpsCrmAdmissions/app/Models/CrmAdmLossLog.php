<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Models;

use App\Models\CrmDeal;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsCrmAdmissions\Enums\LossCategory;

class CrmAdmLossLog extends Model
{
    protected $table = 'crm_adm_loss_logs';

    protected $fillable = [
        'organization_id',
        'workspace_id',
        'deal_id',
        'loss_category',
        'loss_reason',
        'notes',
        'logged_by',
        'logged_at',
        'metadata',
    ];

    protected $casts = [
        'loss_category' => LossCategory::class,
        'logged_at' => 'datetime',
        'metadata' => 'array',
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

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
