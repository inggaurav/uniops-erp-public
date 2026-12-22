<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum DeliveryMode: string
{
    case IN_PERSON = 'IN_PERSON';
    case ONLINE = 'ONLINE';
    case HYBRID = 'HYBRID';
}
