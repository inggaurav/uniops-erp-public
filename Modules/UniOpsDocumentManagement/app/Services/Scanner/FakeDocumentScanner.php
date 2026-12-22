<?php

namespace Modules\UniOpsDocumentManagement\Services\Scanner;

use Modules\UniOpsDocumentManagement\Contracts\DocumentScannerInterface;
use Modules\UniOpsDocumentManagement\ValueObjects\ScanResult;

class FakeDocumentScanner implements DocumentScannerInterface
{
    public bool $shouldFlagInfected = false;

    public bool $shouldFailScan = false;

    public string $virusName = 'Eicar-Test-Signature';

    public function scannerName(): string
    {
        return 'fake_scanner';
    }

    public function scan(string $disk, string $path): ScanResult
    {
        if ($this->shouldFailScan) {
            return ScanResult::failed($this->scannerName(), 'Scanner daemon unreachable');
        }

        if ($this->shouldFlagInfected) {
            return ScanResult::infected($this->scannerName(), $this->virusName);
        }

        return ScanResult::clean($this->scannerName(), ['scanned_at' => now()->toIso8601String()]);
    }
}
