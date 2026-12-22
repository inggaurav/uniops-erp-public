<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Services\PaymentService;

class FeePaymentController extends BaseFeeController
{
    public function __construct(
        protected PaymentService $paymentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $payments = FeePayment::where('organization_id', $orgId)
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['student', 'receipt', 'allocations'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($payments);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $payment = FeePayment::with(['student', 'receipt', 'allocations.invoice', 'refunds'])->findOrFail($id);
        $this->assertTenantOwnership($payment, $orgId);

        return response()->json($payment);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'invoice_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'payment_mode' => 'required|string',
            'provider' => 'nullable|string|max:50',
            'provider_reference' => 'nullable|string|max:200',
            'transaction_date' => 'nullable|date',
            'remarks' => 'nullable|string',
        ]);

        $invoice = FeeInvoice::where('organization_id', $orgId)->findOrFail($validated['invoice_id']);
        $this->assertTenantOwnership($invoice, $orgId);

        $result = $this->paymentService->processPayment($invoice, $validated, $request->user());

        $statusCode = ($result['idempotent'] ?? false) ? 200 : 201;

        return response()->json($result, $statusCode);
    }

    public function webhook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'required|integer',
            'invoice_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'payment_mode' => 'nullable|string',
            'provider' => 'required|string|max:50',
            'provider_reference' => 'required|string|max:200',
            'transaction_date' => 'nullable|date',
        ]);

        $invoice = FeeInvoice::where('organization_id', $validated['organization_id'])
            ->findOrFail($validated['invoice_id']);

        $data = [
            'amount' => $validated['amount'],
            'payment_mode' => $validated['payment_mode'] ?? 'ONLINE',
            'provider' => $validated['provider'],
            'provider_reference' => $validated['provider_reference'],
            'transaction_date' => $validated['transaction_date'] ?? null,
            'gateway_payload' => $request->all(),
        ];

        $result = $this->paymentService->processPayment($invoice, $data);

        return response()->json($result, ($result['idempotent'] ?? false) ? 200 : 201);
    }
}
