<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

final class ErrorLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO error_logs (level, message, context) VALUES (:level, :message, :context)'
            );
            $stmt->execute([
                'level' => $level,
                'message' => $message,
                'context' => $context === [] ? null : json_encode($context, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable) {
            // Never break the request because logging failed.
        }
    }
}
