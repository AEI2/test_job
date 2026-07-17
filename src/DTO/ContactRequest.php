<?php

declare(strict_types=1);

namespace App\DTO;

final class ContactRequest
{
    public function __construct(
        public readonly string $name,
        public readonly string $phone,
        public readonly string $email,
        public readonly string $comment,
        public readonly string $ip = ''
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $ip = ''): self
    {
        return new self(
            name: trim((string) ($data['name'] ?? '')),
            phone: trim((string) ($data['phone'] ?? '')),
            email: trim((string) ($data['email'] ?? '')),
            comment: trim((string) ($data['comment'] ?? '')),
            ip: $ip
        );
    }
}
