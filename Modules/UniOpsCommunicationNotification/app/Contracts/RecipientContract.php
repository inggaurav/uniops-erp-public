<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

interface RecipientContract
{
    public function getRecipientId(): ?string;

    public function getRecipientType(): string;

    public function getEmail(): ?string;

    public function getPhone(): ?string;

    public function getPushToken(): ?string;

    public function getUserId(): ?int;

    public function getPreferredLocale(): string;

    public function toRecipientArray(): array;
}
