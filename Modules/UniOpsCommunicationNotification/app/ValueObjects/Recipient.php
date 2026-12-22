<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

use Modules\UniOpsCommunicationNotification\Contracts\RecipientContract;

class Recipient implements RecipientContract
{
    public function __construct(
        public readonly ?string $recipientId = null,
        public readonly string $recipientType = 'user',
        public readonly ?string $email = null,
        public readonly ?string $phone = null,
        public readonly ?string $pushToken = null,
        public readonly ?int $userId = null,
        public readonly string $preferredLocale = 'en',
        public readonly array $metadata = []
    ) {}

    public static function fromUser(object $user, ?string $phone = null, ?string $pushToken = null): self
    {
        return new self(
            recipientId: (string) ($user->id ?? ''),
            recipientType: 'user',
            email: $user->email ?? null,
            phone: $phone ?? ($user->phone ?? null),
            pushToken: $pushToken,
            userId: isset($user->id) ? (int) $user->id : null,
            preferredLocale: $user->locale ?? 'en'
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            recipientId: isset($data['recipient_id']) ? (string) $data['recipient_id'] : ($data['id'] ?? null),
            recipientType: $data['recipient_type'] ?? ($data['type'] ?? 'user'),
            email: $data['recipient_email'] ?? ($data['email'] ?? null),
            phone: $data['recipient_phone'] ?? ($data['phone'] ?? null),
            pushToken: $data['recipient_push_token'] ?? ($data['push_token'] ?? null),
            userId: isset($data['user_id']) ? (int) $data['user_id'] : null,
            preferredLocale: $data['locale'] ?? ($data['preferred_locale'] ?? 'en'),
            metadata: $data['metadata'] ?? []
        );
    }

    public function getRecipientId(): ?string
    {
        return $this->recipientId;
    }

    public function getRecipientType(): string
    {
        return $this->recipientType;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getPushToken(): ?string
    {
        return $this->pushToken;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getPreferredLocale(): string
    {
        return $this->preferredLocale;
    }

    public function toRecipientArray(): array
    {
        return [
            'recipient_id' => $this->recipientId,
            'recipient_type' => $this->recipientType,
            'recipient_email' => $this->email,
            'recipient_phone' => $this->phone,
            'recipient_push_token' => $this->pushToken,
            'user_id' => $this->userId,
            'locale' => $this->preferredLocale,
            'metadata' => $this->metadata,
        ];
    }
}
