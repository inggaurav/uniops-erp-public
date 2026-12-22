<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeCategoryController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeChargeController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeConcessionController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeHeadController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeInvoiceController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeePaymentController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeReceiptController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeRefundController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeStructureController;
use Modules\UniOpsFeeFinancialManagement\Http\Controllers\FeeStudentLedgerController;

Route::middleware(['auth:sanctum'])->group(function () {
    // Categories & Heads
    Route::get('categories', [FeeCategoryController::class, 'index']);
    Route::post('categories', [FeeCategoryController::class, 'store']);

    Route::get('heads', [FeeHeadController::class, 'index']);
    Route::post('heads', [FeeHeadController::class, 'store']);

    // Structures & Versions
    Route::get('structures', [FeeStructureController::class, 'index']);
    Route::post('structures', [FeeStructureController::class, 'store']);
    Route::get('structures/{id}', [FeeStructureController::class, 'show']);
    Route::post('structures/{id}/versions', [FeeStructureController::class, 'createVersion']);
    Route::post('structures/{id}/versions/{versionId}/publish', [FeeStructureController::class, 'publishVersion']);

    // Charge Generation
    Route::post('charges/generate', [FeeChargeController::class, 'generate']);

    // Invoices
    Route::get('invoices', [FeeInvoiceController::class, 'index']);
    Route::get('invoices/{id}', [FeeInvoiceController::class, 'show']);
    Route::post('invoices/{id}/apply-fine', [FeeInvoiceController::class, 'applyFine']);

    // Payments
    Route::get('payments', [FeePaymentController::class, 'index']);
    Route::get('payments/{id}', [FeePaymentController::class, 'show']);
    Route::post('payments', [FeePaymentController::class, 'store']);
    Route::post('payments/webhook', [FeePaymentController::class, 'webhook']);

    // Receipts
    Route::get('receipts', [FeeReceiptController::class, 'index']);
    Route::get('receipts/{id}', [FeeReceiptController::class, 'show']);

    // Refunds
    Route::get('refunds', [FeeRefundController::class, 'index']);
    Route::post('refunds', [FeeRefundController::class, 'store']);

    // Concessions / Scholarships
    Route::get('concessions', [FeeConcessionController::class, 'index']);
    Route::post('concessions', [FeeConcessionController::class, 'store']);
    Route::post('concessions/{id}/approve', [FeeConcessionController::class, 'approve']);

    // Student Fee Ledger & Dues Clearance
    Route::get('students/{studentId}/ledger', [FeeStudentLedgerController::class, 'ledger']);
    Route::get('students/{studentId}/dues-clearance', [FeeStudentLedgerController::class, 'duesClearance']);
});
