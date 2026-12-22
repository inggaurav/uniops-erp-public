<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum ProgramLevel: string
{
    case UNDERGRADUATE = 'undergraduate';
    case POSTGRADUATE = 'postgraduate';
    case DOCTORAL = 'doctoral';
    case DIPLOMA = 'diploma';
    case CERTIFICATE = 'certificate';
}
