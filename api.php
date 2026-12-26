<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/CardStore.php';
require_once __DIR__ . '/Csrf.php';

session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

try {
    $pdo = Database::connect();
    $auth = new Auth($pdo);
    $store = new CardStore($pdo);
    $currentUser = $auth->currentUser();
    $isAdmin = $auth->isAdmin($currentUser);

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'GET') {
        if (isset($_GET['mine']) && (string) $_GET['mine'] === '1') {
            if ($currentUser === null) {
                http_response_code(401);
                echo json_encode(['error' => 'Bitte zuerst einloggen.'], JSON_THROW_ON_ERROR);
                exit;
            }
            $allForAdmin = $isAdmin && isset($_GET['all']) && (string) $_GET['all'] === '1';
            $cards = $store->listForUser((int) $currentUser['id'], $allForAdmin, 250);
            echo json_encode(['cards' => $cards], JSON_THROW_ON_ERROR);
            exit;
        }

        $id = isset($_GET['id']) ? (string) $_GET['id'] : '';
        if ($id === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Karten-ID fehlt.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $card = $store->find($id);
        if ($card === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden.'], JSON_THROW_ON_ERROR);
            exit;
        }

        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if (!Csrf::verifyRequest()) {
        http_response_code(403);
        echo json_encode(['error' => 'Ungültiges oder fehlendes CSRF-Token.'], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($currentUser === null) {
        http_response_code(401);
        echo json_encode(['error' => 'Bitte zuerst einloggen, um Karten zu speichern oder zu ändern.'], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : $_POST;
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültiges JSON-Format.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $card = $store->create($input, (int) $currentUser['id']);
        http_response_code(201);
        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        $id = isset($_GET['id']) ? (string) $_GET['id'] : '';
        if ($id === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Karten-ID für Update fehlt.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $raw = file_get_contents('php://input');
        $input = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültiges JSON-Format.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $updated = $store->update($id, $input, (int) $currentUser['id'], $isAdmin);
        if ($updated === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden.'], JSON_THROW_ON_ERROR);
            exit;
        }

        echo json_encode(['card' => $updated], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'DELETE') {
        $id = isset($_GET['id']) ? (string) $_GET['id'] : '';
        if ($id === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Karten-ID zum Löschen fehlt.'], JSON_THROW_ON_ERROR);
            exit;
        }

        $deleted = $store->delete($id, (int) $currentUser['id'], $isAdmin);
        if (!$deleted) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden.'], JSON_THROW_ON_ERROR);
            exit;
        }

        echo json_encode(['deleted' => true, 'id' => $id], JSON_THROW_ON_ERROR);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'HTTP-Methode nicht unterstützt.'], JSON_THROW_ON_ERROR);
} catch (\RuntimeException $e) {
    if ($e->getMessage() === 'FORBIDDEN') {
        http_response_code(403);
        echo json_encode(['error' => 'Keine Berechtigung für diese Karte.'], JSON_THROW_ON_ERROR);
        exit;
    }
    error_log('api.php runtime error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Serverfehler beim Verarbeiten der Karte.'], JSON_THROW_ON_ERROR);
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    error_log('api.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unerwarteter Fehler in der API.'], JSON_THROW_ON_ERROR);
}