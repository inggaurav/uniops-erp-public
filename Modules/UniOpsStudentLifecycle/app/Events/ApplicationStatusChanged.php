<?php

namespace Modules\UniOpsStudentLifecycle\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class ApplicationStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public StudApplication $application,
        public ApplicationStatus $previousStatus,
        public ApplicationStatus $newStatus
    ) {}

    public function getIdempotencyKey(): string
    {
        return "admission.application:{$this->application->id}:status:{$this->newStatus->value}";
    }
}
