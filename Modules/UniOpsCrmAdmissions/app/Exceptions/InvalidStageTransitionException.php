<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Exceptions;

use Illuminate\Http\JsonResponse;

class InvalidStageTransitionException extends CrmAdmissionsException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'INVALID_STAGE_TRANSITION',
            'message' => $this->getMessage(),
        ], 422);
    }
}
