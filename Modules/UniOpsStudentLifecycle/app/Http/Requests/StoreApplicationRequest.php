<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'applicant_id' => ['required', 'integer'],
            'admission_offering_id' => ['required', 'integer'],
            'source_channel' => ['nullable', 'string', 'max:50'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
