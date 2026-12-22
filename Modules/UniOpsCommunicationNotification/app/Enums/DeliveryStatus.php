<?php

namespace Modules\UniOpsCommunicationNotification\Enums;

enum DeliveryStatus: string
{
    case QUEUED = 'queued';
    case SENDING = 'sending';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';
    case BOUNCED = 'bounced';
    case CANCELLED = 'cancelled';
    case SUPPRESSED = 'suppressed';

    public function isFinal(): bool
    {
        return in_array($this, [
            self::DELIVERED,
            self::FAILED,
            self::BOUNCED,
            self::CANCELLED,
            self::SUPPRESSED,
        ], true);
    }
}
