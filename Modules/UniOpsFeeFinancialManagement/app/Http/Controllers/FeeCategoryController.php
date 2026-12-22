<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeCategory;
use Modules\UniOpsFeeFinancialManagement\Services\FeeStructureService;

class FeeCategoryController extends BaseFeeController
{
    public function __construct(
        protected FeeStructureService $structureService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $categories = FeeCategory::where('organization_id', $orgId)
            ->with('heads')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $category = $this->structureService->createCategory($orgId, $validated);

        return response()->json($category, 201);
    }
}
