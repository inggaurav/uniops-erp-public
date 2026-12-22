<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Exceptions;

use RuntimeException;
use Throwable;

class TimetableConflictException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $conflicts
     */
    public function __construct(
        string $message = 'Timetable scheduling conflict detected.',
        protected array $conflicts = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getConflicts(): array
    {
        return $this->conflicts;
    }
}
