<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class MetricsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM contacts')->fetchColumn();
        $aiFallback = (int) $this->pdo->query('SELECT COUNT(*) FROM contacts WHERE ai_available = 0')->fetchColumn();
        $emailFailed = (int) $this->pdo->query('SELECT COUNT(*) FROM contacts WHERE email_sent = 0')->fetchColumn();

        $byCategory = $this->pdo->query(
            'SELECT category, COUNT(*) AS cnt FROM contacts GROUP BY category ORDER BY cnt DESC'
        )->fetchAll();

        $bySentiment = $this->pdo->query(
            'SELECT sentiment, COUNT(*) AS cnt FROM contacts GROUP BY sentiment ORDER BY cnt DESC'
        )->fetchAll();

        $requestsToday = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM request_logs WHERE created_at >= CURDATE()'
        )->fetchColumn();

        $errorsToday = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM error_logs WHERE created_at >= CURDATE()'
        )->fetchColumn();

        return [
            'contactsTotal' => $total,
            'aiFallbackCount' => $aiFallback,
            'emailFailedCount' => $emailFailed,
            'byCategory' => $this->mapCounts($byCategory, 'category'),
            'bySentiment' => $this->mapCounts($bySentiment, 'sentiment'),
            'requestsToday' => $requestsToday,
            'errorsToday' => $errorsToday,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    private function mapCounts(array $rows, string $key): array
    {
        $out = [];
        foreach ($rows as $row) {
            $label = (string) ($row[$key] ?? 'unknown');
            $out[$label === '' ? 'unknown' : $label] = (int) $row['cnt'];
        }

        return $out;
    }
}
