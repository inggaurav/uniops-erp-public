<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum AwardType: string
{
    case BACHELOR = 'bachelor';
    case MASTER = 'master';
    case DOCTORATE = 'doctorate';
    case DIPLOMA = 'diploma';
    case CERTIFICATE = 'certificate';
    case POSTGRADUATE_DIPLOMA = 'postgraduate_diploma';
}
