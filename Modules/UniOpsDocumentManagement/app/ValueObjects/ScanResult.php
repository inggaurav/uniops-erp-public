<?php

namespace Modules\UniOpsDocumentManagement\ValueObjects;

use Modules\UniOpsDocumentManagement\Enums\ScanStatus;

class ScanResult
{
    public function __construct(
        public readonly ScanStatus $status,
        public readonly string $scannerName,
        public readonly ?string $virusName = null,
        public readonly ?string $errorMessage = null,
        public readonly array $rawPayload = []
    ) {}

    public static function clean(string $scannerName, array $payload = []): self
    {
        return new self(
            status: ScanStatus::CLEAN,
            scannerName: $scannerName,
            rawPayload: $payload
        );
    }

    public static function infected(string $scannerName, string $virusName, array $payload = []): self
    {
        return new self(
            status: ScanStatus::INFECTED,
            scannerName: $scannerName,
            virusName: $virusName,
            rawPayload: $payload
        );
    }

    public static function failed(string $scannerName, string $error, array $payload = []): self
    {
        return new self(
            status: ScanStatus::SCAN_FAILED,
            scannerName: $scannerName,
            errorMessage: $error,
            rawPayload: $payload
        );
    }

    public static function notScanned(string $scannerName = 'null_scanner'): self
    {
        return new self(
            status: ScanStatus::NOT_SCANNED,
            scannerName: $scannerName
        );
    }
}
