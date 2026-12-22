<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\StoreApplicantRequest;
use Modules\UniOpsStudentLifecycle\Http\Requests\UpdateApplicantRequest;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;

class ApplicantController extends BaseStudentLifecycleController
{
    public function __construct(protected ApplicantService $applicantService) {}

    public function index(Request $request): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $applicants = StudApplicant::where('organization_id', $orgId)
            ->with(['qualifications', 'addresses'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($applicants);
    }

    public function indexWeb(Request $request): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $query = StudApplicant::where('organization_id', $orgId)
            ->with(['qualifications', 'applications.offering.program']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('primary_email', 'like', "%{$search}%")
                    ->orWhere('primary_phone', 'like', "%{$search}%");
            });
        }

        if ($nationality = $request->input('nationality')) {
            $query->where('nationality', $nationality);
        }

        $applicants = $query->latest('id')->paginate(15)->withQueryString();

        $nationalities = StudApplicant::where('organization_id', $orgId)
            ->whereNotNull('nationality')
            ->distinct()
            ->pluck('nationality');

        return Inertia::render('UniOps/StudentLifecycle/Applicants', [
            'applicants' => $applicants,
            'filters' => $request->only(['search', 'nationality']),
            'nationalities' => $nationalities,
            'canManage' => true,
        ]);
    }

    public function showWeb(Request $request, int $id): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $applicant = StudApplicant::where('organization_id', $orgId)
            ->with(['qualifications', 'addresses', 'applications.offering.program', 'applications.offers'])
            ->findOrFail($id);

        return Inertia::render('UniOps/StudentLifecycle/ApplicantDetail', [
            'applicant' => $applicant,
            'canManage' => true,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'preferred_name' => 'nullable|string|max:100',
            'date_of_birth' => 'required|date',
            'gender' => 'required|string|max:30',
            'primary_email' => 'required|email|max:150',
            'primary_phone' => 'required|string|max:50',
            'alternate_email' => 'nullable|email|max:150',
            'alternate_phone' => 'nullable|string|max:50',
            'nationality' => 'nullable|string|max:100',
            'country_of_residence' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'government_id_type' => 'nullable|string|max:50',
            'government_id_number' => 'nullable|string|max:100',
            'metadata' => 'nullable|array',
        ]);

        $applicant = $this->applicantService->createApplicant(
            organizationId: $orgId,
            firstName: $validated['first_name'],
            lastName: $validated['last_name'],
            dateOfBirth: $validated['date_of_birth'],
            gender: $validated['gender'],
            primaryEmail: $validated['primary_email'],
            primaryPhone: $validated['primary_phone'],
            middleName: $validated['middle_name'] ?? null,
            preferredName: $validated['preferred_name'] ?? null,
            alternateEmail: $validated['alternate_email'] ?? null,
            alternatePhone: $validated['alternate_phone'] ?? null,
            nationality: $validated['nationality'] ?? 'Indian',
            countryOfResidence: $validated['country_of_residence'] ?? 'India',
            bloodGroup: $validated['blood_group'] ?? null,
            governmentIdType: $validated['government_id_type'] ?? null,
            governmentIdNumber: $validated['government_id_number'] ?? null,
            user: $request->user(),
            metadata: $validated['metadata'] ?? []
        );

        return response()->json($applicant, 201);
    }

    public function storeWeb(StoreApplicantRequest $request): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $validated = $request->validated();

        $applicant = $this->applicantService->createApplicant(
            organizationId: $orgId,
            firstName: $validated['first_name'],
            lastName: $validated['last_name'],
            dateOfBirth: $validated['date_of_birth'],
            gender: $validated['gender'],
            primaryEmail: $validated['primary_email'],
            primaryPhone: $validated['primary_phone'],
            middleName: $validated['middle_name'] ?? null,
            preferredName: $validated['preferred_name'] ?? null,
            alternateEmail: $validated['alternate_email'] ?? null,
            alternatePhone: $validated['alternate_phone'] ?? null,
            nationality: $validated['nationality'] ?? 'Indian',
            countryOfResidence: $validated['country_of_residence'] ?? 'India',
            bloodGroup: $validated['blood_group'] ?? null,
            governmentIdType: $validated['government_id_type'] ?? null,
            governmentIdNumber: $validated['government_id_number'] ?? null,
            user: $request->user(),
            metadata: $validated['metadata'] ?? []
        );

        return redirect()->route('uniops.students.applicants.show', $applicant->id)
            ->with('success', 'Applicant created successfully.');
    }

    public function updateWeb(UpdateApplicantRequest $request, int $id): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $applicant = StudApplicant::where('organization_id', $orgId)->findOrFail($id);
        $validated = $request->validated();

        $this->applicantService->updateApplicant($applicant, $validated);

        return redirect()->back()->with('success', 'Applicant updated successfully.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$orgId] = $this->resolveTenant($request);
        $applicant = StudApplicant::where('organization_id', $orgId)
            ->with(['qualifications', 'addresses', 'applications'])
            ->findOrFail($id);

        return response()->json($applicant);
    }
}
