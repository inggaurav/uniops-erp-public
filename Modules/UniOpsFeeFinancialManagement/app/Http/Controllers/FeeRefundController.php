<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeePayment;
use Modules\UniOpsFeeFinancialManagement\Models\FeeRefund;
use Modules\UniOpsFeeFinancialManagement\Services\RefundService;

class FeeRefundController extends BaseFeeController
{
    public function __construct(
        protected RefundService $refundService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $refunds = FeeRefund::where('organization_id', $orgId)
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['student', 'payment', 'allocations'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($refunds);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'payment_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:500',
        ]);

        $payment = FeePayment::where('organization_id', $orgId)->findOrFail($validated['payment_id']);
        $this->assertTenantOwnership($payment, $orgId);

        $refund = $this->refundService->processRefund(
            payment: $payment,
            refundAmount: (float) $validated['amount'],
            reason: $validated['reason'],
            actor: $request->user()
        );

        return response()->json($refund, 201);
    }
}
