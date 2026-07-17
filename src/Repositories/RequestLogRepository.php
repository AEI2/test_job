<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class RequestLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function log(string $method, string $path, ?string $ip, int $statusCode, int $durationMs): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO request_logs (method, path, ip, status_code, duration_ms)
             VALUES (:method, :path, :ip, :status_code, :duration_ms)'
        );

        $stmt->execute([
            'method' => $method,
            'path' => mb_substr($path, 0, 255),
            'ip' => $ip,
            'status_code' => $statusCode,
            'duration_ms' => max(0, $durationMs),
        ]);
    }
}
