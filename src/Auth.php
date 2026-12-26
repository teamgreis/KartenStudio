<?php

declare(strict_types=1);

final class Auth
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array{id: int, username: string}
     */
    public function register(string $username, string $password): array
    {
        $cleanName = trim($username);
        if (!preg_match('/^[A-Za-z0-9_-]{3,32}$/', $cleanName)) {
            throw new \InvalidArgumentException('Benutzername: 3–32 Zeichen (Buchstaben, Zahlen, _, -).');
        }

        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new \InvalidArgumentException('Passwort muss 8 bis 128 Zeichen lang sein.');
        }

        $check = $this->pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $check->execute([':username' => $cleanName]);
        if ($check->fetch() !== false) {
            throw new \InvalidArgumentException('Dieser Benutzername ist bereits vergeben.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new \RuntimeException('Passwort-Hashing fehlgeschlagen.');
        }

        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, created_at) VALUES (:username, :hash, :created_at)'
        );
        $stmt->execute([
            ':username'   => $cleanName,
            ':hash'       => $hash,
            ':created_at' => $now,
        ]);

        $userId = (int) $this->pdo->lastInsertId();
        $this->loginSession($userId, $cleanName);

        return ['id' => $userId, 'username' => $cleanName];
    }

    /**
     * @return array{id: int, username: string}
     */
    public function login(string $username, string $password): array
    {
        $cleanName = trim($username);
        $stmt = $this->pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $cleanName]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
            throw new \InvalidArgumentException('Benutzername oder Passwort ist falsch.');
        }

        $userId = (int) $user['id'];
        $name = (string) $user['username'];
        $this->loginSession($userId, $name);

        return ['id' => $userId, 'username' => $name];
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * @return array{id: int, username: string}|null
     */
    public function currentUser(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? null;

        if (!is_int($id) || $id <= 0 || !is_string($username) || $username === '') {
            return null;
        }

        return ['id' => $id, 'username' => $username];
    }

    private function loginSession(int $userId, string $username): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $username;
    }
}