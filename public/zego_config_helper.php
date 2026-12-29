<?php
/**
 * ZEGOCLOUD credentials from admin panel (app_settings). Code fallback if unset.
 */
declare(strict_types=1);

const ZEGO_SETTING_APP_ID = 'zego_app_id';
const ZEGO_SETTING_SERVER_SECRET = 'zego_server_secret';
/** Swan Star fallbacks. Real values must come from app_settings or env. */
const ZEGO_FALLBACK_APP_ID = '0';
const ZEGO_FALLBACK_SERVER_SECRET = '';
const ZEGO_ONIZA_APP_ID = '0';
const ZEGO_ONIZA_SERVER_SECRET = '';

if (!function_exists('zego_is_oniza')) {
    function zego_is_oniza(): bool
    {
        $dir = str_replace('\\', '/', __DIR__);
        if (strpos($dir, '/oniza-voice') !== false || strpos($dir, '/oniza_voice') !== false) {
            return true;
        }
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        return strpos($host, 'oniza') !== false || strpos($host, 'drozly') !== false;
    }
}

if (!function_exists('zego_ensure_settings_table')) {
    function zego_ensure_settings_table(mysqli $conn): void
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
    }
}

if (!function_exists('zego_setting_get')) {
    function zego_setting_get(mysqli $conn, string $key, string $default = ''): string
    {
        zego_ensure_settings_table($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $val = trim((string) ($row['setting_value'] ?? ''));
        return $val !== '' ? $val : $default;
    }
}

if (!function_exists('zego_setting_set')) {
    function zego_setting_set(mysqli $conn, string $key, string $value): bool
    {
        zego_ensure_settings_table($conn);
        $stmt = $conn->prepare(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $key, $value);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('zego_load_credentials')) {
    /** @return array{app_id:int,server_secret:string} */
    function zego_load_credentials(mysqli $conn): array
    {
        $defaultId = (string) (getenv('ZEGO_APP_ID') ?: ZEGO_FALLBACK_APP_ID);
        $defaultSecret = (string) (getenv('ZEGO_SERVER_SECRET') ?: ZEGO_FALLBACK_SERVER_SECRET);
        $appId = zego_setting_get($conn, ZEGO_SETTING_APP_ID, $defaultId);
        $secret = zego_setting_get($conn, ZEGO_SETTING_SERVER_SECRET, $defaultSecret);
        return [
            'app_id' => (int) $appId,
            'server_secret' => $secret,
        ];
    }
}

if (!function_exists('zego_save_credentials')) {
    /**
     * Empty secret keeps the previous secret.
     *
     * @return array{ok:bool,message:string}
     */
    function zego_save_credentials(mysqli $conn, string $appIdRaw, string $secretRaw): array
    {
        $appIdRaw = trim($appIdRaw);
        $secretRaw = trim($secretRaw);
        if ($appIdRaw === '' || !preg_match('/^\d+$/', $appIdRaw)) {
            return ['ok' => false, 'message' => 'ZEGO App ID must be numbers only (from ZEGOCLOUD console).'];
        }
        if (!zego_setting_set($conn, ZEGO_SETTING_APP_ID, $appIdRaw)) {
            return ['ok' => false, 'message' => 'Failed to save App ID.'];
        }
        if ($secretRaw !== '') {
            if (strlen($secretRaw) < 16) {
                return ['ok' => false, 'message' => 'Server Secret too short. Paste the 32-character ServerSecret from ZEGO console.'];
            }
            if (!zego_setting_set($conn, ZEGO_SETTING_SERVER_SECRET, $secretRaw)) {
                return ['ok' => false, 'message' => 'Failed to save Server Secret.'];
            }
        }
        return ['ok' => true, 'message' => 'ZEGO App ID and key saved. App rebuild not required.'];
    }
}

if (!function_exists('zego_mask_secret')) {
    function zego_mask_secret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '(not set)';
        }
        $len = strlen($secret);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return str_repeat('*', $len - 4) . substr($secret, -4);
    }
}
