<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeLifecycleException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeFine;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;

class InvoiceService
{
    public function __construct(
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Recalculate invoice totals and status based on its item balances.
     */
    public function syncInvoiceBalances(FeeInvoice $invoice): FeeInvoice
    {
        $invoice->load('items');

        $totalPayable = 0.00;
        $totalPaid = 0.00;
        $totalRefunded = 0.00;
        $totalConcession = 0.00;
        $totalOutstanding = 0.00;

        foreach ($invoice->items as $item) {
            $totalPayable += (float) $item->net_amount;
            $totalPaid += (float) $item->paid_amount;
            $totalRefunded += (float) $item->refunded_amount;
            $totalConcession += (float) $item->concession_amount;
            $totalOutstanding += (float) $item->outstanding_amount;
        }

        // Add fine amount if any
        $fineAmount = (float) $invoice->fine_amount;
        $netPayableWithFine = $totalPayable + $fineAmount;
        $netPaid = max(0.00, $totalPaid - $totalRefunded);
        $netOutstandingWithFine = max(0.00, $netPayableWithFine - $netPaid);

        $status = $invoice->status;
        if ($status !== InvoiceStatus::CANCELLED && $status !== InvoiceStatus::DRAFT) {
            if ($netOutstandingWithFine <= 0.00) {
                $status = InvoiceStatus::PAID;
            } elseif ($netPaid > 0.00 || $totalConcession > 0.00) {
                $status = InvoiceStatus::PARTIAL;
            } else {
                $status = InvoiceStatus::ISSUED;
            }
        }

        $invoice->total_payable = number_format($netPayableWithFine, 2, '.', '');
        $invoice->paid_amount = number_format($totalPaid, 2, '.', '');
        $invoice->refunded_amount = number_format($totalRefunded, 2, '.', '');
        $invoice->outstanding_amount = number_format($netOutstandingWithFine, 2, '.', '');
        $invoice->status = $status;
        $invoice->save();

        // Also sync parent assignment if exists
        if ($invoice->assignment) {
            $assignment = $invoice->assignment;
            $assignment->total_paid = number_format($totalPaid, 2, '.', '');
            $assignment->total_refunded = number_format($totalRefunded, 2, '.', '');
            $assignment->outstanding_amount = number_format($netOutstandingWithFine, 2, '.', '');
            $assignment->save();
        }

        return $invoice;
    }

    /**
     * Apply a late payment fine to an overdue invoice.
     */
    public function applyFine(FeeInvoice $invoice, float $fineAmount, string $reason): FeeFine
    {
        if ($fineAmount <= 0) {
            throw new FeeValidationException('Fine amount must be strictly positive: '.$fineAmount);
        }

        if ($invoice->status === InvoiceStatus::CANCELLED || $invoice->status === InvoiceStatus::PAID) {
            throw new FeeLifecycleException("Cannot apply fine to invoice with status {$invoice->status->value}.");
        }

        return DB::transaction(function () use ($invoice, $fineAmount, $reason) {
            $fine = FeeFine::create([
                'organization_id' => $invoice->organization_id,
                'campus_id' => $invoice->campus_id,
                'student_id' => $invoice->student_id,
                'fee_invoice_id' => $invoice->id,
                'amount' => number_format($fineAmount, 2, '.', ''),
                'fine_date' => now()->toDateString(),
                'reason' => $reason,
                'status' => 'APPLIED',
            ]);

            $invoice->fine_amount = number_format((float) $invoice->fine_amount + $fineAmount, 2, '.', '');
            $invoice->total_payable = number_format((float) $invoice->total_payable + $fineAmount, 2, '.', '');
            $invoice->outstanding_amount = number_format((float) $invoice->outstanding_amount + $fineAmount, 2, '.', '');
            $invoice->save();

            // Record fine in student fee ledger
            $this->ledgerService->recordEntry(
                organizationId: (int) $invoice->organization_id,
                campusId: (int) $invoice->campus_id,
                studentId: (int) $invoice->student_id,
                entryType: LedgerEntryType::FINE,
                referenceType: 'FeeFine',
                referenceId: (int) $fine->id,
                debitAmount: $fineAmount,
                creditAmount: 0.00,
                description: "Late fee fine: {$reason} on invoice {$invoice->invoice_number}"
            );

            return $fine;
        });
    }
}
