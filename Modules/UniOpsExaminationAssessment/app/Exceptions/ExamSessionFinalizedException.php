<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class ExamSessionFinalizedException extends RuntimeException
{
    public function __construct(string $message = 'Exam session is finalized; direct mutations are strictly blocked.')
    {
        parent::__construct($message);
    }
}
