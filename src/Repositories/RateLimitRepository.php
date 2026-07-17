<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Exceptions\RateLimitException;
use PDO;

final class RateLimitRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $maxHits,
        private readonly int $windowSeconds
    ) {
    }

    public function hitOrFail(string $ip): void
    {
        $now = time();
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare('SELECT window_start, hits FROM rate_limits WHERE ip = :ip FOR UPDATE');
            $stmt->execute(['ip' => $ip]);
            $row = $stmt->fetch();

            if ($row === false) {
                $insert = $this->pdo->prepare(
                    'INSERT INTO rate_limits (ip, window_start, hits) VALUES (:ip, :window_start, 1)'
                );
                $insert->execute(['ip' => $ip, 'window_start' => $now]);
                $this->pdo->commit();
                return;
            }

            $windowStart = (int) $row['window_start'];
            $hits = (int) $row['hits'];

            if (($now - $windowStart) >= $this->windowSeconds) {
                $update = $this->pdo->prepare(
                    'UPDATE rate_limits SET window_start = :window_start, hits = 1 WHERE ip = :ip'
                );
                $update->execute(['window_start' => $now, 'ip' => $ip]);
                $this->pdo->commit();
                return;
            }

            if ($hits >= $this->maxHits) {
                $this->pdo->commit();
                throw new RateLimitException();
            }

            $update = $this->pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE ip = :ip');
            $update->execute(['ip' => $ip]);
            $this->pdo->commit();
        } catch (RateLimitException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
