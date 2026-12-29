<?php
/**
 * Device ↔ account binding (max distinct users per device_id).
 *
 * Policy: max 3 DISTINCT user_id per device_id, enforced on new registration only.
 * Login of already-linked accounts is never blocked by this table.
 */

if (!isset($conn)) {
    require_once __DIR__ . '/config.php';
}

if (!defined('DEVICE_ACCOUNT_MAX')) {
    define('DEVICE_ACCOUNT_MAX', 2);
}

if (!function_exists('device_accounts_ensure_table')) {
    function device_accounts_ensure_table($conn): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        @$conn->query("
            CREATE TABLE IF NOT EXISTS device_accounts (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              device_id VARCHAR(128) NOT NULL,
              user_id INT UNSIGNED NOT NULL,
              platform VARCHAR(16) NULL,
              first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (id),
              UNIQUE KEY uq_device_user (device_id, user_id),
              KEY idx_device_id (device_id),
              KEY idx_user_id (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $ready = true;
    }
}

if (!function_exists('device_accounts_normalize_id')) {
    function device_accounts_normalize_id(?string $raw): string
    {
        if (function_exists('ipban_normalize_device_id')) {
            return ipban_normalize_device_id($raw);
        }
        $v = trim((string) $raw);
        if ($v === '' || strlen($v) < 8 || strlen($v) > 128) {
            return '';
        }
        return $v;
    }
}

if (!function_exists('device_accounts_count')) {
    /** Distinct user_id count for a device_id (only counts existing active users). */
    function device_accounts_count($conn, string $deviceId): int
    {
        $deviceId = device_accounts_normalize_id($deviceId);
        if ($deviceId === '') {
            return 0;
        }
        device_accounts_ensure_table($conn);
        $stmt = $conn->prepare(
            'SELECT COUNT(DISTINCT d.user_id) AS cnt 
             FROM device_accounts d 
             INNER JOIN users u ON u.id = d.user_id 
             WHERE d.device_id = ?'
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('s', $deviceId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['cnt'] ?? 0);
    }
}

if (!function_exists('device_accounts_purge_orphans')) {
    /** Remove bindings for users that have been deleted from the users table. */
    function device_accounts_purge_orphans($conn): int
    {
        $res = @$conn->query(
            'DELETE d FROM device_accounts d 
             LEFT JOIN users u ON u.id = d.user_id 
             WHERE u.id IS NULL'
        );
        return $res ? (int) $conn->affected_rows : 0;
    }
}

if (!function_exists('device_accounts_limit_payload')) {
    function device_accounts_limit_payload(int $count): array
    {
        return [
            'status'  => 'error',
            'code'    => 'DEVICE_ACCOUNT_LIMIT',
            'message' => 'Your device create account limit exceeded',
            'max'     => DEVICE_ACCOUNT_MAX,
            'count'   => $count,
        ];
    }
}

/**
 * Before creating a NEW user: reject if device already has >= max distinct accounts.
 * Missing/empty device_id → allow (log warning). Returns null if OK, or error payload.
 */
if (!function_exists('device_accounts_check_register')) {
    function device_accounts_check_register($conn, ?string $deviceId, string $context = 'register'): ?array
    {
        $deviceId = device_accounts_normalize_id($deviceId);
        if ($deviceId === '') {
            error_log(sprintf(
                '[device_accounts] WARNING: missing/empty device_id on %s (ip=%s) — allowing registration',
                $context,
                $_SERVER['REMOTE_ADDR'] ?? ''
            ));
            return null;
        }

        $cnt = device_accounts_count($conn, $deviceId);
        if ($cnt >= DEVICE_ACCOUNT_MAX) {
            return device_accounts_limit_payload($cnt);
        }
        return null;
    }
}

if (!function_exists('device_accounts_resolve_platform')) {
    function device_accounts_resolve_platform(?string $platform = null, $req = null): ?string
    {
        if ($platform !== null && $platform !== '') {
            if (function_exists('ipban_normalize_device_platform')) {
                $p = ipban_normalize_device_platform($platform);
                return $p !== '' ? $p : null;
            }
            $p = strtolower(trim($platform));
            return in_array($p, ['android', 'ios'], true) ? $p : null;
        }

        if (!is_array($req)) {
            $req = array_merge($_GET, $_POST);
        }

        if (function_exists('ipban_client_device_platform')) {
            $p = ipban_client_device_platform($req);
            if ($p !== '') {
                return $p;
            }
        }

        if (!empty($req['android_id']) || !empty($req['androidId'])) {
            return 'android';
        }
        if (!empty($req['ios_vendor_id']) || !empty($req['iosVendorId'])) {
            return 'ios';
        }
        return null;
    }
}

/**
 * Upsert (device_id, user_id). Idempotent — same pair does not consume a new slot.
 * Safe to call on login (refreshes last_seen_at only).
 */
if (!function_exists('device_accounts_record')) {
    function device_accounts_record($conn, ?string $deviceId, int $userId, ?string $platform = null, $req = null): bool
    {
        $deviceId = device_accounts_normalize_id($deviceId);
        if ($deviceId === '' || $userId <= 0) {
            return false;
        }

        device_accounts_ensure_table($conn);
        $plat = device_accounts_resolve_platform($platform, $req);

        $stmt = $conn->prepare(
            'INSERT INTO device_accounts (device_id, user_id, platform)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
               last_seen_at = CURRENT_TIMESTAMP,
               platform = COALESCE(VALUES(platform), platform)'
        );
        if (!$stmt) {
            return false;
        }
        // mysqli needs a real variable by-ref; null platform → SQL NULL
        $platParam = $plat;
        $stmt->bind_param('sis', $deviceId, $userId, $platParam);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool) $ok;
    }
}
