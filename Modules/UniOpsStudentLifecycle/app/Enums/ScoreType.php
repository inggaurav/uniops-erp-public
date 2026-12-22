<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum ScoreType: string
{
    case JEE = 'JEE';
    case NEET = 'NEET';
    case CAT = 'CAT';
    case CUET = 'CUET';
    case GATE = 'GATE';
    case INSTITUTIONAL = 'INSTITUTIONAL';
    case MERIT = 'MERIT';
    case OTHER = 'OTHER';
}
