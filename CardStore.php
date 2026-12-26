<?php

declare(strict_types=1);

final class CardStore
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input, int $userId): array
    {
        $normalized = $this->normalizeCardInput($input);

        $id = bin2hex(random_bytes(5));
        $createdAt = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'INSERT INTO cards (id, user_id, occasion, theme, recipient, sender, message, gift_code, redeemed, redeemed_at, expires_at, created_at)
             VALUES (:id, :user_id, :occasion, :theme, :recipient, :sender, :message, :gift_code, :redeemed, :redeemed_at, :expires_at, :created_at)'
        );

        $stmt->execute([
            ':id'          => $id,
            ':user_id'     => $userId,
            ':occasion'    => $normalized['occasion'],
            ':theme'       => $normalized['theme'],
            ':recipient'   => $normalized['recipient'],
            ':sender'      => $normalized['sender'],
            ':message'     => $normalized['message'],
            ':gift_code'   => $normalized['gift_code'],
            ':redeemed'    => $normalized['redeemed'],
            ':redeemed_at' => $normalized['redeemed_at'],
            ':expires_at'  => $normalized['expires_at'],
            ':created_at'  => $createdAt,
        ]);

        return $this->find($id) ?? [
            'id'          => $id,
            'user_id'     => $userId,
            'occasion'    => $normalized['occasion'],
            'theme'       => $normalized['theme'],
            'recipient'   => $normalized['recipient'],
            'sender'      => $normalized['sender'],
            'message'     => $normalized['message'],
            'gift_code'   => $normalized['gift_code'],
            'redeemed'    => $normalized['redeemed'],
            'redeemed_at' => $normalized['redeemed_at'],
            'expires_at'  => $normalized['expires_at'],
            'created_at'  => $createdAt,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public function updateForUser(string $id, array $input, int $userId, bool $asAdmin = false): ?array
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $id)) {
            return null;
        }

        $existing = $this->find($id);
        if ($existing === null || (!$asAdmin && (int) $existing['user_id'] !== $userId)) {
            return null;
        }

        $merged = array_merge($existing, $input);
        $normalized = $this->normalizeCardInput($merged, $existing);

        if ($asAdmin) {
            $stmt = $this->pdo->prepare(
                'UPDATE cards
                 SET occasion = :occasion,
                     theme = :theme,
                     recipient = :recipient,
                     sender = :sender,
                     message = :message,
                     gift_code = :gift_code,
                     redeemed = :redeemed,
                     redeemed_at = :redeemed_at,
                     expires_at = :expires_at
                 WHERE id = :id'
            );
            $stmt->execute([
                ':occasion'    => $normalized['occasion'],
                ':theme'       => $normalized['theme'],
                ':recipient'   => $normalized['recipient'],
                ':sender'      => $normalized['sender'],
                ':message'     => $normalized['message'],
                ':gift_code'   => $normalized['gift_code'],
                ':redeemed'    => $normalized['redeemed'],
                ':redeemed_at' => $normalized['redeemed_at'],
                ':expires_at'  => $normalized['expires_at'],
                ':id'          => $id,
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'UPDATE cards
                 SET occasion = :occasion,
                     theme = :theme,
                     recipient = :recipient,
                     sender = :sender,
                     message = :message,
                     gift_code = :gift_code,
                     redeemed = :redeemed,
                     redeemed_at = :redeemed_at,
                     expires_at = :expires_at
                 WHERE id = :id AND user_id = :user_id'
            );
            $stmt->execute([
                ':occasion'    => $normalized['occasion'],
                ':theme'       => $normalized['theme'],
                ':recipient'   => $normalized['recipient'],
                ':sender'      => $normalized['sender'],
                ':message'     => $normalized['message'],
                ':gift_code'   => $normalized['gift_code'],
                ':redeemed'    => $normalized['redeemed'],
                ':redeemed_at' => $normalized['redeemed_at'],
                ':expires_at'  => $normalized['expires_at'],
                ':id'          => $id,
                ':user_id'     => $userId,
            ]);
        }

        return $this->find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function toggleRedeemedForUser(string $id, int $userId): ?array
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $id)) {
            return null;
        }

        $existing = $this->find($id);
        if ($existing === null || (int) $existing['user_id'] !== $userId) {
            return null;
        }

        $nextRedeemed = ((int) ($existing['redeemed'] ?? 0)) === 1 ? 0 : 1;
        $nextRedeemedAt = $nextRedeemed === 1
            ? (new \DateTimeImmutable())->format('Y-m-d H:i:s')
            : null;

        $stmt = $this->pdo->prepare(
            'UPDATE cards
             SET redeemed = :redeemed,
                 redeemed_at = :redeemed_at
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':redeemed'    => $nextRedeemed,
            ':redeemed_at' => $nextRedeemedAt,
            ':id'          => $id,
            ':user_id'     => $userId,
        ]);

        return $this->find($id);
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
            'SELECT id, user_id, occasion, theme, recipient, sender, message, gift_code, redeemed, redeemed_at, expires_at, created_at
             FROM cards
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $row['redeemed'] = (int) ($row['redeemed'] ?? 0);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByUser(int $userId, int $limit = 20): array
    {
        $safeLimit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, occasion, theme, recipient, sender, gift_code, redeemed, redeemed_at, expires_at, created_at
             FROM cards
             WHERE user_id = :user_id
             ORDER BY created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $safeLimit, \PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['redeemed'] = (int) ($row['redeemed'] ?? 0);
        }
        unset($row);

        return $rows;
    }

    public function deleteForUser(string $id, int $userId): bool
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $id)) {
            return false;
        }

        $stmt = $this->pdo->prepare('DELETE FROM cards WHERE id = :id AND user_id = :user_id');
        $stmt->execute([
            ':id'      => $id,
            ':user_id' => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array{occasion: string, theme: string, recipient: string, sender: string, message: string, gift_code: string, redeemed: int, redeemed_at: ?string, expires_at: ?string}
     */
    private function normalizeCardInput(array $input, ?array $existing = null): array
    {
        $allowedOccasions = ['greeting', 'christmas', 'birthday', 'gift'];
        $occasion = is_string($input['occasion'] ?? null) && in_array($input['occasion'], $allowedOccasions, true)
            ? $input['occasion']
            : 'greeting';

        $allowedThemes = ['auto', 'greeting', 'christmas', 'birthday', 'gift', 'ocean', 'sunset', 'forest', 'berry'];
        $theme = is_string($input['theme'] ?? null) && in_array($input['theme'], $allowedThemes, true)
            ? $input['theme']
            : 'auto';

        $recipient = $this->cleanText($input['recipient'] ?? '', 80);
        $sender    = $this->cleanText($input['sender'] ?? '', 80);
        $message   = $this->cleanText($input['message'] ?? '', 600);
        $giftCode  = $this->cleanText($input['gift_code'] ?? '', 40);
        $expiresAt = $this->cleanDate($input['expires_at'] ?? null);

        if ($recipient === '' || $message === '') {
            throw new \InvalidArgumentException('Empfänger und Nachricht dürfen nicht leer sein.');
        }

        $redeemed = !empty($input['redeemed']) ? 1 : 0;
        $redeemedAt = null;

        if ($redeemed === 1) {
            if ($existing !== null && (int) ($existing['redeemed'] ?? 0) === 1 && is_string($existing['redeemed_at'] ?? null) && $existing['redeemed_at'] !== '') {
                $redeemedAt = $existing['redeemed_at'];
            } else {
                $redeemedAt = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
            }
        }

        return [
            'occasion'    => $occasion,
            'theme'       => $theme,
            'recipient'   => $recipient,
            'sender'      => $sender,
            'message'     => $message,
            'gift_code'   => $giftCode,
            'redeemed'    => $redeemed,
            'redeemed_at' => $redeemedAt,
            'expires_at'  => $expiresAt,
        ];
    }

    private function cleanText(mixed $value, int $maxLength): string
    {
        if (!is_string($value)) {
            return '';
        }
        $safeMax = max(1, min(2000, $maxLength));
        $trimmed = trim($value);
        return function_exists('mb_substr')
            ? mb_substr($trimmed, 0, $safeMax, 'UTF-8')
            : substr($trimmed, 0, $safeMax);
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
}