<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class DuplicateExamRegistrationException extends RuntimeException
{
    public function __construct(string $message = 'Student is already registered for this course examination attempt.')
    {
        parent::__construct($message);
    }
}
