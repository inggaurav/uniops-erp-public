<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;

interface CommunicationChannelInterface
{
    public function channelName(): string;

    public function send(CommDelivery $delivery, RenderedMessage $rendered): DeliveryResult;
}
