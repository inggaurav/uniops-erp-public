<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Models\FeeSequence;

class FeeSequenceService
{
    /**
     * Atomically allocate the next formatted sequence number.
     * Concurrency-safe against race conditions on both empty and existing counters.
     */
    public function getNextSequence(
        int $organizationId,
        string $sequenceType,
        ?string $customPrefix = null,
        ?string $academicYear = null,
        int $padding = 6
    ): string {
        $year = $academicYear ?? date('Y');
        $prefix = strtoupper(trim($customPrefix ?? match ($sequenceType) {
            'INVOICE' => 'INV',
            'RECEIPT' => 'RCP',
            'PAYMENT' => 'PAY',
            'REFUND' => 'REF',
            default => 'FEE',
        }));

        $seqNumber = DB::transaction(function () use ($organizationId, $sequenceType, $prefix, $year, $padding) {
            try {
                DB::table('fee_sequences')->insertOrIgnore([
                    'organization_id' => $organizationId,
                    'sequence_type' => $sequenceType,
                    'prefix' => $prefix,
                    'academic_year' => $year,
                    'current_number' => 0,
                    'padding_digits' => $padding,
                    'reset_frequency' => 'YEARLY',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Ignore unique collisions on initial insert
            }

            /** @var FeeSequence|null $record */
            $record = FeeSequence::where('organization_id', $organizationId)
                ->where('sequence_type', $sequenceType)
                ->where('prefix', $prefix)
                ->where('academic_year', $year)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                $record = FeeSequence::firstOrCreate(
                    [
                        'organization_id' => $organizationId,
                        'sequence_type' => $sequenceType,
                        'prefix' => $prefix,
                        'academic_year' => $year,
                    ],
                    [
                        'current_number' => 0,
                        'padding_digits' => $padding,
                        'reset_frequency' => 'YEARLY',
                    ]
                );
                $record = FeeSequence::where('id', $record->id)->lockForUpdate()->first();
            }

            $record->current_number++;
            $record->save();

            return (int) $record->current_number;
        });

        return sprintf('%s-%s-%0'.$padding.'d', $prefix, $year, $seqNumber);
    }
}
