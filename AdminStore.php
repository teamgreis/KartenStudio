<?php

declare(strict_types=1);

final class AdminStore
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $userCount = (int) ($this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() ?: 0);
        $cardCount = (int) ($this->pdo->query('SELECT COUNT(*) FROM cards')->fetchColumn() ?: 0);
        $redeemedCount = (int) ($this->pdo->query('SELECT COUNT(*) FROM cards WHERE gift_code != \'\' AND redeemed = 1')->fetchColumn() ?: 0);

        $fkCheck = $this->pdo->query('PRAGMA foreign_key_check')->fetchAll();
        $integrity = (string) ($this->pdo->query('PRAGMA integrity_check')->fetchColumn() ?: 'unknown');

        $users = $this->pdo->query(
            'SELECT u.id, u.username, u.role, u.created_at, COUNT(c.id) AS card_count
             FROM users u
             LEFT JOIN cards c ON c.user_id = u.id
             GROUP BY u.id
             ORDER BY u.id ASC'
        )->fetchAll();

        $cards = $this->pdo->query(
            'SELECT c.id, c.user_id, u.username, c.occasion, c.theme, c.recipient, c.sender, c.message,
                    c.gift_code, c.redeemed, c.redeemed_at, c.expires_at, c.created_at
             FROM cards c
             LEFT JOIN users u ON u.id = c.user_id
             ORDER BY c.created_at DESC
             LIMIT 100'
        )->fetchAll();

        foreach ($cards as &$card) {
            $card['redeemed'] = (int) ($card['redeemed'] ?? 0);
        }
        unset($card);

        return [
            'stats' => [
                'users'           => $userCount,
                'cards'           => $cardCount,
                'redeemed_gifts'  => $redeemedCount,
                'integrity'       => $integrity,
                'fk_violations'   => count($fkCheck),
            ],
            'users' => $users,
            'cards' => $cards,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateCard(string $cardId, array $input): array
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $cardId)) {
            throw new \InvalidArgumentException('Ungültige Karten-ID.');
        }

        $allowedOccasions = ['greeting', 'christmas', 'birthday', 'gift'];
        $occasion = is_string($input['occasion'] ?? null) && in_array($input['occasion'], $allowedOccasions, true)
            ? $input['occasion']
            : 'greeting';

        $allowedThemes = ['auto', 'greeting', 'christmas', 'birthday', 'gift', 'ocean', 'sunset', 'forest', 'berry'];
        $theme = is_string($input['theme'] ?? null) && in_array($input['theme'], $allowedThemes, true)
            ? $input['theme']
            : 'auto';

        $recipient = $this->cleanText($input['recipient'] ?? '', 80);
        $sender = $this->cleanText($input['sender'] ?? '', 80);
        $message = $this->cleanText($input['message'] ?? '', 600);
        $giftCode = $this->cleanText($input['gift_code'] ?? '', 40);
        $expiresAt = $this->cleanDate($input['expires_at'] ?? null);
        $redeemed = !empty($input['redeemed']) ? 1 : 0;

        if ($recipient === '' || $message === '') {
            throw new \InvalidArgumentException('Empfänger und Nachricht dürfen nicht leer sein.');
        }

        $this->pdo->beginTransaction();
        try {
            $check = $this->pdo->prepare('SELECT id, redeemed, redeemed_at FROM cards WHERE id = :id');
            $check->execute([':id' => $cardId]);
            $existing = $check->fetch();
            if ($existing === false) {
                throw new \InvalidArgumentException('Karte nicht gefunden.');
            }

            $redeemedAt = null;
            if ($redeemed === 1) {
                $redeemedAt = ((int) ($existing['redeemed'] ?? 0) === 1 && is_string($existing['redeemed_at'] ?? null) && $existing['redeemed_at'] !== '')
                    ? $existing['redeemed_at']
                    : (new \DateTimeImmutable())->format('Y-m-d H:i:s');
            }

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
                ':occasion'    => $occasion,
                ':theme'       => $theme,
                ':recipient'   => $recipient,
                ':sender'      => $sender,
                ':message'     => $message,
                ':gift_code'   => $giftCode,
                ':redeemed'    => $redeemed,
                ':redeemed_at' => $redeemedAt,
                ':expires_at'  => $expiresAt,
                ':id'          => $cardId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $rowStmt = $this->pdo->prepare('SELECT * FROM cards WHERE id = :id');
        $rowStmt->execute([':id' => $cardId]);
        $updated = $rowStmt->fetch();
        if ($updated === false) {
            throw new \RuntimeException('Aktualisierte Karte konnte nicht gelesen werden.');
        }
        $updated['redeemed'] = (int) ($updated['redeemed'] ?? 0);

        return $updated;
    }

    public function deleteCard(string $cardId): bool
    {
        if (!preg_match('/^[a-f0-9]{10}$/', $cardId)) {
            throw new \InvalidArgumentException('Ungültige Karten-ID.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('DELETE FROM cards WHERE id = :id');
            $stmt->execute([':id' => $cardId]);
            $deleted = $stmt->rowCount() > 0;
            $this->pdo->commit();
            return $deleted;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function setUserRole(int $userId, string $role): array
    {
        if ($userId <= 0 || !in_array($role, ['admin', 'user'], true)) {
            throw new \InvalidArgumentException('Ungültige Benutzer-ID oder Rolle.');
        }

        $this->pdo->beginTransaction();
        try {
            if ($role === 'user') {
                $adminCount = (int) ($this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);
                $targetStmt = $this->pdo->prepare('SELECT id, username, role FROM users WHERE id = :id');
                $targetStmt->execute([':id' => $userId]);
                $target = $targetStmt->fetch();
                if ($target === false) {
                    throw new \InvalidArgumentException('Benutzer nicht gefunden.');
                }
                if ($target['role'] === 'admin' && $adminCount <= 1) {
                    throw new \InvalidArgumentException('Der letzte Admin kann nicht herabgestuft werden.');
                }
            }

            $stmt = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
            $stmt->execute([':role' => $role, ':id' => $userId]);
            if ($stmt->rowCount() === 0) {
                throw new \InvalidArgumentException('Benutzer nicht gefunden.');
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $out = $this->pdo->prepare('SELECT id, username, role, created_at FROM users WHERE id = :id');
        $out->execute([':id' => $userId]);
        $row = $out->fetch();
        if ($row === false) {
            throw new \RuntimeException('Benutzer konnte nicht geladen werden.');
        }

        return $row;
    }

    private function cleanText(mixed $value, int $maxLength): string
    {
        if (!is_string($value)) {
            return '';
        }
        $trimmed = trim($value);
        return function_exists('mb_substr')
            ? mb_substr($trimmed, 0, $maxLength, 'UTF-8')
            : substr($trimmed, 0, $maxLength);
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
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
            throw new \InvalidArgumentException('Ungültiges Ablaufdatum.');
        }
        return $trimmed;
    }
}