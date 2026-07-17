<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Infrastructure\Database;
use PDO;

final class ContactRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        // Reconnect if MySQL closed the idle connection during long AI/mail work.
        $pdo = Database::ensureAlive();

        $stmt = $pdo->prepare(
            'INSERT INTO contacts
            (name, phone, email, comment, sentiment, category, suggested_reply, ai_available, email_sent, ip)
            VALUES
            (:name, :phone, :email, :comment, :sentiment, :category, :suggested_reply, :ai_available, :email_sent, :ip)'
        );

        $stmt->execute([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'comment' => $data['comment'],
            'sentiment' => $data['sentiment'],
            'category' => $data['category'],
            'suggested_reply' => $data['suggested_reply'],
            'ai_available' => $data['ai_available'] ? 1 : 0,
            'email_sent' => $data['email_sent'] ? 1 : 0,
            'ip' => $data['ip'],
        ]);

        return (int) $pdo->lastInsertId();
    }
}
