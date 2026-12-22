<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Services\InvoiceService;

class FeeInvoiceController extends BaseFeeController
{
    public function __construct(
        protected InvoiceService $invoiceService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $invoices = FeeInvoice::where('organization_id', $orgId)
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['student', 'items.head'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($invoices);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $invoice = FeeInvoice::with(['student', 'items.head', 'allocations.payment', 'fines'])->findOrFail($id);
        $this->assertTenantOwnership($invoice, $orgId);

        return response()->json($invoice);
    }

    public function applyFine(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $invoice = FeeInvoice::findOrFail($id);
        $this->assertTenantOwnership($invoice, $orgId);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:200',
        ]);

        $fine = $this->invoiceService->applyFine($invoice, (float) $validated['amount'], $validated['reason']);

        return response()->json($fine, 201);
    }
}
