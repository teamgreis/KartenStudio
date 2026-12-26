<?php

declare(strict_types=1);

final class Auth
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array{id: int, username: string, email: string, role: string}
     */
    public function createInitialAdmin(string $username, string $email, string $password): array
    {
        if (!Database::isSetupRequired($this->pdo)) {
            throw new \RuntimeException('Die Ersteinrichtung ist bereits abgeschlossen.');
        }

        $cleanName = $this->validateUsername($username);
        $cleanEmail = $this->validateAndNormalizeEmail($email);
        $this->validatePassword($password);

        $this->assertEmailAvailable($cleanEmail);

        $this->pdo->beginTransaction();
        try {
            $adminCount = (int) ($this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);
            if ($adminCount > 0) {
                throw new \RuntimeException('Es existiert bereits ein Administrator.');
            }

            $hash = $this->hashPassword($password);
            $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

            $stmt = $this->pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role, created_at)
                 VALUES (:username, :email, :hash, \'admin\', :created_at)'
            );
            $stmt->execute([
                ':username'   => $cleanName,
                ':email'      => $cleanEmail,
                ':hash'       => $hash,
                ':created_at' => $now,
            ]);

            $userId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                throw new \InvalidArgumentException('Benutzername oder E-Mail-Adresse ist bereits vergeben.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->loginSession($userId, $cleanName, $cleanEmail, 'admin');

        return ['id' => $userId, 'username' => $cleanName, 'email' => $cleanEmail, 'role' => 'admin'];
    }

    /**
     * @return array{id: int, username: string, email: string, role: string}
     */
    public function register(string $username, string $email, string $password): array
    {
        $cleanName = $this->validateUsername($username);
        $cleanEmail = $this->validateAndNormalizeEmail($email);
        $this->validatePassword($password);

        $checkUser = $this->pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $checkUser->execute([':username' => $cleanName]);
        if ($checkUser->fetch() !== false) {
            throw new \InvalidArgumentException('Dieser Benutzername ist bereits vergeben.');
        }

        $this->assertEmailAvailable($cleanEmail);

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

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role, created_at)
                 VALUES (:username, :email, :hash, :role, :created_at)'
            );
            $stmt->execute([
                ':username'   => $cleanName,
                ':email'      => $cleanEmail,
                ':hash'       => $hash,
                ':role'       => $role,
                ':created_at' => $now,
            ]);
        } catch (\PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                throw new \InvalidArgumentException('Diese E-Mail-Adresse oder der Benutzername ist bereits registriert.');
            }
            throw $e;
        }

        $userId = (int) $this->pdo->lastInsertId();
        $this->loginSession($userId, $cleanName, $cleanEmail, $role);

        return ['id' => $userId, 'username' => $cleanName, 'email' => $cleanEmail, 'role' => $role];
    }

    /**
     * @return array{id: int, username: string, email: string, role: string}
     */
    public function login(string $loginIdentifier, string $password): array
    {
        $cleanLogin = trim($loginIdentifier);
        if ($cleanLogin === '') {
            throw new \InvalidArgumentException('Bitte Benutzername oder E-Mail eingeben.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, password_hash, role
             FROM users
             WHERE username = :username OR LOWER(email) = LOWER(:email)
             LIMIT 1'
        );
        $stmt->execute([
            ':username' => $cleanLogin,
            ':email'    => $cleanLogin,
        ]);
        $user = $stmt->fetch();

        if ($user === false || !password_verify($password, (string) $user['password_hash'])) {
            throw new \InvalidArgumentException('Zugangsdaten sind falsch.');
        }

        $userId = (int) $user['id'];
        $name = (string) $user['username'];
        $email = (string) ($user['email'] ?? '');
        $role = ((string) ($user['role'] ?? 'user')) === 'admin' ? 'admin' : 'user';
        $this->loginSession($userId, $name, $email, $role);

        return ['id' => $userId, 'username' => $name, 'email' => $email, 'role' => $role];
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * @return array{id: int, username: string, email: string, role: string}|null
     */
    public function currentUser(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? null;

        if (!is_int($id) || $id <= 0 || !is_string($username) || $username === '') {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT id, username, email, role FROM users WHERE id = :id LIMIT 1');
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
            'email'    => (string) ($row['email'] ?? ''),
            'role'     => $role,
        ];
    }

    public function isAdmin(?array $user): bool
    {
        return is_array($user) && (($user['role'] ?? '') === 'admin');
    }

    private function assertEmailAvailable(string $normalizedEmail): void
    {
        $checkEmail = $this->pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $checkEmail->execute([':email' => $normalizedEmail]);
        if ($checkEmail->fetch() !== false) {
            throw new \InvalidArgumentException('Diese E-Mail-Adresse wird bereits verwendet.');
        }
    }

    private function validateAndNormalizeEmail(string $email): string
    {
        $clean = strtolower(trim($email));
        if ($clean === '' || strlen($clean) > 160 || filter_var($clean, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Bitte eine gültige E-Mail-Adresse angeben.');
        }
        return $clean;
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

    private function loginSession(int $userId, string $username, string $email, string $role): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $username;
        $_SESSION['email'] = $email;
        $_SESSION['role'] = $role;
    }
}