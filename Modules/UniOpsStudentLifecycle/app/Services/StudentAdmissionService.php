<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsDocumentManagement\Services\DigitalLockerService;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferStatus;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Enums\EntryType;
use Modules\UniOpsStudentLifecycle\Enums\StudentStatus;
use Modules\UniOpsStudentLifecycle\Events\ApplicationStatusChanged;
use Modules\UniOpsStudentLifecycle\Events\StudentCreated;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAddress;
use Modules\UniOpsStudentLifecycle\Models\StudAdmission;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class StudentAdmissionService
{
    public function __construct(
        protected StudentNumberGenerator $studentNumberGenerator,
        protected AdmissionNumberGenerator $admissionNumberGenerator,
        protected ApplicationDocumentRequirementService $documentRequirementService
    ) {}

    /**
     * Convert an accepted admission offer into a Student Master record atomically.
     * Idempotent: Subsequent calls return existing Student record.
     */
    public function convertToStudent(
        StudAdmissionOffer|StudApplication $source,
        ?User $user = null,
        EntryType|string $entryType = EntryType::REGULAR,
        int $entryTermSequence = 1,
        ?int $approvedBy = null,
        array $metadata = []
    ): StudStudent {
        $offer = $source instanceof StudAdmissionOffer ? $source : $source->activeOffer;

        if (! $offer) {
            throw new StudentValidationException('Cannot convert application to student: no admission offer exists.');
        }

        $application = $offer->application;
        $application->loadMissing(['applicant.addresses', 'documents.document', 'offering.program', 'offering.programOffering.campus']);

        // Enforce document enrollment gate
        if (! $this->documentRequirementService->canConvertToStudent($application)) {
            throw new StudentValidationException('Cannot finalize enrollment: mandatory enrollment documents missing or unverified.');
        }

        if ($offer->status !== AdmissionOfferStatus::ACCEPTED) {
            throw new StudentValidationException("Cannot convert admission offer with status [{$offer->status->value}]. Offer must be accepted.");
        }

        // Idempotency check: return existing student if already created for this application
        $existingStudent = StudStudent::where('source_application_id', $application->id)->first();
        if ($existingStudent) {
            return $existingStudent;
        }

        $entryTypeVal = $entryType instanceof EntryType ? $entryType : EntryType::from($entryType);
        $applicant = $application->applicant;
        $offering = $application->offering;
        $program = $offering->program;
        $progOffering = $offering->programOffering;

        // Parse admission context year
        $year = (int) date('Y');
        if ($application->cycle && preg_match('/(\d{4})/', $application->cycle->academic_year, $matches)) {
            $year = (int) $matches[1];
        }

        return DB::transaction(function () use (
            $application,
            $offer,
            $applicant,
            $offering,
            $program,
            $progOffering,
            $user,
            $entryTypeVal,
            $entryTermSequence,
            $approvedBy,
            $metadata,
            $year
        ) {
            // Re-check inside transaction lock for concurrency safety
            $existing = StudStudent::where('source_application_id', $application->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $studentNumber = $this->studentNumberGenerator->generate(
                $application->organization_id,
                $program->code,
                $year
            );

            // Derive hierarchy ids
            $universityId = $program->university_id ?? $progOffering?->campus?->university_id;
            $campusId = $progOffering?->campus_id ?? $offering->campus_id;
            $facultyId = $program->faculty_id;
            $departmentId = $program->department_id;

            // 1. Create Student Master record
            $student = StudStudent::create([
                'organization_id' => $application->organization_id,
                'student_number' => $studentNumber,
                'user_id' => $user?->id ?? $applicant->user_id,
                'applicant_id' => $applicant->id,
                'source_application_id' => $application->id,
                'admission_offer_id' => $offer->id,
                'program_id' => $offer->program_id,
                'program_offering_id' => $offer->program_offering_id,
                'regulation_id' => $offer->regulation_id, // Authoritative immutable regulation binding
                'admission_cycle_id' => $application->admission_cycle_id,
                'admission_date' => now()->toDateString(),
                'current_status' => StudentStatus::ACTIVE,
                'entry_type' => $entryTypeVal,
                'entry_term_sequence' => $entryTermSequence,
                'university_id' => $universityId,
                'campus_id' => $campusId,
                'faculty_id' => $facultyId,
                'department_id' => $departmentId,
                'first_name' => $applicant->first_name,
                'middle_name' => $applicant->middle_name,
                'last_name' => $applicant->last_name,
                'date_of_birth' => $applicant->date_of_birth,
                'gender' => $applicant->gender,
                'primary_email' => $applicant->primary_email,
                'primary_phone' => $applicant->primary_phone,
                'metadata' => $metadata,
            ]);

            $admissionNumber = $this->admissionNumberGenerator->generate(
                $application->organization_id,
                $year
            );

            // 2. Create immutable StudAdmission event record
            StudAdmission::create([
                'organization_id' => $application->organization_id,
                'admission_number' => $admissionNumber,
                'student_id' => $student->id,
                'application_id' => $application->id,
                'offer_id' => $offer->id,
                'program_id' => $offer->program_id,
                'program_offering_id' => $offer->program_offering_id,
                'regulation_id' => $offer->regulation_id,
                'admission_cycle_id' => $application->admission_cycle_id,
                'admission_date' => now()->toDateString(),
                'admission_category' => $offering->admission_category,
                'entry_type' => $entryTypeVal,
                'entry_term_sequence' => $entryTermSequence,
                'approved_by' => $approvedBy,
                'metadata' => $metadata,
            ]);

            // 3. Clone applicant addresses to student ownership
            foreach ($applicant->addresses ?? [] as $addr) {
                StudAddress::create([
                    'organization_id' => $student->organization_id,
                    'owner_type' => 'student',
                    'owner_id' => $student->id,
                    'type' => $addr->type,
                    'address_line_1' => $addr->address_line_1,
                    'address_line_2' => $addr->address_line_2,
                    'city' => $addr->city,
                    'district' => $addr->district,
                    'state' => $addr->state,
                    'postal_code' => $addr->postal_code,
                    'country' => $addr->country,
                    'is_primary' => $addr->is_primary,
                ]);
            }

            // 4. Link verified documents to student digital locker in Module 18 (Zero binary duplication)
            if (class_exists(DigitalLockerService::class) && app()->bound(DigitalLockerService::class)) {
                /** @var DigitalLockerService $lockerService */
                $lockerService = app(DigitalLockerService::class);
                foreach ($application->documents as $appDoc) {
                    if ($appDoc->document) {
                        try {
                            $lockerService->addDocument(
                                $student,
                                $appDoc->document,
                                $appDoc->document_type_key,
                                "Verified admission credential: {$appDoc->document_type_key}"
                            );
                        } catch (\Throwable $e) {
                            // Non-blocking digital locker soft linking
                        }
                    }
                }
            }

            // 5. Update Application lifecycle
            $prevStatus = $application->status;
            $application->update([
                'status' => ApplicationStatus::CONVERTED_TO_STUDENT,
                'decision_status' => 'ENROLLED',
                'current_stage' => 'ENROLLED',
            ]);

            event(new StudentCreated($student));
            event(new ApplicationStatusChanged($application, $prevStatus, ApplicationStatus::CONVERTED_TO_STUDENT));

            return $student;
        });
    }
}
