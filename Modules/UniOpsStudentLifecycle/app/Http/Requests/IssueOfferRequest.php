<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'application_id' => ['required', 'integer'],
            'expires_at' => ['nullable', 'date'],
            'conditions' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
