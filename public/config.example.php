<?php
/**
 * Copy to config.php and fill in your values. Never commit config.php.
 */
$host = 'localhost';
$user = 'your_db_user';
$pass = 'your_db_password';
$db   = 'swanstar_api';

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Database connection failed']));
}

if (!function_exists('api_apply_portal_cors')) {
    function api_apply_portal_cors(): void
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return;
        }
        $originHost = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?? ''));
        $allowedByHost = $originHost !== '' && (
            $originHost === 'swanstarvoice.online'
            || str_ends_with($originHost, '.swanstarvoice.online')
            || $originHost === 'localhost'
            || $originHost === '127.0.0.1'
        );
        if (!$allowedByHost) {
            return;
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept');
        header('Access-Control-Allow-Credentials: true');
        if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
            http_response_code(204);
            exit;
        }
    }
}

api_apply_portal_cors();

header('Content-Type: application/json');
$API_TOKEN = getenv('API_TOKEN') ?: '<CHANGE_ME>';

if (!defined('SKIP_SESSION') && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db_connection_helper.php';
if (function_exists('ensure_db_connection')) {
    $conn = ensure_db_connection();
}
