<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;

class FeeDuesService
{
    public function __construct(
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Check whether student is cleared of all fee dues (No-Dues Gate Contributor).
     * Consumed by Module 09 Examination & Degree Clearance Gate.
     */
    public function isCleared(int $studentId): bool
    {
        $currentBalance = $this->ledgerService->getCurrentBalance($studentId);

        if ($currentBalance > 0.00) {
            return false;
        }

        // Also check if any uncancelled invoice has outstanding amount
        $hasOutstanding = FeeInvoice::where('student_id', $studentId)
            ->whereIn('status', [InvoiceStatus::ISSUED, InvoiceStatus::PARTIAL])
            ->where('outstanding_amount', '>', 0.00)
            ->exists();

        return ! $hasOutstanding;
    }

    /**
     * Get detailed breakdown of outstanding dues for student.
     *
     * @return array{
     *     is_cleared: bool,
     *     net_balance: float,
     *     invoices: array<int, array{invoice_number: string, due_date: string, outstanding: float}>
     * }
     */
    public function getDuesSummary(int $studentId): array
    {
        $balance = $this->ledgerService->getCurrentBalance($studentId);
        $invoices = FeeInvoice::where('student_id', $studentId)
            ->whereIn('status', [InvoiceStatus::ISSUED, InvoiceStatus::PARTIAL])
            ->where('outstanding_amount', '>', 0.00)
            ->get();

        $invoiceList = [];
        foreach ($invoices as $inv) {
            $invoiceList[] = [
                'invoice_number' => $inv->invoice_number,
                'due_date' => $inv->due_date->toDateString(),
                'outstanding' => (float) $inv->outstanding_amount,
            ];
        }

        return [
            'is_cleared' => ($balance <= 0.00 && empty($invoiceList)),
            'net_balance' => $balance,
            'invoices' => $invoiceList,
        ];
    }
}
