<?php

namespace Modules\UniOpsCurriculumRegulation\Enums;

enum CourseType: string
{
    case CORE = 'core';
    case PROGRAM_CORE = 'program_core';
    case PROGRAM_ELECTIVE = 'program_elective';
    case OPEN_ELECTIVE = 'open_elective';
    case UNIVERSITY_CORE = 'university_core';
    case ABILITY_ENHANCEMENT = 'ability_enhancement';
    case SKILL_ENHANCEMENT = 'skill_enhancement';
    case LAB = 'lab';
    case PROJECT = 'project';
    case INTERNSHIP = 'internship';
    case SEMINAR = 'seminar';
    case AUDIT = 'audit';
    case NON_CREDIT = 'non_credit';
}
