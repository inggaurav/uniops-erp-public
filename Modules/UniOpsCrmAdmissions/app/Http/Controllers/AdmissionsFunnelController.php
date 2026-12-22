<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Http\Controllers;

use App\Models\CrmDeal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsCrmAdmissions\Enums\LossCategory;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmDealApplication;
use Modules\UniOpsCrmAdmissions\Services\AdmissionsFunnelService;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class AdmissionsFunnelController extends BaseCrmAdmissionsController
{
    public function __construct(
        protected AdmissionsFunnelService $funnelService
    ) {}

    public function index(Request $request): Response
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $dealApplications = CrmAdmDealApplication::where('organization_id', $orgId)
            ->where('workspace_id', $wsId)
            ->with([
                'deal',
                'lead',
                'application.applicant',
                'admissionCycle',
            ])
            ->latest('stage_synced_at')
            ->get();

        $metrics = $this->funnelService->getFunnelMetrics($orgId, $wsId);

        $transitions = [];
        foreach (AdmissionsFunnelStage::cases() as $stage) {
            $transitions[$stage->value] = array_map(fn ($s) => $s->value, $stage->allowedNextStages());
        }

        $lossCategories = array_map(fn ($c) => [
            'value' => $c->value,
            'label' => str_replace('_', ' ', ucwords(strtolower($c->name), '_')),
        ], LossCategory::cases());

        $stages = array_map(fn ($s) => [
            'value' => $s->value,
            'label' => str_replace('_', ' ', ucwords(strtolower($s->name), '_')),
            'is_terminal' => $s->isTerminal(),
        ], AdmissionsFunnelStage::cases());

        return Inertia::render('Admissions/FunnelBoard', [
            'dealApplications' => $dealApplications,
            'metrics' => $metrics,
            'transitions' => $transitions,
            'lossCategories' => $lossCategories,
            'stages' => $stages,
        ]);
    }

    public function metricsDashboard(Request $request): Response
    {
        [$orgId, $wsId] = $this->resolveTenant($request);
        $metrics = $this->funnelService->getFunnelMetrics($orgId, $wsId);

        $lossCategories = array_map(fn ($c) => [
            'value' => $c->value,
            'label' => str_replace('_', ' ', ucwords(strtolower($c->name), '_')),
        ], LossCategory::cases());

        $stages = array_map(fn ($s) => [
            'value' => $s->value,
            'label' => str_replace('_', ' ', ucwords(strtolower($s->name), '_')),
            'is_terminal' => $s->isTerminal(),
        ], AdmissionsFunnelStage::cases());

        return Inertia::render('Admissions/MetricsDashboard', [
            'metrics' => $metrics,
            'lossCategories' => $lossCategories,
            'stages' => $stages,
        ]);
    }

    public function listDealApplications(Request $request): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $dealApplications = CrmAdmDealApplication::where('organization_id', $orgId)
            ->where('workspace_id', $wsId)
            ->with([
                'deal',
                'lead',
                'application.applicant',
                'admissionCycle',
            ])
            ->latest('stage_synced_at')
            ->get();

        return response()->json(['data' => $dealApplications]);
    }

    public function metrics(Request $request): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);
        $metrics = $this->funnelService->getFunnelMetrics($orgId, $wsId);

        return response()->json(['data' => $metrics]);
    }

    public function configureStage(Request $request): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $validated = $request->validate([
            'stage_id' => 'required|integer|exists:crm_stages,id',
            'funnel_stage' => 'required|string',
            'description' => 'nullable|string|max:255',
        ]);

        $funnelStage = AdmissionsFunnelStage::from($validated['funnel_stage']);
        $mapping = $this->funnelService->configureStageMapping(
            $orgId,
            $wsId,
            (int) $validated['stage_id'],
            $funnelStage,
            $validated['description'] ?? null
        );

        return response()->json(['data' => $mapping], 200);
    }

    public function transition(Request $request, int $dealAppId): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $validated = $request->validate([
            'target_stage' => 'required|string',
            'notes' => 'nullable|string|max:255',
        ]);

        $dealApp = CrmAdmDealApplication::where('organization_id', $orgId)
            ->findOrFail($dealAppId);

        $targetStage = AdmissionsFunnelStage::from($validated['target_stage']);
        $updated = $this->funnelService->transitionStage(
            $dealApp,
            $targetStage,
            $request->user(),
            $validated['notes'] ?? null,
            $orgId
        );

        return response()->json(['data' => $updated], 200);
    }

    public function linkDealApplication(Request $request, int $dealId): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $deal = CrmDeal::where('organization_id', $orgId)
            ->where('workspace_id', $wsId)
            ->findOrFail($dealId);

        $validated = $request->validate([
            'application_id' => 'required|integer|exists:stud_applications,id',
            'initial_stage' => 'nullable|string',
        ]);

        $application = StudApplication::where('organization_id', $orgId)
            ->where('workspace_id', $wsId)
            ->findOrFail($validated['application_id']);

        $initialStage = ! empty($validated['initial_stage'])
            ? AdmissionsFunnelStage::from($validated['initial_stage'])
            : null;

        $link = $this->funnelService->linkDealToApplication($deal, $application, $initialStage);

        return response()->json(['data' => $link], 201);
    }

    public function showDealApplication(Request $request, int $dealId): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);

        $dealApp = CrmAdmDealApplication::where('organization_id', $orgId)
            ->where('workspace_id', $wsId)
            ->where('deal_id', $dealId)
            ->with(['deal', 'application', 'applicant', 'admissionCycle', 'lead'])
            ->firstOrFail();

        return response()->json(['data' => $dealApp]);
    }
}
