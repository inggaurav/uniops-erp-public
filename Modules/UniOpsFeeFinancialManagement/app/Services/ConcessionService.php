<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionType;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeLifecycleException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeConcession;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoiceItem;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ConcessionService
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Submit a new concession/scholarship application.
     */
    public function submitConcession(
        StudStudent $student,
        array $data,
        ?User $actor = null
    ): FeeConcession {
        $amount = (float) ($data['amount'] ?? 0.00);
        $percentage = isset($data['percentage']) ? (float) $data['percentage'] : null;
        $calcType = $data['calculation_type'] ?? 'FIXED_AMOUNT';

        if ($calcType === 'PERCENTAGE') {
            if ($percentage === null || $percentage <= 0.0 || $percentage > 100.0) {
                throw new FeeValidationException('Percentage must be between 0.01 and 100.00');
            }
        } elseif ($amount <= 0.0) {
            throw new FeeValidationException('Concession amount must be strictly positive.');
        }

        $type = is_string($data['concession_type'])
            ? ConcessionType::from($data['concession_type'])
            : $data['concession_type'];

        return FeeConcession::create([
            'organization_id' => $student->organization_id,
            'campus_id' => $student->campus_id,
            'student_id' => $student->id,
            'fee_student_assignment_id' => $data['fee_student_assignment_id'] ?? null,
            'fee_head_id' => $data['fee_head_id'] ?? null,
            'concession_type' => $type,
            'scheme_name' => $data['scheme_name'] ?? ($data['reason'] ?? 'Standard Concession Scheme'),
            'sanctioning_authority' => $data['sanctioning_authority'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'calculation_type' => $calcType,
            'percentage' => $percentage ? number_format($percentage, 2, '.', '') : null,
            'amount' => number_format($amount, 2, '.', ''),
            'status' => ConcessionStatus::SUBMITTED,
        ]);
    }

    /**
     * Approve and apply concession against an invoice.
     */
    public function approveConcession(
        FeeConcession $concession,
        FeeInvoice $invoice,
        ?User $approver = null
    ): FeeConcession {
        if ($concession->status === ConcessionStatus::APPROVED) {
            return $concession;
        }

        if ($concession->status === ConcessionStatus::REJECTED || $concession->status === ConcessionStatus::CANCELLED) {
            throw new FeeLifecycleException("Cannot approve concession with status {$concession->status->value}.");
        }

        return DB::transaction(function () use ($concession, $invoice, $approver) {
            // Find target item or apply across invoice items
            $concessionAmount = (float) $concession->amount;

            if ($concession->calculation_type === 'PERCENTAGE' && $concession->percentage) {
                // If head specific, calculate percentage of that head
                if ($concession->fee_head_id) {
                    $item = FeeInvoiceItem::where('fee_invoice_id', $invoice->id)
                        ->where('fee_head_id', $concession->fee_head_id)
                        ->first();
                    $base = $item ? (float) $item->original_amount : (float) $invoice->subtotal_amount;
                } else {
                    $base = (float) $invoice->subtotal_amount;
                }
                $concessionAmount = round(($base * (float) $concession->percentage) / 100.0, 2);
                $concession->amount = number_format($concessionAmount, 2, '.', '');
            }

            // Cap concession to invoice outstanding subtotal
            $currentOutstanding = (float) $invoice->outstanding_amount;
            $appliedAmount = min($concessionAmount, $currentOutstanding);

            // Apply to matching items
            $remaining = $appliedAmount;
            $itemsQuery = FeeInvoiceItem::where('fee_invoice_id', $invoice->id);
            if ($concession->fee_head_id) {
                $itemsQuery->where('fee_head_id', $concession->fee_head_id);
            }
            $items = $itemsQuery->get();

            if ($items->isEmpty()) {
                $items = FeeInvoiceItem::where('fee_invoice_id', $invoice->id)->get();
            }

            foreach ($items as $item) {
                if ($remaining <= 0.00) {
                    break;
                }
                $itemOutstanding = (float) $item->outstanding_amount;
                $applyToItem = min($itemOutstanding, $remaining);

                $item->concession_amount = number_format((float) $item->concession_amount + $applyToItem, 2, '.', '');
                $item->net_amount = number_format(max(0.00, (float) $item->original_amount - (float) $item->concession_amount), 2, '.', '');
                $item->outstanding_amount = number_format(max(0.00, (float) $item->net_amount - (float) $item->paid_amount), 2, '.', '');
                $item->save();

                $remaining = round($remaining - $applyToItem, 2);
            }

            $concession->amount = number_format($appliedAmount, 2, '.', '');
            $concession->status = ConcessionStatus::APPROVED;
            $concession->approved_by = $approver?->id;
            $concession->approved_at = now();
            $concession->save();

            // Sync invoice
            $invoice->concession_amount = number_format((float) $invoice->concession_amount + $appliedAmount, 2, '.', '');
            $this->invoiceService->syncInvoiceBalances($invoice);

            // Record concession in student fee ledger
            $this->ledgerService->recordEntry(
                organizationId: (int) $invoice->organization_id,
                campusId: (int) $invoice->campus_id,
                studentId: (int) $invoice->student_id,
                entryType: LedgerEntryType::CONCESSION,
                referenceType: 'FeeConcession',
                referenceId: (int) $concession->id,
                debitAmount: 0.00,
                creditAmount: $appliedAmount,
                description: "Concession applied: {$concession->scheme_name} on invoice {$invoice->invoice_number}"
            );

            return $concession;
        });
    }
}
