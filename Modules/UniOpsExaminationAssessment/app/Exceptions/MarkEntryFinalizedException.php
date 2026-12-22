<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class MarkEntryFinalizedException extends RuntimeException
{
    public function __construct(string $message = 'Mark entry or course result has already been finalized.')
    {
        parent::__construct($message);
    }
}
