<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsFeeFinancialManagement\Models\FeeHead;
use Modules\UniOpsFeeFinancialManagement\Services\FeeStructureService;

class FeeHeadController extends BaseFeeController
{
    public function __construct(
        protected FeeStructureService $structureService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = $this->clampPerPage($request);

        $heads = FeeHead::where('organization_id', $orgId)
            ->with('category')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($heads);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'fee_category_id' => 'required|integer|exists:fee_categories,id',
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:200',
            'description' => 'nullable|string',
            'is_refundable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $head = $this->structureService->createHead($orgId, $validated);

        return response()->json($head, 201);
    }
}
