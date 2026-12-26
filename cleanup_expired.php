<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Cleanup ist nur über CLI / Cron erlaubt.']);
    exit;
}

try {
    $pdo = Database::connect();
    $today = (new \DateTimeImmutable('today'))->format('Y-m-d');

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('DELETE FROM cards WHERE expires_at IS NOT NULL AND expires_at < :today');
    $stmt->execute([':today' => $today]);
    $deletedCount = $stmt->rowCount();
    $pdo->commit();

    fwrite(STDOUT, sprintf("Gelöschte abgelaufene Karten (vor %s): %d\n", $today, $deletedCount));
    exit(0);
} catch (\Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Fehler beim Löschen abgelaufener Karten: " . $e->getMessage() . "\n");
    exit(1);
}