<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Csrf.php';

session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Methode nicht erlaubt.'], JSON_THROW_ON_ERROR);
    exit;
}

if (!Csrf::verifyRequest()) {
    http_response_code(403);
    echo json_encode(['error' => 'Ungültiges oder fehlendes CSRF-Token.'], JSON_THROW_ON_ERROR);
    exit;
}

$raw = file_get_contents('php://input');
$data = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : $_POST;
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Ungültige Anfrage-Daten.'], JSON_THROW_ON_ERROR);
    exit;
}

$action = (string) ($data['action'] ?? '');
$username = (string) ($data['username'] ?? '');
$email = (string) ($data['email'] ?? '');
$password = (string) ($data['password'] ?? '');

try {
    $pdo = Database::connect();
    $auth = new Auth($pdo);

    if ($action === 'register') {
        $user = $auth->register($username, $email, $password);
        echo json_encode(['user' => $user, 'csrf_token' => Csrf::token()], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'login') {
        $user = $auth->login($username, $password);
        echo json_encode(['user' => $user, 'csrf_token' => Csrf::token()], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'logout') {
        $auth->logout();
        echo json_encode(['user' => null, 'csrf_token' => Csrf::token()], JSON_THROW_ON_ERROR);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unbekannte Auth-Aktion.'], JSON_THROW_ON_ERROR);
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    error_log('ks_auth.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Interner Fehler bei der Authentifizierung.'], JSON_THROW_ON_ERROR);
}