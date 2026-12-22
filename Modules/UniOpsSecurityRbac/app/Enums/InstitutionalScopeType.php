<?php

namespace Modules\UniOpsSecurityRbac\Enums;

enum InstitutionalScopeType: string
{
    case GLOBAL = 'GLOBAL';
    case UNIVERSITY = 'UNIVERSITY';
    case CAMPUS = 'CAMPUS';
    case FACULTY = 'FACULTY';
    case DEPARTMENT = 'DEPARTMENT';
    case PROGRAM = 'PROGRAM';

    /**
     * Get hierarchy rank (lower number = higher organizational authority).
     */
    public function rank(): int
    {
        return match ($this) {
            self::GLOBAL => 0,
            self::UNIVERSITY => 1,
            self::CAMPUS => 2,
            self::FACULTY => 3,
            self::DEPARTMENT => 4,
            self::PROGRAM => 5,
        };
    }
}
