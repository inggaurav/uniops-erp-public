<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

use DateTimeInterface;
use Modules\UniOpsCommunicationNotification\ValueObjects\BatchDispatchResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\DispatchResult;

interface CommunicationDispatcherInterface
{
    public function send(
        string $templateKey,
        RecipientContract|array $recipient,
        array $mergeData = [],
        array $channels = [],
        ?string $idempotencyKey = null,
        bool $isMandatory = false,
        ?DateTimeInterface $scheduledAt = null,
        ?int $organizationId = null,
        ?int $workspaceId = null,
        bool $queue = true
    ): DispatchResult;

    public function sendMany(
        string $templateKey,
        iterable $recipients,
        array $mergeData = [],
        array $channels = [],
        ?string $batchKey = null,
        bool $isMandatory = false,
        ?DateTimeInterface $scheduledAt = null,
        ?int $organizationId = null,
        ?int $workspaceId = null
    ): BatchDispatchResult;
}
