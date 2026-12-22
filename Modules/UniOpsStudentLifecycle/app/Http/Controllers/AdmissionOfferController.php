<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\IssueOfferRequest;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Services\AdmissionOfferService;
use Modules\UniOpsStudentLifecycle\Services\StudentAdmissionService;
use Spatie\LaravelPdf\Facades\Pdf;

class AdmissionOfferController extends BaseStudentLifecycleController
{
    public function __construct(
        protected AdmissionOfferService $offerService,
        protected StudentAdmissionService $studentAdmissionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $offers = StudAdmissionOffer::where('organization_id', $orgId)
            ->with(['application.applicant', 'program'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($offers);
    }

    public function indexWeb(Request $request): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $query = StudAdmissionOffer::where('organization_id', $orgId)
            ->with(['application.applicant', 'program', 'regulation']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('offer_number', 'like', "%{$search}%")
                    ->orWhereHas('application.applicant', function ($aq) use ($search) {
                        $aq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('primary_email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $offers = $query->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('UniOps/StudentLifecycle/Offers', [
            'offers' => $offers,
            'filters' => $request->only(['search', 'status']),
            'canManage' => true,
        ]);
    }

    public function showWeb(Request $request, int $id): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offer = StudAdmissionOffer::where('organization_id', $orgId)
            ->with(['application.applicant', 'application.offering.campus', 'program', 'regulation', 'issuedBy'])
            ->findOrFail($id);

        return Inertia::render('UniOps/StudentLifecycle/OfferDetail', [
            'offer' => $offer,
            'canManage' => true,
        ]);
    }

    public function store(Request $request, int $applicationId): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($applicationId);

        $validated = $request->validate([
            'expires_at' => 'nullable|date',
            'conditions' => 'nullable|string',
            'metadata' => 'nullable|array',
        ]);

        $offer = $this->offerService->issueOffer(
            application: $application,
            issuedBy: (int) $request->user()->id,
            expiresAt: isset($validated['expires_at']) ? new \DateTime($validated['expires_at']) : null,
            conditions: $validated['conditions'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($offer, 201);
    }

    public function storeWeb(IssueOfferRequest $request): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $validated = $request->validated();
        $application = StudApplication::where('organization_id', $orgId)->findOrFail($validated['application_id']);

        $offer = $this->offerService->issueOffer(
            application: $application,
            issuedBy: (int) $request->user()->id,
            expiresAt: isset($validated['expires_at']) ? new \DateTime($validated['expires_at']) : null,
            conditions: $validated['conditions'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return redirect()->route('uniops.students.offers.show', $offer->id)
            ->with('success', 'Admission offer issued successfully.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $offer = StudAdmissionOffer::where('organization_id', $orgId)
            ->with(['application.applicant', 'program', 'regulation'])
            ->findOrFail($id);

        return response()->json($offer);
    }

    public function accept(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);
        $accepted = $this->offerService->acceptOffer($offer);

        return response()->json($accepted);
    }

    public function acceptWeb(Request $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);
        $this->offerService->acceptOffer($offer);

        return redirect()->back()->with('success', 'Admission offer marked as accepted.');
    }

    public function decline(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);
        $reason = $request->input('reason');
        $declined = $this->offerService->declineOffer($offer, $reason);

        return response()->json($declined);
    }

    public function declineWeb(Request $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);
        $reason = $request->input('reason');
        $this->offerService->declineOffer($offer, $reason);

        return redirect()->back()->with('success', 'Admission offer declined.');
    }

    public function convertToStudent(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);

        $student = $this->studentAdmissionService->convertToStudent(
            source: $offer,
            approvedBy: (int) $request->user()->id
        );

        return response()->json($student, 201);
    }

    public function convertToStudentWeb(Request $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offer = StudAdmissionOffer::where('organization_id', $orgId)->findOrFail($id);

        $student = $this->studentAdmissionService->convertToStudent(
            source: $offer,
            approvedBy: (int) $request->user()->id
        );

        return redirect()->route('uniops.students.students.show', $student->id)
            ->with('success', 'Candidate successfully enrolled as a registered student.');
    }

    public function downloadPdf(Request $request, int $id)
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offer = StudAdmissionOffer::where('organization_id', $orgId)
            ->with(['application.applicant', 'application.offering.campus', 'program', 'regulation', 'issuedBy', 'organization'])
            ->findOrFail($id);

        return Pdf::view('pdf.uniops.admission-offer', ['offer' => $offer])
            ->format('a4')
            ->name("offer-{$offer->offer_number}.pdf");
    }
}
