<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\ReceiptStatus;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;

class ReceiptService
{
    public function __construct(
        protected FeeSequenceService $sequenceService
    ) {}

    /**
     * Issue an official, immutable receipt for a successful payment.
     * Concurrency-safe: Unique receipt sequence allocation.
     */
    public function issueReceipt(FeePayment $payment, ?User $actor = null): FeeReceipt
    {
        return DB::transaction(function () use ($payment, $actor) {
            // Check if receipt already exists for this payment (idempotency)
            $existing = FeeReceipt::where('fee_payment_id', $payment->id)->first();
            if ($existing) {
                return $existing;
            }

            $organizationId = (int) $payment->organization_id;
            $academicYear = date('Y');

            $receiptNumber = $this->sequenceService->getNextSequence(
                $organizationId,
                'RECEIPT',
                'RCP',
                $academicYear
            );

            $student = $payment->student;
            $studentSnapshot = [
                'student_id' => $student->id,
                'student_number' => $student->student_number,
                'name' => $student->full_name ?? ($student->first_name.' '.$student->last_name),
                'primary_email' => $student->primary_email,
                'primary_phone' => $student->primary_phone,
                'program_id' => $student->program_id,
                'campus_id' => $student->campus_id,
            ];

            $paymentSnapshot = [
                'payment_id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'payment_mode' => $payment->payment_mode->value,
                'provider' => $payment->provider,
                'provider_reference' => $payment->provider_reference,
                'transaction_date' => $payment->transaction_date->toIso8601String(),
            ];

            return FeeReceipt::create([
                'organization_id' => $organizationId,
                'campus_id' => $payment->campus_id,
                'student_id' => $payment->student_id,
                'fee_payment_id' => $payment->id,
                'receipt_number' => $receiptNumber,
                'receipt_date' => now(),
                'total_amount' => $payment->amount,
                'currency' => $payment->currency,
                'status' => ReceiptStatus::ISSUED,
                'student_snapshot' => $studentSnapshot,
                'payment_snapshot' => $paymentSnapshot,
                'issued_by' => $actor?->id,
            ]);
        });
    }

    /**
     * Cancel receipt (administrative reversal only).
     */
    public function cancelReceipt(FeeReceipt $receipt, string $reason, ?User $actor = null): FeeReceipt
    {
        if ($receipt->status === ReceiptStatus::CANCELLED) {
            return $receipt;
        }

        $receipt->status = ReceiptStatus::CANCELLED;
        $receipt->save();

        return $receipt;
    }
}
