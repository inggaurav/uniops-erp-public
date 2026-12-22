<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionCycleStatus;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferingStatus;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionDocumentRequirement;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;

class AdmissionCycleService
{
    /**
     * Create an admission intake cycle.
     */
    public function createCycle(
        int $organizationId,
        string $code,
        string $name,
        string $academicYear,
        string $intakeTerm = 'Fall',
        ?\DateTimeInterface $applicationOpenAt = null,
        ?\DateTimeInterface $applicationCloseAt = null,
        ?\DateTimeInterface $admissionStartAt = null,
        ?\DateTimeInterface $admissionEndAt = null,
        AdmissionCycleStatus|string $status = AdmissionCycleStatus::DRAFT,
        array $metadata = []
    ): StudAdmissionCycle {
        if ($applicationOpenAt && $applicationCloseAt && $applicationOpenAt > $applicationCloseAt) {
            throw new StudentValidationException('Application close date cannot precede open date.');
        }

        if ($admissionStartAt && $admissionEndAt && $admissionStartAt > $admissionEndAt) {
            throw new StudentValidationException('Admission end date cannot precede start date.');
        }

        $statusVal = $status instanceof AdmissionCycleStatus ? $status : AdmissionCycleStatus::from($status);

        return StudAdmissionCycle::create([
            'organization_id' => $organizationId,
            'code' => $code,
            'name' => $name,
            'academic_year' => $academicYear,
            'intake_term' => $intakeTerm,
            'application_open_at' => $applicationOpenAt,
            'application_close_at' => $applicationCloseAt,
            'admission_start_at' => $admissionStartAt,
            'admission_end_at' => $admissionEndAt,
            'status' => $statusVal,
            'metadata' => $metadata,
        ]);
    }

    public function updateCycle(StudAdmissionCycle $cycle, array $attributes): StudAdmissionCycle
    {
        $cycle->update($attributes);

        return $cycle->fresh();
    }

    public function openCycle(StudAdmissionCycle $cycle): StudAdmissionCycle
    {
        $cycle->update(['status' => AdmissionCycleStatus::OPEN]);

        return $cycle->fresh();
    }

    public function closeCycle(StudAdmissionCycle $cycle): StudAdmissionCycle
    {
        $cycle->update(['status' => AdmissionCycleStatus::CLOSED]);

        return $cycle->fresh();
    }

    /**
     * Create an admission offering within a cycle.
     */
    public function createOffering(
        StudAdmissionCycle $cycle,
        CurrProgram $program,
        ?CurrProgramOffering $programOffering = null,
        ?Campus $campus = null,
        int $capacity = 60,
        ?int $applicationLimit = null,
        ?string $admissionCategory = null,
        ?float $applicationFee = null,
        AdmissionOfferingStatus|string $status = AdmissionOfferingStatus::OPEN,
        ?\DateTimeInterface $openFrom = null,
        ?\DateTimeInterface $openUntil = null,
        ?array $eligibilityCriteria = null,
        array $metadata = []
    ): StudAdmissionOffering {
        // Enforce tenancy and hierarchy consistency
        if ($program->organization_id !== $cycle->organization_id) {
            throw new StudentValidationException('Programme does not belong to the cycle organization.');
        }

        if ($programOffering) {
            if ($programOffering->program_id !== $program->id) {
                throw new StudentValidationException('Programme offering does not belong to the specified programme.');
            }
            if ($programOffering->organization_id !== $cycle->organization_id) {
                throw new StudentValidationException('Programme offering does not belong to the cycle organization.');
            }
            $campus = $campus ?? $programOffering->campus;
        }

        if ($campus && $campus->organization_id !== $cycle->organization_id) {
            throw new StudentValidationException('Campus does not belong to the cycle organization.');
        }

        if ($capacity <= 0) {
            throw new StudentValidationException('Offering capacity must be a positive integer.');
        }

        $statusVal = $status instanceof AdmissionOfferingStatus ? $status : AdmissionOfferingStatus::from($status);

        return StudAdmissionOffering::create([
            'organization_id' => $cycle->organization_id,
            'admission_cycle_id' => $cycle->id,
            'program_id' => $program->id,
            'program_offering_id' => $programOffering?->id,
            'campus_id' => $campus?->id,
            'capacity' => $capacity,
            'application_limit' => $applicationLimit,
            'admission_category' => $admissionCategory,
            'application_fee' => $applicationFee,
            'status' => $statusVal,
            'open_from' => $openFrom,
            'open_until' => $openUntil,
            'eligibility_criteria' => $eligibilityCriteria,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Add a document requirement to an offering.
     */
    public function addDocumentRequirement(
        StudAdmissionOffering $offering,
        string $documentTypeKey,
        bool $required = true,
        bool $requiredBeforeSubmission = true,
        bool $requiredBeforeOffer = false,
        bool $requiredBeforeEnrolment = false,
        bool $expiryRequired = false,
        bool $verificationRequired = false,
        array $metadata = []
    ): StudAdmissionDocumentRequirement {
        return StudAdmissionDocumentRequirement::updateOrCreate(
            [
                'admission_offering_id' => $offering->id,
                'document_type_key' => $documentTypeKey,
            ],
            [
                'organization_id' => $offering->organization_id,
                'required' => $required,
                'required_before_submission' => $requiredBeforeSubmission,
                'required_before_offer' => $requiredBeforeOffer,
                'required_before_enrolment' => $requiredBeforeEnrolment,
                'expiry_required' => $expiryRequired,
                'verification_required' => $verificationRequired,
                'metadata' => $metadata,
            ]
        );
    }
}
