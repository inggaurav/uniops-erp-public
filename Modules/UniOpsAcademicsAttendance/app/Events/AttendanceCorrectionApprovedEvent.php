<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceCorrection;

class AttendanceCorrectionApprovedEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public AcadAttendanceCorrection $correction,
        public int $approvedByUserId
    ) {}
}
