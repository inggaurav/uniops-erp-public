<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum GradeResultType: string
{
    case PASS = 'pass';
    case FAIL = 'fail';
    case AUDIT = 'audit';
    case INCOMPLETE = 'incomplete';
    case WITHDRAWN = 'withdrawn';
}
