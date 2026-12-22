<?php

namespace Modules\UniOpsStudentLifecycle\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class DocumentPending
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public StudApplication $application,
        public array $missingDocumentKeys = []
    ) {}

    public function getIdempotencyKey(): string
    {
        return "admission.application:{$this->application->id}:document_pending";
    }
}
