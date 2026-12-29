<?php
/**
 * Public force-update check (splash screen).
 *
 * GET /app_version_api.php?version=1.0.3&build=8&platform=android|ios
 * No auth required.
 *
 * Admin values live in app_settings (keys prefixed app_version_).
 * To disable force update: force_update=false, min_version="", min_build=0
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'GET') !== 0) {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

const APP_VERSION_DEFAULT_STORE_URL = 'https://swanstarvoice.online/apk/';
const APP_VERSION_DEFAULT_MESSAGE = 'A new version of Swan Star is available. Please update to continue.';
const APP_VERSION_ONIZA_STORE_URL = 'https://play.google.com/store/apps/details?id=com.app.drozly';
const APP_VERSION_ONIZA_MESSAGE = 'A new version is available. Please update to continue.';

function app_version_is_oniza(): bool
{
    $dir = strtolower(str_replace('\\', '/', __DIR__));
    if (strpos($dir, 'oniza-voice') !== false) {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $host !== '' && (str_contains($host, 'onizavoice') || str_contains($host, 'drozly'));
}

function app_version_default_store_url(): string
{
    return app_version_is_oniza() ? APP_VERSION_ONIZA_STORE_URL : APP_VERSION_DEFAULT_STORE_URL;
}

function app_version_default_message(): string
{
    return app_version_is_oniza() ? APP_VERSION_ONIZA_MESSAGE : APP_VERSION_DEFAULT_MESSAGE;
}

function app_version_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $defaults = [
        'app_version_force_update' => '0',
        'app_version_min_version' => '',
        'app_version_min_build' => '0',
        'app_version_message' => app_version_default_message(),
        'app_version_store_url' => app_version_default_store_url(),
        'app_version_min_version_android' => '',
        'app_version_min_build_android' => '0',
        'app_version_min_version_ios' => '',
        'app_version_min_build_ios' => '0',
    ];

    $stmt = $conn->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_key = setting_key
    ');
    if (!$stmt) {
        return;
    }

    foreach ($defaults as $key => $value) {
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
    }
    $stmt->close();
}

function app_version_setting(mysqli $conn, string $key, string $default = ''): string
{
    $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    if (!$stmt) {
        return $default;
    }
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $value = trim((string) ($row['setting_value'] ?? ''));
    return $value !== '' ? $value : $default;
}

function app_version_bool(string $value): bool
{
    $value = strtolower(trim($value));
    return in_array($value, ['1', 'true', 'yes', 'on'], true);
}

try {
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('Database connection failed');
    }

    app_version_ensure_schema($conn);

    $platform = strtolower(trim((string) ($_GET['platform'] ?? 'android')));
    if (!in_array($platform, ['android', 'ios'], true)) {
        $platform = 'android';
    }

    $forceUpdate = app_version_bool(app_version_setting($conn, 'app_version_force_update', '0'));
    $minVersion = app_version_setting($conn, 'app_version_min_version', '');
    $minBuild = (int) app_version_setting($conn, 'app_version_min_build', '0');
    $message = app_version_setting($conn, 'app_version_message', app_version_default_message());
    $storeUrl = app_version_setting($conn, 'app_version_store_url', app_version_default_store_url());
    if (!app_version_is_oniza() && (
        stripos($storeUrl, 'sukoon') !== false
        || stripos($storeUrl, 'pakbyte') !== false
    )) {
        $storeUrl = APP_VERSION_DEFAULT_STORE_URL;
    }
    if (!app_version_is_oniza() && stripos($message, 'sukoon') !== false) {
        $message = APP_VERSION_DEFAULT_MESSAGE;
    }
    if (app_version_is_oniza() && (
        stripos($storeUrl, 'sukoon') !== false
        || stripos($storeUrl, 'pakbyte') !== false
        || stripos($storeUrl, 'com.drozly.client') !== false
        || stripos($storeUrl, 'id=com.drozly.') !== false
    )) {
        $storeUrl = APP_VERSION_ONIZA_STORE_URL;
    }
    if (app_version_is_oniza() && stripos($message, 'sukoon') !== false) {
        $message = APP_VERSION_ONIZA_MESSAGE;
    }

    $platformMinVersion = app_version_setting($conn, 'app_version_min_version_' . $platform, '');
    $platformMinBuild = (int) app_version_setting($conn, 'app_version_min_build_' . $platform, '0');

    if ($platformMinVersion !== '') {
        $minVersion = $platformMinVersion;
    }
    if ($platformMinBuild > 0) {
        $minBuild = $platformMinBuild;
    }

    echo json_encode([
        'status' => 'success',
        'force_update' => $forceUpdate,
        'min_version' => $minVersion,
        'min_build' => $minBuild,
        'message' => $message,
        'store_url' => $storeUrl,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load app version settings',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
