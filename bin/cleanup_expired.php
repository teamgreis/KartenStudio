<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');

    $configuredKey = trim((string) (getenv('CLEANUP_KEY') ?: ''));
    $providedKey = trim((string) ($_GET['key'] ?? ($_SERVER['HTTP_X_CLEANUP_KEY'] ?? '')));

    if ($configuredKey === '' || $providedKey === '' || !hash_equals($configuredKey, $providedKey)) {
        http_response_code(403);
        echo json_encode(['error' => 'Zugriff verweigert. CLEANUP_KEY fehlt oder ist ungültig.']);
        exit;
    }
}

try {
    $pdo = Database::connect();
    $today = (new \DateTimeImmutable('today'))->format('Y-m-d');

    $stmt = $pdo->prepare('DELETE FROM cards WHERE expires_at IS NOT NULL AND expires_at < :today');
    $stmt->execute([':today' => $today]);
    $deletedCount = $stmt->rowCount();

    if ($isCli) {
        fwrite(STDOUT, sprintf("Gelöschte abgelaufene Karten (vor %s): %d\n", $today, $deletedCount));
        exit(0);
    }

    echo json_encode([
        'deleted_count' => $deletedCount,
        'cutoff_date'   => $today,
    ], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    if ($isCli) {
        fwrite(STDERR, "Fehler beim Löschen abgelaufener Karten: " . $e->getMessage() . "\n");
        exit(1);
    }

    http_response_code(500);
    echo json_encode(['error' => 'Serverfehler beim Löschen abgelaufener Karten.']);
}