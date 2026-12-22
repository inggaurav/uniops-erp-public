<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmDealApplication;

class AdmissionsFunnelStageChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CrmAdmDealApplication $dealApplication,
        public ?AdmissionsFunnelStage $fromStage,
        public AdmissionsFunnelStage $toStage
    ) {}
}
