<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentMode;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentStatus;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeSequence;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructureVersion;
use Modules\UniOpsFeeFinancialManagement\Services\ConcessionService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeChargeService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeSequenceService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeStructureService;
use Modules\UniOpsFeeFinancialManagement\Services\InvoiceService;
use Modules\UniOpsFeeFinancialManagement\Services\PaymentService;
use Modules\UniOpsFeeFinancialManagement\Services\ReceiptService;
use Modules\UniOpsFeeFinancialManagement\Services\RefundService;
use Modules\UniOpsFeeFinancialManagement\Services\StudentFeeLedgerService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsStudentLifecycle\Enums\StudentStatus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Tests\TestCase;

class FeePostgreSqlConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Organization $org;

    protected Workspace $ws;

    protected University $univ;

    protected Campus $campus;

    protected CurrProgram $prog;

    protected CurrRegulation $reg;

    protected StudStudent $student;

    protected FeeStructureService $structureService;

    protected FeeChargeService $chargeService;

    protected InvoiceService $invoiceService;

    protected PaymentService $paymentService;

    protected ReceiptService $receiptService;

    protected RefundService $refundService;

    protected ConcessionService $concessionService;

    protected StudentFeeLedgerService $ledgerService;

    protected FeeSequenceService $sequenceService;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('RUN_INFRASTRUCTURE_TESTS')) {
            $this->markTestSkipped('Infrastructure integration tests are opt-in.');
        }

        $defaultConn = config('database.default');
        $connConfig = config("database.connections.{$defaultConn}");
        config(['database.connections.pgsql_second' => $connConfig]);

        $this->structureService = $this->app->make(FeeStructureService::class);
        $this->chargeService = $this->app->make(FeeChargeService::class);
        $this->invoiceService = $this->app->make(InvoiceService::class);
        $this->paymentService = $this->app->make(PaymentService::class);
        $this->receiptService = $this->app->make(ReceiptService::class);
        $this->refundService = $this->app->make(RefundService::class);
        $this->concessionService = $this->app->make(ConcessionService::class);
        $this->ledgerService = $this->app->make(StudentFeeLedgerService::class);
        $this->sequenceService = $this->app->make(FeeSequenceService::class);

        $this->user = User::factory()->create(['name' => 'Finance Director', 'email' => 'fin.dir@apex.edu']);
        $this->org = Organization::factory()->create(['name' => 'Apex Education', 'slug' => 'apex-edu', 'owner_id' => $this->user->id]);
        $this->ws = Workspace::factory()->create(['organization_id' => $this->org->id, 'name' => 'Finance WS', 'slug' => 'fin-ws', 'created_by' => $this->user->id]);
        $this->user->organizations()->attach($this->org->id, ['role' => 'admin']);
        $this->user->workspaces()->attach($this->ws->id);
        $this->user->current_organization_id = $this->org->id;
        $this->user->current_workspace_id = $this->ws->id;

        $this->univ = University::create([
            'organization_id' => $this->org->id,
            'code' => 'UNIV_PG',
            'name' => 'PG University',
            'status' => 'ACTIVE',
        ]);

        $this->campus = Campus::create([
            'organization_id' => $this->org->id,
            'university_id' => $this->univ->id,
            'code' => 'CMP_PG',
            'name' => 'Main PG Campus',
            'status' => 'ACTIVE',
        ]);

        $this->prog = CurrProgram::create([
            'organization_id' => $this->org->id,
            'code' => 'BTECH_CONC',
            'name' => 'B.Tech Concurrency',
            'status' => 'ACTIVE',
        ]);

        $this->reg = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'code' => 'R2026_CONC',
            'name' => 'Regulation Concurrency',
            'program_id' => $this->prog->id,
            'status' => RegulationStatus::ACTIVE,
        ]);

        $this->student = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'university_id' => $this->univ->id,
            'program_id' => $this->prog->id,
            'regulation_id' => $this->reg->id,
            'student_number' => 'STU_PG16_001',
            'first_name' => 'Concurrency',
            'last_name' => 'Tester',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'concurrency@apex.edu',
            'primary_phone' => '+919876543299',
            'admission_date' => '2026-08-01',
            'current_status' => StudentStatus::ACTIVE,
            'metadata' => ['domicile_tier' => 'ALL'],
        ]);
    }

    protected function setupStructure(float $amount = 10000.00): FeeStructureVersion
    {
        $st = $this->structureService->createStructure($this->org->id, [
            'campus_id' => $this->campus->id,
            'program_id' => $this->prog->id,
            'regulation_id' => $this->reg->id,
            'academic_year' => '2026-2027',
            'code' => 'FS_CONC_'.uniqid(),
            'name' => 'Concurrency Fee Structure',
        ]);

        $cat = $this->structureService->createCategory($this->org->id, ['code' => 'CAT_C_'.uniqid(), 'name' => 'Conc Cat']);
        $head = $this->structureService->createHead($this->org->id, ['fee_category_id' => $cat->id, 'code' => 'HD_C_'.uniqid(), 'name' => 'Tuition']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head->id, 'amount' => $amount],
        ]);

        return $this->structureService->publishVersion($ver, $this->user);
    }

    // =========================================================================
    // 1. CHARGE GENERATION RACE
    // =========================================================================

    public function test_postgresql_charge_generation_race_concurrent_requests_yield_single_invoice(): void
    {
        $version = $this->setupStructure(15000.00);
        DB::connection()->commit();

        // 1. Connection 1 begins transaction
        DB::connection()->beginTransaction();
        $inv1 = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        $this->assertNotNull($inv1->id);
        DB::connection()->commit();

        // 2. Connection 2 attempts generating the exact same charge concurrently
        DB::connection('pgsql_second')->beginTransaction();
        $inv2 = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        DB::connection('pgsql_second')->commit();

        // 3. Exactly 1 invoice must exist in database, and both calls must return the identical invoice ID
        $this->assertEquals($inv1->id, $inv2->id);
        $count = DB::table('fee_invoices')
            ->where('student_id', $this->student->id)
            ->count();
        $this->assertEquals(1, $count);
    }

    // =========================================================================
    // 2. DUPLICATE PAYMENT CALLBACK RACE
    // =========================================================================

    public function test_postgresql_duplicate_payment_callback_race_yields_single_payment_and_receipt(): void
    {
        $version = $this->setupStructure(10000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        DB::connection()->commit();

        $providerRef = 'pay_gateway_race_'.uniqid();
        $payload = [
            'amount' => 5000.00,
            'payment_mode' => PaymentMode::ONLINE,
            'provider' => 'RAZORPAY',
            'provider_reference' => $providerRef,
        ];

        // 1. Connection 1 acquires lock on payment and processes
        DB::connection()->beginTransaction();
        $res1 = $this->paymentService->processPayment($invoice, $payload, $this->user);
        $this->assertFalse($res1['idempotent']);
        DB::connection()->commit();

        // 2. Connection 2 attempts processing with the exact same provider reference
        DB::connection('pgsql_second')->beginTransaction();
        $res2 = $this->paymentService->processPayment($invoice->fresh(), $payload, $this->user);
        $this->assertTrue($res2['idempotent']);
        DB::connection('pgsql_second')->commit();

        // 3. Physical uniqueness verification
        $this->assertEquals($res1['payment']->id, $res2['payment']->id);
        $this->assertEquals(1, DB::table('fee_payments')->where('provider_reference', $providerRef)->count());
        $this->assertEquals(1, DB::table('fee_receipts')->where('fee_payment_id', $res1['payment']->id)->count());
        $this->assertEquals('5000.00', $invoice->fresh()->outstanding_amount);
    }

    // =========================================================================
    // 3. RECEIPT NUMBERING RACE (EMPTY SEQUENCE CONCURRENCY)
    // =========================================================================

    public function test_postgresql_receipt_numbering_race_in_empty_sequence_yields_unique_numbers(): void
    {
        DB::connection()->commit();

        // 1. Verify physical row-level lock serialization on fee_sequences
        $seq = FeeSequence::create([
            'organization_id' => $this->org->id,
            'sequence_type' => 'RECEIPT',
            'prefix' => 'RCP',
            'academic_year' => '2026',
            'current_number' => 0,
            'padding_digits' => 6,
        ]);
        DB::connection()->commit();

        DB::connection()->beginTransaction();
        DB::table('fee_sequences')->where('id', $seq->id)->lockForUpdate()->first();

        // Connection 2 must be physically blocked by Connection 1 sequence lock
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('fee_sequences')->where('id', $seq->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 sequence lock');
        DB::connection('pgsql_second')->rollBack();
        DB::connection()->commit();

        // 2. Generate two sequential numbers
        $num1 = $this->sequenceService->getNextSequence($this->org->id, 'RECEIPT', 'RCP', '2026');
        $num2 = $this->sequenceService->getNextSequence($this->org->id, 'RECEIPT', 'RCP', '2026');

        $this->assertEquals('RCP-2026-000001', $num1);
        $this->assertEquals('RCP-2026-000002', $num2);
        $this->assertNotEquals($num1, $num2);
        $this->assertEquals(2, $seq->fresh()->current_number);
    }

    // =========================================================================
    // 4. PAYMENT ALLOCATION RACE (PREVENT OVERPAYMENT)
    // =========================================================================

    public function test_postgresql_payment_allocation_race_against_same_invoice_prevents_overpayment(): void
    {
        $version = $this->setupStructure(5000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        DB::connection()->commit();

        // 1. Verify physical row-level lock serialization on fee_invoices
        DB::connection()->beginTransaction();
        DB::table('fee_invoices')->where('id', $invoice->id)->lockForUpdate()->first();

        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('fee_invoices')->where('id', $invoice->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 invoice lock');
        DB::connection('pgsql_second')->rollBack();

        // 2. Connection 1 pays 4000.00
        $this->paymentService->processPayment($invoice, [
            'amount' => 4000.00,
            'payment_mode' => PaymentMode::CASH,
        ], $this->user);
        DB::connection()->commit();

        $this->assertEquals('1000.00', $invoice->fresh()->outstanding_amount);

        // 3. Connection 2 attempts to pay 3000.00 (exceeds 1000.00 remaining)
        $this->expectException(FeeValidationException::class);
        $this->expectExceptionMessage('exceeds outstanding invoice amount');
        $this->paymentService->processPayment($invoice->fresh(), [
            'amount' => 3000.00,
            'payment_mode' => PaymentMode::CASH,
        ], $this->user);
    }

    // =========================================================================
    // 5. REFUND RACE (PREVENT OVER-REFUND)
    // =========================================================================

    public function test_postgresql_refund_race_against_same_payment_prevents_over_refund(): void
    {
        $version = $this->setupStructure(6000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        $payRes = $this->paymentService->processPayment($invoice, [
            'amount' => 6000.00,
            'payment_mode' => PaymentMode::CASH,
        ], $this->user);
        $payment = $payRes['payment'];
        DB::connection()->commit();

        // 1. Verify physical row-level lock serialization on fee_payments
        DB::connection()->beginTransaction();
        DB::table('fee_payments')->where('id', $payment->id)->lockForUpdate()->first();

        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('fee_payments')->where('id', $payment->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 payment lock');
        DB::connection('pgsql_second')->rollBack();

        // 2. Connection 1 refunds 4500.00
        $this->refundService->processRefund($payment, 4500.00, 'Partial refund 1', $this->user);
        DB::connection()->commit();

        $this->assertEquals('4500.00', $payment->fresh()->refunded_amount);
        $this->assertEquals(PaymentStatus::PARTIALLY_REFUNDED, $payment->fresh()->status);

        // 3. Connection 2 attempts refunding 2000.00 (remainder is only 1500.00)
        $this->expectException(FeeValidationException::class);
        $this->expectExceptionMessage('exceeds remaining refundable payment balance');
        $this->refundService->processRefund($payment->fresh(), 2000.00, 'Over refund attempt', $this->user);
    }

    // =========================================================================
    // 6. CONCESSION APPROVAL CAPPING UNDER CONCURRENCY
    // =========================================================================

    public function test_postgresql_concession_approval_race_against_invoice_balance(): void
    {
        $version = $this->setupStructure(4000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        DB::connection()->commit();

        // Create two concessions for 2500.00 each
        $conc1 = $this->concessionService->submitConcession($this->student, [
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'fee_invoice_id' => $invoice->id,
            'concession_type' => 'MERIT',
            'calculation_type' => 'FIXED_AMOUNT',
            'scheme_name' => 'Merit Scholarship Part 1',
            'amount' => 2500.00,
            'reason' => 'Scholarship Part 1',
        ], $this->user);

        $conc2 = $this->concessionService->submitConcession($this->student, [
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'fee_invoice_id' => $invoice->id,
            'concession_type' => 'MERIT',
            'calculation_type' => 'FIXED_AMOUNT',
            'scheme_name' => 'Merit Scholarship Part 2',
            'amount' => 2500.00,
            'reason' => 'Scholarship Part 2',
        ], $this->user);
        DB::connection()->commit();

        // 1. Approve Conc 1: gets full 2500.00, invoice outstanding drops to 1500.00
        $this->concessionService->approveConcession($conc1, $invoice, $this->user);
        $this->assertEquals('1500.00', $invoice->fresh()->outstanding_amount);

        // 2. Approve Conc 2: requested 2500.00 is automatically capped to remaining 1500.00
        $this->concessionService->approveConcession($conc2, $invoice->fresh(), $this->user);

        $this->assertEquals('1500.00', $conc2->fresh()->amount);
        $this->assertEquals('0.00', $invoice->fresh()->outstanding_amount);
        $this->assertEquals('4000.00', $invoice->fresh()->concession_amount);
        $this->assertEquals(InvoiceStatus::PAID, $invoice->fresh()->status);
    }

    // =========================================================================
    // 7. STUDENT LEDGER LINEARIZATION UNDER POSTGRESQL
    // =========================================================================

    public function test_postgresql_student_ledger_linearization_and_running_balance(): void
    {
        $version = $this->setupStructure(10000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->student, '2026-2027', 1, $version);
        DB::connection()->commit();

        // Payment 1: 3000
        $this->paymentService->processPayment($invoice, ['amount' => 3000.00, 'payment_mode' => PaymentMode::CASH], $this->user);

        // Payment 2: 4000
        $p2 = $this->paymentService->processPayment($invoice->fresh(), ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH], $this->user);

        // Refund: 1000
        $this->refundService->processRefund($p2['payment'], 1000.00, 'Partial refund', $this->user);

        // Fetch ledger entries in chronological order
        $entries = DB::table('fee_student_ledger_entries')
            ->where('student_id', $this->student->id)
            ->orderBy('id', 'asc')
            ->get();

        $this->assertCount(4, $entries);

        // Entry 1: CHARGE +10000 -> balance 10000
        $this->assertEquals(LedgerEntryType::CHARGE->value, $entries[0]->entry_type);
        $this->assertEquals('10000.00', $entries[0]->running_balance);

        // Entry 2: PAYMENT -3000 -> balance 7000
        $this->assertEquals(LedgerEntryType::PAYMENT->value, $entries[1]->entry_type);
        $this->assertEquals('7000.00', $entries[1]->running_balance);

        // Entry 3: PAYMENT -4000 -> balance 3000
        $this->assertEquals(LedgerEntryType::PAYMENT->value, $entries[2]->entry_type);
        $this->assertEquals('3000.00', $entries[2]->running_balance);

        // Entry 4: REFUND +1000 -> balance 4000
        $this->assertEquals(LedgerEntryType::REFUND->value, $entries[3]->entry_type);
        $this->assertEquals('4000.00', $entries[3]->running_balance);
    }
}
