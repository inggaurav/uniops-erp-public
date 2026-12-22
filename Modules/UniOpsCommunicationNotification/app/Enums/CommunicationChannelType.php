<?php

namespace Modules\UniOpsCommunicationNotification\Enums;

enum CommunicationChannelType: string
{
    case EMAIL = 'email';
    case SMS = 'sms';
    case IN_APP = 'in_app';
    case PUSH = 'push';
    case WHATSAPP = 'whatsapp';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
