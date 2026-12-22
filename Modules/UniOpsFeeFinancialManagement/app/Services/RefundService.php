<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\RefundStatus;
use Modules\UniOpsFeeFinancialManagement\Events\RefundProcessed;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeLifecycleException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\NegativeAmountException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoiceItem;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeePaymentAllocation;
use Modules\UniOpsFeeFinancialManagement\Models\FeeRefund;
use Modules\UniOpsFeeFinancialManagement\Models\FeeRefundAllocation;

class RefundService
{
    public function __construct(
        protected FeeSequenceService $sequenceService,
        protected InvoiceService $invoiceService,
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Process a refund against a previous successful payment with transactional row-locking.
     */
    public function processRefund(
        FeePayment $payment,
        float $refundAmount,
        string $reason,
        ?User $actor = null
    ): FeeRefund {
        $refundAmount = round($refundAmount, 2);
        if ($refundAmount <= 0.00) {
            throw new NegativeAmountException('Refund amount must be strictly positive: '.$refundAmount);
        }

        $organizationId = (int) $payment->organization_id;

        return DB::transaction(function () use ($payment, $refundAmount, $reason, $organizationId, $actor) {
            /** @var FeePayment $lockedPayment */
            $lockedPayment = FeePayment::where('id', $payment->id)->lockForUpdate()->first();

            if (! in_array($lockedPayment->status, [PaymentStatus::SUCCESS, PaymentStatus::PARTIALLY_REFUNDED], true)) {
                throw new FeeLifecycleException("Cannot refund payment with status {$lockedPayment->status->value}.");
            }

            $totalPaid = (float) $lockedPayment->amount;
            $alreadyRefunded = (float) $lockedPayment->refunded_amount;
            $refundableBalance = round($totalPaid - $alreadyRefunded, 2);

            if ($refundAmount > $refundableBalance) {
                throw new FeeValidationException(
                    "Requested refund ({$refundAmount}) exceeds remaining refundable payment balance ({$refundableBalance})."
                );
            }

            $refundNumber = $this->sequenceService->getNextSequence($organizationId, 'REFUND', 'REF', date('Y'));

            /** @var FeeRefund $refund */
            $refund = FeeRefund::create([
                'organization_id' => $organizationId,
                'campus_id' => $lockedPayment->campus_id,
                'student_id' => $lockedPayment->student_id,
                'fee_payment_id' => $lockedPayment->id,
                'refund_number' => $refundNumber,
                'amount' => number_format($refundAmount, 2, '.', ''),
                'currency' => $lockedPayment->currency ?? 'INR',
                'reason' => $reason,
                'status' => RefundStatus::PROCESSED,
                'approved_by' => $actor?->id,
                'approved_at' => now(),
                'processed_by' => $actor?->id,
                'processed_at' => now(),
            ]);

            // Reverse allocations against invoice items (LIFO or proportional)
            $remainingToRefund = $refundAmount;
            $allocations = FeePaymentAllocation::where('fee_payment_id', $lockedPayment->id)
                ->orderByDesc('id')
                ->get();

            $impactedInvoices = [];

            foreach ($allocations as $allocation) {
                if ($remainingToRefund <= 0.00) {
                    break;
                }

                $allocatedAmt = (float) $allocation->allocated_amount;
                $refundFromThis = min($allocatedAmt, $remainingToRefund);

                FeeRefundAllocation::create([
                    'fee_refund_id' => $refund->id,
                    'fee_invoice_id' => $allocation->fee_invoice_id,
                    'fee_invoice_item_id' => $allocation->fee_invoice_item_id,
                    'allocated_amount' => number_format($refundFromThis, 2, '.', ''),
                ]);

                if ($allocation->fee_invoice_item_id) {
                    /** @var FeeInvoiceItem|null $item */
                    $item = FeeInvoiceItem::find($allocation->fee_invoice_item_id);
                    if ($item) {
                        $item->refunded_amount = number_format((float) $item->refunded_amount + $refundFromThis, 2, '.', '');
                        $netPaid = max(0.00, (float) $item->paid_amount - (float) $item->refunded_amount);
                        $item->outstanding_amount = number_format(max(0.00, (float) $item->net_amount - $netPaid), 2, '.', '');
                        $item->save();
                    }
                }

                $impactedInvoices[$allocation->fee_invoice_id] = true;
                $remainingToRefund = round($remainingToRefund - $refundFromThis, 2);
            }

            // Sync all impacted invoices
            foreach (array_keys($impactedInvoices) as $invId) {
                $inv = FeeInvoice::find($invId);
                if ($inv) {
                    $this->invoiceService->syncInvoiceBalances($inv);
                }
            }

            // Update payment record
            $newRefunded = round($alreadyRefunded + $refundAmount, 2);
            $lockedPayment->refunded_amount = number_format($newRefunded, 2, '.', '');
            $lockedPayment->status = ($newRefunded >= $totalPaid)
                ? PaymentStatus::REFUNDED
                : PaymentStatus::PARTIALLY_REFUNDED;
            $lockedPayment->save();

            // Record debit (increase receivable) in student fee ledger
            $this->ledgerService->recordEntry(
                organizationId: $organizationId,
                campusId: (int) $lockedPayment->campus_id,
                studentId: (int) $lockedPayment->student_id,
                entryType: LedgerEntryType::REFUND,
                referenceType: 'FeeRefund',
                referenceId: (int) $refund->id,
                debitAmount: $refundAmount,
                creditAmount: 0.00,
                description: "Refund {$refund->refund_number} of payment {$lockedPayment->payment_number}: {$reason}"
            );

            // Dispatch domain event
            try {
                event(new RefundProcessed($refund));
            } catch (\Throwable $e) {
                // Non-blocking
            }

            return $refund->load('allocations');
        });
    }
}
