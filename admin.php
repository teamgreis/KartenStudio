<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/AdminStore.php';
require_once __DIR__ . '/Csrf.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Database::connect();
    $auth = new Auth($pdo);
    $adminStore = new AdminStore($pdo);
    $user = $auth->currentUser();

    if (!$auth->isAdmin($user)) {
        http_response_code(403);
        echo json_encode(['error' => 'Zugriff verweigert. Nur Administratoren sind berechtigt.']);
        exit;
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        echo json_encode($adminStore->overview(), JSON_THROW_ON_ERROR);
        exit;
    }

    if (!Csrf::verifyRequest()) {
        http_response_code(403);
        echo json_encode(['error' => 'Ungültiges oder fehlendes CSRF-Token.']);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['error' => 'Ungültige JSON-Daten.']);
        exit;
    }

    $action = (string) ($data['action'] ?? '');

    if ($action === 'update_card') {
        $cardId = (string) ($data['id'] ?? '');
        $card = $adminStore->updateCard($cardId, is_array($data['card'] ?? null) ? $data['card'] : $data);
        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'delete_card') {
        $cardId = (string) ($data['id'] ?? '');
        $deleted = $adminStore->deleteCard($cardId);
        echo json_encode(['deleted' => $deleted, 'id' => $cardId], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'set_user_role') {
        $targetId = (int) ($data['user_id'] ?? 0);
        $role = (string) ($data['role'] ?? 'user');
        $updatedUser = $adminStore->setUserRole($targetId, $role, (int) $user['id']);
        echo json_encode(['user' => $updatedUser], JSON_THROW_ON_ERROR);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unbekannte Admin-Aktion.']);
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\JsonException) {
    http_response_code(400);
    echo json_encode(['error' => 'JSON konnte nicht gelesen werden.']);
} catch (\Throwable) {
    http_response_code(500);
    echo json_encode(['error' => 'Serverfehler im Admin-Bereich.']);
}