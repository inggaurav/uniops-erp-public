<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Exceptions;

use RuntimeException;

class CrossTenantExamException extends RuntimeException
{
    public function __construct(string $message = 'Cross-tenant or cross-campus examination operations are strictly forbidden.')
    {
        parent::__construct($message);
    }
}
