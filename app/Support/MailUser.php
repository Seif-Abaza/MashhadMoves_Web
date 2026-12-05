<?php

namespace App\Support;

final class MailUser
{
    public const TYPE_ADMIN = 'admin';
    public const TYPE_PRODUCER = 'producer';
    public const TYPE_USER = 'user';

    public function __construct(
        private readonly string $type,
        private readonly int $id
    ) {
    }

    public function type(): string
    {
        return $this->type;
    }

    public function id(): int
    {
        return $this->id;
    }

    public function is(string $type, int $id): bool
    {
        return $this->type === $type && $this->id === $id;
    }

    public function toArray(): array
    {
        return ['type' => $this->type, 'id' => $this->id];
    }
}
