<?php
declare(strict_types=1);

/**
 * SUD partner-side global ON/OFF (separate from Fahswe).
 * Default: enabled — existing games keep working until admin turns OFF.
 */

if (!function_exists('sud_visibility_ensure_schema')) {
    function sud_visibility_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS sud_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            INSERT IGNORE INTO sud_settings (setting_key, setting_value)
            VALUES ('provider_enabled', '1')
        ");

        $done = true;
    }
}

if (!function_exists('sud_get_setting')) {
    function sud_get_setting(mysqli $conn, string $key): ?string
    {
        $stmt = $conn->prepare('SELECT setting_value FROM sud_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            sud_visibility_ensure_schema($conn);
            $stmt = $conn->prepare('SELECT setting_value FROM sud_settings WHERE setting_key = ? LIMIT 1');
            if (!$stmt) {
                return null;
            }
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? (string) $row['setting_value'] : null;
    }
}

if (!function_exists('sud_set_setting')) {
    function sud_set_setting(mysqli $conn, string $key, string $value): void
    {
        $sql = '
            INSERT INTO sud_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            sud_visibility_ensure_schema($conn);
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return;
            }
        }
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('sud_provider_enabled')) {
    function sud_provider_enabled(?mysqli $conn = null): bool
    {
        $env = getenv('SUD_ENABLED');
        if ($env !== false && trim((string) $env) !== '') {
            return !in_array(strtolower(trim((string) $env)), ['0', 'false', 'no', 'off'], true);
        }

        if ($conn instanceof mysqli) {
            $dbValue = sud_get_setting($conn, 'provider_enabled');
            if ($dbValue !== null && $dbValue !== '') {
                return !in_array(strtolower(trim($dbValue)), ['0', 'false', 'no', 'off'], true);
            }
        }

        return true;
    }
}

if (!function_exists('sud_is_game_endpoint')) {
    function sud_is_game_endpoint(string $path): bool
    {
        static $endpoints = [
            'getcode',
            'getsstoken',
            'get_sstoken',
            'updatesstoken',
            'update_sstoken',
            'get_user_info',
            'getuserinfo',
            'report_game_info',
            'get_account',
            'getaccount',
            'get_score',
            'getscore',
            'update_score',
            'updatescore',
            'notify',
        ];

        return in_array(strtolower(trim($path)), $endpoints, true);
    }
}

if (!function_exists('sud_assert_provider_enabled')) {
    function sud_assert_provider_enabled(mysqli $conn): void
    {
        if (sud_provider_enabled($conn)) {
            return;
        }

        if (function_exists('sudExactResponse')) {
            sudExactResponse(1, 'SUD games are currently disabled', 1);
        }

        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode([
            'ret_code' => 1,
            'ret_msg' => 'SUD games are currently disabled',
            'sdk_error_code' => 1,
            'status' => 'error',
            'enabled' => false,
            'provider' => 'sud',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('sud_is_test_env')) {
    function sud_is_test_env(?mysqli $conn = null): bool
    {
        $env = getenv('SUD_IS_TEST_ENV');
        if ($env !== false && trim((string) $env) !== '') {
            return in_array(strtolower(trim((string) $env)), ['1', 'true', 'yes', 'on'], true);
        }

        if ($conn instanceof mysqli) {
            $dbValue = sud_get_setting($conn, 'is_test_env');
            if ($dbValue !== null && $dbValue !== '') {
                return in_array(strtolower(trim($dbValue)), ['1', 'true', 'yes', 'on'], true);
            }
        }

        return true;
    }
}

if (!function_exists('sud_get_gateway_base_url')) {
    function sud_get_gateway_base_url(?mysqli $conn = null): string
    {
        $custom = getenv('SUD_GATEWAY_URL');
        if ($custom !== false && trim((string) $custom) !== '') {
            return rtrim(trim((string) $custom), '/');
        }

        if ($conn instanceof mysqli) {
            $dbUrl = sud_get_setting($conn, 'gateway_url');
            if ($dbUrl !== null && trim($dbUrl) !== '') {
                return rtrim(trim($dbUrl), '/');
            }
        }

        if (sud_is_test_env($conn)) {
            return 'https://sim-mg-proxy.s00.tech/v1/app/server';
        }

        return 'https://in-000-mg-proxy.sudbiz.cloud/v1/app/server';
    }
}
