<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PortalRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['required', 'string', 'max:50'],
            'date_of_birth' => ['required', 'date'],
            'gender' => ['required', 'string', 'max:30'],
            'nationality' => ['nullable', 'string', 'max:100'],
        ];
    }
}
