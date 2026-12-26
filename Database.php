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

        $dbPath = self::resolveDbPath();
        $dir = dirname($dbPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Datenbank-Verzeichnis konnte nicht erstellt werden.');
        }

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::ATTR_TIMEOUT => 5,
        ];

        $pdo = new \PDO('sqlite:' . $dbPath, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        try {
            $pdo->exec('PRAGMA journal_mode = WAL');
        } catch (\PDOException) {
            // Falls WAL im Dateisystem nicht unterstützt wird, im Standard-Journal weiterlaufen
        }

        self::ensureSchema($pdo);
        self::$instance = $pdo;

        return $pdo;
    }

    public static function resolveDbPath(): string
    {
        $envPath = getenv('SQLITE_PATH');
        if (is_string($envPath) && trim($envPath) !== '') {
            return trim($envPath);
        }

        return __DIR__ . '/data/kartenstudio.sqlite';
    }

    public static function lockFilePath(): string
    {
        return dirname(self::resolveDbPath()) . '/installed.lock';
    }

    public static function isSetupRequired(\PDO $pdo): bool
    {
        if (is_file(self::lockFilePath())) {
            return false;
        }

        $adminCount = (int) ($pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);
        return $adminCount === 0;
    }

    public static function ensureSchema(\PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'user\',
                created_at TEXT NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cards (
                id TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL,
                occasion TEXT NOT NULL,
                theme TEXT NOT NULL DEFAULT \'auto\',
                recipient TEXT NOT NULL,
                sender TEXT NOT NULL,
                message TEXT NOT NULL,
                gift_code TEXT NOT NULL DEFAULT \'\',
                redeemed INTEGER NOT NULL DEFAULT 0,
                redeemed_at TEXT NULL,
                expires_at TEXT NULL,
                created_at TEXT NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )'
        );

        $cols = $pdo->query('PRAGMA table_info(users)')->fetchAll();
        $hasRole = false;
        foreach ($cols as $col) {
            if (($col['name'] ?? '') === 'role') {
                $hasRole = true;
                break;
            }
        }
        if (!$hasRole) {
            $pdo->exec('ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT \'user\'');
        }
    }
}