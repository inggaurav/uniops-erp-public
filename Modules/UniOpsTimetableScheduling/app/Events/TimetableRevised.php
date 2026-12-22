<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;

class TimetableRevised
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public TtSchedulePlan $plan,
        public TtSchedulePlan $sourcePlan
    ) {}
}
