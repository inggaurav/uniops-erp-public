<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum PrerequisiteType: string
{
    case PREREQUISITE = 'prerequisite';
    case COREQUISITE = 'corequisite';
    case RECOMMENDED = 'recommended';
}
