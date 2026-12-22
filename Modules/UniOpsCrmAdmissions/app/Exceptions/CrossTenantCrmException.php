<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Exceptions;

use Illuminate\Http\JsonResponse;

class CrossTenantCrmException extends CrmAdmissionsException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'CROSS_TENANT_FORBIDDEN',
            'message' => $this->getMessage(),
        ], 403);
    }
}
