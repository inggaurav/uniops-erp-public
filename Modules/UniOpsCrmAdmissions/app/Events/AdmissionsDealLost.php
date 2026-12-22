<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmLossLog;

class AdmissionsDealLost
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CrmAdmLossLog $lossLog
    ) {}
}
