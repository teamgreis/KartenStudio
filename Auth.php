<?php

declare(strict_types=1);

final class Auth
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array{id: int, username: string, role: string}
     */
    public function createInitialAdmin(string $username, string $password): array
    {
        if (!Database::isSetupRequired($this->pdo)) {
            throw new \RuntimeException('Die Ersteinrichtung ist bereits abgeschlossen.');
        }

        $cleanName = $this->validateUsername($username);
        $this->validatePassword($password);

        $this->pdo->beginTransaction();
        try {
            $adminCount = (int) ($this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);
            if ($adminCount > 0) {
                throw new \RuntimeException('Es existiert bereits ein Administrator.');
            }

            $hash = $this->hashPassword($password);
            $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

            $stmt = $this->pdo->prepare(
                'INSERT INTO users (username, password_hash, role, created_at) VALUES (:username, :hash, \'admin\', :created_at)'
            );
            $stmt->execute([
                ':username'   => $cleanName,
                ':hash'       => $hash,
                ':created_at' => $now,
            ]);

            $userId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->loginSession($userId, $cleanName, 'admin');

        return ['id' => $userId, 'username' => $cleanName, 'role' => 'admin'];
    }

    /**
     * @return array{id: int, username: string, role: string}
     */
    public function register(string $username, string $password): array
    {
        $cleanName = $this->validateUsername($username);
        $this->validatePassword($password);

        $check = $this->pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $check->execute([':username' => $cleanName]);
        if ($check->fetch() !== false) {
            throw new \InvalidArgumentException('Dieser Benutzername ist bereits vergeben.');
        }

        $configuredAdmin = trim((string) (getenv('ADMIN_USERNAME') ?: ''));
        $adminCount = (int) ($this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);

        $role = 'user';
        if ($configuredAdmin !== '' && strcasecmp($cleanName, $configuredAdmin) === 0) {
            $role = 'admin';
        } elseif ($adminCount === 0 && !is_file(Database::lockFilePath())) {
            $role = 'admin';
        }

        $hash = $this->hashPassword($password);
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, role, created_at) VALUES (:username, :hash, :role, :created_at)'
        );
        $stmt->execute([
            ':username'   => $cleanName,
            ':hash'       => $hash,
            ':role'       => $role,
            ':created_at' => $now,
        ]);

        $userId = (int) $this->pdo->lastInsertId();
        $this->loginSession($userId, $cleanName, $role);

        return ['id' => $userId, 'username' => $cleanName, 'role' => $role];
    }

    /**
     * @return array{id: int, username: string, role: string}
     */
    public function login(string $username, string $password): array
    {
        $cleanName = trim($username);
        $stmt = $this->pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $cleanName]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
            throw new \InvalidArgumentException('Benutzername oder Passwort ist falsch.');
        }

        $userId = (int) $user['id'];
        $name = (string) $user['username'];
        $role = ((string) ($user['role'] ?? 'user')) === 'admin' ? 'admin' : 'user';
        $this->loginSession($userId, $name, $role);

        return ['id' => $userId, 'username' => $name, 'role' => $role];
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * @return array{id: int, username: string, role: string}|null
     */
    public function currentUser(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? null;

        if (!is_int($id) || $id <= 0 || !is_string($username) || $username === '') {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $role = ((string) ($row['role'] ?? 'user')) === 'admin' ? 'admin' : 'user';
        $_SESSION['role'] = $role;

        return [
            'id'       => (int) $row['id'],
            'username' => (string) $row['username'],
            'role'     => $role,
        ];
    }

    public function isAdmin(?array $user): bool
    {
        return is_array($user) && (($user['role'] ?? '') === 'admin');
    }

    private function validateUsername(string $username): string
    {
        $cleanName = trim($username);
        if (!preg_match('/^[A-Za-z0-9_-]{3,32}$/', $cleanName)) {
            throw new \InvalidArgumentException('Benutzername: 3–32 Zeichen (Buchstaben, Zahlen, _, -).');
        }
        return $cleanName;
    }

    private function validatePassword(string $password): void
    {
        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new \InvalidArgumentException('Passwort muss 8 bis 128 Zeichen lang sein.');
        }
    }

    private function hashPassword(string $password): string
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new \RuntimeException('Passwort-Hashing fehlgeschlagen.');
        }
        return $hash;
    }

    private function loginSession(int $userId, string $username, string $role): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $username;
        $_SESSION['role'] = $role;
    }
}