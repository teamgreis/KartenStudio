<?php

declare(strict_types=1);

final class Database
{
    private static ?\PDO $instance = null;

    public static function connect(): \PDO
    {
        if (self::$instance instanceof \PDO) {
            return self::$instance;
        }

        $host = trim((string) (getenv('DB_HOST') ?: '127.0.0.1'));
        $port = trim((string) (getenv('DB_PORT') ?: '3306'));
        $name = trim((string) (getenv('DB_NAME') ?: 'karten_studio'));
        $user = trim((string) (getenv('DB_USER') ?: 'karten_user'));
        $pass = (string) (getenv('DB_PASS') ?: '');

        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new \InvalidArgumentException('Ungültiger Datenbankname in DB_NAME.');
        }

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port);
        $dbDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

        try {
            $adminPdo = new \PDO($serverDsn, $user, $pass, $options);
            $adminPdo->exec(
                sprintf(
                    'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                    $name
                )
            );
            $pdo = new \PDO($dbDsn, $user, $pass, $options);
        } catch (\PDOException) {
            // Fallback, falls der DB-Benutzer nur direkt auf die bestehende Datenbank zugreifen darf
            $pdo = new \PDO($dbDsn, $user, $pass, $options);
        }

        self::ensureSchema($pdo);
        self::$instance = $pdo;

        return $pdo;
    }

    public static function ensureSchema(\PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(32) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cards (
                id CHAR(10) PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                occasion VARCHAR(20) NOT NULL,
                theme VARCHAR(20) NOT NULL DEFAULT \'auto\',
                recipient VARCHAR(80) NOT NULL,
                sender VARCHAR(80) NOT NULL,
                message VARCHAR(600) NOT NULL,
                gift_code VARCHAR(40) NOT NULL DEFAULT \'\',
                redeemed TINYINT(1) NOT NULL DEFAULT 0,
                redeemed_at DATETIME NULL,
                expires_at DATE NULL,
                created_at DATETIME NOT NULL,
                CONSTRAINT fk_cards_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        self::ensureColumn($pdo, 'cards', 'redeemed', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER gift_code');
        self::ensureColumn($pdo, 'cards', 'redeemed_at', 'DATETIME NULL AFTER redeemed');
    }

    private static function ensureColumn(\PDO $pdo, string $table, string $column, string $definition): void
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS cnt
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table
               AND COLUMN_NAME = :column'
        );
        $stmt->execute([
            ':table'  => $table,
            ':column' => $column,
        ]);
        $row = $stmt->fetch();
        $exists = $row !== false && (int) ($row['cnt'] ?? 0) > 0;

        if (!$exists) {
            $pdo->exec(sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $column, $definition));
        }
    }
}