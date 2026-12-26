<?php

declare(strict_types=1);

final class CardStore
{
    private \PDO $pdo;

    public function __construct(string $dbPath)
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->pdo = new \PDO('sqlite:' . $dbPath, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS cards (
                id TEXT PRIMARY KEY,
                occasion TEXT NOT NULL,
                recipient TEXT NOT NULL,
                sender TEXT NOT NULL,
                message TEXT NOT NULL,
                gift_code TEXT NOT NULL,
                expires_at TEXT,
                delete_pin_hash TEXT,
                created_at TEXT NOT NULL
            )'
        );

        $this->ensureColumns();
    }

    private function ensureColumns(): void
    {
        $columns = $this->pdo->query('PRAGMA table_info(cards)')->fetchAll();
        $existing = [];
        foreach ($columns as $col) {
            if (is_string($col['name'] ?? null)) {
                $existing[$col['name']] = true;
            }
        }

        if (!isset($existing['expires_at'])) {
            $this->pdo->exec('ALTER TABLE cards ADD COLUMN expires_at TEXT');
        }
        if (!isset($existing['delete_pin_hash'])) {
            $this->pdo->exec('ALTER TABLE cards ADD COLUMN delete_pin_hash TEXT');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $allowedOccasions = ['greeting', 'christmas', 'birthday', 'gift'];
        $occasion = is_string($input['occasion'] ?? null) && in_array($input['occasion'], $allowedOccasions, true)
            ? $input['occasion']
            : 'greeting';

        $recipient = $this->cleanText($input['recipient'] ?? '', 80);
        $sender    = $this->cleanText($input['sender'] ?? '', 80);
        $message   = $this->cleanText($input['message'] ?? '', 600);
        $giftCode  = $this->cleanText($input['gift_code'] ?? '', 40);
        $expiresAt = $this->cleanDate($input['expires_at'] ?? null);
        $pinHash   = $this->cleanPinHash($input['delete_pin'] ?? null);

        if ($recipient === '' || $message === '') {
            throw new \InvalidArgumentException('Empfänger und Nachricht dürfen nicht leer sein.');
        }

        $id = bin2hex(random_bytes(5));
        $createdAt = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);

        $stmt = $this->pdo->prepare(
            'INSERT INTO cards (id, occasion, recipient, sender, message, gift_code, expires_at, delete_pin_hash, created_at)
             VALUES (:id, :occasion, :recipient, :sender, :message, :gift_code, :expires_at, :delete_pin_hash, :created_at)'
        );

        $stmt->execute([
            ':id'              => $id,
            ':occasion'        => $occasion,
            ':recipient'       => $recipient,
            ':sender'          => $sender,
            ':message'         => $message,
            ':gift_code'       => $giftCode,
            ':expires_at'      => $expiresAt,
            ':delete_pin_hash' => $pinHash,
            ':created_at'      => $createdAt,
        ]);

        return [
            'id'              => $id,
            'occasion'        => $occasion,
            'recipient'       => $recipient,
            'sender'          => $sender,
            'message'         => $message,
            'gift_code'       => $giftCode,
            'expires_at'      => $expiresAt,
            'has_delete_pin'  => $pinHash !== null,
            'created_at'      => $createdAt,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $id)) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, occasion, recipient, sender, message, gift_code, expires_at, delete_pin_hash, created_at
             FROM cards
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $hasPin = is_string($row['delete_pin_hash'] ?? null) && $row['delete_pin_hash'] !== '';
        unset($row['delete_pin_hash']);
        $row['has_delete_pin'] = $hasPin;

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 12): array
    {
        $limit = clamp($limit, min: 1, max: 50);
        $stmt = $this->pdo->prepare(
            'SELECT id, occasion, recipient, sender, expires_at, delete_pin_hash, created_at
             FROM cards
             ORDER BY created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $hasPin = is_string($row['delete_pin_hash'] ?? null) && $row['delete_pin_hash'] !== '';
            unset($row['delete_pin_hash']);
            $row['has_delete_pin'] = $hasPin;
        }
        unset($row);

        return $rows;
    }

    public function delete(string $id, ?string $pin): bool
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $id)) {
            return false;
        }

        $stmt = $this->pdo->prepare('SELECT delete_pin_hash FROM cards WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return false;
        }

        $storedHash = $row['delete_pin_hash'] ?? null;
        if (is_string($storedHash) && $storedHash !== '') {
            if (!is_string($pin) || $pin === '' || !password_verify($pin, $storedHash)) {
                throw new \InvalidArgumentException('Falscher oder fehlender Lösch-PIN.');
            }
        }

        $del = $this->pdo->prepare('DELETE FROM cards WHERE id = :id');
        $del->execute([':id' => $id]);

        return $del->rowCount() > 0;
    }

    private function cleanText(mixed $value, int $maxLength): string
    {
        if (!is_string($value)) {
            return '';
        }
        $maxLength = clamp($maxLength, min: 1, max: 2000);
        $trimmed = trim($value);
        return mb_substr($trimmed, 0, $maxLength);
    }

    private function cleanDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            throw new \InvalidArgumentException('Ablaufdatum bitte als JJJJ-MM-TT angeben.');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($date === false || $date->format('Y-m-d') !== $trimmed) {
            throw new \InvalidArgumentException('Ungültiges Ablaufdatum.');
        }

        return $trimmed;
    }

    private function cleanPinHash(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9_-]{4,20}$/', $trimmed)) {
            throw new \InvalidArgumentException('Lösch-PIN bitte mit 4 bis 20 Zeichen (Buchstaben, Zahlen, - oder _) angeben.');
        }

        $hash = password_hash($trimmed, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new \RuntimeException('PIN konnte nicht gehasht werden.');
        }

        return $hash;
    }
}