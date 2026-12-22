<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStudentLedgerEntry;

class StudentFeeLedgerService
{
    /**
     * Record an append-only entry in the student fee receivables ledger.
     * Invariant: running_balance = previous_balance + debit - credit.
     */
    public function recordEntry(
        int $organizationId,
        int $campusId,
        int $studentId,
        LedgerEntryType $entryType,
        string $referenceType,
        ?int $referenceId,
        float $debitAmount,
        float $creditAmount,
        string $description,
        ?array $metadata = null
    ): FeeStudentLedgerEntry {
        return DB::transaction(function () use (
            $organizationId,
            $campusId,
            $studentId,
            $entryType,
            $referenceType,
            $referenceId,
            $debitAmount,
            $creditAmount,
            $description,
            $metadata
        ) {
            /** @var FeeStudentLedgerEntry|null $lastEntry */
            $lastEntry = FeeStudentLedgerEntry::where('organization_id', $organizationId)
                ->where('student_id', $studentId)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $previousBalance = $lastEntry ? (float) $lastEntry->running_balance : 0.00;
            $newBalance = round($previousBalance + $debitAmount - $creditAmount, 2);

            return FeeStudentLedgerEntry::create([
                'organization_id' => $organizationId,
                'campus_id' => $campusId,
                'student_id' => $studentId,
                'entry_type' => $entryType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'entry_date' => now(),
                'debit_amount' => number_format($debitAmount, 2, '.', ''),
                'credit_amount' => number_format($creditAmount, 2, '.', ''),
                'running_balance' => number_format($newBalance, 2, '.', ''),
                'description' => $description,
                'metadata' => $metadata,
            ]);
        });
    }

    /**
     * Get authoritative current net outstanding balance for a student.
     */
    public function getCurrentBalance(int $studentId): float
    {
        $lastEntry = FeeStudentLedgerEntry::where('student_id', $studentId)
            ->orderByDesc('id')
            ->first();

        return $lastEntry ? (float) $lastEntry->running_balance : 0.00;
    }

    /**
     * Retrieve complete ledger history for student.
     */
    public function getStudentLedger(int $studentId)
    {
        return FeeStudentLedgerEntry::where('student_id', $studentId)
            ->orderBy('id', 'asc')
            ->get();
    }
}
