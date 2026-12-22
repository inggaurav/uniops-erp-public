<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class CrmAdmissionsException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'CRM_ADMISSIONS_ERROR',
            'message' => $this->getMessage(),
        ], 400);
    }
}
