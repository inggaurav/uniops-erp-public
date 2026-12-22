<?php

namespace Modules\UniOpsDocumentManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsDocumentVersion;

class DocumentRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly DocsDocument $document,
        public readonly DocsDocumentVersion $version,
        public readonly int $rejectedBy,
        public readonly string $reason
    ) {}
}
