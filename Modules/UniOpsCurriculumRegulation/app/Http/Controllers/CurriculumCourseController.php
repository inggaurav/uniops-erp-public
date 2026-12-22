<?php

namespace Modules\UniOpsCurriculumRegulation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumSecurityException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;

class CurriculumCourseController extends Controller
{
    public function __construct(
        protected CurriculumService $curriculumService
    ) {}

    public function store(Request $request, string $regulationUuid): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'title' => 'required|string|max:255',
            'credits' => 'required|numeric|min:0',
            'course_type' => 'nullable|string',
            'lecture_hours' => 'nullable|numeric|min:0',
            'tutorial_hours' => 'nullable|numeric|min:0',
            'practical_hours' => 'nullable|numeric|min:0',
            'self_study_hours' => 'nullable|numeric|min:0',
            'short_title' => 'nullable|string|max:100',
            'syllabus_version' => 'nullable|string|max:50',
            'syllabus_reference' => 'nullable|string',
            'syllabus_document_id' => 'nullable|integer',
            'metadata' => 'nullable|array',
        ]);

        $user = $request->user();
        $orgId = $this->getTenantOrgId($user);

        $regulation = CurrRegulation::where('uuid', $regulationUuid)
            ->where('organization_id', $orgId)
            ->first();

        if (! $regulation) {
            return response()->json(['error' => 'Regulation not found or access denied.'], 404);
        }

        try {
            $course = $this->curriculumService->addCourse(
                regulation: $regulation,
                code: $validated['code'],
                title: $validated['title'],
                credits: (float) $validated['credits'],
                courseType: $validated['course_type'] ?? 'core',
                lectureHours: (float) ($validated['lecture_hours'] ?? 0),
                tutorialHours: (float) ($validated['tutorial_hours'] ?? 0),
                practicalHours: (float) ($validated['practical_hours'] ?? 0),
                selfStudyHours: (float) ($validated['self_study_hours'] ?? 0),
                shortTitle: $validated['short_title'] ?? null,
                syllabusVersion: $validated['syllabus_version'] ?? null,
                syllabusReference: $validated['syllabus_reference'] ?? null,
                syllabusDocumentId: $validated['syllabus_document_id'] ?? null,
                metadata: $validated['metadata'] ?? []
            );

            return response()->json([
                'message' => 'Course added to regulation successfully.',
                'course' => $course,
            ], 201);
        } catch (CurriculumValidationException|CurriculumSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    protected function getTenantOrgId($user): int
    {
        if (! $user) {
            return 0;
        }

        if (isset($user->current_organization_id)) {
            return (int) $user->current_organization_id;
        }

        return (int) ($user->organizations()->first()?->id ?? 0);
    }
}
