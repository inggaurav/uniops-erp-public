<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeConcession;
use Modules\UniOpsFeeFinancialManagement\Models\FeeInvoice;
use Modules\UniOpsFeeFinancialManagement\Services\ConcessionService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeConcessionController extends BaseFeeController
{
    public function __construct(
        protected ConcessionService $concessionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $concessions = FeeConcession::where('organization_id', $orgId)
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->with(['student', 'head'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($concessions);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'student_id' => 'required|integer',
            'fee_head_id' => 'nullable|integer',
            'fee_student_assignment_id' => 'nullable|integer',
            'concession_type' => 'required|string',
            'scheme_name' => 'required|string|max:200',
            'sanctioning_authority' => 'nullable|string|max:200',
            'reference_number' => 'nullable|string|max:100',
            'calculation_type' => 'nullable|string|in:FIXED_AMOUNT,PERCENTAGE',
            'percentage' => 'nullable|numeric|min:0.01|max:100',
            'amount' => 'nullable|numeric|min:0',
        ]);

        $student = StudStudent::where('organization_id', $orgId)->findOrFail($validated['student_id']);
        $this->assertTenantOwnership($student, $orgId);

        $concession = $this->concessionService->submitConcession($student, $validated, $request->user());

        return response()->json($concession, 201);
    }

    public function approve(int $id, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $concession = FeeConcession::findOrFail($id);
        $this->assertTenantOwnership($concession, $orgId);

        $validated = $request->validate([
            'invoice_id' => 'required|integer',
        ]);

        $invoice = FeeInvoice::where('organization_id', $orgId)->findOrFail($validated['invoice_id']);
        $this->assertTenantOwnership($invoice, $orgId);

        $approved = $this->concessionService->approveConcession($concession, $invoice, $request->user());

        return response()->json($approved);
    }
}
