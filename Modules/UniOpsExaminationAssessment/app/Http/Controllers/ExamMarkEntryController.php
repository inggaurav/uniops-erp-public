<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Services\MarkEntryService;

class ExamMarkEntryController extends BaseExamController
{
    public function __construct(
        protected MarkEntryService $markEntryService
    ) {}

    public function roster(Request $request, int $courseExamId): Response|JsonResponse
    {
        $courseExam = ExamCourseExam::with(['examSession', 'assessmentScheme.components'])->findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.marks.enter', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));
        $this->assertEvaluatorAssignment($request, $courseExam);

        $roster = $this->markEntryService->getRosterWithMarks($courseExam);

        if ($request->wantsJson()) {
            return response()->json([
                'course_exam' => $courseExam,
                'roster' => $roster,
            ]);
        }

        return Inertia::render('Examinations/Faculty/MarkEntry', [
            'course_exam' => $courseExam,
            'roster' => $roster,
        ]);
    }

    public function saveDraft(Request $request, int $courseExamId): JsonResponse
    {
        $courseExam = ExamCourseExam::findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.marks.enter', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));
        $this->assertEvaluatorAssignment($request, $courseExam);

        $validated = $request->validate([
            'entries' => 'required|array',
            'entries.*.student_id' => 'required|integer',
            'entries.*.assessment_component_id' => 'required|integer',
            'entries.*.marks_obtained' => 'nullable|numeric|min:0',
            'entries.*.special_status' => 'nullable|string',
            'entries.*.lock_version' => 'nullable|integer',
            'entries.*.remarks' => 'nullable|string',
        ]);

        $results = $this->markEntryService->saveDraftMarks(
            $courseExam,
            $validated['entries'],
            (int) $request->user()?->id
        );

        return response()->json([
            'message' => 'Draft marks saved successfully.',
            'count' => count($results),
            'entries' => $results,
        ]);
    }

    public function submitRoster(Request $request, int $courseExamId): JsonResponse
    {
        $courseExam = ExamCourseExam::findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.marks.submit', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));
        $this->assertEvaluatorAssignment($request, $courseExam);

        $count = $this->markEntryService->submitMarksRoster(
            $courseExam,
            (int) $request->user()?->id
        );

        return response()->json([
            'message' => "Successfully submitted mark roster for {$count} entries.",
            'count' => $count,
        ]);
    }

    public function finalizeRoster(Request $request, int $courseExamId): JsonResponse
    {
        $courseExam = ExamCourseExam::findOrFail($courseExamId);
        $this->checkPermission($request, 'exam.marks.finalize', (int) $courseExam->campus_id);
        $this->assertTenantOwnership($courseExam, $this->getTenantOrgId($request->user()));

        $count = $this->markEntryService->finalizeMarksRoster(
            $courseExam,
            (int) $request->user()?->id
        );

        return response()->json([
            'message' => "Successfully locked and finalized {$count} mark entries.",
            'count' => $count,
        ]);
    }
}
