<?php

declare(strict_types=1);

final class CardStore
{
    private const ALLOWED_OCCASIONS = ['greeting', 'christmas', 'birthday', 'gift'];
    private const ALLOWED_THEMES = ['auto', 'greeting', 'christmas', 'birthday', 'gift', 'ocean', 'sunset', 'forest', 'berry'];
    private const ALLOWED_FONTS = ['sans', 'serif', 'mono', 'rounded'];
    private const ALLOWED_FRAMES = ['soft', 'bold', 'glass', 'dashed'];
    private const ALLOWED_EFFECTS = ['particles', 'stars', 'none'];

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function create(array $input, int $userId): array
    {
        $clean = $this->validateAndNormalize($input, null, $userId);
        $id = $this->generateId();
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $redeemedAt = $clean['redeemed'] === 1 ? $now : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO cards (
                id, user_id, occasion, theme, font_style, frame_style, effect_style,
                badge_text, is_favorite, recipient, sender, message, gift_code,
                redeemed, redeemed_at, expires_at, created_at
            ) VALUES (
                :id, :user_id, :occasion, :theme, :font_style, :frame_style, :effect_style,
                :badge_text, :is_favorite, :recipient, :sender, :message, :gift_code,
                :redeemed, :redeemed_at, :expires_at, :created_at
            )'
        );

        $stmt->execute([
            ':id'           => $id,
            ':user_id'      => $userId,
            ':occasion'     => $clean['occasion'],
            ':theme'        => $clean['theme'],
            ':font_style'   => $clean['font_style'],
            ':frame_style'  => $clean['frame_style'],
            ':effect_style' => $clean['effect_style'],
            ':badge_text'   => $clean['badge_text'],
            ':is_favorite'  => $clean['is_favorite'],
            ':recipient'    => $clean['recipient'],
            ':sender'       => $clean['sender'],
            ':message'      => $clean['message'],
            ':gift_code'    => $clean['gift_code'],
            ':redeemed'     => $clean['redeemed'],
            ':redeemed_at'  => $redeemedAt,
            ':expires_at'   => $clean['expires_at'],
            ':created_at'   => $now,
        ]);

        $card = $this->find($id);
        if (!is_array($card)) {
            throw new \RuntimeException('Gespeicherte Karte konnte nicht gelesen werden.');
        }

        return $card;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function update(string $id, array $input, int $actorUserId, bool $isAdmin): ?array
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return null;
        }

        if (!$isAdmin && (int) $existing['user_id'] !== $actorUserId) {
            throw new \RuntimeException('FORBIDDEN');
        }

        $ownerUserId = (int) $existing['user_id'];
        $clean = $this->validateAndNormalize($input, $existing, $ownerUserId);

        $redeemedAt = $existing['redeemed_at'] ?? null;
        if ($clean['redeemed'] === 1 && (int) ($existing['redeemed'] ?? 0) !== 1) {
            $redeemedAt = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        } elseif ($clean['redeemed'] === 0) {
            $redeemedAt = null;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE cards SET
                occasion = :occasion,
                theme = :theme,
                font_style = :font_style,
                frame_style = :frame_style,
                effect_style = :effect_style,
                badge_text = :badge_text,
                is_favorite = :is_favorite,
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
            ':id'           => $id,
            ':occasion'     => $clean['occasion'],
            ':theme'        => $clean['theme'],
            ':font_style'   => $clean['font_style'],
            ':frame_style'  => $clean['frame_style'],
            ':effect_style' => $clean['effect_style'],
            ':badge_text'   => $clean['badge_text'],
            ':is_favorite'  => $clean['is_favorite'],
            ':recipient'    => $clean['recipient'],
            ':sender'       => $clean['sender'],
            ':message'      => $clean['message'],
            ':gift_code'    => $clean['gift_code'],
            ':redeemed'     => $clean['redeemed'],
            ':redeemed_at'  => $redeemedAt,
            ':expires_at'   => $clean['expires_at'],
        ]);

        return $this->find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $cleanId = trim($id);
        if (!preg_match('/^[a-zA-Z0-9_-]{4,32}$/', $cleanId)) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT c.*, u.username AS owner_username
             FROM cards c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $cleanId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId, bool $allForAdmin = false, int $limit = 200): array
    {
        $safeLimit = max(1, min(500, $limit));

        if ($allForAdmin) {
            $stmt = $this->pdo->prepare(
                'SELECT c.*, u.username AS owner_username
                 FROM cards c
                 LEFT JOIN users u ON u.id = c.user_id
                 ORDER BY c.is_favorite DESC, c.created_at DESC
                 LIMIT :lim'
            );
            $stmt->bindValue(':lim', $safeLimit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            'SELECT c.*, u.username AS owner_username
             FROM cards c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.user_id = :user_id
             ORDER BY c.is_favorite DESC, c.created_at DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':user_id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $safeLimit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function delete(string $id, int $actorUserId, bool $isAdmin): bool
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return false;
        }

        if (!$isAdmin && (int) $existing['user_id'] !== $actorUserId) {
            throw new \RuntimeException('FORBIDDEN');
        }

        $stmt = $this->pdo->prepare('DELETE FROM cards WHERE id = :id');
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function validateAndNormalize(array $input, ?array $existing, int $ownerUserId): array
    {
        $occasion = (string) ($input['occasion'] ?? ($existing['occasion'] ?? 'greeting'));
        if (!in_array($occasion, self::ALLOWED_OCCASIONS, true)) {
            $occasion = 'greeting';
        }

        $theme = (string) ($input['theme'] ?? ($existing['theme'] ?? 'auto'));
        if (!in_array($theme, self::ALLOWED_THEMES, true)) {
            $theme = 'auto';
        }

        $fontStyle = (string) ($input['font_style'] ?? ($existing['font_style'] ?? 'sans'));
        if (!in_array($fontStyle, self::ALLOWED_FONTS, true)) {
            $fontStyle = 'sans';
        }

        $frameStyle = (string) ($input['frame_style'] ?? ($existing['frame_style'] ?? 'soft'));
        if (!in_array($frameStyle, self::ALLOWED_FRAMES, true)) {
            $frameStyle = 'soft';
        }

        $effectStyle = (string) ($input['effect_style'] ?? ($existing['effect_style'] ?? 'particles'));
        if (!in_array($effectStyle, self::ALLOWED_EFFECTS, true)) {
            $effectStyle = 'particles';
        }

        $badgeText = trim((string) ($input['badge_text'] ?? ($existing['badge_text'] ?? '')));
        if (mb_strlen($badgeText) > 36) {
            throw new \InvalidArgumentException('Badge-Text darf maximal 36 Zeichen lang sein.');
        }

        $isFavorite = isset($input['is_favorite'])
            ? (((int) $input['is_favorite']) === 1 ? 1 : 0)
            : ((int) ($existing['is_favorite'] ?? 0));

        $recipient = trim((string) ($input['recipient'] ?? ($existing['recipient'] ?? '')));
        if ($recipient === '' || mb_strlen($recipient) > 80) {
            throw new \InvalidArgumentException('Empfänger ist erforderlich (max. 80 Zeichen).');
        }

        $sender = trim((string) ($input['sender'] ?? ($existing['sender'] ?? '')));
        if (mb_strlen($sender) > 80) {
            throw new \InvalidArgumentException('Absender darf maximal 80 Zeichen lang sein.');
        }

        $message = trim((string) ($input['message'] ?? ($existing['message'] ?? '')));
        if ($message === '' || mb_strlen($message) > 600) {
            throw new \InvalidArgumentException('Nachricht ist erforderlich (max. 600 Zeichen).');
        }

        $giftCode = trim((string) ($input['gift_code'] ?? ($existing['gift_code'] ?? '')));
        if (mb_strlen($giftCode) > 40) {
            throw new \InvalidArgumentException('Gutscheincode darf maximal 40 Zeichen lang sein.');
        }

        $expiresAtRaw = $input['expires_at'] ?? ($existing['expires_at'] ?? null);
        $expiresAt = null;
        if (is_string($expiresAtRaw) && trim($expiresAtRaw) !== '') {
            $trimExp = trim($expiresAtRaw);
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $trimExp);
            if ($dt === false || $dt->format('Y-m-d') !== $trimExp) {
                throw new \InvalidArgumentException('Ablaufdatum muss im Format JJJJ-MM-TT vorliegen.');
            }
            $expiresAt = $trimExp;
        }

        $redeemed = isset($input['redeemed'])
            ? (((int) $input['redeemed']) === 1 ? 1 : 0)
            : ((int) ($existing['redeemed'] ?? 0));
        if ($giftCode === '') {
            $redeemed = 0;
        }

        return [
            'user_id'      => $ownerUserId,
            'occasion'     => $occasion,
            'theme'        => $theme,
            'font_style'   => $fontStyle,
            'frame_style'  => $frameStyle,
            'effect_style' => $effectStyle,
            'badge_text'   => $badgeText,
            'is_favorite'  => $isFavorite,
            'recipient'    => $recipient,
            'sender'       => $sender,
            'message'      => $message,
            'gift_code'    => $giftCode,
            'redeemed'     => $redeemed,
            'expires_at'   => $expiresAt,
        ];
    }

    private function generateId(): string
    {
        return bin2hex(random_bytes(5));
    }
}