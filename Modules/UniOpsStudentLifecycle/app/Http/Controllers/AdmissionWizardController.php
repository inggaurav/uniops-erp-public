<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Http\Requests\PortalWizardSubmitRequest;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationService;

class AdmissionWizardController extends BaseStudentLifecycleController
{
    public function __construct(
        protected ApplicantService $applicantService,
        protected ApplicationService $applicationService
    ) {}

    public function createStaff(Request $request): Response
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $offerings = StudAdmissionOffering::where('organization_id', $orgId)
            ->with(['program', 'cycle', 'campus'])
            ->where('status', 'OPEN')
            ->get();

        $cycles = StudAdmissionCycle::where('organization_id', $orgId)
            ->whereIn('status', ['OPEN', 'ACTIVE', 'DRAFT'])
            ->get();

        return Inertia::render('UniOps/StudentLifecycle/AdmissionWizard', [
            'mode' => 'staff',
            'offerings' => $offerings,
            'cycles' => $cycles,
            'submitUrl' => route('uniops.students.wizard.submit'),
        ]);
    }

    public function submitStaff(PortalWizardSubmitRequest $request): RedirectResponse
    {
        [$orgId, $wsId, $workspace] = $this->resolveTenant($request);
        abort_unless($request->user()->canInWorkspace('workspace.view', $workspace), 403);

        $validated = $request->validated();

        $application = DB::transaction(function () use ($orgId, $wsId, $request, $validated) {
            $appData = $validated['applicant'];

            // 1. Create Applicant
            $applicant = $this->applicantService->createApplicant(
                organizationId: $orgId,
                firstName: $appData['first_name'],
                lastName: $appData['last_name'],
                dateOfBirth: $appData['date_of_birth'],
                gender: $appData['gender'],
                primaryEmail: $appData['primary_email'],
                primaryPhone: $appData['primary_phone'],
                middleName: $appData['middle_name'] ?? null,
                nationality: $appData['nationality'] ?? 'Indian',
                countryOfResidence: $appData['country_of_residence'] ?? 'India',
                user: $request->user(),
                metadata: []
            );

            // 2. Add Address if provided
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

            // 3. Add Qualifications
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

            // 4. Create Application
            $offering = StudAdmissionOffering::where('organization_id', $orgId)->findOrFail($validated['admission_offering_id']);

            return $this->applicationService->createApplication(
                applicant: $applicant,
                offering: $offering,
                workspaceId: $wsId,
                sourceChannel: $validated['source_channel'] ?? 'STAFF_WIZARD',
                metadata: ['notes' => $validated['notes'] ?? null]
            );
        });

        return redirect()->route('uniops.students.applications.show', $application->id)
            ->with('success', "Application #{$application->application_number} created successfully.");
    }
}
