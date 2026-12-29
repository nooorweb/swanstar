<?php
/**
 * Mid-session ban enforcement (account + device).
 * Shared JSON for HTTP APIs, WebSockets, and check_ban.php.
 *
 * Cache TTL: 45s (within 30–60s budget).
 */

if (!defined('BAN_ENFORCE_CACHE_TTL')) {
    define('BAN_ENFORCE_CACHE_TTL', 45);
}

if (!function_exists('ban_enforce_load_deps')) {
    function ban_enforce_load_deps(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        if (!function_exists('api_cache_get') && is_file(__DIR__ . '/api_cache_helper.php')) {
            require_once __DIR__ . '/api_cache_helper.php';
        }
        if (!function_exists('ipban_check') && is_file(__DIR__ . '/ip_ban_helper.php')) {
            require_once __DIR__ . '/ip_ban_helper.php';
        }
        if (!function_exists('send_fcm_to_user') && is_file(__DIR__ . '/fcm_send_helper.php')) {
            $cfg = __DIR__ . '/fcm_config.php';
            if (is_file($cfg)) {
                include_once $cfg;
            }
            require_once __DIR__ . '/fcm_send_helper.php';
        }
        $loaded = true;
    }
}

if (!function_exists('ban_enforce_ensure_session_device_column')) {
    /** Store last login device_id on users for mid-session device checks. */
    function ban_enforce_ensure_session_device_column(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'last_device_id'");
        if ($col && $col->num_rows > 0) {
            $ready = true;
            return true;
        }
        @$conn->query(
            "ALTER TABLE users
             ADD COLUMN last_device_id VARCHAR(128) NULL DEFAULT NULL
             COMMENT 'Stable device id from last login (SSAID / IDFV)' AFTER api_token"
        );
        $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'last_device_id'");
        $ready = ($col && $col->num_rows > 0);
        if ($ready) {
            @$conn->query('ALTER TABLE users ADD INDEX idx_last_device_id (last_device_id)');
        }
        return $ready;
    }
}

if (!function_exists('ban_enforce_normalize_device_id')) {
    function ban_enforce_normalize_device_id(?string $raw): string
    {
        ban_enforce_load_deps();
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

if (!function_exists('ban_enforce_client_device_id')) {
    /** device_id / deviceId from query, body, or headers. */
    function ban_enforce_client_device_id($req = null): string
    {
        ban_enforce_load_deps();
        if (function_exists('ipban_client_device_id')) {
            return ipban_client_device_id($req);
        }
        if (!is_array($req)) {
            $req = array_merge($_GET, $_POST);
        }
        foreach (['device_id', 'deviceId', 'android_id', 'androidId', 'ios_vendor_id', 'iosVendorId'] as $key) {
            if (!empty($req[$key])) {
                $n = ban_enforce_normalize_device_id((string) $req[$key]);
                if ($n !== '') {
                    return $n;
                }
            }
        }
        return '';
    }
}

if (!function_exists('ban_enforce_store_session_device')) {
    function ban_enforce_store_session_device(mysqli $conn, int $userId, ?string $deviceId): void
    {
        $userId = (int) $userId;
        $deviceId = ban_enforce_normalize_device_id($deviceId);
        if ($userId <= 0 || $deviceId === '') {
            return;
        }
        if (!ban_enforce_ensure_session_device_column($conn)) {
            return;
        }
        $current = ban_enforce_session_device_id($conn, $userId);
        if (!function_exists('session_stable_device_id') && is_file(__DIR__ . '/session_auth_helper.php')) {
            require_once __DIR__ . '/session_auth_helper.php';
        }
        if (function_exists('session_stable_device_id')) {
            $deviceId = session_stable_device_id($conn, $current, $deviceId);
        }
        if ($deviceId === '' || $deviceId === $current) {
            return;
        }
        $stmt = $conn->prepare('UPDATE users SET last_device_id = ? WHERE id = ?');
        if ($stmt) {
            $stmt->bind_param('si', $deviceId, $userId);
            $stmt->execute();
            $stmt->close();
        }
        ban_enforce_cache_forget_user($userId);
        ban_enforce_cache_forget_device($deviceId);
    }
}

if (!function_exists('ban_enforce_session_device_id')) {
    /**
     * Preferred: last_device_id from login session.
     * Fallback: latest user_login_ips.device_id.
     */
    function ban_enforce_session_device_id(mysqli $conn, int $userId): string
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return '';
        }

        if (ban_enforce_ensure_session_device_column($conn)) {
            $stmt = $conn->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $dev = ban_enforce_normalize_device_id($row['last_device_id'] ?? '');
                if ($dev !== '') {
                    return $dev;
                }
            }
        }

        ban_enforce_load_deps();
        if (function_exists('ipban_ensure_tables')) {
            ipban_ensure_tables($conn);
        }
        $stmt = $conn->prepare(
            "SELECT device_id FROM user_login_ips
             WHERE user_id = ? AND device_id IS NOT NULL AND device_id != ''
             ORDER BY id DESC LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return ban_enforce_normalize_device_id($row['device_id'] ?? '');
        }
        return '';
    }
}

if (!function_exists('ban_enforce_cache_bypass')) {
    /** When true, lookup_user / lookup_device skip read cache (still write). */
    function ban_enforce_cache_bypass(?bool $set = null): bool
    {
        static $bypass = false;
        if ($set !== null) {
            $bypass = (bool) $set;
        }
        return $bypass;
    }
}

if (!function_exists('ban_enforce_cache_key')) {
    function ban_enforce_cache_key(string $kind, string $id): string
    {
        if (function_exists('api_cache_key')) {
            return api_cache_key('ban_enf_v1', ['k' => $kind, 'id' => $id]);
        }
        return 'ban_enf_v1:' . $kind . ':' . md5($id);
    }
}

if (!function_exists('ban_enforce_cache_get')) {
    function ban_enforce_cache_get(string $key): ?array
    {
        ban_enforce_load_deps();
        if (function_exists('api_cache_get')) {
            $v = api_cache_get($key);
            return is_array($v) ? $v : null;
        }
        return null;
    }
}

if (!function_exists('ban_enforce_cache_set')) {
    function ban_enforce_cache_set(string $key, array $value, int $ttl = BAN_ENFORCE_CACHE_TTL): void
    {
        ban_enforce_load_deps();
        if (function_exists('api_cache_set')) {
            api_cache_set($key, $value, $ttl);
        }
    }
}

if (!function_exists('ban_enforce_cache_forget_user')) {
    function ban_enforce_cache_forget_user(int $userId): void
    {
        ban_enforce_load_deps();
        $key = ban_enforce_cache_key('user', (string) (int) $userId);
        if (function_exists('api_cache_delete')) {
            api_cache_delete($key);
        }
    }
}

if (!function_exists('ban_enforce_cache_forget_device')) {
    function ban_enforce_cache_forget_device(string $deviceId): void
    {
        $deviceId = ban_enforce_normalize_device_id($deviceId);
        if ($deviceId === '') {
            return;
        }
        ban_enforce_load_deps();
        $key = ban_enforce_cache_key('device', $deviceId);
        if (function_exists('api_cache_delete')) {
            api_cache_delete($key);
        }
    }
}

if (!function_exists('ban_enforce_payload_user')) {
    function ban_enforce_payload_user(int $userId, ?string $reason, $expiresAt, $bannedAt): array
    {
        $reason = $reason !== null && trim((string) $reason) !== ''
            ? (string) $reason
            : 'Your account has been banned';
        $expires = $expiresAt !== null && (string) $expiresAt !== '' ? (string) $expiresAt : null;
        $bannedAtStr = $bannedAt !== null && (string) $bannedAt !== '' ? (string) $bannedAt : null;

        return [
            'status' => 'banned',
            'banned' => true,
            'is_banned' => true,
            'device_banned' => false,
            'ban_type' => 'user',
            'message' => 'Your account has been banned',
            'reason' => $reason,
            'ban_expires_at' => $expires,
            'banned_at' => $bannedAtStr,
            'user_id' => (int) $userId,
            'event' => 'user:banned',
            'type' => 'user:banned',
            'action' => 'force_logout',
            'ban_details' => [
                'user_id' => (int) $userId,
                'ban_reason' => $reason,
                'banned_until' => $expires,
                'ban_expires_at' => $expires,
            ],
        ];
    }
}

if (!function_exists('ban_enforce_payload_device')) {
    function ban_enforce_payload_device(int $userId, ?string $reason = null, $expiresAt = null, $bannedAt = null): array
    {
        $msg = 'This device has been banned';
        $reason = $reason !== null && trim((string) $reason) !== '' ? (string) $reason : $msg;
        $expires = $expiresAt !== null && (string) $expiresAt !== '' ? (string) $expiresAt : null;
        $bannedAtStr = $bannedAt !== null && (string) $bannedAt !== '' ? (string) $bannedAt : null;

        return [
            'status' => 'banned',
            'banned' => true,
            'is_banned' => true,
            'device_banned' => true,
            'ban_type' => 'device',
            'message' => $msg,
            'reason' => $reason,
            'ban_expires_at' => $expires,
            'banned_at' => $bannedAtStr,
            'user_id' => $userId > 0 ? (int) $userId : null,
            'event' => 'device:banned',
            'type' => 'device:banned',
            'action' => 'force_logout',
            'ban_details' => [
                'user_id' => $userId > 0 ? (int) $userId : null,
                'ban_reason' => $reason,
                'banned_until' => $expires,
                'ban_expires_at' => $expires,
            ],
        ];
    }
}

if (!function_exists('ban_enforce_lookup_user')) {
    /**
     * @return array{banned:bool,reason:?string,ban_expires_at:?string,banned_at:?string}|null
     */
    function ban_enforce_lookup_user(mysqli $conn, int $userId): ?array
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return null;
        }

        $cacheKey = ban_enforce_cache_key('user', (string) $userId);
        if (!ban_enforce_cache_bypass()) {
            $cached = ban_enforce_cache_get($cacheKey);
            if (is_array($cached) && array_key_exists('banned', $cached)) {
                return $cached;
            }
        }

        $stmt = $conn->prepare(
            'SELECT id, is_banned, ban_reason, ban_expires_at, banned_at
             FROM users WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return ['banned' => false, 'reason' => null, 'ban_expires_at' => null, 'banned_at' => null];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $out = ['banned' => false, 'reason' => null, 'ban_expires_at' => null, 'banned_at' => null];
            ban_enforce_cache_set($cacheKey, $out);
            return $out;
        }

        $isBanned = (int) ($row['is_banned'] ?? 0) === 1;
        if ($isBanned && !empty($row['ban_expires_at'])) {
            $expires = strtotime((string) $row['ban_expires_at']);
            if ($expires !== false && $expires < time()) {
                $unban = $conn->prepare(
                    'UPDATE users
                     SET is_banned = 0, ban_reason = NULL, banned_by = NULL,
                         banned_at = NULL, ban_expires_at = NULL, last_unban_at = NOW()
                     WHERE id = ?'
                );
                if ($unban) {
                    $unban->bind_param('i', $userId);
                    $unban->execute();
                    $unban->close();
                }
                $isBanned = false;
            }
        }

        $out = [
            'banned' => $isBanned,
            'reason' => $isBanned ? ($row['ban_reason'] ?? null) : null,
            'ban_expires_at' => $isBanned ? ($row['ban_expires_at'] ?? null) : null,
            'banned_at' => $isBanned ? ($row['banned_at'] ?? null) : null,
        ];
        ban_enforce_cache_set($cacheKey, $out);
        return $out;
    }
}

if (!function_exists('ban_enforce_lookup_device')) {
    /**
     * @return array{banned:bool,reason:?string,ban_expires_at:?string,banned_at:?string}|null
     */
    function ban_enforce_lookup_device(mysqli $conn, string $deviceId): ?array
    {
        $deviceId = ban_enforce_normalize_device_id($deviceId);
        if ($deviceId === '') {
            return ['banned' => false, 'reason' => null, 'ban_expires_at' => null, 'banned_at' => null];
        }

        $cacheKey = ban_enforce_cache_key('device', $deviceId);
        if (!ban_enforce_cache_bypass()) {
            $cached = ban_enforce_cache_get($cacheKey);
            if (is_array($cached) && array_key_exists('banned', $cached)) {
                return $cached;
            }
        }

        ban_enforce_load_deps();
        $bans = function_exists('ipban_check') ? ipban_check($conn, '', null, $deviceId) : null;
        if ($bans === null || $bans === []) {
            $out = ['banned' => false, 'reason' => null, 'ban_expires_at' => null, 'banned_at' => null];
            ban_enforce_cache_set($cacheKey, $out);
            return $out;
        }

        $deviceBan = null;
        foreach ($bans as $ban) {
            if (($ban['ban_type'] ?? '') === 'device') {
                $deviceBan = $ban;
                break;
            }
        }
        if ($deviceBan === null) {
            $out = ['banned' => false, 'reason' => null, 'ban_expires_at' => null, 'banned_at' => null];
            ban_enforce_cache_set($cacheKey, $out);
            return $out;
        }

        $out = [
            'banned' => true,
            'reason' => $deviceBan['ban_reason'] ?? 'This device has been banned',
            'ban_expires_at' => $deviceBan['ban_expires_at'] ?? null,
            'banned_at' => $deviceBan['banned_at'] ?? null,
        ];
        ban_enforce_cache_set($cacheKey, $out);
        return $out;
    }
}

if (!function_exists('ban_enforce_check')) {
    /**
     * Check account + device ban. Returns shared banned payload or null if clean.
     * Device ban takes precedence when both apply (client shows device dialog).
     *
     * @param string|null $deviceId  Request device_id; if empty and userId>0, uses session last_device_id
     */
    function ban_enforce_check(mysqli $conn, int $userId = 0, ?string $deviceId = null): ?array
    {
        $userId = (int) $userId;
        $dev = ban_enforce_normalize_device_id($deviceId);
        if ($dev === '' && $userId > 0) {
            $dev = ban_enforce_session_device_id($conn, $userId);
        }

        if ($dev !== '') {
            $d = ban_enforce_lookup_device($conn, $dev);
            if (!empty($d['banned'])) {
                return ban_enforce_payload_device(
                    $userId,
                    $d['reason'] ?? null,
                    $d['ban_expires_at'] ?? null,
                    $d['banned_at'] ?? null
                );
            }
        }

        if ($userId > 0) {
            $u = ban_enforce_lookup_user($conn, $userId);
            if (!empty($u['banned'])) {
                return ban_enforce_payload_user(
                    $userId,
                    $u['reason'] ?? null,
                    $u['ban_expires_at'] ?? null,
                    $u['banned_at'] ?? null
                );
            }
        }

        return null;
    }
}

if (!function_exists('ban_enforce_send_http')) {
    function ban_enforce_send_http(array $payload, int $httpCode = 403): void
    {
        if (!headers_sent()) {
            http_response_code($httpCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('ban_enforce_exit_if_banned')) {
    /** Exit with banned JSON if user or device is banned. */
    function ban_enforce_exit_if_banned(mysqli $conn, int $userId = 0, ?string $deviceId = null): void
    {
        $payload = ban_enforce_check($conn, $userId, $deviceId);
        if ($payload === null) {
            return;
        }
        ban_enforce_send_http($payload, 403);
        exit;
    }
}

if (!function_exists('ban_enforce_resolve_login_token_user')) {
    /**
     * Resolve acting user from per-user login api_token (not static $API_TOKEN).
     */
    function ban_enforce_resolve_login_token_user(mysqli $conn): int
    {
        global $API_TOKEN;
        $staticToken = trim((string) ($API_TOKEN ?? ''));

        $candidates = [];
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        $auth = $headers['Authorization'] ?? $headers['authorization']
            ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (is_string($auth) && preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
            $candidates[] = trim($m[1]);
        } elseif (is_string($auth) && $auth !== '') {
            $candidates[] = trim($auth);
        }

        // Only GET/POST/headers — never php://input (would break JSON body readers).
        foreach (['api_token', 'login_token', 'auth_token', 'user_token', 'token'] as $key) {
            if (!empty($_GET[$key])) {
                $candidates[] = trim((string) $_GET[$key]);
            }
            if (!empty($_POST[$key])) {
                $candidates[] = trim((string) $_POST[$key]);
            }
        }

        $candidates = array_values(array_unique(array_filter($candidates, static fn ($t) => $t !== '')));
        foreach ($candidates as $token) {
            if ($staticToken !== '' && hash_equals($staticToken, $token)) {
                continue;
            }
            if (strlen($token) < 16) {
                continue;
            }
            $stmt = $conn->prepare('SELECT id FROM users WHERE api_token = ? LIMIT 1');
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('s', $token);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && (int) $row['id'] > 0) {
                return (int) $row['id'];
            }
        }
        return 0;
    }
}

if (!function_exists('ban_enforce_http_middleware')) {
    /**
     * Run on authenticated API requests (from config.php).
     * - Always checks request device_id when present
     * - Checks account (+ session device) when login api_token resolves a user
     */
    function ban_enforce_http_middleware(mysqli $conn): void
    {
        if (defined('SKIP_BAN_ENFORCE') && SKIP_BAN_ENFORCE) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            return;
        }

        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? ''));
        $skip = [
            'login.php',
            'register.php',
            'signin_password.php',
            'check_ban.php',
            'check_user_ban_status.php',
            'check_session.php',
            'config.php',
            'ban_enforcement_helper.php',
            'admin_ban_user.php',
            'admin_ban_user_g.php',
            '101admin_ban_user.php',
            'admin_unban_user.php',
            'admin_unban_user_g.php',
            '101admin_unban_user.php',
            'admin_ban_ip.php',
            'Ban_User_ API.php',
            'ban_user.php',
        ];
        if (in_array($script, $skip, true)) {
            return;
        }
        // Admin UI / non-API pages under /admin/
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (str_contains($uri, '/admin/')) {
            return;
        }

        $deviceId = ban_enforce_client_device_id();
        $userId = ban_enforce_resolve_login_token_user($conn);

        // Device-only check even without user token
        if ($userId <= 0 && $deviceId !== '') {
            $d = ban_enforce_lookup_device($conn, $deviceId);
            if (!empty($d['banned'])) {
                ban_enforce_send_http(
                    ban_enforce_payload_device(0, $d['reason'] ?? null, $d['ban_expires_at'] ?? null, $d['banned_at'] ?? null),
                    403
                );
                exit;
            }
            return;
        }

        if ($userId > 0) {
            ban_enforce_exit_if_banned($conn, $userId, $deviceId !== '' ? $deviceId : null);
        }
    }
}

if (!function_exists('ban_enforce_ws_payload')) {
    /** Same shape + optional socket event aliases. */
    function ban_enforce_ws_payload(array $payload): array
    {
        if (empty($payload['event'])) {
            $payload['event'] = !empty($payload['device_banned']) ? 'device:banned' : 'user:banned';
        }
        if (empty($payload['type'])) {
            $payload['type'] = $payload['event'];
        }
        return $payload;
    }
}

if (!function_exists('ban_enforce_ws_reject')) {
    /**
     * Send one ban JSON frame and close the socket.
     * $sendCb: callable(string $json): void
     * $closeCb: callable(): void
     */
    function ban_enforce_ws_reject($sendCb, $closeCb, array $payload): void
    {
        $payload = ban_enforce_ws_payload($payload);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        try {
            if (is_callable($sendCb)) {
                $sendCb($json);
            }
        } catch (Throwable $e) {
            // ignore send errors
        }
        try {
            if (is_callable($closeCb)) {
                $closeCb();
            }
        } catch (Throwable $e) {
            // ignore close errors
        }
    }
}

if (!function_exists('ban_enforce_invalidate_tokens')) {
    /** Invalidate active api_token so old sessions fail auth immediately. */
    function ban_enforce_invalidate_tokens(mysqli $conn, int $userId): bool
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return false;
        }
        $token = bin2hex(random_bytes(16));
        $stmt = $conn->prepare('UPDATE users SET api_token = ? WHERE id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $token, $userId);
        $ok = $stmt->execute();
        $stmt->close();
        ban_enforce_cache_forget_user($userId);
        return (bool) $ok;
    }
}

if (!function_exists('ban_enforce_notify_push')) {
    /** FCM data push so client can force-logout immediately. */
    function ban_enforce_notify_push(mysqli $conn, int $userId, array $payload): array
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return ['sent' => false, 'message' => 'no_user'];
        }
        ban_enforce_load_deps();
        if (!function_exists('send_fcm_to_user')) {
            return ['sent' => false, 'message' => 'fcm_helper_missing'];
        }

        $title = !empty($payload['device_banned']) ? 'Device banned' : 'Account banned';
        $body = (string) ($payload['message'] ?? 'You have been banned');
        $data = [
            'type' => (string) ($payload['type'] ?? 'banned'),
            'event' => (string) ($payload['event'] ?? 'banned'),
            'status' => 'banned',
            'banned' => 'true',
            'is_banned' => 'true',
            'device_banned' => !empty($payload['device_banned']) ? 'true' : 'false',
            'ban_type' => (string) ($payload['ban_type'] ?? 'user'),
            'message' => $body,
            'reason' => (string) ($payload['reason'] ?? $body),
            'user_id' => (string) $userId,
            'action' => 'force_logout',
            'ban_expires_at' => (string) ($payload['ban_expires_at'] ?? ''),
        ];

        $out = send_fcm_to_user($conn, $userId, $title, $body, $data);
        return [
            'sent' => !empty($out['success']),
            'message' => $out['message'] ?? '',
        ];
    }
}

if (!function_exists('ban_enforce_kick_user')) {
    /**
     * Optional faster kick on admin ban: invalidate token + FCM + clear ban cache.
     */
    function ban_enforce_kick_user(mysqli $conn, int $userId, ?array $payload = null): array
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return ['ok' => false];
        }
        ban_enforce_cache_forget_user($userId);
        $dev = ban_enforce_session_device_id($conn, $userId);
        if ($dev !== '') {
            ban_enforce_cache_forget_device($dev);
        }

        if ($payload === null) {
            $payload = ban_enforce_check($conn, $userId, $dev !== '' ? $dev : null)
                ?? ban_enforce_payload_user($userId, 'Your account has been banned', null, date('Y-m-d H:i:s'));
        }

        $invalidated = ban_enforce_invalidate_tokens($conn, $userId);
        $push = ban_enforce_notify_push($conn, $userId, $payload);

        // Best-effort room eject (existing seat WS kick path)
        $ejected = [];
        try {
            if (!function_exists('sukoon_eject_user_from_live_rooms')
                && is_file(__DIR__ . '/account_ban_room_helper.php')) {
                require_once __DIR__ . '/account_ban_room_helper.php';
            }
            if (function_exists('sukoon_eject_user_from_live_rooms')) {
                $ejected = sukoon_eject_user_from_live_rooms($conn, $userId, [
                    'reason' => $payload['ban_type'] ?? 'banned',
                    'message' => $payload['message'] ?? 'You have been banned',
                    'ban_payload' => $payload,
                ]);
            }
        } catch (Throwable $e) {
            $ejected = [];
        }

        return [
            'ok' => true,
            'token_invalidated' => $invalidated,
            'fcm' => $push,
            'ejected_rooms' => $ejected,
        ];
    }
}

if (!function_exists('ban_enforce_kick_device')) {
    /** After device ban: kick all users last seen on that device_id. */
    function ban_enforce_kick_device(mysqli $conn, string $deviceId, ?string $reason = null): array
    {
        $deviceId = ban_enforce_normalize_device_id($deviceId);
        if ($deviceId === '') {
            return ['ok' => false, 'users' => []];
        }
        ban_enforce_cache_forget_device($deviceId);

        $userIds = [];
        if (ban_enforce_ensure_session_device_column($conn)) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE last_device_id = ?');
            if ($stmt) {
                $stmt->bind_param('s', $deviceId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $userIds[] = (int) $row['id'];
                }
                $stmt->close();
            }
        }
        $stmt = $conn->prepare(
            "SELECT DISTINCT user_id FROM user_login_ips
             WHERE device_id = ? AND user_id > 0"
        );
        if ($stmt) {
            $stmt->bind_param('s', $deviceId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $userIds[] = (int) $row['user_id'];
            }
            $stmt->close();
        }
        $userIds = array_values(array_unique(array_filter($userIds)));

        $payload = ban_enforce_payload_device(0, $reason, null, date('Y-m-d H:i:s'));
        $kicked = [];
        foreach ($userIds as $uid) {
            $p = $payload;
            $p['user_id'] = $uid;
            $p['ban_details']['user_id'] = $uid;
            $kicked[$uid] = ban_enforce_kick_user($conn, $uid, $p);
        }
        return ['ok' => true, 'users' => $kicked];
    }
}
