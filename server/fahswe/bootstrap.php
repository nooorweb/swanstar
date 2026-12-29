<?php
/**
 * Fahswe H5 integration bootstrap (SUD/games.php untouched).
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$fahsweRoot = __DIR__;

require_once $fahsweRoot . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $configPhp = dirname(__DIR__, 2) . '/public/config.php';
    if (is_readable($configPhp)) {
        require_once $configPhp;
    }
}

function fahswe_json_response(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fahswe_error(string $message, int $status = 400, array $extra = []): void
{
    $payload = array_merge([
        'status' => 'error',
        'message' => $message,
    ], $extra);
    $payload['http'] = $status;
    fahswe_json_response($payload, $status);
}

function fahswe_stable_error_code($data, string $fallback = ''): string
{
    $code = '';
    if (is_array($data)) {
        $code = (string) ($data['code'] ?? $data['error'] ?? $data['errorCode'] ?? '');
    } elseif (is_string($data)) {
        $code = $data;
    }
    $upper = strtoupper(trim($code));
    $known = [
        'BALANCE_UNAVAILABLE',
        'SUBSCRIPTION_INACTIVE',
        'GAME_NOT_ENABLED',
        'MODE_NOT_SUPPORTED',
    ];
    if (in_array($upper, $known, true)) {
        return $upper;
    }
    return $fallback;
}

function fahswe_apply_cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
        http_response_code(204);
        exit;
    }
}

function fahswe_require_post(): void
{
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
        fahswe_error('POST required', 405);
    }
}

function fahswe_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function fahswe_raw_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

function fahswe_request_headers(): array
{
    $headers = [];
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            $headers[$key] = $value;
        }
    }
    foreach ($_SERVER as $key => $value) {
        if (strpos($key, 'HTTP_') === 0) {
            $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
            $headers[$name] = $value;
        }
    }
    return $headers;
}

function fahswe_log(string $event, array $context = []): void
{
    $logDir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $entry = [
        'time' => date('Y-m-d H:i:s'),
        'event' => $event,
        'context' => $context,
    ];
    @file_put_contents(
        $logDir . '/fahswe.log',
        json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND
    );
}

function fahswe_db(): mysqli
{
    global $conn;
    if (!isset($conn) || !($conn instanceof mysqli)) {
        fahswe_error('Database unavailable', 500);
    }
    return $conn;
}

function fahswe_pick(array $source, array $keys, $default = null)
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $source) && $source[$key] !== null && $source[$key] !== '') {
            return $source[$key];
        }
    }
    return $default;
}

require_once $fahsweRoot . '/fahswe_hmac.php';
require_once $fahsweRoot . '/client.php';
require_once $fahsweRoot . '/fahswe_wallet.php';
