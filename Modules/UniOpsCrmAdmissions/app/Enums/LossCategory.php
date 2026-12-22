<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Enums;

enum LossCategory: string
{
    case ACADEMIC_INELIGIBILITY = 'ACADEMIC_INELIGIBILITY';
    case FEE_CONCERN = 'FEE_CONCERN';
    case OFFER_DECLINED = 'OFFER_DECLINED';
    case DISTANCE_LOCATION = 'DISTANCE_LOCATION';
    case PERSONAL_REASON = 'PERSONAL_REASON';
    case COMPETITOR_CHOSEN = 'COMPETITOR_CHOSEN';
    case NON_RESPONSIVE = 'NON_RESPONSIVE';
    case OTHER = 'OTHER';
}
