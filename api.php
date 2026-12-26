<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/CardStore.php';
require_once __DIR__ . '/Csrf.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Database::connect();
    $auth = new Auth($pdo);
    $store = new CardStore($pdo);
    $currentUser = $auth->currentUser();
    $isAdmin = $auth->isAdmin($currentUser);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if (in_array($method, ['POST', 'PUT', 'DELETE'], true) && !Csrf::verifyRequest()) {
        http_response_code(403);
        echo json_encode(['error' => 'Ungültiges oder fehlendes CSRF-Token. Bitte Seite neu laden.']);
        exit;
    }

    if ($method === 'GET') {
        if (isset($_GET['mine'])) {
            if ($currentUser === null) {
                http_response_code(401);
                echo json_encode(['error' => 'Bitte zuerst einloggen.']);
                exit;
            }

            $cards = $store->listByUser((int) $currentUser['id'], 20);
            echo json_encode(['cards' => $cards], JSON_THROW_ON_ERROR);
            exit;
        }

        $id = $_GET['id'] ?? '';
        if (!is_string($id) || $id === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Fehlende Karten-ID.']);
            exit;
        }

        $card = $store->find($id);
        if ($card === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden.']);
            exit;
        }

        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'POST') {
        if ($currentUser === null) {
            http_response_code(401);
            echo json_encode(['error' => 'Bitte zuerst einloggen, um Karten zu speichern.']);
            exit;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true, 16, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültige JSON-Daten.']);
            exit;
        }

        $card = $store->create($data, (int) $currentUser['id']);
        http_response_code(201);
        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'PUT') {
        if ($currentUser === null) {
            http_response_code(401);
            echo json_encode(['error' => 'Bitte zuerst einloggen, um eigene Karten zu bearbeiten.']);
            exit;
        }

        $id = $_GET['id'] ?? '';
        if (!is_string($id) || $id === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Fehlende Karten-ID.']);
            exit;
        }

        if (isset($_GET['toggle_redeemed'])) {
            $toggled = $store->toggleRedeemedForUser($id, (int) $currentUser['id']);
            if ($toggled === null) {
                http_response_code(404);
                echo json_encode(['error' => 'Karte nicht gefunden oder gehört nicht deinem Konto.']);
                exit;
            }

            echo json_encode(['card' => $toggled], JSON_THROW_ON_ERROR);
            exit;
        }

        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true, 16, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültige JSON-Daten.']);
            exit;
        }

        $updated = $store->updateForUser($id, $data, (int) $currentUser['id'], $isAdmin);
        if ($updated === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden oder gehört nicht deinem Konto.']);
            exit;
        }

        echo json_encode(['card' => $updated], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'DELETE') {
        if ($currentUser === null) {
            http_response_code(401);
            echo json_encode(['error' => 'Bitte zuerst einloggen, um eigene Karten zu löschen.']);
            exit;
        }

        $id = $_GET['id'] ?? '';
        if (!is_string($id) || !$store->deleteForUser($id, (int) $currentUser['id'])) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden oder gehört nicht deinem Konto.']);
            exit;
        }

        echo json_encode(['deleted' => true, 'id' => $id], JSON_THROW_ON_ERROR);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Methode nicht erlaubt.']);
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\JsonException) {
    http_response_code(400);
    echo json_encode(['error' => 'JSON konnte nicht gelesen werden.']);
} catch (\Throwable) {
    http_response_code(500);
    echo json_encode(['error' => 'Serverfehler bei der Anfrage.']);
}