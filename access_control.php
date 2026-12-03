<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
$projectRoot = str_replace('\\', '/', __DIR__);
$basePath = $documentRoot !== '' && strpos($projectRoot, $documentRoot) === 0
    ? substr($projectRoot, strlen($documentRoot))
    : '';
$baseUrl = '/' . trim($basePath, '/');
define('APP_BASE_URL', $baseUrl === '/' ? '' : $baseUrl);

function requireRoles($allowedRoles)
{
    if (!isset($_SESSION['user'])) {
        header('Location: ' . APP_BASE_URL . '/form_login.php');
        exit;
    }

    if (!in_array($_SESSION['user']['role'], $allowedRoles, true)) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
}

function csrfToken($key)
{
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = bin2hex(random_bytes(32));
    }

    return $_SESSION[$key];
}

function verifyCsrfToken($key, $token)
{
    return isset($_SESSION[$key]) && is_string($token) && $token !== ''
        && hash_equals($_SESSION[$key], $token);
}
