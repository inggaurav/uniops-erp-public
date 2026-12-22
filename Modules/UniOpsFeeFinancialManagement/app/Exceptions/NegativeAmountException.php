<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class NegativeAmountException extends Exception
{
    public function __construct(string $message = 'Amount must be strictly positive.', int $code = 422, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public function render($request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], 422);
    }
}
