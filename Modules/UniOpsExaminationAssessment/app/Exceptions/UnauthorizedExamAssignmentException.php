<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class UnauthorizedExamAssignmentException extends RuntimeException
{
    public function __construct(string $message = 'User is not authorized or assigned to evaluate this course examination.')
    {
        parent::__construct($message);
    }
}
