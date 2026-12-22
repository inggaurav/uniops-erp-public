<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Fee Categories
        Schema::create('fee_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        // 2. Fee Heads
        Schema::create('fee_heads', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('fee_category_id')->constrained('fee_categories')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->boolean('is_refundable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        // 3. Fee Structures
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('inst_campuses')->nullOnDelete();
            $table->foreignId('program_id')->nullable();
            $table->foreignId('program_offering_id')->nullable();
            $table->foreignId('regulation_id')->nullable();
            $table->string('academic_year', 20);
            $table->string('code', 50);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'campus_id', 'code', 'academic_year'], 'fee_struct_org_camp_code_ay_unique');
        });

        // 4. Fee Structure Versions
        Schema::create('fee_structure_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('fee_structure_id')->constrained('fee_structures')->cascadeOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->string('status', 20)->default('DRAFT');
            $table->string('currency', 3)->default('INR');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['fee_structure_id', 'version_number']);
        });

        // 5. Fee Components
        Schema::create('fee_components', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('fee_structure_version_id')->constrained('fee_structure_versions')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $table->string('domicile_tier', 30)->default('ALL');
            $table->string('quota_category', 50)->nullable();
            $table->unsignedInteger('installment_sequence')->default(1);
            $table->date('due_date')->nullable();
            $table->integer('due_day_offset')->default(0);
            $table->decimal('amount', 14, 2);
            $table->boolean('is_optional')->default(false);
            $table->timestamps();

            $table->index(['fee_structure_version_id', 'domicile_tier', 'installment_sequence'], 'fee_comp_ver_tier_seq_idx');
        });

        // 6. Fee Student Assignments
        Schema::create('fee_student_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_structure_version_id')->constrained('fee_structure_versions')->restrictOnDelete();
            $table->string('academic_year', 20);
            $table->unsignedInteger('semester_sequence')->default(1);
            $table->string('status', 20)->default('ACTIVE');
            $table->decimal('total_amount', 14, 2);
            $table->decimal('total_concession', 14, 2)->default(0.00);
            $table->decimal('net_payable', 14, 2);
            $table->decimal('total_paid', 14, 2)->default(0.00);
            $table->decimal('total_refunded', 14, 2)->default(0.00);
            $table->decimal('outstanding_amount', 14, 2);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'student_id', 'academic_year', 'semester_sequence'], 'fee_assign_org_stud_ay_sem_unique');
        });

        // 7. Fee Concessions
        Schema::create('fee_concessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_student_assignment_id')->nullable()->constrained('fee_student_assignments')->nullOnDelete();
            $table->foreignId('fee_head_id')->nullable()->constrained('fee_heads')->nullOnDelete();
            $table->string('concession_type', 30);
            $table->string('scheme_name', 200);
            $table->string('sanctioning_authority', 200)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->string('calculation_type', 20)->default('FIXED_AMOUNT');
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('SUBMITTED');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'student_id', 'status'], 'fee_conc_org_stud_status_idx');
        });

        // 8. Fee Invoices
        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_student_assignment_id')->nullable()->constrained('fee_student_assignments')->nullOnDelete();
            $table->foreignId('fee_structure_version_id')->nullable()->constrained('fee_structure_versions')->nullOnDelete();
            $table->string('invoice_number', 100);
            $table->date('invoice_date');
            $table->date('due_date');
            $table->string('currency', 3)->default('INR');
            $table->decimal('subtotal_amount', 14, 2);
            $table->decimal('concession_amount', 14, 2)->default(0.00);
            $table->decimal('fine_amount', 14, 2)->default(0.00);
            $table->decimal('total_payable', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0.00);
            $table->decimal('refunded_amount', 14, 2)->default(0.00);
            $table->decimal('outstanding_amount', 14, 2);
            $table->string('status', 20)->default('DRAFT');
            $table->json('financial_basis_snapshot')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'invoice_number']);
            $table->index(['organization_id', 'campus_id', 'student_id', 'status'], 'fee_inv_org_camp_stud_status_idx');
        });

        // 9. Fee Invoice Items
        Schema::create('fee_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $table->foreignId('fee_component_id')->nullable()->constrained('fee_components')->nullOnDelete();
            $table->string('description', 200);
            $table->decimal('original_amount', 14, 2);
            $table->decimal('concession_amount', 14, 2)->default(0.00);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0.00);
            $table->decimal('refunded_amount', 14, 2)->default(0.00);
            $table->decimal('outstanding_amount', 14, 2);
            $table->unsignedInteger('sequence')->default(1);
            $table->timestamps();

            $table->index(['fee_invoice_id', 'sequence']);
        });

        // 10. Fee Payments
        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->string('payment_number', 100);
            $table->string('payment_mode', 30);
            $table->string('provider', 50)->default('MANUAL');
            $table->string('provider_reference', 200)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated_amount', 14, 2)->default(0.00);
            $table->decimal('unallocated_amount', 14, 2)->default(0.00);
            $table->decimal('refunded_amount', 14, 2)->default(0.00);
            $table->string('currency', 3)->default('INR');
            $table->string('status', 20)->default('PENDING');
            $table->timestamp('transaction_date');
            $table->json('gateway_payload')->nullable();
            $table->boolean('reconciled')->default(false);
            $table->timestamp('reconciled_at')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'payment_number']);
            $table->index(['organization_id', 'provider', 'provider_reference'], 'fee_pay_org_prov_ref_idx');
            $table->index(['organization_id', 'campus_id', 'student_id', 'status'], 'fee_pay_org_camp_stud_stat_idx');
        });

        // 11. Fee Payment Allocations
        Schema::create('fee_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('fee_payment_id')->constrained('fee_payments')->cascadeOnDelete();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->restrictOnDelete();
            $table->foreignId('fee_invoice_item_id')->nullable()->constrained('fee_invoice_items')->restrictOnDelete();
            $table->decimal('allocated_amount', 14, 2);
            $table->timestamps();

            $table->index(['fee_payment_id', 'fee_invoice_id']);
            $table->index(['fee_invoice_id', 'fee_invoice_item_id']);
        });

        // 12. Fee Receipts
        Schema::create('fee_receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_payment_id')->unique()->constrained('fee_payments')->restrictOnDelete();
            $table->string('receipt_number', 100);
            $table->timestamp('receipt_date');
            $table->decimal('total_amount', 14, 2);
            $table->string('currency', 3)->default('INR');
            $table->string('status', 20)->default('ISSUED');
            $table->json('student_snapshot')->nullable();
            $table->json('payment_snapshot')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'receipt_number']);
            $table->index(['organization_id', 'campus_id', 'student_id']);
        });

        // 13. Fee Refunds
        Schema::create('fee_refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_payment_id')->constrained('fee_payments')->restrictOnDelete();
            $table->string('refund_number', 100);
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('INR');
            $table->text('reason');
            $table->string('status', 20)->default('PENDING');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'refund_number']);
            $table->index(['organization_id', 'fee_payment_id', 'status']);
        });

        // 14. Fee Refund Allocations
        Schema::create('fee_refund_allocations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('fee_refund_id')->constrained('fee_refunds')->cascadeOnDelete();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->restrictOnDelete();
            $table->foreignId('fee_invoice_item_id')->nullable()->constrained('fee_invoice_items')->restrictOnDelete();
            $table->decimal('allocated_amount', 14, 2);
            $table->timestamps();

            $table->index(['fee_refund_id', 'fee_invoice_id']);
        });

        // 15. Fee Fines
        Schema::create('fee_fines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('fine_date');
            $table->string('reason', 200);
            $table->string('status', 20)->default('APPLIED');
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('waived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'student_id', 'fee_invoice_id']);
        });

        // 16. Fee Student Ledger Entries
        Schema::create('fee_student_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('inst_campuses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('stud_students')->restrictOnDelete();
            $table->string('entry_type', 20);
            $table->string('reference_type', 100);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('entry_date');
            $table->decimal('debit_amount', 14, 2)->default(0.00);
            $table->decimal('credit_amount', 14, 2)->default(0.00);
            $table->decimal('running_balance', 14, 2);
            $table->string('description', 255);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'student_id', 'entry_date'], 'fee_ledg_org_stud_date_idx');
            $table->index(['student_id', 'entry_type']);
        });

        // 17. Fee Sequences
        Schema::create('fee_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('sequence_type', 30);
            $table->string('prefix', 30);
            $table->string('academic_year', 20)->nullable();
            $table->unsignedBigInteger('current_number')->default(0);
            $table->unsignedInteger('padding_digits')->default(6);
            $table->string('reset_frequency', 20)->default('YEARLY');
            $table->timestamps();

            $table->unique(['organization_id', 'sequence_type', 'prefix', 'academic_year'], 'fee_seq_org_type_pfx_ay_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_sequences');
        Schema::dropIfExists('fee_student_ledger_entries');
        Schema::dropIfExists('fee_fines');
        Schema::dropIfExists('fee_refund_allocations');
        Schema::dropIfExists('fee_refunds');
        Schema::dropIfExists('fee_receipts');
        Schema::dropIfExists('fee_payment_allocations');
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('fee_invoice_items');
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('fee_concessions');
        Schema::dropIfExists('fee_student_assignments');
        Schema::dropIfExists('fee_components');
        Schema::dropIfExists('fee_structure_versions');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_heads');
        Schema::dropIfExists('fee_categories');
    }
};
