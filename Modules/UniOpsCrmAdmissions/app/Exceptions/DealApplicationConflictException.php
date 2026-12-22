<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Exceptions;

use Illuminate\Http\JsonResponse;

class DealApplicationConflictException extends CrmAdmissionsException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'DEAL_APPLICATION_CONFLICT',
            'message' => $this->getMessage(),
        ], 409);
    }
}
