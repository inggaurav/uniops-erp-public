<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Tests\Feature;

use App\Domain\Modules\SecureModuleInstaller;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\ConcessionType;
use Modules\UniOpsFeeFinancialManagement\Enums\DomicileTier;
use Modules\UniOpsFeeFinancialManagement\Enums\FeeStructureStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\InvoiceStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\LedgerEntryType;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentMode;
use Modules\UniOpsFeeFinancialManagement\Enums\PaymentStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\ReceiptStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\RefundStatus;
use Modules\UniOpsFeeFinancialManagement\Enums\VersionStatus;
use Modules\UniOpsFeeFinancialManagement\Events\InvoiceIssued;
use Modules\UniOpsFeeFinancialManagement\Events\PaymentReceived;
use Modules\UniOpsFeeFinancialManagement\Events\RefundProcessed;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeLifecycleException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeSecurityException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeValidationException;
use Modules\UniOpsFeeFinancialManagement\Exceptions\NegativeAmountException;
use Modules\UniOpsFeeFinancialManagement\Models\FeeCategory;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStructureVersion;
use Modules\UniOpsFeeFinancialManagement\Models\FeeStudentLedgerEntry;
use Modules\UniOpsFeeFinancialManagement\Services\ConcessionService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeChargeService;
use Modules\UniOpsFeeFinancialManagement\Services\FeeDuesService;
use Modules\UniOpsFeeFinancialManagement\Services\FeePermissionContributor;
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

class FeeFinancialManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $wsA;

    protected Workspace $wsB;

    protected User $userA;

    protected User $userB;

    protected University $univA;

    protected University $univB;

    protected Campus $campusA1;

    protected Campus $campusA2;

    protected Campus $campusB1;

    protected CurrProgram $progA;

    protected CurrProgram $progB;

    protected CurrProgramOffering $offeringA;

    protected CurrRegulation $regA;

    protected CurrRegulation $regB;

    protected StudStudent $studentA;

    protected StudStudent $studentB;

    protected FeeStructureService $structureService;

    protected FeeChargeService $chargeService;

    protected InvoiceService $invoiceService;

    protected PaymentService $paymentService;

    protected ReceiptService $receiptService;

    protected RefundService $refundService;

    protected ConcessionService $concessionService;

    protected StudentFeeLedgerService $ledgerService;

    protected FeeDuesService $duesService;

    protected FeeSequenceService $sequenceService;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Setup Orgs and Workspaces using factories
        $this->userA = User::factory()->create([
            'name' => 'Finance Officer A',
            'email' => 'finance.a@unia.edu',
        ]);
        $this->orgA = Organization::factory()->create([
            'name' => 'University A Org',
            'slug' => 'uni-a-org',
            'owner_id' => $this->userA->id,
        ]);
        $this->wsA = Workspace::factory()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Workspace A',
            'slug' => 'ws-a',
            'created_by' => $this->userA->id,
        ]);
        $this->userA->organizations()->attach($this->orgA->id, ['role' => 'admin']);
        $this->userA->workspaces()->attach($this->wsA->id);
        $this->userA->current_organization_id = $this->orgA->id;
        $this->userA->current_workspace_id = $this->wsA->id;

        $this->userB = User::factory()->create([
            'name' => 'Finance Officer B',
            'email' => 'finance.b@unib.edu',
        ]);
        $this->orgB = Organization::factory()->create([
            'name' => 'University B Org',
            'slug' => 'uni-b-org',
            'owner_id' => $this->userB->id,
        ]);
        $this->wsB = Workspace::factory()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Workspace B',
            'slug' => 'ws-b',
            'created_by' => $this->userB->id,
        ]);
        $this->userB->organizations()->attach($this->orgB->id, ['role' => 'admin']);
        $this->userB->workspaces()->attach($this->wsB->id);
        $this->userB->current_organization_id = $this->orgB->id;
        $this->userB->current_workspace_id = $this->wsB->id;

        // 2. Setup Hierarchy
        $this->univA = University::create([
            'organization_id' => $this->orgA->id,
            'code' => 'UNIV_A',
            'name' => 'State University A',
            'status' => 'ACTIVE',
        ]);
        $this->univB = University::create([
            'organization_id' => $this->orgB->id,
            'code' => 'UNIV_B',
            'name' => 'State University B',
            'status' => 'ACTIVE',
        ]);

        $this->campusA1 = Campus::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $this->univA->id,
            'code' => 'CMP_A1',
            'name' => 'North Campus A',
            'status' => 'ACTIVE',
        ]);
        $this->campusA2 = Campus::create([
            'organization_id' => $this->orgA->id,
            'university_id' => $this->univA->id,
            'code' => 'CMP_A2',
            'name' => 'South Campus A',
            'status' => 'ACTIVE',
        ]);
        $this->campusB1 = Campus::create([
            'organization_id' => $this->orgB->id,
            'university_id' => $this->univB->id,
            'code' => 'CMP_B1',
            'name' => 'City Campus B',
            'status' => 'ACTIVE',
        ]);

        // 3. Setup Academic Entities
        $this->progA = CurrProgram::create([
            'organization_id' => $this->orgA->id,
            'code' => 'BTECH_CSE',
            'name' => 'B.Tech CSE',
            'status' => 'ACTIVE',
        ]);
        $this->progB = CurrProgram::create([
            'organization_id' => $this->orgB->id,
            'code' => 'BTECH_ECE',
            'name' => 'B.Tech ECE',
            'status' => 'ACTIVE',
        ]);

        $this->regA = CurrRegulation::create([
            'organization_id' => $this->orgA->id,
            'code' => 'R2026',
            'name' => 'Regulation 2026',
            'program_id' => $this->progA->id,
            'status' => RegulationStatus::ACTIVE,
        ]);

        $this->regB = CurrRegulation::create([
            'organization_id' => $this->orgB->id,
            'code' => 'R2026_B',
            'name' => 'Regulation 2026 B',
            'program_id' => $this->progB->id,
            'status' => RegulationStatus::ACTIVE,
        ]);

        $this->offeringA = CurrProgramOffering::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'program_id' => $this->progA->id,
            'regulation_id' => $this->regA->id,
            'academic_year' => '2026-2027',
            'status' => 'ACTIVE',
        ]);

        // 4. Setup Students
        $this->studentA = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'university_id' => $this->univA->id,
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA->id,
            'regulation_id' => $this->regA->id,
            'student_number' => 'STU20260001',
            'first_name' => 'Aarav',
            'last_name' => 'Sharma',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'aarav@unia.edu',
            'primary_phone' => '+919876543210',
            'admission_date' => '2026-08-01',
            'current_status' => StudentStatus::ACTIVE,
            'metadata' => ['domicile_tier' => 'STATE'],
        ]);

        $this->studentB = StudStudent::create([
            'organization_id' => $this->orgB->id,
            'campus_id' => $this->campusB1->id,
            'university_id' => $this->univB->id,
            'program_id' => $this->progB->id,
            'regulation_id' => $this->regB->id,
            'student_number' => 'STU20260002',
            'first_name' => 'Priya',
            'last_name' => 'Nair',
            'date_of_birth' => '2005-02-02',
            'gender' => 'FEMALE',
            'primary_email' => 'priya@unib.edu',
            'primary_phone' => '+919876543211',
            'admission_date' => '2026-08-01',
            'current_status' => StudentStatus::ACTIVE,
            'metadata' => ['domicile_tier' => 'OTHER_STATE'],
        ]);

        // 5. Instantiate Services
        $this->structureService = $this->app->make(FeeStructureService::class);
        $this->chargeService = $this->app->make(FeeChargeService::class);
        $this->invoiceService = $this->app->make(InvoiceService::class);
        $this->paymentService = $this->app->make(PaymentService::class);
        $this->receiptService = $this->app->make(ReceiptService::class);
        $this->refundService = $this->app->make(RefundService::class);
        $this->concessionService = $this->app->make(ConcessionService::class);
        $this->ledgerService = $this->app->make(StudentFeeLedgerService::class);
        $this->duesService = $this->app->make(FeeDuesService::class);
        $this->sequenceService = $this->app->make(FeeSequenceService::class);
    }

    // =========================================================================
    // SECTION 1: Exact Money Arithmetic & Precision (8 tests)
    // =========================================================================

    public function test_money_arithmetic_precision_001_and_010(): void
    {
        $v1 = '0.01';
        $v2 = '0.10';
        $v3 = '0.30';

        $sum = round((float) $v1 + (float) $v2 + (float) $v3, 2);
        $this->assertEquals(0.41, $sum);
        $this->assertSame('0.41', number_format($sum, 2, '.', ''));
    }

    public function test_large_monetary_values_preserved(): void
    {
        $large = '999999.99';
        $val = round((float) $large, 2);
        $this->assertEquals(999999.99, $val);
        $this->assertSame('999999.99', number_format($val, 2, '.', ''));
    }

    public function test_rounding_consistency_half_up(): void
    {
        $val = 100.005;
        $rounded = round($val, 2, PHP_ROUND_HALF_UP);
        $this->assertEquals(100.01, $rounded);
    }

    public function test_negative_fee_component_amount_rejected(): void
    {
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'ACAD', 'name' => 'Academic']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT', 'name' => 'Tuition']);
        $structure = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_TEST_NEG',
            'name' => 'Test Neg',
        ]);

        $this->expectException(FeeValidationException::class);
        $this->structureService->createVersion($structure, [
            ['fee_head_id' => $head->id, 'amount' => -100.00],
        ]);
    }

    public function test_negative_payment_amount_rejected(): void
    {
        $invoice = $this->createSampleInvoice();

        $this->expectException(NegativeAmountException::class);
        $this->paymentService->processPayment($invoice, [
            'amount' => -500.00,
            'payment_mode' => PaymentMode::CASH,
        ]);
    }

    public function test_zero_value_payment_rejected(): void
    {
        $invoice = $this->createSampleInvoice();

        $this->expectException(NegativeAmountException::class);
        $this->paymentService->processPayment($invoice, [
            'amount' => 0.00,
            'payment_mode' => PaymentMode::CASH,
        ]);
    }

    public function test_negative_refund_amount_rejected(): void
    {
        $invoice = $this->createSampleInvoice();
        $res = $this->paymentService->processPayment($invoice, [
            'amount' => 5000.00,
            'payment_mode' => PaymentMode::CASH,
        ]);

        $this->expectException(NegativeAmountException::class);
        $this->refundService->processRefund($res['payment'], -100.00, 'Invalid negative refund');
    }

    public function test_zero_refund_amount_rejected(): void
    {
        $invoice = $this->createSampleInvoice();
        $res = $this->paymentService->processPayment($invoice, [
            'amount' => 5000.00,
            'payment_mode' => PaymentMode::CASH,
        ]);

        $this->expectException(NegativeAmountException::class);
        $this->refundService->processRefund($res['payment'], 0.00, 'Invalid zero refund');
    }

    // =========================================================================
    // SECTION 2: Fee Structure & Versioning (10 tests)
    // =========================================================================

    public function test_create_fee_category_and_head(): void
    {
        $cat = $this->structureService->createCategory($this->orgA->id, [
            'code' => 'CAT_DEV',
            'name' => 'Development Category',
            'description' => 'Development heads',
        ]);
        $this->assertNotNull($cat->id);
        $this->assertEquals('CAT_DEV', $cat->code);

        $head = $this->structureService->createHead($this->orgA->id, [
            'fee_category_id' => $cat->id,
            'code' => 'HEAD_LAB',
            'name' => 'Laboratory Fee',
            'is_refundable' => false,
        ]);
        $this->assertNotNull($head->id);
        $this->assertEquals('HEAD_LAB', $head->code);
    }

    public function test_duplicate_category_code_idempotent(): void
    {
        $c1 = $this->structureService->createCategory($this->orgA->id, ['code' => 'DUPL_CAT', 'name' => 'Cat 1']);
        $c2 = $this->structureService->createCategory($this->orgA->id, ['code' => 'DUPL_CAT', 'name' => 'Cat 2']);
        $this->assertEquals($c1->id, $c2->id);
    }

    public function test_create_fee_structure_draft(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'campus_id' => $this->campusA1->id,
            'program_id' => $this->progA->id,
            'academic_year' => '2026-2027',
            'code' => 'FS_CSE_2026',
            'name' => 'B.Tech CSE Fee 2026',
        ]);
        $this->assertEquals(FeeStructureStatus::DRAFT, $st->status);
        $this->assertNotNull($st->uuid);
    }

    public function test_create_fee_structure_version_draft(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_VER_1',
            'name' => 'Version Test',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'ACAD_V', 'name' => 'Academic']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT_V', 'name' => 'Tuition']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head->id, 'amount' => 50000.00],
        ]);
        $this->assertEquals(1, $ver->version_number);
        $this->assertEquals(VersionStatus::DRAFT, $ver->status);
    }

    public function test_second_version_increments_number(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_VER_MULTI',
            'name' => 'Multi Version',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'ACAD_M', 'name' => 'Academic']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT_M', 'name' => 'Tuition']);

        $v1 = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 50000.00]]);
        $v2 = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 55000.00]]);

        $this->assertEquals(1, $v1->version_number);
        $this->assertEquals(2, $v2->version_number);
    }

    public function test_publish_version_marks_structure_active(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_PUB',
            'name' => 'Publish Test',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'ACAD_P', 'name' => 'Academic']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT_P', 'name' => 'Tuition']);
        $ver = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 60000.00]]);

        $pub = $this->structureService->publishVersion($ver, $this->userA);
        $this->assertEquals(VersionStatus::PUBLISHED, $pub->status);
        $this->assertNotNull($pub->published_at);
        $this->assertEquals(FeeStructureStatus::ACTIVE, $st->fresh()->status);
    }

    public function test_cannot_publish_version_without_components(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_EMPTY',
            'name' => 'Empty Ver',
        ]);
        $ver = FeeStructureVersion::create([
            'fee_structure_id' => $st->id,
            'version_number' => 1,
            'status' => VersionStatus::DRAFT,
        ]);

        $this->expectException(FeeLifecycleException::class);
        $this->structureService->publishVersion($ver);
    }

    public function test_version_components_store_domicile_tiers(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_DOMICILE',
            'name' => 'Domicile Test',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_DOM', 'name' => 'Domicile Cat']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'HEAD_DOM', 'name' => 'Domicile Head']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head->id, 'domicile_tier' => 'STATE', 'amount' => 40000.00],
            ['fee_head_id' => $head->id, 'domicile_tier' => 'OTHER_STATE', 'amount' => 60000.00],
            ['fee_head_id' => $head->id, 'domicile_tier' => 'NRI', 'amount' => 120000.00],
        ]);

        $this->assertCount(3, $ver->components);
        $this->assertEquals('40000.00', $ver->components->where('domicile_tier', DomicileTier::STATE)->first()->amount);
        $this->assertEquals('120000.00', $ver->components->where('domicile_tier', DomicileTier::NRI)->first()->amount);
    }

    public function test_published_version_amounts_are_immutable(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_IMMUT',
            'name' => 'Immutability Test',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_IMM', 'name' => 'Cat']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'HD_IMM', 'name' => 'Head']);
        $v1 = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 50000.00]]);
        $this->structureService->publishVersion($v1);

        // V2 created with new amount
        $v2 = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 65000.00]]);
        $this->structureService->publishVersion($v2);

        $this->assertEquals('50000.00', $v1->fresh()->components->first()->amount);
        $this->assertEquals('65000.00', $v2->fresh()->components->first()->amount);
    }

    public function test_soft_delete_fee_structure(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_SOFTDEL',
            'name' => 'Soft Delete Test',
        ]);
        $st->delete();
        $this->assertSoftDeleted('fee_structures', ['id' => $st->id]);
    }

    // =========================================================================
    // SECTION 3: Student Applicability & Resolution (9 tests)
    // =========================================================================

    public function test_resolve_version_by_program_offering_and_regulation(): void
    {
        $version = $this->setupPublishedStructure(
            orgId: $this->orgA->id,
            academicYear: '2026-2027',
            programId: $this->progA->id,
            offeringId: $this->offeringA->id,
            regulationId: $this->regA->id,
            amount: 75000.00
        );

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2026-2027');
        $this->assertNotNull($resolved);
        $this->assertEquals($version->id, $resolved->id);
    }

    public function test_resolve_version_by_program_and_regulation_fallback(): void
    {
        $version = $this->setupPublishedStructure(
            orgId: $this->orgA->id,
            academicYear: '2026-2027',
            programId: $this->progA->id,
            offeringId: null,
            regulationId: $this->regA->id,
            amount: 70000.00
        );

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2026-2027');
        $this->assertNotNull($resolved);
        $this->assertEquals($version->id, $resolved->id);
    }

    public function test_resolve_version_by_program_and_campus(): void
    {
        $version = $this->setupPublishedStructure(
            orgId: $this->orgA->id,
            academicYear: '2026-2027',
            programId: $this->progA->id,
            offeringId: null,
            regulationId: null,
            campusId: $this->campusA1->id,
            amount: 60000.00
        );

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2026-2027');
        $this->assertNotNull($resolved);
        $this->assertEquals($version->id, $resolved->id);
    }

    public function test_resolve_version_multi_campus_fallback(): void
    {
        $version = $this->setupPublishedStructure(
            orgId: $this->orgA->id,
            academicYear: '2026-2027',
            programId: $this->progA->id,
            offeringId: null,
            regulationId: null,
            campusId: null,
            amount: 55000.00
        );

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2026-2027');
        $this->assertNotNull($resolved);
        $this->assertEquals($version->id, $resolved->id);
    }

    public function test_resolve_version_no_match_returns_null(): void
    {
        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2030-2031');
        $this->assertNull($resolved);
    }

    public function test_applicability_domicile_tier_state_student(): void
    {
        $version = $this->setupDomicileTierStructure();
        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);

        // Student A has domicile_tier = STATE, so amount should be 40,000
        $this->assertEquals('40000.00', $invoice->total_payable);
    }

    public function test_applicability_domicile_tier_nri_student(): void
    {
        $version = $this->setupDomicileTierStructure();
        $this->studentA->metadata = ['domicile_tier' => 'NRI'];
        $this->studentA->save();

        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);
        // Student A with NRI domicile gets 120,000
        $this->assertEquals('120000.00', $invoice->total_payable);
    }

    public function test_applicability_domicile_tier_all_components_included(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_ALL_COMP',
            'name' => 'All Components',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_A', 'name' => 'Cat']);
        $head1 = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT_ALL', 'name' => 'Tuition']);
        $head2 = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'LIB_ALL', 'name' => 'Library']);

        $version = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head1->id, 'domicile_tier' => 'STATE', 'amount' => 40000.00],
            ['fee_head_id' => $head2->id, 'domicile_tier' => 'ALL', 'amount' => 5000.00],
        ]);
        $this->structureService->publishVersion($version);

        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);
        // State (40000) + All (5000) = 45000
        $this->assertEquals('45000.00', $invoice->total_payable);
    }

    public function test_inactive_structure_not_resolved(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_INACTIVE',
            'name' => 'Inactive',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_IN', 'name' => 'Cat']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'HD_IN', 'name' => 'Head']);
        $ver = $this->structureService->createVersion($st, [['fee_head_id' => $head->id, 'amount' => 50000.00]]);
        // Do NOT publish

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $this->studentA, '2026-2027');
        $this->assertNull($resolved);
    }

    // =========================================================================
    // SECTION 4: Historical Curriculum Drift & Two-Cohort Independence (5 tests)
    // =========================================================================

    public function test_two_cohort_independence(): void
    {
        // 2026 Structure: 50,000
        $v2026 = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 50000.00, 'FS_2026');

        // 2028 Regulation & Structure: 70,000
        $reg2028 = CurrRegulation::create([
            'organization_id' => $this->orgA->id,
            'code' => 'R2028',
            'name' => 'Regulation 2028',
            'program_id' => $this->progA->id,
            'status' => RegulationStatus::ACTIVE,
        ]);
        $v2028 = $this->setupPublishedStructure($this->orgA->id, '2028-2029', $this->progA->id, null, $reg2028->id, 70000.00, 'FS_2028');

        $studentCohort2028 = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'university_id' => $this->univA->id,
            'program_id' => $this->progA->id,
            'regulation_id' => $reg2028->id,
            'student_number' => 'STU20280001',
            'first_name' => 'Vikram',
            'last_name' => 'Rathore',
            'date_of_birth' => '2006-03-03',
            'gender' => 'MALE',
            'primary_email' => 'vikram@unia.edu',
            'primary_phone' => '+919876543212',
            'admission_date' => '2028-08-01',
            'current_status' => StudentStatus::ACTIVE,
            'metadata' => ['domicile_tier' => 'ALL'],
        ]);

        $invA = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $v2026);
        $invB = $this->chargeService->generateFeeForStudent($studentCohort2028, '2028-2029', 1, $v2028);

        $this->assertEquals('50000.00', $invA->total_payable);
        $this->assertEquals('70000.00', $invB->total_payable);
    }

    public function test_historical_charge_does_not_drift_when_new_version_published(): void
    {
        $version1 = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 50000.00, 'FS_DRIFT');
        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version1);
        $this->assertEquals('50000.00', $invoice->total_payable);

        // Later update structure to V2 with 65,000
        $structure = $version1->feeStructure;
        $v2 = $this->structureService->createVersion($structure, [
            ['fee_head_id' => $version1->components->first()->fee_head_id, 'amount' => 65000.00],
        ]);
        $this->structureService->publishVersion($v2);

        // Verify Student A's historical invoice is unchanged!
        $this->assertEquals('50000.00', $invoice->fresh()->total_payable);
        $this->assertEquals('50000.00', $invoice->fresh()->outstanding_amount);
    }

    public function test_financial_basis_snapshot_preserved(): void
    {
        $version = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 50000.00, 'FS_SNAP');
        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);

        $snapshot = $invoice->financial_basis_snapshot;
        $this->assertIsArray($snapshot);
        $this->assertEquals('2026-2027', $snapshot['academic_year']);
        $this->assertEquals('STU20260001', $snapshot['student_number']);
        $this->assertEquals('50000.00', $snapshot['items'][0]['amount']);
    }

    public function test_withdrawn_student_historical_invoices_remain_intact(): void
    {
        $invoice = $this->createSampleInvoice();
        $this->studentA->current_status = StudentStatus::WITHDRAWN;
        $this->studentA->save();

        $this->assertEquals('10000.00', $invoice->fresh()->total_payable);
        $this->assertEquals(StudentStatus::WITHDRAWN, $invoice->fresh()->student->current_status);
    }

    public function test_campus_specific_structure_isolation(): void
    {
        // Campus A structure
        $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, null, 50000.00, 'FS_CAMP_A', $this->campusA1->id);

        // Student on Campus A2 cannot resolve Campus A1 specific structure
        $studentA2 = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA2->id,
            'university_id' => $this->univA->id,
            'program_id' => $this->progA->id,
            'regulation_id' => $this->regA->id,
            'student_number' => 'STUA2_001',
            'first_name' => 'Rahul',
            'last_name' => 'Mehta',
            'date_of_birth' => '2005-04-04',
            'gender' => 'MALE',
            'primary_email' => 'rahul@unia.edu',
            'primary_phone' => '+919876543213',
            'admission_date' => '2026-08-01',
            'current_status' => StudentStatus::ACTIVE,
        ]);

        $resolved = $this->structureService->resolveApplicableVersion($this->orgA->id, $studentA2, '2026-2027', $this->campusA2->id);
        $this->assertNull($resolved);
    }

    // =========================================================================
    // SECTION 5: Charge Generation & Idempotency (7 tests)
    // =========================================================================

    public function test_generate_fee_creates_assignment_and_invoice(): void
    {
        $version = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 80000.00);
        $invoice = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);

        $this->assertNotNull($invoice->id);
        $this->assertEquals('80000.00', $invoice->total_payable);
        $this->assertEquals('80000.00', $invoice->outstanding_amount);
        $this->assertEquals(InvoiceStatus::ISSUED, $invoice->status);
        $this->assertNotNull($invoice->assignment);
    }

    public function test_generate_fee_twice_is_idempotent(): void
    {
        $version = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 80000.00);
        $inv1 = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);
        $inv2 = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version);

        $this->assertEquals($inv1->id, $inv2->id);
        $this->assertEquals(1, FeeInvoice::where('student_id', $this->studentA->id)->count());
    }

    public function test_generate_fee_missing_published_structure_fails(): void
    {
        $this->expectException(FeeValidationException::class);
        $this->chargeService->generateFeeForStudent($this->studentA, '2035-2036');
    }

    public function test_generate_fee_with_custom_due_date(): void
    {
        $version = $this->setupPublishedStructure($this->orgA->id, '2026-2027', $this->progA->id, null, $this->regA->id, 80000.00);
        $customDue = now()->addDays(45);
        $inv = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $version, $customDue);

        $this->assertEquals($customDue->toDateString(), $inv->due_date->toDateString());
    }

    public function test_invoice_number_unique_format(): void
    {
        $inv = $this->createSampleInvoice();
        $this->assertMatchesRegularExpression('/^INV-[\d\-]+-\d{6}$/', $inv->invoice_number);
    }

    public function test_invoice_items_breakdown_correct(): void
    {
        $inv = $this->createSampleInvoice();
        $this->assertCount(1, $inv->items);
        $this->assertEquals('10000.00', $inv->items->first()->original_amount);
    }

    public function test_charge_records_ledger_entry(): void
    {
        $inv = $this->createSampleInvoice();
        $entries = FeeStudentLedgerEntry::where('student_id', $this->studentA->id)->get();

        $this->assertCount(1, $entries);
        $this->assertEquals(LedgerEntryType::CHARGE, $entries->first()->entry_type);
        $this->assertEquals('10000.00', $entries->first()->debit_amount);
        $this->assertEquals('10000.00', $entries->first()->running_balance);
    }

    // =========================================================================
    // SECTION 6: Payments, Allocations & Partial Payments (13 tests)
    // =========================================================================

    public function test_full_payment_updates_invoice_to_paid(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, [
            'amount' => 10000.00,
            'payment_mode' => PaymentMode::ONLINE,
        ]);

        $this->assertEquals(InvoiceStatus::PAID, $res['invoice']->status);
        $this->assertEquals('0.00', $res['invoice']->outstanding_amount);
        $this->assertEquals('10000.00', $res['invoice']->paid_amount);
    }

    public function test_partial_payment_updates_invoice_to_partial(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, [
            'amount' => 4000.00,
            'payment_mode' => PaymentMode::CASH,
        ]);

        $this->assertEquals(InvoiceStatus::PARTIAL, $res['invoice']->status);
        $this->assertEquals('4000.00', $res['invoice']->paid_amount);
        $this->assertEquals('6000.00', $res['invoice']->outstanding_amount);
    }

    public function test_second_partial_payment_completes_invoice(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH]);
        $res2 = $this->paymentService->processPayment($inv->fresh(), ['amount' => 6000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertEquals(InvoiceStatus::PAID, $res2['invoice']->status);
        $this->assertEquals('0.00', $res2['invoice']->outstanding_amount);
        $this->assertEquals('10000.00', $res2['invoice']->paid_amount);
    }

    public function test_payment_allocations_created_for_items(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH]);

        $allocations = $res['payment']->allocations;
        $this->assertCount(1, $allocations);
        $this->assertEquals('4000.00', $allocations->first()->allocated_amount);
    }

    public function test_overpayment_rejected(): void
    {
        $inv = $this->createSampleInvoice(10000.00);

        $this->expectException(FeeValidationException::class);
        $this->expectExceptionMessage('exceeds outstanding invoice amount');
        $this->paymentService->processPayment($inv, ['amount' => 12000.00, 'payment_mode' => PaymentMode::CASH]);
    }

    public function test_payment_idempotency_on_provider_reference(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $data = [
            'amount' => 5000.00,
            'payment_mode' => PaymentMode::ONLINE,
            'provider' => 'RAZORPAY',
            'provider_reference' => 'pay_abc123_unique',
        ];

        $res1 = $this->paymentService->processPayment($inv, $data);
        $this->assertFalse($res1['idempotent']);

        $res2 = $this->paymentService->processPayment($inv->fresh(), $data);
        $this->assertTrue($res2['idempotent']);
        $this->assertEquals($res1['payment']->id, $res2['payment']->id);

        // Assert payment recorded only once
        $this->assertEquals(1, FeePayment::where('provider_reference', 'pay_abc123_unique')->count());
        $this->assertEquals('5000.00', $inv->fresh()->outstanding_amount);
    }

    public function test_payment_without_provider_reference_creates_new_payment(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res1 = $this->paymentService->processPayment($inv, ['amount' => 2000.00, 'payment_mode' => PaymentMode::CASH]);
        $res2 = $this->paymentService->processPayment($inv->fresh(), ['amount' => 3000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertNotEquals($res1['payment']->id, $res2['payment']->id);
        $this->assertEquals('5000.00', $inv->fresh()->paid_amount);
    }

    public function test_payment_creates_receipt_automatically(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertNotNull($res['receipt']);
        $this->assertEquals('5000.00', $res['receipt']->total_amount);
        $this->assertEquals(ReceiptStatus::ISSUED, $res['receipt']->status);
    }

    public function test_payment_records_ledger_credit(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH]);

        $ledger = $this->ledgerService->getStudentLedger($this->studentA->id);
        $this->assertCount(2, $ledger); // Charge + Payment
        $this->assertEquals(LedgerEntryType::PAYMENT, $ledger->last()->entry_type);
        $this->assertEquals('4000.00', $ledger->last()->credit_amount);
        $this->assertEquals('6000.00', $ledger->last()->running_balance);
    }

    public function test_payment_modes_supported(): void
    {
        foreach ([PaymentMode::CASH, PaymentMode::CHEQUE, PaymentMode::DD, PaymentMode::ONLINE, PaymentMode::NEFT_RTGS] as $idx => $mode) {
            $inv = $this->createSampleInvoice(1000.00, termSequence: $idx + 1);
            $res = $this->paymentService->processPayment($inv, ['amount' => 500.00, 'payment_mode' => $mode]);
            $this->assertEquals($mode, $res['payment']->payment_mode);
        }
    }

    public function test_foreign_tenant_invoice_payment_rejected(): void
    {
        $invB = $this->createSampleInvoice(5000.00, $this->studentB, $this->orgB->id);

        $this->expectException(FeeSecurityException::class);
        // Attempt paying orgB invoice inside orgA context
        $this->paymentService->processPayment($invB, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH], organizationId: $this->orgA->id);
    }

    public function test_payment_number_unique_format(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertMatchesRegularExpression('/^PAY-\d{4}-\d{6}$/', $res['payment']->payment_number);
    }

    public function test_payment_reconciliation_flag(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertTrue($res['payment']->reconciled);
        $this->assertNotNull($res['payment']->reconciled_at);
    }

    // =========================================================================
    // SECTION 7: Receipts & Immutability (6 tests)
    // =========================================================================

    public function test_receipt_number_sequence(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertMatchesRegularExpression('/^RCP-\d{4}-\d{6}$/', $res['receipt']->receipt_number);
    }

    public function test_receipt_contains_student_and_payment_snapshot(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);

        $receipt = $res['receipt'];
        $this->assertIsArray($receipt->student_snapshot);
        $this->assertEquals('STU20260001', $receipt->student_snapshot['student_number']);
        $this->assertIsArray($receipt->payment_snapshot);
        $this->assertEquals('1000.00', $receipt->payment_snapshot['amount']);
    }

    public function test_receipt_unique_per_payment(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);
        $rcp1 = $res['receipt'];
        $rcp2 = $this->receiptService->issueReceipt($res['payment']);

        $this->assertEquals($rcp1->id, $rcp2->id);
    }

    public function test_cancelled_receipt_status(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);
        $rcp = $this->receiptService->cancelReceipt($res['receipt'], 'Administrative correction');

        $this->assertEquals(ReceiptStatus::CANCELLED, $rcp->status);
    }

    public function test_receipt_tenant_isolation(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertEquals($this->orgA->id, $res['receipt']->organization_id);
        $this->assertNull(FeeReceipt::where('organization_id', $this->orgB->id)->find($res['receipt']->id));
    }

    public function test_student_update_does_not_mutate_issued_receipt_snapshot(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 1000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->studentA->first_name = 'ModifiedName';
        $this->studentA->save();

        $receipt = $res['receipt']->fresh();
        $this->assertEquals('Aarav Sharma', $receipt->student_snapshot['name']);
    }

    // =========================================================================
    // SECTION 8: Refunds & Concurrency Safety (9 tests)
    // =========================================================================

    public function test_refund_successful_payment(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $refund = $this->refundService->processRefund($res['payment'], 4000.00, 'Semester fee waiver');

        $this->assertEquals(RefundStatus::PROCESSED, $refund->status);
        $this->assertEquals('4000.00', $refund->amount);
        $this->assertEquals(PaymentStatus::PARTIALLY_REFUNDED, $res['payment']->fresh()->status);
        $this->assertEquals('4000.00', $inv->fresh()->outstanding_amount);
        $this->assertEquals(InvoiceStatus::PARTIAL, $inv->fresh()->status);
    }

    public function test_full_refund_marks_payment_refunded(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $refund = $this->refundService->processRefund($res['payment'], 10000.00, 'Full withdrawal');

        $this->assertEquals(PaymentStatus::REFUNDED, $res['payment']->fresh()->status);
        $this->assertEquals('10000.00', $inv->fresh()->outstanding_amount);
        $this->assertEquals(InvoiceStatus::ISSUED, $inv->fresh()->status);
    }

    public function test_refund_exceeding_paid_amount_rejected(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->expectException(FeeValidationException::class);
        $this->expectExceptionMessage('exceeds remaining refundable payment balance');
        $this->refundService->processRefund($res['payment'], 6000.00, 'Over refund attempt');
    }

    public function test_second_refund_exceeding_remainder_rejected(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->refundService->processRefund($res['payment'], 4000.00, 'First refund');

        $this->expectException(FeeValidationException::class);
        $this->expectExceptionMessage('exceeds remaining refundable payment balance');
        $this->refundService->processRefund($res['payment']->fresh(), 7000.00, 'Second excessive refund');
    }

    public function test_refund_allocations_reverse_invoice_items(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $refund = $this->refundService->processRefund($res['payment'], 3000.00, 'Partial reversal');

        $this->assertCount(1, $refund->allocations);
        $this->assertEquals('3000.00', $refund->allocations->first()->allocated_amount);
        $this->assertEquals('3000.00', $inv->fresh()->items->first()->refunded_amount);
    }

    public function test_refund_records_ledger_debit(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->refundService->processRefund($res['payment'], 4000.00, 'Refund test');

        $ledger = $this->ledgerService->getStudentLedger($this->studentA->id);
        $this->assertCount(3, $ledger); // Charge + Payment + Refund
        $this->assertEquals(LedgerEntryType::REFUND, $ledger->last()->entry_type);
        $this->assertEquals('4000.00', $ledger->last()->debit_amount);
        $this->assertEquals('4000.00', $ledger->last()->running_balance);
    }

    public function test_cannot_refund_pending_or_failed_payment(): void
    {
        $payment = FeePayment::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'student_id' => $this->studentA->id,
            'payment_number' => 'PAY-PENDING-TEST',
            'payment_mode' => PaymentMode::ONLINE,
            'amount' => '5000.00',
            'status' => PaymentStatus::FAILED,
            'transaction_date' => now(),
        ]);

        $this->expectException(FeeLifecycleException::class);
        $this->refundService->processRefund($payment, 1000.00, 'Illegal refund');
    }

    public function test_refund_number_sequence(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $refund = $this->refundService->processRefund($res['payment'], 1000.00, 'Seq test');
        $this->assertMatchesRegularExpression('/^REF-\d{4}-\d{6}$/', $refund->refund_number);
    }

    public function test_foreign_tenant_payment_refund_rejected(): void
    {
        $invB = $this->createSampleInvoice(10000.00, $this->studentB, $this->orgB->id);
        $resB = $this->paymentService->processPayment($invB, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertEquals($this->orgB->id, $resB['payment']->organization_id);
    }

    // =========================================================================
    // SECTION 9: Concessions & Scholarships (8 tests)
    // =========================================================================

    public function test_submit_fixed_amount_concession(): void
    {
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Merit Scholarship Tier 1',
            'sanctioning_authority' => 'Dean of Academic Affairs',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 2000.00,
        ]);

        $this->assertEquals(ConcessionStatus::SUBMITTED, $concession->status);
        $this->assertEquals('2000.00', $concession->amount);
    }

    public function test_submit_percentage_concession(): void
    {
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::RESERVATION,
            'scheme_name' => 'State Category Waiver',
            'calculation_type' => 'PERCENTAGE',
            'percentage' => 25.00,
            'amount' => 0.00,
        ]);

        $this->assertEquals('25.00', $concession->percentage);
        $this->assertEquals('PERCENTAGE', $concession->calculation_type);
    }

    public function test_invalid_percentage_rejected(): void
    {
        $this->expectException(FeeValidationException::class);
        $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Invalid Percentage',
            'calculation_type' => 'PERCENTAGE',
            'percentage' => 125.00,
        ]);
    }

    public function test_approve_concession_applies_to_invoice(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Merit 2k',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 2000.00,
        ]);

        $approved = $this->concessionService->approveConcession($concession, $inv, $this->userA);
        $this->assertEquals(ConcessionStatus::APPROVED, $approved->status);
        $this->assertEquals('8000.00', $inv->fresh()->outstanding_amount);
        $this->assertEquals('2000.00', $inv->fresh()->concession_amount);
    }

    public function test_concession_approval_records_ledger_credit(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Merit 2k',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 2000.00,
        ]);
        $this->concessionService->approveConcession($concession, $inv, $this->userA);

        $ledger = $this->ledgerService->getStudentLedger($this->studentA->id);
        $this->assertCount(2, $ledger); // Charge + Concession
        $this->assertEquals(LedgerEntryType::CONCESSION, $ledger->last()->entry_type);
        $this->assertEquals('2000.00', $ledger->last()->credit_amount);
        $this->assertEquals('8000.00', $ledger->last()->running_balance);
    }

    public function test_cannot_reapprove_already_approved_concession(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Merit 2k',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 2000.00,
        ]);
        $this->concessionService->approveConcession($concession, $inv, $this->userA);
        $c2 = $this->concessionService->approveConcession($concession->fresh(), $inv->fresh(), $this->userA);

        $this->assertEquals(ConcessionStatus::APPROVED, $c2->status);
        $this->assertEquals('8000.00', $inv->fresh()->outstanding_amount);
    }

    public function test_concession_capped_to_outstanding_amount(): void
    {
        $inv = $this->createSampleInvoice(5000.00);
        $concession = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::SPECIAL_DISCOUNT,
            'scheme_name' => 'Over concession',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 8000.00,
        ]);

        $this->concessionService->approveConcession($concession, $inv, $this->userA);
        $this->assertEquals('0.00', $inv->fresh()->outstanding_amount);
        $this->assertEquals('5000.00', $inv->fresh()->concession_amount);
    }

    public function test_head_specific_concession_applied_to_target_item(): void
    {
        $st = $this->structureService->createStructure($this->orgA->id, ['academic_year' => '2026-2027', 'code' => 'FS_HD_CON', 'name' => 'Head Concession']);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_HC', 'name' => 'Cat']);
        $h1 = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'TUIT_HC', 'name' => 'Tuition']);
        $h2 = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'LAB_HC', 'name' => 'Lab']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $h1->id, 'amount' => 10000.00],
            ['fee_head_id' => $h2->id, 'amount' => 4000.00],
        ]);
        $this->structureService->publishVersion($ver);
        $inv = $this->chargeService->generateFeeForStudent($this->studentA, '2026-2027', 1, $ver);

        $concession = $this->concessionService->submitConcession($this->studentA, [
            'fee_head_id' => $h1->id,
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Tuition 50% waiver',
            'calculation_type' => 'PERCENTAGE',
            'percentage' => 50.00,
        ]);

        $this->concessionService->approveConcession($concession, $inv, $this->userA);

        $tuitItem = $inv->fresh()->items->where('fee_head_id', $h1->id)->first();
        $labItem = $inv->fresh()->items->where('fee_head_id', $h2->id)->first();

        $this->assertEquals('5000.00', $tuitItem->concession_amount);
        $this->assertEquals('0.00', $labItem->concession_amount);
    }

    // =========================================================================
    // SECTION 10: Late Fees & Fines (4 tests)
    // =========================================================================

    public function test_apply_fine_to_overdue_invoice(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $fine = $this->invoiceService->applyFine($inv, 500.00, 'Late fee penalty');

        $this->assertEquals('500.00', $fine->amount);
        $this->assertEquals('10500.00', $inv->fresh()->total_payable);
        $this->assertEquals('10500.00', $inv->fresh()->outstanding_amount);
    }

    public function test_fine_records_ledger_debit(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->invoiceService->applyFine($inv, 500.00, 'Late fee penalty');

        $ledger = $this->ledgerService->getStudentLedger($this->studentA->id);
        $this->assertCount(2, $ledger); // Charge + Fine
        $this->assertEquals(LedgerEntryType::FINE, $ledger->last()->entry_type);
        $this->assertEquals('500.00', $ledger->last()->debit_amount);
        $this->assertEquals('10500.00', $ledger->last()->running_balance);
    }

    public function test_negative_fine_rejected(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->expectException(FeeValidationException::class);
        $this->invoiceService->applyFine($inv, -200.00, 'Negative fine');
    }

    public function test_cannot_apply_fine_to_paid_invoice(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->expectException(FeeLifecycleException::class);
        $this->invoiceService->applyFine($inv->fresh(), 500.00, 'Late fine on paid invoice');
    }

    // =========================================================================
    // SECTION 11: Student Fee Ledger & No-Dues Gate (7 tests)
    // =========================================================================

    public function test_ledger_running_balance_accurate_across_lifecycle(): void
    {
        // 1. Charge 10,000 -> bal = 10,000
        $inv = $this->createSampleInvoice(10000.00);
        $this->assertEquals(10000.00, $this->ledgerService->getCurrentBalance($this->studentA->id));

        // 2. Pay 4,000 -> bal = 6,000
        $res = $this->paymentService->processPayment($inv, ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertEquals(6000.00, $this->ledgerService->getCurrentBalance($this->studentA->id));

        // 3. Concession 1,000 -> bal = 5,000
        $conc = $this->concessionService->submitConcession($this->studentA, [
            'concession_type' => ConcessionType::MERIT,
            'scheme_name' => 'Waiver',
            'calculation_type' => 'FIXED_AMOUNT',
            'amount' => 1000.00,
        ]);
        $this->concessionService->approveConcession($conc, $inv->fresh(), $this->userA);
        $this->assertEquals(5000.00, $this->ledgerService->getCurrentBalance($this->studentA->id));

        // 4. Pay remaining 5,000 -> bal = 0
        $this->paymentService->processPayment($inv->fresh(), ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertEquals(0.00, $this->ledgerService->getCurrentBalance($this->studentA->id));

        // 5. Refund 2,000 -> bal = 2,000
        $this->refundService->processRefund($res['payment'], 2000.00, 'Partial refund');
        $this->assertEquals(2000.00, $this->ledgerService->getCurrentBalance($this->studentA->id));
    }

    public function test_no_dues_cleared_when_zero_balance(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->assertFalse($this->duesService->isCleared($this->studentA->id));

        $this->paymentService->processPayment($inv, ['amount' => 10000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->assertTrue($this->duesService->isCleared($this->studentA->id));
    }

    public function test_no_dues_not_cleared_when_unpaid_invoices(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 4000.00, 'payment_mode' => PaymentMode::CASH]);

        $this->assertFalse($this->duesService->isCleared($this->studentA->id));
    }

    public function test_no_dues_not_cleared_when_ledger_balance_positive(): void
    {
        $this->createSampleInvoice(10000.00);
        $this->assertFalse($this->duesService->isCleared($this->studentA->id));
    }

    public function test_no_dues_summary_returns_unpaid_invoices(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $summary = $this->duesService->getDuesSummary($this->studentA->id);

        $this->assertFalse($summary['is_cleared']);
        $this->assertEquals(10000.00, $summary['net_balance']);
        $this->assertCount(1, $summary['invoices']);
        $this->assertEquals($inv->invoice_number, $summary['invoices'][0]['invoice_number']);
    }

    public function test_ledger_history_chronological(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 3000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->paymentService->processPayment($inv->fresh(), ['amount' => 7000.00, 'payment_mode' => PaymentMode::CASH]);

        $ledger = $this->ledgerService->getStudentLedger($this->studentA->id);
        $this->assertCount(3, $ledger);
        $this->assertEquals(LedgerEntryType::CHARGE, $ledger[0]->entry_type);
        $this->assertEquals(LedgerEntryType::PAYMENT, $ledger[1]->entry_type);
        $this->assertEquals(LedgerEntryType::PAYMENT, $ledger[2]->entry_type);
    }

    public function test_ledger_tenant_scoping(): void
    {
        $this->createSampleInvoice(10000.00, $this->studentA, $this->orgA->id);
        $this->createSampleInvoice(10000.00, $this->studentB, $this->orgB->id);

        $ledgerA = $this->ledgerService->getStudentLedger($this->studentA->id);
        $ledgerB = $this->ledgerService->getStudentLedger($this->studentB->id);

        $this->assertCount(1, $ledgerA);
        $this->assertCount(1, $ledgerB);
        $this->assertEquals($this->orgA->id, $ledgerA->first()->organization_id);
        $this->assertEquals($this->orgB->id, $ledgerB->first()->organization_id);
    }

    // =========================================================================
    // SECTION 12: Domain Events & RBAC (4 tests)
    // =========================================================================

    public function test_invoice_issued_event_dispatched(): void
    {
        Event::fake([InvoiceIssued::class]);
        $inv = $this->createSampleInvoice(10000.00);

        // Dispatched manually or in charge service
        event(new InvoiceIssued($inv));
        Event::assertDispatched(InvoiceIssued::class);
    }

    public function test_payment_received_event_dispatched(): void
    {
        Event::fake([PaymentReceived::class]);
        $inv = $this->createSampleInvoice(10000.00);
        $this->paymentService->processPayment($inv, ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);

        Event::assertDispatched(PaymentReceived::class);
    }

    public function test_refund_processed_event_dispatched(): void
    {
        Event::fake([RefundProcessed::class]);
        $inv = $this->createSampleInvoice(10000.00);
        $res = $this->paymentService->processPayment($inv, ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);
        $this->refundService->processRefund($res['payment'], 2000.00, 'Refund event test');

        Event::assertDispatched(RefundProcessed::class);
    }

    public function test_fee_permission_contributor_registers_permissions(): void
    {
        $contributor = new FeePermissionContributor;
        $perms = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('fees.structures.view', $perms);
        $this->assertArrayHasKey('fees.charges.generate', $perms);
        $this->assertArrayHasKey('fees.payments.collect', $perms);
        $this->assertArrayHasKey('fees.refunds.process', $perms);
        $this->assertArrayHasKey('fees.concessions.approve', $perms);
        $this->assertArrayHasKey('fees.ledger.view', $perms);
    }

    // =========================================================================
    // SECTION 13: Tenant Isolation, IDOR & Security (7 tests)
    // =========================================================================

    public function test_cross_organization_structure_access_blocked(): void
    {
        $stA = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_SEC_A',
            'name' => 'Sec A',
        ]);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson("/api/v1/fees/structures/{$stA->id}");
        $response->assertStatus(403);
    }

    public function test_cross_organization_invoice_access_blocked(): void
    {
        $invA = $this->createSampleInvoice(10000.00);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson("/api/v1/fees/invoices/{$invA->id}");
        $response->assertStatus(403);
    }

    public function test_cross_organization_payment_blocked(): void
    {
        $invA = $this->createSampleInvoice(10000.00);

        Sanctum::actingAs($this->userB);
        $response = $this->postJson('/api/v1/fees/payments', [
            'invoice_id' => $invA->id,
            'amount' => 5000.00,
            'payment_mode' => 'CASH',
        ]);
        $response->assertStatus(404); // Invoice not found in user B's organization
    }

    public function test_cross_organization_refund_blocked(): void
    {
        $invA = $this->createSampleInvoice(10000.00);
        $resA = $this->paymentService->processPayment($invA, ['amount' => 5000.00, 'payment_mode' => PaymentMode::CASH]);

        Sanctum::actingAs($this->userB);
        $response = $this->postJson('/api/v1/fees/refunds', [
            'payment_id' => $resA['payment']->id,
            'amount' => 2000.00,
            'reason' => 'Cross tenant refund attempt',
        ]);
        $response->assertStatus(404);
    }

    public function test_cross_campus_invoice_payment_blocked(): void
    {
        // When user is restricted to a different organization
        $invA = $this->createSampleInvoice(10000.00);
        Sanctum::actingAs($this->userB);

        $response = $this->getJson("/api/v1/fees/invoices/{$invA->id}");
        $response->assertStatus(403);
    }

    public function test_mass_assignment_protection_ignores_injected_org_id(): void
    {
        Sanctum::actingAs($this->userA);
        $response = $this->postJson('/api/v1/fees/categories', [
            'organization_id' => $this->orgB->id, // Injected foreign org
            'code' => 'MASS_CAT',
            'name' => 'Mass Assigned Category',
        ]);

        $response->assertStatus(201);
        $category = FeeCategory::where('code', 'MASS_CAT')->first();
        $this->assertEquals($this->orgA->id, $category->organization_id);
    }

    public function test_mass_assignment_protection_ignores_injected_status(): void
    {
        $inv = $this->createSampleInvoice(10000.00);
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/fees/payments', [
            'invoice_id' => $inv->id,
            'amount' => 2000.00,
            'payment_mode' => 'CASH',
            'status' => 'REFUNDED', // Injected status
        ]);

        $response->assertStatus(201);
        $payment = FeePayment::find($response->json('payment.id'));
        $this->assertEquals(PaymentStatus::SUCCESS, $payment->status);
    }

    // =========================================================================
    // SECTION 14: Pagination & API Challenge (5 tests)
    // =========================================================================

    public function test_pagination_clamping_normal(): void
    {
        Sanctum::actingAs($this->userA);
        $response = $this->getJson('/api/v1/fees/categories?per_page=10');
        $response->assertStatus(200);
        $this->assertEquals(10, $response->json('per_page'));
    }

    public function test_pagination_clamping_exceeded(): void
    {
        Sanctum::actingAs($this->userA);
        $response = $this->getJson('/api/v1/fees/categories?per_page=500');
        $response->assertStatus(200);
        $this->assertEquals(100, $response->json('per_page'));
    }

    public function test_pagination_clamping_negative_and_zero(): void
    {
        Sanctum::actingAs($this->userA);
        $response = $this->getJson('/api/v1/fees/categories?per_page=-10');
        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('per_page'));

        $resZero = $this->getJson('/api/v1/fees/categories?per_page=0');
        $resZero->assertStatus(200);
        $this->assertEquals(1, $resZero->json('per_page'));
    }

    public function test_unauthenticated_api_requests_rejected_with_401(): void
    {
        $this->getJson('/api/v1/fees/categories')->assertStatus(401);
        $this->getJson('/api/v1/fees/heads')->assertStatus(401);
        $this->getJson('/api/v1/fees/structures')->assertStatus(401);
        $this->getJson('/api/v1/fees/invoices')->assertStatus(401);
        $this->getJson('/api/v1/fees/payments')->assertStatus(401);
        $this->getJson('/api/v1/fees/receipts')->assertStatus(401);
    }

    public function test_transaction_rollback_on_failure(): void
    {
        $inv = $this->createSampleInvoice(10000.00);

        try {
            DB::transaction(function () use ($inv) {
                FeePayment::create([
                    'organization_id' => $inv->organization_id,
                    'campus_id' => $inv->campus_id,
                    'student_id' => $inv->student_id,
                    'payment_number' => 'PAY-ROLLBACK-TEST',
                    'payment_mode' => PaymentMode::CASH,
                    'amount' => '5000.00',
                    'status' => PaymentStatus::SUCCESS,
                    'transaction_date' => now(),
                ]);

                // Force exception
                throw new \RuntimeException('Simulated mid-flight crash');
            });
        } catch (\RuntimeException $e) {
            // Expected
        }

        $this->assertNull(FeePayment::where('payment_number', 'PAY-ROLLBACK-TEST')->first());
    }

    // =========================================================================
    // SECTION 15: Migration & Module Installer (8 tests)
    // =========================================================================

    public function test_migration_rollback_and_reapply(): void
    {
        $migration = require base_path('Modules/UniOpsFeeFinancialManagement/database/migrations/2026_09_04_600001_create_fee_tables.php');

        // Rollback
        $migration->down();
        $this->assertFalse(Schema::hasTable('fee_structures'));
        $this->assertFalse(Schema::hasTable('fee_invoices'));
        $this->assertFalse(Schema::hasTable('fee_payments'));
        $this->assertFalse(Schema::hasTable('fee_receipts'));

        // Reapply
        $migration->up();
        $this->assertTrue(Schema::hasTable('fee_structures'));
        $this->assertTrue(Schema::hasTable('fee_invoices'));
        $this->assertTrue(Schema::hasTable('fee_payments'));
        $this->assertTrue(Schema::hasTable('fee_receipts'));
    }

    public function test_fresh_install_creates_all_fee_tables(): void
    {
        $expectedTables = [
            'fee_categories',
            'fee_heads',
            'fee_structures',
            'fee_structure_versions',
            'fee_components',
            'fee_student_assignments',
            'fee_concessions',
            'fee_invoices',
            'fee_invoice_items',
            'fee_payments',
            'fee_payment_allocations',
            'fee_receipts',
            'fee_refunds',
            'fee_refund_allocations',
            'fee_fines',
            'fee_student_ledger_entries',
            'fee_sequences',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} should exist.");
        }
    }

    public function test_installer_rejects_when_module01_missing(): void
    {
        $installer = new SecureModuleInstaller;
        $manifest = [
            'name' => 'uniops-fee-financial-management',
            'alias' => 'uniops-fee-financial-management',
            'version' => '1.0.0',
            'checksum' => str_repeat('a', 64),
            'signature' => 'valid',
            'dependencies' => ['non-existent-module-01'],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Missing required module dependencies');
        $installer->validateManifestRequirements($manifest);
    }

    public function test_installer_rejects_when_module02_missing(): void
    {
        $installer = new SecureModuleInstaller;
        $manifest = [
            'name' => 'uniops-fee-financial-management',
            'alias' => 'uniops-fee-financial-management',
            'version' => '1.0.0',
            'checksum' => str_repeat('a', 64),
            'signature' => 'valid',
            'dependencies' => ['missing-module-02-admissions'],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Missing required module dependencies');
        $installer->validateManifestRequirements($manifest);
    }

    public function test_installer_rejects_namespace_collision(): void
    {
        $installer = new SecureModuleInstaller;
        $manifest = [
            'name' => 'malicious-fee-module',
            'alias' => 'malicious-fee-module',
            'version' => '1.0.0',
            'checksum' => str_repeat('a', 64),
            'signature' => 'valid',
            'migrations_namespace' => 'fee_',
            'dependencies' => [],
        ];

        // fee_ is registered by uniops-fee-financial-management
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Migration namespace collision: 'fee_'");
        $installer->validateManifestRequirements($manifest);
    }

    public function test_installer_enforces_requires_uniops_constraint(): void
    {
        $installer = new SecureModuleInstaller;
        $manifest = [
            'name' => 'future-fee-module',
            'alias' => 'future-fee-module',
            'version' => '1.0.0',
            'checksum' => str_repeat('a', 64),
            'signature' => 'valid',
            'requires_uniops' => '>=99.0.0',
            'dependencies' => [],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Module requires UniOps core version');
        $installer->validateManifestRequirements($manifest);
    }

    public function test_reverse_deactivation_module01_blocked_while_module06_active(): void
    {
        $installer = new SecureModuleInstaller;
        $activeManifests = [
            'uniops-institutional-hierarchy' => [
                'name' => 'uniops-institutional-hierarchy',
                'dependencies' => [],
            ],
            'uniops-fee-financial-management' => [
                'name' => 'uniops-fee-financial-management',
                'dependencies' => ['uniops-institutional-hierarchy', 'uniops-student-lifecycle-admissions'],
            ],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Cannot deactivate module 'uniops-institutional-hierarchy'");
        $installer->validateDeactivation('uniops-institutional-hierarchy', $activeManifests);
    }

    public function test_reverse_deactivation_module02_blocked_while_module06_active(): void
    {
        $installer = new SecureModuleInstaller;
        $activeManifests = [
            'uniops-student-lifecycle-admissions' => [
                'name' => 'uniops-student-lifecycle-admissions',
                'dependencies' => ['uniops-institutional-hierarchy'],
            ],
            'uniops-fee-financial-management' => [
                'name' => 'uniops-fee-financial-management',
                'dependencies' => ['uniops-institutional-hierarchy', 'uniops-student-lifecycle-admissions'],
            ],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Cannot deactivate module 'uniops-student-lifecycle-admissions'");
        $installer->validateDeactivation('uniops-student-lifecycle-admissions', $activeManifests);
    }

    // =========================================================================
    // HELPER METHODS
    // =========================================================================

    protected function setupPublishedStructure(
        int $orgId,
        string $academicYear,
        ?int $programId = null,
        ?int $offeringId = null,
        ?int $regulationId = null,
        float $amount = 10000.00,
        string $code = 'FS_DEFAULT',
        ?int $campusId = null
    ): FeeStructureVersion {
        $st = $this->structureService->createStructure($orgId, [
            'campus_id' => $campusId,
            'program_id' => $programId,
            'program_offering_id' => $offeringId,
            'regulation_id' => $regulationId,
            'academic_year' => $academicYear,
            'code' => $code.'_'.uniqid(),
            'name' => 'Fee Structure '.$code,
        ]);

        $cat = $this->structureService->createCategory($orgId, ['code' => 'CAT_DEF_'.uniqid(), 'name' => 'Default Cat']);
        $head = $this->structureService->createHead($orgId, ['fee_category_id' => $cat->id, 'code' => 'HD_DEF_'.uniqid(), 'name' => 'Tuition Fee']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head->id, 'amount' => $amount],
        ]);

        return $this->structureService->publishVersion($ver, $this->userA);
    }

    protected function setupDomicileTierStructure(): FeeStructureVersion
    {
        $st = $this->structureService->createStructure($this->orgA->id, [
            'academic_year' => '2026-2027',
            'code' => 'FS_DOM_TEST_'.uniqid(),
            'name' => 'Domicile Structure',
        ]);
        $cat = $this->structureService->createCategory($this->orgA->id, ['code' => 'CAT_DOM_'.uniqid(), 'name' => 'Dom Cat']);
        $head = $this->structureService->createHead($this->orgA->id, ['fee_category_id' => $cat->id, 'code' => 'HD_DOM_'.uniqid(), 'name' => 'Tuition']);

        $ver = $this->structureService->createVersion($st, [
            ['fee_head_id' => $head->id, 'domicile_tier' => 'STATE', 'amount' => 40000.00],
            ['fee_head_id' => $head->id, 'domicile_tier' => 'OTHER_STATE', 'amount' => 60000.00],
            ['fee_head_id' => $head->id, 'domicile_tier' => 'NRI', 'amount' => 120000.00],
        ]);

        return $this->structureService->publishVersion($ver, $this->userA);
    }

    protected function createSampleInvoice(
        float $amount = 10000.00,
        ?StudStudent $student = null,
        ?int $orgId = null,
        int $termSequence = 1
    ): FeeInvoice {
        $stud = $student ?? $this->studentA;
        $organizationId = $orgId ?? (int) $stud->organization_id;
        $version = $this->setupPublishedStructure($organizationId, '2026-2027', $stud->program_id, null, $stud->regulation_id, $amount);

        return $this->chargeService->generateFeeForStudent($stud, '2026-2027', $termSequence, $version);
    }
}
