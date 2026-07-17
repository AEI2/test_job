<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

class HttpException extends Exception
{
    /** @param array<string, mixed>|list<mixed> $details */
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly array $details = [],
        private readonly string $errorCode = 'error'
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** @return array<string, mixed>|list<mixed> */
    public function getDetails(): array
    {
        return $this->details;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
