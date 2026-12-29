<?php
/**
 * HivePlay H5 integration bootstrap (SUD / Fahswe / Baishun untouched).
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$hiveplayRoot = __DIR__;

require_once $hiveplayRoot . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $configPhp = dirname(__DIR__, 2) . '/public/config.php';
    if (is_readable($configPhp)) {
        require_once $configPhp;
    }
}

function hiveplay_json_response(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!empty($GLOBALS['__hiveplay_defer_exit'])) {
        return;
    }
    exit;
}

function hiveplay_finish_response_to_client(): void
{
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
        return;
    }
    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @flush();
}

function hiveplay_error(string $message, int $status = 400, array $extra = []): void
{
    hiveplay_json_response(array_merge([
        'status' => 'error',
        'message' => $message,
        'provider' => 'hiveplay',
    ], $extra), $status);
}

function hiveplay_unique_id(): string
{
    return 'hp_' . str_replace('.', '', uniqid('', true));
}

function hiveplay_callback_response(int $code, string $message, array $data = [], ?string $uniqueId = null): void
{
    $payload = [
        'code' => $code,
        'message' => $message,
        'unique_id' => $uniqueId ?? hiveplay_unique_id(),
    ];
    if ($data !== []) {
        $payload['data'] = $data;
    }
    hiveplay_json_response($payload, 200);
}

function hiveplay_callback_ok(array $data, ?string $uniqueId = null): void
{
    hiveplay_callback_response(0, 'succeed', $data, $uniqueId);
}

function hiveplay_callback_fail(int $code, string $message, array $data = []): void
{
    if ($code === 0) {
        $code = 1;
    }
    hiveplay_callback_response($code, $message, $data);
}

function hiveplay_apply_cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
        http_response_code(204);
        exit;
    }
}

function hiveplay_require_post(): void
{
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
        hiveplay_error('POST required', 405);
    }
}

function hiveplay_raw_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

function hiveplay_read_json_body(): array
{
    $raw = hiveplay_raw_body();
    if (trim($raw) === '') {
        return is_array($_POST) ? $_POST : [];
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    $parsed = [];
    parse_str($raw, $parsed);
    return is_array($parsed) ? $parsed : [];
}

function hiveplay_log(string $event, array $context = []): void
{
    static $debug = null;
    if ($debug === null) {
        $env = getenv('HIVEPLAY_DEBUG');
        $debug = ($env !== false && !in_array(strtolower(trim((string) $env)), ['', '0', 'false', 'no', 'off'], true));
    }
    // Hot path: skip routine callback noise unless HIVEPLAY_DEBUG=1 (file locks hurt under bet load).
    if (!$debug && in_array($event, ['change_balance', 'get_user_info', 'get_sstoken', 'catalog_request'], true)) {
        return;
    }

    $logDir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    if (isset($context['app_key'])) {
        unset($context['app_key']);
    }
    $entry = [
        'time' => date('Y-m-d H:i:s'),
        'event' => $event,
        'context' => $context,
    ];
    @file_put_contents(
        $logDir . '/hiveplay.log',
        json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

function hiveplay_db(): mysqli
{
    global $conn;
    if (!isset($conn) || !($conn instanceof mysqli)) {
        hiveplay_error('Database unavailable', 500);
    }
    return $conn;
}

function hiveplay_pick(array $source, array $keys, $default = null)
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $source) && $source[$key] !== null && $source[$key] !== '') {
            return $source[$key];
        }
    }
    return $default;
}

require_once $hiveplayRoot . '/schema.php';
require_once $hiveplayRoot . '/sign.php';
require_once $hiveplayRoot . '/wallet.php';
require_once $hiveplayRoot . '/client.php';
