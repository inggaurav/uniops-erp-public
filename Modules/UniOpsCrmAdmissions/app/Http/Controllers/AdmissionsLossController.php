<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Http\Controllers;

use App\Models\CrmDeal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\UniOpsCrmAdmissions\Enums\LossCategory;
use Modules\UniOpsCrmAdmissions\Services\AdmissionsFunnelService;

class AdmissionsLossController extends BaseCrmAdmissionsController
{
    public function __construct(
        protected AdmissionsFunnelService $funnelService
    ) {}

    public function recordLoss(Request $request, int $dealId): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $deal = CrmDeal::where('organization_id', $orgId)->findOrFail($dealId);

        $validated = $request->validate([
            'loss_category' => 'required|string',
            'loss_reason' => 'required|string|max:1000',
            'notes' => 'nullable|string|max:500',
        ]);

        $category = LossCategory::from($validated['loss_category']);
        $log = $this->funnelService->recordLoss(
            $deal,
            $category,
            $validated['loss_reason'],
            $request->user(),
            $validated['notes'] ?? null,
            $orgId
        );

        return response()->json(['data' => $log], 201);
    }
}
