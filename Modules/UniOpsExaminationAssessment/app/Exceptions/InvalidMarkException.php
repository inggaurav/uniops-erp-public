<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use InvalidArgumentException;

class InvalidMarkException extends InvalidArgumentException
{
    public function __construct(string $message = 'Invalid assessment mark value.')
    {
        parent::__construct($message);
    }
}
