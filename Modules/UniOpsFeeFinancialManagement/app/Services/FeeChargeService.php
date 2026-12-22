<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsFeeFinancialManagement\Enums\DomicileTier;
use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeComponent;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoiceItem;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructureVersion;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStudentAssignment;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeChargeService
{
    public function __construct(
        protected FeeStructureService $structureService,
        protected FeeSequenceService $sequenceService,
        protected StudentFeeLedgerService $ledgerService
    ) {}

    /**
     * Generate student fee charge and invoice deterministically.
     * Idempotent: Subsequent calls for the same student + academic period return the existing invoice.
     */
    public function generateFeeForStudent(
        StudStudent $student,
        string $academicYear,
        int $semesterSequence = 1,
        ?FeeStructureVersion $forcedVersion = null,
        ?Carbon $dueDate = null,
        ?User $actor = null
    ): FeeInvoice {
        $organizationId = (int) $student->organization_id;
        $campusId = (int) $student->campus_id;

        return DB::transaction(function () use (
            $student,
            $organizationId,
            $campusId,
            $academicYear,
            $semesterSequence,
            $forcedVersion,
            $dueDate

        ) {
            // Check if already assigned
            /** @var FeeStudentAssignment|null $existingAssignment */
            $existingAssignment = FeeStudentAssignment::where('organization_id', $organizationId)
                ->where('student_id', $student->id)
                ->where('academic_year', $academicYear)
                ->where('semester_sequence', $semesterSequence)
                ->lockForUpdate()
                ->first();

            if ($existingAssignment) {
                // Return existing invoice if already issued
                $existingInvoice = FeeInvoice::where('fee_student_assignment_id', $existingAssignment->id)
                    ->with(['items.head', 'assignment'])
                    ->first();
                if ($existingInvoice) {
                    return $existingInvoice;
                }
            }

            // Resolve structure version
            $version = $forcedVersion ?? $this->structureService->resolveApplicableVersion($organizationId, $student, $academicYear, $campusId);
            if (! $version) {
                throw new FeeValidationException("No applicable published fee structure found for student {$student->student_number} in year {$academicYear}.");
            }

            // Resolve student domicile tier
            $domicileString = strtoupper((string) ($student->metadata['domicile_tier'] ?? DomicileTier::ALL->value));
            $domicileTier = DomicileTier::tryFrom($domicileString) ?? DomicileTier::ALL;

            // Fetch applicable components
            $components = FeeComponent::where('fee_structure_version_id', $version->id)
                ->where('installment_sequence', $semesterSequence)
                ->where(function ($q) use ($domicileTier) {
                    $q->where('domicile_tier', $domicileTier->value)
                        ->orWhere('domicile_tier', DomicileTier::ALL->value);
                })
                ->with('head')
                ->get();

            if ($components->isEmpty()) {
                // Fallback to all components for this version if installment sequence is 1 and no specific seq match
                $components = FeeComponent::where('fee_structure_version_id', $version->id)
                    ->where(function ($q) use ($domicileTier) {
                        $q->where('domicile_tier', $domicileTier->value)
                            ->orWhere('domicile_tier', DomicileTier::ALL->value);
                    })
                    ->with('head')
                    ->get();
            }

            if ($components->isEmpty()) {
                throw new FeeValidationException("No fee components configured for fee structure version #{$version->version_number} and domicile {$domicileTier->value}.");
            }

            $subtotal = 0.00;
            $itemsData = [];
            $seq = 1;
            foreach ($components as $comp) {
                $compAmount = (float) $comp->amount;
                $subtotal += $compAmount;
                $itemsData[] = [
                    'component' => $comp,
                    'head_id' => $comp->fee_head_id,
                    'description' => $comp->head->name,
                    'amount' => $compAmount,
                    'sequence' => $seq++,
                ];
            }

            $subtotalFormatted = number_format($subtotal, 2, '.', '');

            // Create or update assignment
            if (! $existingAssignment) {
                $existingAssignment = FeeStudentAssignment::create([
                    'organization_id' => $organizationId,
                    'campus_id' => $campusId,
                    'student_id' => $student->id,
                    'fee_structure_version_id' => $version->id,
                    'academic_year' => $academicYear,
                    'semester_sequence' => $semesterSequence,
                    'status' => 'ACTIVE',
                    'total_amount' => $subtotalFormatted,
                    'total_concession' => '0.00',
                    'net_payable' => $subtotalFormatted,
                    'total_paid' => '0.00',
                    'total_refunded' => '0.00',
                    'outstanding_amount' => $subtotalFormatted,
                ]);
            }

            // Generate unique invoice number
            $invoiceNumber = $this->sequenceService->getNextSequence($organizationId, 'INVOICE', 'INV', $academicYear);
            $invoiceDate = now()->toDateString();
            $resolvedDueDate = $dueDate ? $dueDate->toDateString() : now()->addDays(30)->toDateString();

            // Snapshot immutable financial basis
            $financialSnapshot = [
                'structure_id' => $version->fee_structure_id,
                'structure_code' => $version->feeStructure->code ?? null,
                'structure_version' => $version->version_number,
                'version_id' => $version->id,
                'academic_year' => $academicYear,
                'semester_sequence' => $semesterSequence,
                'domicile_tier' => $domicileTier->value,
                'student_number' => $student->student_number,
                'program_id' => $student->program_id,
                'program_offering_id' => $student->program_offering_id,
                'regulation_id' => $student->regulation_id,
                'generated_at' => now()->toIso8601String(),
                'items' => array_map(fn ($item) => [
                    'head_id' => $item['head_id'],
                    'description' => $item['description'],
                    'amount' => number_format($item['amount'], 2, '.', ''),
                ], $itemsData),
            ];

            /** @var FeeInvoice $invoice */
            $invoice = FeeInvoice::create([
                'organization_id' => $organizationId,
                'campus_id' => $campusId,
                'student_id' => $student->id,
                'fee_student_assignment_id' => $existingAssignment->id,
                'fee_structure_version_id' => $version->id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => $invoiceDate,
                'due_date' => $resolvedDueDate,
                'currency' => $version->currency ?? 'INR',
                'subtotal_amount' => $subtotalFormatted,
                'concession_amount' => '0.00',
                'fine_amount' => '0.00',
                'total_payable' => $subtotalFormatted,
                'paid_amount' => '0.00',
                'refunded_amount' => '0.00',
                'outstanding_amount' => $subtotalFormatted,
                'status' => InvoiceStatus::ISSUED,
                'financial_basis_snapshot' => $financialSnapshot,
                'lock_version' => 0,
            ]);

            foreach ($itemsData as $item) {
                FeeInvoiceItem::create([
                    'fee_invoice_id' => $invoice->id,
                    'fee_head_id' => $item['head_id'],
                    'fee_component_id' => $item['component']->id,
                    'description' => $item['description'],
                    'original_amount' => number_format($item['amount'], 2, '.', ''),
                    'concession_amount' => '0.00',
                    'net_amount' => number_format($item['amount'], 2, '.', ''),
                    'paid_amount' => '0.00',
                    'refunded_amount' => '0.00',
                    'outstanding_amount' => number_format($item['amount'], 2, '.', ''),
                    'sequence' => $item['sequence'],
                ]);
            }

            // Post debit entry to student fee ledger
            $this->ledgerService->recordEntry(
                organizationId: $organizationId,
                campusId: $campusId,
                studentId: (int) $student->id,
                entryType: LedgerEntryType::CHARGE,
                referenceType: 'FeeInvoice',
                referenceId: (int) $invoice->id,
                debitAmount: (float) $subtotalFormatted,
                creditAmount: 0.00,
                description: "Fee charge invoice {$invoice->invoice_number} ({$academicYear})"
            );

            return $invoice->load(['items.head', 'assignment']);
        });
    }
}
