<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class ResultPublicationConflictException extends RuntimeException
{
    public function __construct(string $message = 'Result publication conflict or results already published.')
    {
        parent::__construct($message);
    }
}
