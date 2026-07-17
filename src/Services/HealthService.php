<?php

declare(strict_types=1);

namespace App\Services;

use App\Infrastructure\Database;
use App\Repositories\MetricsRepository;
use Throwable;

final class HealthService
{
    /**
     * @param array{host:string,name:string,user:string,password:string,charset:string} $dbConfig
     */
    public function __construct(
        private readonly array $dbConfig,
        private readonly AiAnalysisService $ai,
        private readonly MetricsRepository $metrics
    ) {
    }

    /** @return array<string, mixed> */
    public function check(): array
    {
        $dbOk = false;
        $dbError = null;

        try {
            $pdo = Database::connection($this->dbConfig);
            $pdo->query('SELECT 1');
            $dbOk = true;
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        return [
            'status' => $dbOk ? 'ok' : 'degraded',
            'database' => [
                'ok' => $dbOk,
                'error' => $dbError,
            ],
            'ai' => [
                'provider' => $this->ai->provider(),
                'configured' => $this->ai->isConfigured(),
                'reachable' => $this->ai->ping(),
            ],
            'time' => gmdate('c'),
        ];
    }

    /** @return array<string, mixed> */
    public function metrics(): array
    {
        return $this->metrics->summary();
    }
}
