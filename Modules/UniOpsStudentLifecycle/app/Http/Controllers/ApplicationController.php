<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\ReviewApplicationRequest;
use Modules\UniOpsStudentLifecycle\Http\Requests\StoreApplicationRequest;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Services\ApplicationLifecycleService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationService;

class ApplicationController extends BaseStudentLifecycleController
{
    public function __construct(
        protected ApplicationService $applicationService,
        protected ApplicationLifecycleService $lifecycleService
    ) {}

    public function index(Request $request): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $applications = StudApplication::where('organization_id', $orgId)
            ->with(['applicant', 'offering.program', 'cycle'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($applications);
    }

    public function indexWeb(Request $request): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $query = StudApplication::where('organization_id', $orgId)
            ->with(['applicant', 'offering.program', 'cycle', 'offers']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('application_number', 'like', "%{$search}%")
                    ->orWhereHas('applicant', function ($aq) use ($search) {
                        $aq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('primary_email', 'like', "%{$search}%");
                    });
            });
        }

        if ($cycleId = $request->input('cycle_id')) {
            $query->where('admission_cycle_id', $cycleId);
        }

        if ($stage = $request->input('stage')) {
            $query->where('stage', $stage);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $applications = $query->latest('id')->paginate(15)->withQueryString();

        $cycles = StudAdmissionCycle::where('organization_id', $orgId)
            ->select('id', 'name', 'code')
            ->get();

        $stages = [
            'DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'DOCUMENT_VERIFICATION',
            'ELIGIBILITY_CHECK', 'ELIGIBLE', 'SHORTLISTED', 'OFFERED',
            'OFFER_ACCEPTED', 'ADMITTED', 'REJECTED', 'WITHDRAWN',
        ];

        return Inertia::render('UniOps/StudentLifecycle/Applications', [
            'applications' => $applications,
            'filters' => $request->only(['search', 'cycle_id', 'stage', 'status']),
            'cycles' => $cycles,
            'stages' => $stages,
            'canManage' => true,
        ]);
    }

    public function showWeb(Request $request, int $id): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $application = StudApplication::where('organization_id', $orgId)
            ->with([
                'applicant.qualifications',
                'applicant.addresses',
                'offering.program',
                'cycle',
                'scores',
                'documents.document',
                'reviews.reviewer',
                'offers',
            ])
            ->findOrFail($id);

        return Inertia::render('UniOps/StudentLifecycle/ApplicationDetail', [
            'application' => $application,
            'canManage' => true,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$orgId, $wsId] = $this->resolveTenant($request);
        $validated = $request->validate([
            'applicant_id' => 'required|integer',
            'admission_offering_id' => 'required|integer',
            'source_channel' => 'nullable|string|max:50',
            'metadata' => 'nullable|array',
        ]);

        $applicant = StudApplicant::where('organization_id', $orgId)->findOrFail($validated['applicant_id']);
        $offering = StudAdmissionOffering::where('organization_id', $orgId)->findOrFail($validated['admission_offering_id']);

        $application = $this->applicationService->createApplication(
            applicant: $applicant,
            offering: $offering,
            workspaceId: $wsId,
            sourceChannel: $validated['source_channel'] ?? 'PORTAL',
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($application, 201);
    }

    public function storeWeb(StoreApplicationRequest $request): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $validated = $request->validated();
        $applicant = StudApplicant::where('organization_id', $orgId)->findOrFail($validated['applicant_id']);
        $offering = StudAdmissionOffering::where('organization_id', $orgId)->findOrFail($validated['admission_offering_id']);

        $application = $this->applicationService->createApplication(
            applicant: $applicant,
            offering: $offering,
            workspaceId: $wsId,
            sourceChannel: $validated['source_channel'] ?? 'STAFF_ENTRY',
            metadata: $validated['metadata'] ?? []
        );

        return redirect()->route('uniops.students.applications.show', $application->id)
            ->with('success', 'Application registered successfully.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)
            ->with(['applicant.qualifications', 'scores', 'documents.document', 'reviews', 'offers'])
            ->findOrFail($id);

        return response()->json($application);
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $submitted = $this->lifecycleService->submit($application);

        return response()->json($submitted);
    }

    public function submitWeb(Request $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $this->lifecycleService->submit($application);

        return redirect()->back()->with('success', 'Application marked as submitted.');
    }

    public function review(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);

        $validated = $request->validate([
            'decision' => 'required|string',
            'stage' => 'nullable|string',
            'score' => 'nullable|numeric',
            'notes' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $review = $this->lifecycleService->review(
            application: $application,
            reviewerId: (int) $request->user()->id,
            decision: $validated['decision'],
            stage: $validated['stage'] ?? 'ADMISSION_REVIEW',
            score: isset($validated['score']) ? (float) $validated['score'] : null,
            notes: $validated['notes'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($review, 201);
    }

    public function reviewWeb(ReviewApplicationRequest $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $validated = $request->validated();

        $this->lifecycleService->review(
            application: $application,
            reviewerId: (int) $request->user()->id,
            decision: $validated['decision'],
            stage: $validated['stage'] ?? 'ADMISSION_REVIEW',
            score: isset($validated['score']) ? (float) $validated['score'] : null,
            notes: $validated['notes'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return redirect()->back()->with('success', 'Application review recorded.');
    }

    public function evaluateEligibility(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $evaluation = $this->lifecycleService->evaluateEligibility($application);

        return response()->json($evaluation);
    }

    public function evaluateEligibilityWeb(Request $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $this->lifecycleService->evaluateEligibility($application);

        return redirect()->back()->with('success', 'Eligibility evaluation completed.');
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($id);
        $reason = $request->input('reason');
        $withdrawn = $this->lifecycleService->withdraw($application, $reason);

        return response()->json($withdrawn);
    }
}
