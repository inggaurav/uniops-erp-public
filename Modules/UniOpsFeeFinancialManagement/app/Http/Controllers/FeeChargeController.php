<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Services\FeeChargeService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class FeeChargeController extends BaseFeeController
{
    public function __construct(
        protected FeeChargeService $chargeService
    ) {}

    public function generate(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'student_id' => 'required|integer',
            'academic_year' => 'required|string|max:20',
            'semester_sequence' => 'nullable|integer|min:1',
            'due_date' => 'nullable|date',
        ]);

        $student = StudStudent::where('organization_id', $orgId)->findOrFail($validated['student_id']);
        $this->assertTenantOwnership($student, $orgId);

        $dueDate = ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null;

        $invoice = $this->chargeService->generateFeeForStudent(
            student: $student,
            academicYear: $validated['academic_year'],
            semesterSequence: (int) ($validated['semester_sequence'] ?? 1),
            dueDate: $dueDate,
            actor: $request->user()
        );

        return response()->json($invoice, 201);
    }
}
