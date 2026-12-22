<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentComponent;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentScheme;
use Modules\UniOpsExaminationAssessment\Services\AssessmentSchemeService;

class ExamSchemeController extends BaseExamController
{
    public function __construct(
        protected AssessmentSchemeService $schemeService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $this->checkPermission($request, 'exam.schemes.view');
        $orgId = $this->getTenantOrgId($request->user());

        $query = ExamAssessmentScheme::query()
            ->with(['components'])
            ->where('organization_id', $orgId);

        if ($request->filled('regulation_id')) {
            $query->where('regulation_id', (int) $request->input('regulation_id'));
        }
        if ($request->filled('course_id')) {
            $query->where('course_id', (int) $request->input('course_id'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $schemes = $query->orderBy('code')->paginate($this->clampPerPage($request));

        if ($request->wantsJson()) {
            return response()->json($schemes);
        }

        return Inertia::render('Examinations/Admin/Schemes/Index', [
            'schemes' => $schemes,
            'filters' => $request->only(['regulation_id', 'course_id', 'is_active']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->checkPermission($request, 'exam.schemes.manage');
        $orgId = $this->getTenantOrgId($request->user());

        $validated = $request->validate([
            'regulation_id' => 'required|integer',
            'course_id' => 'nullable|integer',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'version' => 'nullable|integer|min:1',
            'description' => 'nullable|string',
            'components' => 'nullable|array',
            'components.*.name' => 'required_with:components|string|max:100',
            'components.*.code' => 'required_with:components|string|max:50',
            'components.*.component_type' => 'required_with:components|string',
            'components.*.max_marks' => 'required_with:components|numeric|min:0.01',
            'components.*.weightage_percentage' => 'required_with:components|numeric|min:0.01|max:100',
            'components.*.passing_marks' => 'nullable|numeric|min:0',
        ]);

        $scheme = $this->schemeService->createScheme($orgId, $validated);

        return response()->json([
            'message' => 'Assessment scheme created successfully.',
            'scheme' => $scheme->load('components'),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->checkPermission($request, 'exam.schemes.view');
        $orgId = $this->getTenantOrgId($request->user());

        $scheme = ExamAssessmentScheme::with('components')->findOrFail($id);
        $this->assertTenantOwnership($scheme, $orgId);

        return response()->json($scheme);
    }

    public function addComponent(Request $request, int $schemeId): JsonResponse
    {
        $this->checkPermission($request, 'exam.schemes.manage');
        $orgId = $this->getTenantOrgId($request->user());

        $scheme = ExamAssessmentScheme::findOrFail($schemeId);
        $this->assertTenantOwnership($scheme, $orgId);

        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'component_type' => 'required|string',
            'max_marks' => 'required|numeric|min:0.01',
            'weightage_percentage' => 'required|numeric|min:0.01|max:100',
            'passing_marks' => 'nullable|numeric|min:0',
            'is_mandatory' => 'nullable|boolean',
            'evaluation_order' => 'nullable|integer',
        ]);

        $component = $this->schemeService->addComponent($scheme, $validated);

        return response()->json([
            'message' => 'Assessment component added successfully.',
            'component' => $component,
        ], 201);
    }

    public function removeComponent(Request $request, int $schemeId, int $componentId): JsonResponse
    {
        $this->checkPermission($request, 'exam.schemes.manage');
        $orgId = $this->getTenantOrgId($request->user());

        $scheme = ExamAssessmentScheme::findOrFail($schemeId);
        $this->assertTenantOwnership($scheme, $orgId);

        $component = ExamAssessmentComponent::where('assessment_scheme_id', $schemeId)->findOrFail($componentId);
        $component->delete();

        return response()->json(['message' => 'Assessment component removed.']);
    }
}
