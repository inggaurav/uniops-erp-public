<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum RegulationStatus: string
{
    case DRAFT = 'draft';
    case APPROVED = 'approved';
    case ACTIVE = 'active';
    case SUPERSEDED = 'superseded';
    case RETIRED = 'retired';
}
