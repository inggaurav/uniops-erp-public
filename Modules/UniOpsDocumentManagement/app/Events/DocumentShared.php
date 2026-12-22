<?php

namespace Modules\UniOpsDocumentManagement\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsDocumentManagement\Models\DocsShare;

class DocumentShared
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly DocsDocument $document,
        public readonly DocsShare $share
    ) {}
}
