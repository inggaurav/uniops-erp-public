<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class ExamEligibilityException extends RuntimeException
{
    public function __construct(string $message = 'Student does not meet examination eligibility criteria.')
    {
        parent::__construct($message);
    }
}
