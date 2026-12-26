<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database.php';
require_once dirname(__DIR__) . '/src/Auth.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

try {
    $auth = new Auth(Database::connect());
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        echo json_encode(['user' => $auth->currentUser()], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ungültige JSON-Daten.']);
            exit;
        }

        $action = (string) ($data['action'] ?? '');
        if ($action === 'logout') {
            $auth->logout();
            echo json_encode(['user' => null], JSON_THROW_ON_ERROR);
            exit;
        }

        $username = (string) ($data['username'] ?? '');
        $password = (string) ($data['password'] ?? '');

        if ($action === 'register') {
            $user = $auth->register($username, $password);
            http_response_code(201);
            echo json_encode(['user' => $user], JSON_THROW_ON_ERROR);
            exit;
        }

        if ($action === 'login') {
            $user = $auth->login($username, $password);
            echo json_encode(['user' => $user], JSON_THROW_ON_ERROR);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Unbekannte Aktion.']);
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
    echo json_encode(['error' => 'Serverfehler bei der Authentifizierung.']);
}