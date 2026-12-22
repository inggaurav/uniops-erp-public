<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class FeeLifecycleException extends Exception
{
    public function __construct(string $message = 'Invalid fee lifecycle transition.', int $code = 409, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public function render($request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], 409);
    }
}
