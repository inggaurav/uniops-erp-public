<?php

namespace Modules\UniOpsDocumentManagement\Services\Scanner;

use Modules\UniOpsDocumentManagement\Contracts\DocumentScannerInterface;
use Modules\UniOpsDocumentManagement\ValueObjects\ScanResult;

class NullDocumentScanner implements DocumentScannerInterface
{
    public function scannerName(): string
    {
        return 'null_scanner';
    }

    public function scan(string $disk, string $path): ScanResult
    {
        return ScanResult::notScanned($this->scannerName());
    }
}
