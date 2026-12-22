<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSessionException;

class SessionRescheduled
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public TtScheduledSession $session,
        public TtSessionException $exception
    ) {}
}
