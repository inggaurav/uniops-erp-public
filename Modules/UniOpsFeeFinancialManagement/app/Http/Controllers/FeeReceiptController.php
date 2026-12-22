<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeReceipt;

class FeeReceiptController extends BaseFeeController
{
    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $receipts = FeeReceipt::where('organization_id', $orgId)
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['student', 'payment'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($receipts);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $receipt = FeeReceipt::with(['student', 'payment.allocations.invoice'])->findOrFail($id);
        $this->assertTenantOwnership($receipt, $orgId);

        return response()->json($receipt);
    }
}
