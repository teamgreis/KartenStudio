<?php

declare(strict_types=1);

$rootDir = __DIR__;
$srcDir = $rootDir . '/src';
$publicDir = $rootDir . '/public';
$binDir = $rootDir . '/bin';

require_once $srcDir . '/Database.php';
require_once $srcDir . '/Auth.php';
require_once $srcDir . '/CardStore.php';
require_once $srcDir . '/Csrf.php';

$requestUriPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

$relativePath = $requestUriPath;
if ($basePath !== '' && $basePath !== '/' && str_starts_with($requestUriPath, $basePath)) {
    $relativePath = substr($requestUriPath, strlen($basePath));
}
$relativePath = '/' . ltrim($relativePath, '/');

$routeParam = is_string($_GET['route'] ?? null) ? trim($_GET['route']) : '';

$targetRoute = match (true) {
    $routeParam === 'auth', str_ends_with($relativePath, '/auth.php'), $relativePath === '/auth' => 'auth',
    $routeParam === 'api', str_ends_with($relativePath, '/api.php'), $relativePath === '/api' => 'api',
    $routeParam === 'cleanup', str_ends_with($relativePath, '/cleanup_expired.php'), $relativePath === '/cleanup' => 'cleanup',
    str_ends_with($relativePath, '/app.js'), $relativePath === '/app.js' => 'asset_js',
    default => 'ui',
};

if ($targetRoute === 'asset_js') {
    $jsFile = $publicDir . '/app.js';
    if (!is_file($jsFile)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'app.js nicht gefunden.';
        exit;
    }
    header('Content-Type: application/javascript; charset=utf-8');
    readfile($jsFile);
    exit;
}

if ($targetRoute === 'auth') {
    require $publicDir . '/auth.php';
    exit;
}

if ($targetRoute === 'api') {
    require $publicDir . '/api.php';
    exit;
}

if ($targetRoute === 'cleanup') {
    require $binDir . '/cleanup_expired.php';
    exit;
}

require $publicDir . '/index.php';