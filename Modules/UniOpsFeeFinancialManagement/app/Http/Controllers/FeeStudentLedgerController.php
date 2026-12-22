<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Services\FeeDuesService;
use Modules\UniOpsFeeFinancialManagement\Services\StudentFeeLedgerService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeStudentLedgerController extends BaseFeeController
{
    public function __construct(
        protected StudentFeeLedgerService $ledgerService,
        protected FeeDuesService $duesService
    ) {}

    public function ledger(int $studentId, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $student = StudStudent::where('organization_id', $orgId)->findOrFail($studentId);
        $this->assertTenantOwnership($student, $orgId);

        $ledgerEntries = $this->ledgerService->getStudentLedger($studentId);
        $balance = $this->ledgerService->getCurrentBalance($studentId);

        return response()->json([
            'student_id' => $student->id,
            'student_number' => $student->student_number,
            'current_balance' => $balance,
            'ledger' => $ledgerEntries,
        ]);
    }

    public function duesClearance(int $studentId, Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $student = StudStudent::where('organization_id', $orgId)->findOrFail($studentId);
        $this->assertTenantOwnership($student, $orgId);

        $summary = $this->duesService->getDuesSummary($studentId);

        return response()->json(array_merge([
            'student_id' => $student->id,
            'student_number' => $student->student_number,
        ], $summary));
    }
}
