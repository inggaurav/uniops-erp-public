<?php

namespace Modules\UniOpsStudentLifecycle\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class StudentCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public StudStudent $student) {}

    public function getIdempotencyKey(): string
    {
        return "admission.student:{$this->student->id}:created";
    }
}
