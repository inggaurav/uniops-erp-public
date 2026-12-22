<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\PortalWizardSubmitRequest;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationLifecycleService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationService;

class PortalApplicationController extends Controller
{
    public function __construct(
        protected ApplicantService $applicantService,
        protected ApplicationService $applicationService,
        protected ApplicationLifecycleService $lifecycleService
    ) {}

    protected function resolveApplicant(Request $request): StudApplicant
    {
        $user = $request->user();
        abort_unless($user, 401);

        $applicant = StudApplicant::where('user_id', $user->id)
            ->orWhere('primary_email', $user->email)
            ->first();

        if (! $applicant) {
            $org = Organization::firstOrFail();
            $names = explode(' ', $user->name ?? 'Applicant User');
            $applicant = $this->applicantService->createApplicant(
                organizationId: (int) $org->id,
                firstName: $names[0] ?? 'Applicant',
                lastName: $names[1] ?? 'User',
                dateOfBirth: '2000-01-01',
                gender: 'OTHER',
                primaryEmail: $user->email,
                primaryPhone: $user->phone ?? '0000000000',
                user: $user
            );
        }

        return $applicant;
    }

    public function dashboard(Request $request): Response
    {
        $applicant = $this->resolveApplicant($request);

        $applications = StudApplication::where('applicant_id', $applicant->id)
            ->with(['offering.program', 'cycle', 'offers'])
            ->latest('id')
            ->get();

        return Inertia::render('UniOps/Portal/Dashboard', [
            'applicant' => $applicant,
            'applications' => $applications,
        ]);
    }

    public function newWizard(Request $request): Response
    {
        $applicant = $this->resolveApplicant($request);
        $applicant->load(['qualifications', 'addresses']);

        $offerings = StudAdmissionOffering::where('status', 'OPEN')
            ->with(['program', 'cycle', 'campus'])
            ->get();

        $cycles = StudAdmissionCycle::whereIn('status', ['OPEN', 'ACTIVE'])->get();

        return Inertia::render('UniOps/Portal/NewApplication', [
            'applicant' => $applicant,
            'offerings' => $offerings,
            'cycles' => $cycles,
            'submitUrl' => route('uniops.apply.applications.store'),
        ]);
    }

    public function submitWizard(PortalWizardSubmitRequest $request): RedirectResponse
    {
        $applicant = $this->resolveApplicant($request);
        $validated = $request->validated();

        $application = DB::transaction(function () use ($applicant, $validated) {
            // Update Applicant details
            $appData = $validated['applicant'];
            $this->applicantService->updateApplicant($applicant, [
                'first_name' => $appData['first_name'],
                'middle_name' => $appData['middle_name'] ?? null,
                'last_name' => $appData['last_name'],
                'date_of_birth' => $appData['date_of_birth'],
                'gender' => $appData['gender'],
                'primary_phone' => $appData['primary_phone'],
                'nationality' => $appData['nationality'] ?? 'Indian',
                'country_of_residence' => $appData['country_of_residence'] ?? 'India',
            ]);

            // Add Address if given
            if (! empty($validated['address']['street_line1'])) {
                $addr = $validated['address'];
                $this->applicantService->addAddress(
                    applicant: $applicant,
                    type: 'PERMANENT',
                    addressLine1: $addr['street_line1'],
                    city: $addr['city'] ?? 'City',
                    state: $addr['state'] ?? 'State',
                    postalCode: $addr['postal_code'] ?? '000000',
                    country: $addr['country'] ?? 'India'
                );
            }

            // Add Qualifications
            if (! empty($validated['qualifications'])) {
                foreach ($validated['qualifications'] as $qual) {
                    $this->applicantService->addQualification(
                        applicant: $applicant,
                        qualificationType: $qual['qualification_type'],
                        boardOrUniversity: $qual['board_or_university'] ?? 'Board',
                        yearOfPassing: (int) $qual['year_of_passing'],
                        institutionName: $qual['institution_name'] ?? null,
                        percentage: isset($qual['percentage_or_gpa']) ? (float) $qual['percentage_or_gpa'] : null
                    );
                }
            }

            // Create Application
            $offering = StudAdmissionOffering::findOrFail($validated['admission_offering_id']);
            $workspace = Workspace::first();

            $app = $this->applicationService->createApplication(
                applicant: $applicant,
                offering: $offering,
                workspaceId: $workspace?->id,
                sourceChannel: 'PORTAL',
                metadata: ['notes' => $validated['notes'] ?? null]
            );

            // Auto-submit from portal
            $this->lifecycleService->submit($app);

            return $app;
        });

        return redirect()->route('uniops.apply.applications.show', $application->id)
            ->with('success', "Your application #{$application->application_number} has been submitted successfully!");
    }

    public function showStatus(Request $request, int $id): Response
    {
        $applicant = $this->resolveApplicant($request);

        $application = StudApplication::where('applicant_id', $applicant->id)
            ->with(['offering.program', 'cycle', 'documents.document', 'offers'])
            ->findOrFail($id);

        return Inertia::render('UniOps/Portal/ApplicationStatus', [
            'application' => $application,
        ]);
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $applicant = $this->resolveApplicant($request);

        $application = StudApplication::where('applicant_id', $applicant->id)->findOrFail($id);
        $reason = $request->input('reason', 'Withdrawn by applicant');

        $this->lifecycleService->withdraw($application, $reason);

        return redirect()->back()->with('success', 'Application withdrawn.');
    }
}
