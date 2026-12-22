<?php

namespace Modules\UniOpsDocumentManagement\Contracts;

use Modules\UniOpsDocumentManagement\ValueObjects\ScanResult;

interface DocumentScannerInterface
{
    public function scannerName(): string;

    public function scan(string $disk, string $path): ScanResult;
}
