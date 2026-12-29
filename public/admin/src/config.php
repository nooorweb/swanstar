<?php
/**
 * Admin panel database — uses same reconnect helper as public APIs.
 */
require_once dirname(__DIR__, 2) . '/db_connection_helper.php';

$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'swanstar_api';

$publicLocal = dirname(__DIR__, 2) . '/config.local.php';
if (is_file($publicLocal)) {
    require $publicLocal;
}

$adminLocal = __DIR__ . '/config.local.php';
if (is_file($adminLocal)) {
    require $adminLocal;
}

try {
    $conn = db_connect($host, $user, $pass, $db);
    if (function_exists('ensure_db_connection')) {
        $conn = ensure_db_connection();
    }
} catch (Throwable $e) {
    die(json_encode(['status' => 'error', 'message' => 'Database connection failed']));
}

$API_TOKEN = getenv('API_TOKEN') ?: '<CHANGE_ME>';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

if (!defined('BASE_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $srcFs = realpath(__DIR__);
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

    if ($srcFs && $docRoot && strpos($srcFs, $docRoot) === 0) {
        $rel = str_replace('\\', '/', substr($srcFs, strlen($docRoot)));
        define('BASE_URL', $scheme . '://' . $httpHost . $rel . '/');
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (preg_match('#^(.*?/admin/src)/#', $scriptName, $m) || preg_match('#^(.*?/admin/src)$#', $scriptName, $m)) {
            define('BASE_URL', $scheme . '://' . $httpHost . $m[1] . '/');
        } elseif (stripos($httpHost, 'swanstarvoice.online') !== false) {
            define('BASE_URL', $scheme . '://' . $httpHost . '/admin/src/');
        } else {
            define('BASE_URL', $scheme . '://' . $httpHost . '/admin/src/');
        }
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
