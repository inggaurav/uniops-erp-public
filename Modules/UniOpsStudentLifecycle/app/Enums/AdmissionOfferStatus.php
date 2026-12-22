<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum AdmissionOfferStatus: string
{
    case ISSUED = 'ISSUED';
    case ACCEPTED = 'ACCEPTED';
    case DECLINED = 'DECLINED';
    case EXPIRED = 'EXPIRED';
    case CANCELLED = 'CANCELLED';
}
