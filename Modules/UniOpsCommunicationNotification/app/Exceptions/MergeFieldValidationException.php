<?php

namespace Modules\UniOpsCommunicationNotification\Exceptions;

use RuntimeException;

class MergeFieldValidationException extends RuntimeException
{
    /**
     * @param  array<string>  $missingFields
     */
    public function __construct(
        string $message,
        public readonly array $missingFields = [],
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
