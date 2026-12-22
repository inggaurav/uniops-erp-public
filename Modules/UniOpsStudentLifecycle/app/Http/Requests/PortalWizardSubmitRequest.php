<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PortalWizardSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // Applicant Details
            'applicant.first_name' => ['required', 'string', 'max:100'],
            'applicant.middle_name' => ['nullable', 'string', 'max:100'],
            'applicant.last_name' => ['required', 'string', 'max:100'],
            'applicant.date_of_birth' => ['required', 'date'],
            'applicant.gender' => ['required', 'string', 'max:30'],
            'applicant.primary_email' => ['required', 'email', 'max:150'],
            'applicant.primary_phone' => ['required', 'string', 'max:50'],
            'applicant.nationality' => ['nullable', 'string', 'max:100'],
            'applicant.country_of_residence' => ['nullable', 'string', 'max:100'],

            // Address
            'address.street_line1' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.state' => ['nullable', 'string', 'max:100'],
            'address.postal_code' => ['nullable', 'string', 'max:30'],
            'address.country' => ['nullable', 'string', 'max:100'],

            // Qualifications
            'qualifications' => ['nullable', 'array'],
            'qualifications.*.qualification_type' => ['required_with:qualifications', 'string', 'max:50'],
            'qualifications.*.institution_name' => ['required_with:qualifications', 'string', 'max:200'],
            'qualifications.*.board_or_university' => ['nullable', 'string', 'max:200'],
            'qualifications.*.year_of_passing' => ['required_with:qualifications', 'integer', 'min:1950', 'max:2030'],
            'qualifications.*.percentage_or_gpa' => ['nullable', 'numeric', 'min:0', 'max:100'],

            // Target Program Offering
            'admission_offering_id' => ['required', 'integer'],
            'source_channel' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
