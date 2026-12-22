<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkCorrection;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Services\MarkCorrectionService;

class ExamCorrectionController extends BaseExamController
{
    public function __construct(
        protected MarkCorrectionService $correctionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->checkPermission($request, 'exam.corrections.approve');
        $orgId = $this->getTenantOrgId($request->user());

        $query = ExamMarkCorrection::query()
            ->with(['markEntry.courseExam', 'requester', 'approver'])
            ->where('organization_id', $orgId);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $corrections = $query->orderBy('created_at', 'desc')->paginate($this->clampPerPage($request));

        return response()->json($corrections);
    }

    public function requestCorrection(Request $request, int $markEntryId): JsonResponse
    {
        $entry = ExamMarkEntry::with('courseExam')->findOrFail($markEntryId);
        $this->checkPermission($request, 'exam.corrections.request', (int) $entry->courseExam->campus_id);
        $this->assertTenantOwnership($entry, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'corrected_marks' => 'nullable|numeric|min:0',
            'corrected_special_status' => 'nullable|string',
            'reason' => 'required|string|max:500',
        ]);

        $correction = $this->correctionService->requestCorrection(
            $entry,
            $validated,
            (int) $request->user()?->id
        );

        return response()->json([
            'message' => 'Mark correction requested successfully under maker-checker audit.',
            'correction' => $correction,
        ], 201);
    }

    public function approve(Request $request, int $correctionId): JsonResponse
    {
        $correction = ExamMarkCorrection::with('markEntry.courseExam')->findOrFail($correctionId);
        $this->checkPermission($request, 'exam.corrections.approve', (int) $correction->markEntry->courseExam->campus_id);
        $this->assertTenantOwnership($correction, $this->getTenantOrgId($request->user()));

        $approved = $this->correctionService->approveCorrection(
            $correction,
            (int) $request->user()?->id,
            $request->input('approval_notes')
        );

        return response()->json([
            'message' => 'Mark correction approved and applied.',
            'correction' => $approved,
        ]);
    }

    public function reject(Request $request, int $correctionId): JsonResponse
    {
        $correction = ExamMarkCorrection::with('markEntry.courseExam')->findOrFail($correctionId);
        $this->checkPermission($request, 'exam.corrections.approve', (int) $correction->markEntry->courseExam->campus_id);
        $this->assertTenantOwnership($correction, $this->getTenantOrgId($request->user()));

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $rejected = $this->correctionService->rejectCorrection(
            $correction,
            (int) $request->user()?->id,
            $validated['rejection_reason']
        );

        return response()->json([
            'message' => 'Mark correction rejected.',
            'correction' => $rejected,
        ]);
    }
}
