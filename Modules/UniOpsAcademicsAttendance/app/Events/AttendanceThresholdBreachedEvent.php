<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AttendanceThresholdBreachedEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public StudStudent $student,
        public TtCourseDelivery $courseDelivery,
        public float $currentPercentage,
        public float $thresholdPercentage,
        public string $severity = 'WARNING' // WARNING, DEFAULTER, CRITICAL
    ) {}
}
