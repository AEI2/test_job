<?php

declare(strict_types=1);

namespace App\Infrastructure;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    /** @var array{host:string,name:string,user:string,password:string,charset:string}|null */
    private static ?array $config = null;

    /**
     * @param array{host:string,name:string,user:string,password:string,charset:string} $config
     */
    public static function connection(array $config): PDO
    {
        self::$config = $config;

        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['name'],
            $config['charset']
        );

        try {
            self::$pdo = new PDO($dsn, $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        return self::$pdo;
    }

    /**
     * Ping the live connection; reconnect if MySQL closed it (e.g. wait_timeout).
     */
    public static function ensureAlive(): PDO
    {
        if (self::$config === null) {
            throw new RuntimeException('Database not configured');
        }

        if (self::$pdo instanceof PDO) {
            try {
                self::$pdo->query('SELECT 1');

                return self::$pdo;
            } catch (PDOException) {
                self::$pdo = null;
            }
        }

        return self::connection(self::$config);
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }
}
