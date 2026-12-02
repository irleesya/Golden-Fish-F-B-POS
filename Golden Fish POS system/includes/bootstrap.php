<?php

declare(strict_types=1);

$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$projectRoot = realpath(__DIR__ . '/..');

if ($documentRoot === false || $projectRoot === false) {
    throw new RuntimeException('The project web path could not be determined.');
}

$documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
$projectRoot = str_replace('\\', '/', $projectRoot);
$documentRootPrefix = strtolower($documentRoot . '/');

if (strtolower(substr($projectRoot, 0, strlen($documentRootPrefix))) !== $documentRootPrefix) {
    throw new RuntimeException('The project folder must be inside the web document root.');
}

$relativeProjectPath = substr($projectRoot, strlen($documentRoot));
$encodedSegments = array_map(
    'rawurlencode',
    array_filter(explode('/', trim($relativeProjectPath, '/')), 'strlen')
);
define('APP_BASE_URL', '/' . implode('/', $encodedSegments));

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
