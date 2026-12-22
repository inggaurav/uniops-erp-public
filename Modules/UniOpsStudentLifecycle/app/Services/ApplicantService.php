<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use App\Models\User;
use Modules\UniOpsStudentLifecycle\Enums\AddressType;
use Modules\UniOpsStudentLifecycle\Enums\QualificationType;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentSecurityException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAddress;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplicantQualification;

class ApplicantService
{
    /**
     * Create an applicant master record.
     * Note: Applicant is a distinct domain identity from User.
     */
    public function createApplicant(
        int $organizationId,
        string $firstName,
        string $lastName,
        string|\DateTimeInterface $dateOfBirth,
        string $gender,
        string $primaryEmail,
        string $primaryPhone,
        ?string $middleName = null,
        ?string $preferredName = null,
        ?string $alternateEmail = null,
        ?string $alternatePhone = null,
        string $nationality = 'Indian',
        string $countryOfResidence = 'India',
        ?string $bloodGroup = null,
        ?string $governmentIdType = null,
        ?string $governmentIdNumber = null,
        ?User $user = null,
        array $metadata = []
    ): StudApplicant {
        if ($user && $user->current_organization_id && (int) $user->current_organization_id !== $organizationId) {
            throw new StudentValidationException('Authentication user belongs to another organization.');
        }

        return StudApplicant::create([
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'preferred_name' => $preferredName,
            'date_of_birth' => $dateOfBirth,
            'gender' => $gender,
            'primary_email' => strtolower(trim($primaryEmail)),
            'primary_phone' => trim($primaryPhone),
            'alternate_email' => $alternateEmail ? strtolower(trim($alternateEmail)) : null,
            'alternate_phone' => $alternatePhone ? trim($alternatePhone) : null,
            'nationality' => $nationality,
            'country_of_residence' => $countryOfResidence,
            'blood_group' => $bloodGroup,
            'government_id_type' => $governmentIdType,
            'government_id_number' => $governmentIdNumber,
            'metadata' => $metadata,
        ]);
    }

    public function updateApplicant(StudApplicant $applicant, array $attributes): StudApplicant
    {
        // Protect structural tenant ownership
        unset($attributes['organization_id'], $attributes['uuid']);

        $applicant->update($attributes);

        return $applicant->fresh();
    }

    /**
     * Attach an address to an applicant.
     */
    public function addAddress(
        StudApplicant $applicant,
        AddressType|string $type,
        string $addressLine1,
        string $city,
        string $state,
        string $postalCode,
        ?string $addressLine2 = null,
        ?string $district = null,
        string $country = 'India',
        bool $isPrimary = false
    ): StudAddress {
        $typeVal = $type instanceof AddressType ? $type : AddressType::from($type);

        if ($isPrimary) {
            StudAddress::where('owner_type', 'applicant')
                ->where('owner_id', $applicant->id)
                ->update(['is_primary' => false]);
        }

        return StudAddress::create([
            'organization_id' => $applicant->organization_id,
            'owner_type' => 'applicant',
            'owner_id' => $applicant->id,
            'type' => $typeVal,
            'address_line_1' => $addressLine1,
            'address_line_2' => $addressLine2,
            'city' => $city,
            'district' => $district,
            'state' => $state,
            'postal_code' => $postalCode,
            'country' => $country,
            'is_primary' => $isPrimary,
        ]);
    }

    /**
     * Attach a prior educational qualification to an applicant.
     */
    public function addQualification(
        StudApplicant $applicant,
        QualificationType|string $qualificationType,
        string $boardOrUniversity,
        int $yearOfPassing,
        ?string $institutionName = null,
        ?float $maximumMarks = null,
        ?float $marksObtained = null,
        ?float $percentage = null,
        ?float $cgpa = null,
        ?float $cgpaScale = 10.0,
        string $resultStatus = 'PASSED',
        ?int $documentId = null,
        array $metadata = []
    ): StudApplicantQualification {
        $typeVal = $qualificationType instanceof QualificationType ? $qualificationType : QualificationType::from($qualificationType);

        if ($maximumMarks !== null && $marksObtained !== null) {
            if ($maximumMarks <= 0) {
                throw new StudentValidationException('Maximum marks must be greater than zero.');
            }
            if ($marksObtained < 0 || $marksObtained > $maximumMarks) {
                throw new StudentValidationException('Marks obtained cannot be negative or exceed maximum marks.');
            }
            if ($percentage === null) {
                $percentage = round(($marksObtained / $maximumMarks) * 100, 2);
            }
        }

        if ($percentage !== null && ($percentage < 0 || $percentage > 100)) {
            throw new StudentValidationException('Percentage must be between 0 and 100.');
        }

        if ($cgpa !== null && $cgpaScale !== null && ($cgpa < 0 || $cgpa > $cgpaScale)) {
            throw new StudentValidationException('CGPA cannot exceed CGPA scale.');
        }

        return StudApplicantQualification::create([
            'applicant_id' => $applicant->id,
            'qualification_type' => $typeVal,
            'board_or_university' => $boardOrUniversity,
            'institution_name' => $institutionName,
            'year_of_passing' => $yearOfPassing,
            'maximum_marks' => $maximumMarks,
            'marks_obtained' => $marksObtained,
            'percentage' => $percentage,
            'cgpa' => $cgpa,
            'cgpa_scale' => $cgpaScale,
            'result_status' => $resultStatus,
            'document_id' => $documentId,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Update an existing qualification ensuring applicant ownership.
     */
    public function updateQualification(
        StudApplicant $applicant,
        int $qualificationId,
        array $attributes
    ): StudApplicantQualification {
        $qual = StudApplicantQualification::where('id', $qualificationId)
            ->where('applicant_id', $applicant->id)
            ->first();

        if (! $qual) {
            throw new StudentSecurityException('Qualification not found or does not belong to this applicant.');
        }

        unset($attributes['id'], $attributes['applicant_id']);
        $qual->update($attributes);

        return $qual->fresh();
    }
}
