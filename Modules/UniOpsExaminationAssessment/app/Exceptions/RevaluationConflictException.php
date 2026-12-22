<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class RevaluationConflictException extends RuntimeException
{
    public function __construct(string $message = 'Revaluation request cannot be processed due to state conflict.')
    {
        parent::__construct($message);
    }
}
