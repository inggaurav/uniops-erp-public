<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum ApplicationStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case DOCUMENT_PENDING = 'DOCUMENT_PENDING';
    case ELIGIBLE = 'ELIGIBLE';
    case INELIGIBLE = 'INELIGIBLE';
    case SHORTLISTED = 'SHORTLISTED';
    case OFFERED = 'OFFERED';
    case WAITLISTED = 'WAITLISTED';
    case REJECTED = 'REJECTED';
    case WITHDRAWN = 'WITHDRAWN';
    case ACCEPTED = 'ACCEPTED';
    case CANCELLED = 'CANCELLED';
    case CONVERTED_TO_STUDENT = 'CONVERTED_TO_STUDENT';
}
