<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/CardStore.php';

header('Content-Type: application/json; charset=utf-8');

$store = new CardStore(dirname(__DIR__) . '/storage/cards.sqlite');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        if (isset($_GET['recent'])) {
            $cards = $store->recent(12);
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
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true, 16, JSON_THROW_ON_ERROR);

        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültige JSON-Daten.']);
            exit;
        }

        $card = $store->create($data);
        http_response_code(201);
        echo json_encode(['card' => $card], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'DELETE') {
        $id = $_GET['id'] ?? '';
        $pin = null;

        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $body = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (is_array($body) && is_string($body['pin'] ?? null)) {
                $pin = $body['pin'];
            }
        } elseif (is_string($_GET['pin'] ?? null)) {
            $pin = $_GET['pin'];
        }

        if (!is_string($id) || !$store->delete($id, $pin)) {
            http_response_code(404);
            echo json_encode(['error' => 'Karte nicht gefunden oder konnte nicht gelöscht werden.']);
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