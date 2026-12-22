<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentMode;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentStatus;
use Modules\UniOpsFeeFinancialManagement\Events\PaymentReceived;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeSecurityException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\NegativeAmountException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoiceItem;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeePaymentAllocation;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;

class PaymentService
{
    public function __construct(
        protected FeeSequenceService $sequenceService,
        protected InvoiceService $invoiceService,
        protected ReceiptService $receiptService,
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Process an incoming payment for an invoice with safe allocation and idempotency.
     *
     * @param  array{
     *     payment_mode: string|PaymentMode,
     *     amount: float|int|string,
     *     provider?: string,
     *     provider_reference?: string|null,
     *     transaction_date?: string|null,
     *     remarks?: string|null,
     *     gateway_payload?: array|null
     * }  $data
     */
    public function processPayment(
        FeeInvoice $invoice,
        array $data,
        ?User $actor = null,
        ?int $organizationId = null
    ): array {
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0.00) {
            throw new NegativeAmountException('Payment amount must be strictly positive: '.$amount);
        }

        $organizationId = $organizationId ?? ($actor?->current_organization_id ? (int) $actor->current_organization_id : (int) $invoice->organization_id);
        $campusId = (int) $invoice->campus_id;
        $provider = $data['provider'] ?? 'MANUAL';
        $providerRef = $data['provider_reference'] ?? null;

        return DB::transaction(function () use (
            $invoice,
            $amount,
            $organizationId,
            $campusId,
            $provider,
            $providerRef,
            $data,
            $actor
        ) {
            // 1. Check idempotency on provider_reference
            if ($providerRef !== null && trim($providerRef) !== '') {
                /** @var FeePayment|null $existingPayment */
                $existingPayment = FeePayment::where('organization_id', $organizationId)
                    ->where('provider', $provider)
                    ->where('provider_reference', trim($providerRef))
                    ->lockForUpdate()
                    ->first();

                if ($existingPayment) {
                    $existingReceipt = FeeReceipt::where('fee_payment_id', $existingPayment->id)->first();

                    return [
                        'payment' => $existingPayment,
                        'receipt' => $existingReceipt,
                        'invoice' => $invoice->fresh(['items']),
                        'idempotent' => true,
                    ];
                }
            }

            // 2. Lock invoice row and verify outstanding balance
            /** @var FeeInvoice $lockedInvoice */
            $lockedInvoice = FeeInvoice::where('id', $invoice->id)->lockForUpdate()->first();
            $outstanding = (float) $lockedInvoice->outstanding_amount;

            if ($amount > $outstanding) {
                throw new FeeValidationException(
                    "Payment amount ({$amount}) exceeds outstanding invoice amount ({$outstanding}). Overpayments are not accepted."
                );
            }

            // Verify campus / tenant
            if ((int) $lockedInvoice->organization_id !== $organizationId) {
                throw new FeeSecurityException('Invoice organization does not match payment context.');
            }

            // 3. Generate unique payment number
            $paymentNumber = $this->sequenceService->getNextSequence($organizationId, 'PAYMENT', 'PAY', date('Y'));
            $paymentMode = is_string($data['payment_mode']) ? PaymentMode::from($data['payment_mode']) : $data['payment_mode'];

            /** @var FeePayment $payment */
            $payment = FeePayment::create([
                'organization_id' => $organizationId,
                'campus_id' => $campusId,
                'student_id' => $lockedInvoice->student_id,
                'payment_number' => $paymentNumber,
                'payment_mode' => $paymentMode,
                'provider' => $provider,
                'provider_reference' => $providerRef ? trim($providerRef) : null,
                'amount' => number_format($amount, 2, '.', ''),
                'allocated_amount' => number_format($amount, 2, '.', ''),
                'unallocated_amount' => '0.00',
                'refunded_amount' => '0.00',
                'currency' => $lockedInvoice->currency ?? 'INR',
                'status' => PaymentStatus::SUCCESS,
                'transaction_date' => $data['transaction_date'] ?? now(),
                'gateway_payload' => $data['gateway_payload'] ?? null,
                'reconciled' => true,
                'reconciled_at' => now(),
                'remarks' => $data['remarks'] ?? null,
                'lock_version' => 0,
            ]);

            // 4. Safe FIFO allocation across invoice items
            $remainingToAllocate = $amount;
            $items = FeeInvoiceItem::where('fee_invoice_id', $lockedInvoice->id)
                ->where('outstanding_amount', '>', 0)
                ->orderBy('sequence')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                if ($remainingToAllocate <= 0.00) {
                    break;
                }

                $itemOutstanding = (float) $item->outstanding_amount;
                $allocatedToThis = min($itemOutstanding, $remainingToAllocate);

                FeePaymentAllocation::create([
                    'fee_payment_id' => $payment->id,
                    'fee_invoice_id' => $lockedInvoice->id,
                    'fee_invoice_item_id' => $item->id,
                    'allocated_amount' => number_format($allocatedToThis, 2, '.', ''),
                ]);

                $newPaid = (float) $item->paid_amount + $allocatedToThis;
                $newOutstanding = max(0.00, (float) $item->net_amount - $newPaid + (float) $item->refunded_amount);

                $item->paid_amount = number_format($newPaid, 2, '.', '');
                $item->outstanding_amount = number_format($newOutstanding, 2, '.', '');
                $item->save();

                $remainingToAllocate = round($remainingToAllocate - $allocatedToThis, 2);
            }

            // 5. Update invoice balances
            $updatedInvoice = $this->invoiceService->syncInvoiceBalances($lockedInvoice);

            // 6. Issue receipt
            $receipt = $this->receiptService->issueReceipt($payment, $actor);

            // 7. Post credit entry to student fee ledger
            $this->ledgerService->recordEntry(
                organizationId: $organizationId,
                campusId: $campusId,
                studentId: (int) $lockedInvoice->student_id,
                entryType: LedgerEntryType::PAYMENT,
                referenceType: 'FeePayment',
                referenceId: (int) $payment->id,
                debitAmount: 0.00,
                creditAmount: $amount,
                description: "Payment {$payment->payment_number} for invoice {$lockedInvoice->invoice_number} (Receipt: {$receipt->receipt_number})"
            );

            // 8. Dispatch Domain Event
            try {
                event(new PaymentReceived($payment, $lockedInvoice, $receipt));
            } catch (\Throwable $e) {
                // Non-blocking
            }

            return [
                'payment' => $payment,
                'receipt' => $receipt,
                'invoice' => $updatedInvoice,
                'idempotent' => false,
            ];
        });
    }
}
