<?php
/**
 * Single-device session helper.
 * - Rotates api_token on login
 * - Notifies previous device via FCM
 * - Standard 401 session_replaced response for old tokens
 */

if (!defined('SESSION_REPLACED_MESSAGE')) {
    define('SESSION_REPLACED_MESSAGE', 'Someone has logged in with another device');
}

if (!function_exists('session_is_single_device_enforced')) {
    /**
     * Check if single-device session enforcement is active.
     * Controlled via app_settings 'single_device_login_enabled' ('1' = enabled, '0' = disabled).
     * Defaults to false (0) to allow seamless multi-device usage without kicking users out.
     */
    function session_is_single_device_enforced(?mysqli $conn = null): bool
    {
        if (!$conn) {
            global $conn;
        }
        if (!$conn instanceof mysqli) {
            return false;
        }
        $chk = @$conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'single_device_login_enabled' LIMIT 1");
        if ($chk && ($r = $chk->fetch_row())) {
            return ((string) ($r[0] ?? '0') === '1');
        }
        return false;
    }
}

function session_auth_load_fcm_helpers(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $cfg = __DIR__ . '/fcm_config.php';
    if (is_file($cfg)) {
        include_once $cfg;
    }
    $helper = __DIR__ . '/fcm_send_helper.php';
    if (is_file($helper)) {
        include_once $helper;
    }
    $loaded = true;
}

function session_replaced_payload(): array
{
    return [
        'status' => 'error',
        'code' => 'session_replaced',
        'message' => SESSION_REPLACED_MESSAGE,
        'action' => 'force_logout',
    ];
}

function session_send_replaced_response(int $httpCode = 401): void
{
    if (!headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json');
    }
    echo json_encode(session_replaced_payload(), JSON_UNESCAPED_UNICODE);
}

/**
 * Notify previous device that session was replaced.
 * Uses OLD fcm token (before overwrite).
 */
function session_notify_previous_device(?string $oldFcmToken, int $userId): array
{
    $oldFcmToken = trim((string) $oldFcmToken);
    if ($oldFcmToken === '') {
        return ['sent' => false, 'message' => 'no_previous_fcm'];
    }

    session_auth_load_fcm_helpers();
    if (!function_exists('send_fcm_to_token')) {
        return ['sent' => false, 'message' => 'fcm_helper_missing'];
    }

    $title = 'Logged out';
    $body = SESSION_REPLACED_MESSAGE;
    $data = [
        'type' => 'session_replaced',
        'code' => 'session_replaced',
        'action' => 'force_logout',
        'user_id' => (string) $userId,
        'message' => SESSION_REPLACED_MESSAGE,
    ];

    $out = send_fcm_to_token($oldFcmToken, $title, $body, $data);
    return [
        'sent' => !empty($out['success']),
        'message' => $out['message'] ?? '',
        'response' => $out['response'] ?? null,
    ];
}

function session_record_recent_notification(int $userId): void
{
    $file = sys_get_temp_dir() . '/session_notified_' . (int) $userId;
    @file_put_contents($file, (string) time());
}

function session_was_recently_notified(int $userId): bool
{
    $file = sys_get_temp_dir() . '/session_notified_' . (int) $userId;
    if (!file_exists($file)) {
        return false;
    }
    $ts = (int) @file_get_contents($file);
    return (time() - $ts) < 60;
}

function session_record_replaced_token(int $userId, string $oldToken): void
{
    $oldToken = trim($oldToken);
    if ($oldToken === '') {
        return;
    }
    $file = sys_get_temp_dir() . '/session_grace_' . (int) $userId;
    @file_put_contents($file, json_encode(['token' => $oldToken, 'time' => time()]));
}

function session_is_token_recently_valid(int $userId, string $token): bool
{
    $token = trim($token);
    if ($token === '') {
        return false;
    }
    $file = sys_get_temp_dir() . '/session_grace_' . (int) $userId;
    if (!file_exists($file)) {
        return false;
    }
    $data = @json_decode((string) @file_get_contents($file), true);
    if (!is_array($data) || empty($data['token']) || empty($data['time'])) {
        return false;
    }
    // 60-second grace window for in-flight requests during token handover
    if ((time() - (int) $data['time']) > 60) {
        return false;
    }
    return hash_equals((string) $data['token'], $token);
}

/**
 * Push immediate force-logout / session-replaced event to active WebSockets.
 * This disconnects the old phone in real-time without waiting for user action.
 */
function session_ws_is_current_device(?mysqli $conn, string $connectionDeviceId, string $keepDeviceId): bool
{
    $connectionDeviceId = trim($connectionDeviceId);
    $keepDeviceId = trim($keepDeviceId);
    if ($connectionDeviceId === '') {
        return true;
    }
    if ($keepDeviceId !== '' && hash_equals($keepDeviceId, $connectionDeviceId)) {
        return true;
    }
    if ($connectionDeviceId !== '' && $conn instanceof mysqli && session_device_is_shared($conn, $connectionDeviceId)) {
        return false;
    }
    return false;
}

function session_notify_previous_device_ws(int $userId, string $keepDeviceId = ''): void
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return;
    }
    $helper = __DIR__ . '/websocket_push_helper.php';
    if (!is_file($helper)) {
        return;
    }
    require_once $helper;
    if (!function_exists('ws_push_event') || !function_exists('ws_port')) {
        return;
    }

    $payload = [
        'event' => 'session_replaced',
        'type' => 'session_replaced',
        'action' => 'force_logout',
        'code' => 'session_replaced',
        'user_id' => $userId,
        'message' => defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device',
        'reason' => 'session_replaced',
        'keep_device_id' => trim($keepDeviceId),
    ];

    // 1. Kick on /ws/chat (port 28088) — all active app clients maintain this connection
    @ws_push_event(ws_port('chat'), 'session_replaced', $payload, [
        'deliver_to_user_id' => $userId,
        'user_id' => $userId,
    ]);

    // 2. Kick on /ws/rooms (port 28084) — all background & active room discovery clients
    if (function_exists('ws_push_rooms_to_users')) {
        @ws_push_rooms_to_users('session_replaced', $payload, [$userId]);
    }
    @ws_push_event(ws_port('rooms'), 'session_replaced', $payload, [
        'deliver_to_user_id' => $userId,
        'user_id' => $userId,
    ]);

    // 3. Kick on /ws/seat (port 28083) — voice rooms & mic seats
    @ws_push_event(ws_port('seats'), 'session_replaced', $payload, [
        'deliver_to_user_id' => $userId,
        'user_id' => $userId,
    ]);

    // 4. Kick on /ws/gifts (port 28085) — gift effects
    @ws_push_event(ws_port('gifts'), 'session_replaced', $payload, [
        'deliver_to_user_id' => $userId,
        'user_id' => $userId,
    ]);
}

/**
 * A device id used by many accounts is a shared fallback, not one phone.
 * It must not replace a user's real device or force a logout.
 */
function session_device_is_shared(mysqli $conn, string $deviceId): bool
{
    static $cache = [];
    $deviceId = trim($deviceId);
    if ($deviceId === '') {
        return false;
    }
    if (isset($cache[$deviceId]) && (time() - (int) $cache[$deviceId][0]) < 600) {
        return (bool) $cache[$deviceId][1];
    }
    $shared = false;
    // Stop at 4 accounts. A full COUNT on a busy device id was holding up login.
    $stmt = $conn->prepare(
        'SELECT user_id
         FROM user_login_ips
         WHERE device_id = ? AND logged_at > (NOW() - INTERVAL 14 DAY)
         GROUP BY user_id
         LIMIT 4'
    );
    if ($stmt) {
        $stmt->bind_param('s', $deviceId);
        $stmt->execute();
        $res = $stmt->get_result();
        $shared = $res && $res->num_rows >= 4;
        $stmt->close();
    }
    $cache[$deviceId] = [time(), $shared];
    return $shared;
}

/**
 * The one device id that stays on the account.
 * A shared fallback never replaces a real id. A real id replaces a shared one.
 */
function session_stable_device_id(mysqli $conn, string $currentDeviceId, string $incomingDeviceId): string
{
    $current = trim($currentDeviceId);
    $incoming = trim($incomingDeviceId);
    if ($incoming === '') {
        return $current;
    }
    if ($current === '' || $current === $incoming) {
        return $incoming;
    }
    $incomingShared = session_device_is_shared($conn, $incoming);
    $currentShared = session_device_is_shared($conn, $current);
    if ($incomingShared && !$currentShared) {
        return $current;
    }
    if ($currentShared && !$incomingShared) {
        return $incoming;
    }
    if ($incomingShared && $currentShared) {
        // Both ids were used by several accounts. The phone logging in now is the
        // active one; keeping the older id left coin send stuck on a dead phone.
        return $incoming;
    }
    return $incoming;
}

/**
 * True only when both ids are real phones and they differ.
 * A shared fallback id is the same session, not a second device.
 */
function session_device_conflict(mysqli $conn, string $activeDeviceId, string $incomingDeviceId): bool
{
    $active = trim($activeDeviceId);
    $incoming = trim($incomingDeviceId);
    if ($active === '' || $incoming === '' || $active === $incoming) {
        return false;
    }
    if (session_device_is_shared($conn, $incoming) || session_device_is_shared($conn, $active)) {
        return false;
    }
    return true;
}

/**
 * Issue a fresh api_token for the user (invalidates previous sessions).
 * Optionally updates fcm_token after notifying the previous device.
 *
 * @return array{token:string, previous_notified:bool, device_id:string}
 */
function session_issue_new_token(
    mysqli $conn,
    int $userId,
    string $newFcmToken = '',
    string $newDeviceId = ''
): array {
    $userId = (int) $userId;
    $oldFcmToken = '';
    $oldApiToken = '';
    $oldDeviceId = '';

    // Align with update_fcm_token.php / send_fcm_to_user — create column if missing.
    static $loginSchema = null;
    if ($loginSchema === null) {
        session_auth_load_fcm_helpers();
        $hasFcm = function_exists('fcm_ensure_users_token_column')
            ? fcm_ensure_users_token_column($conn)
            : false;
        if (!$hasFcm) {
            $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'fcm_token'");
            if ($col && $col->num_rows > 0) {
                $hasFcm = true;
            } else {
                @$conn->query("ALTER TABLE users ADD COLUMN fcm_token VARCHAR(500) NULL DEFAULT NULL");
                $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'fcm_token'");
                $hasFcm = ($col && $col->num_rows > 0);
            }
        }

        $colDev = @$conn->query("SHOW COLUMNS FROM users LIKE 'last_device_id'");
        $loginSchema = [
            'fcm' => $hasFcm,
            'device' => ($colDev && $colDev->num_rows > 0),
        ];
    }
    $hasFcm = $loginSchema['fcm'];
    $hasLastDevice = $loginSchema['device'];

    if ($hasLastDevice && $hasFcm) {
        $stmt = $conn->prepare('SELECT api_token, fcm_token, last_device_id FROM users WHERE id = ? LIMIT 1');
    } elseif ($hasFcm) {
        $stmt = $conn->prepare('SELECT api_token, fcm_token FROM users WHERE id = ? LIMIT 1');
    } else {
        $stmt = $conn->prepare('SELECT api_token FROM users WHERE id = ? LIMIT 1');
    }

    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $oldApiToken = trim((string) ($row['api_token'] ?? ''));
            $oldFcmToken = trim((string) ($row['fcm_token'] ?? ''));
            $oldDeviceId = trim((string) ($row['last_device_id'] ?? ''));
        }
    }

    $newFcmToken = trim($newFcmToken);
    $newDeviceId = trim($newDeviceId);

    // A device id seen on several accounts is a shared fallback, not a ban.
    // session_stable_device_id / session_device_conflict already ignore it.
    // Rejecting here blocked a real phone once four accounts had used it,
    // while the same password still worked from every other device.

    // One stable device per account. A shared fallback id is ignored.
    // Only a different real phone rotates the token and logs the old phone out.
    $storeDeviceId = session_stable_device_id($conn, $oldDeviceId, $newDeviceId);
    $isDifferentDevice = session_device_conflict($conn, $oldDeviceId, $newDeviceId);

    if (!$isDifferentDevice && $oldApiToken !== '') {
        $token = $oldApiToken;
    } else {
        $token = bin2hex(random_bytes(16));
        if ($oldApiToken !== '') {
            session_record_replaced_token($userId, $oldApiToken);
        }
    }

    if ($hasLastDevice && $storeDeviceId !== '' && ($storeDeviceId !== $oldDeviceId || $token !== $oldApiToken)) {
        $update = $conn->prepare('UPDATE users SET api_token = ?, last_device_id = ? WHERE id = ?');
        if ($update) {
            $update->bind_param('ssi', $token, $storeDeviceId, $userId);
            $update->execute();
            $update->close();
        }
    } elseif ($token !== $oldApiToken) {
        $update = $conn->prepare('UPDATE users SET api_token = ? WHERE id = ?');
        if ($update) {
            $update->bind_param('si', $token, $userId);
            $update->execute();
            $update->close();
        }
    }

    // Notify and force logout previous device immediately across all layers when a new device logs in
    $notified = false;
    if ($oldApiToken !== '' && $isDifferentDevice) {
        // 1. Vacate seats and eject user from active voice rooms in DB
        if (!function_exists('sukoon_eject_user_from_live_rooms') && is_file(__DIR__ . '/account_ban_room_helper.php')) {
            require_once __DIR__ . '/account_ban_room_helper.php';
        }
        if (function_exists('sukoon_eject_user_from_live_rooms')) {
            try {
                sukoon_eject_user_from_live_rooms($conn, $userId, [
                    'reason' => 'session_replaced',
                    'message' => SESSION_REPLACED_MESSAGE,
                ]);
            } catch (\Throwable $e) {}
        }

        // 2. Instant WebSocket kick (forces old phone off room/app immediately)
        session_notify_previous_device_ws($userId, $storeDeviceId);

        // 3. Invalidate ban / session probe cache so check_ban.php catches change immediately
        if (!function_exists('ban_enforce_cache_forget_user') && is_file(__DIR__ . '/ban_enforcement_helper.php')) {
            require_once __DIR__ . '/ban_enforcement_helper.php';
        }
        if (function_exists('ban_enforce_cache_forget_user')) {
            ban_enforce_cache_forget_user($userId);
        }

        // 4. FCM push notification
        if ($oldFcmToken !== '') {
            $result = session_notify_previous_device($oldFcmToken, $userId);
            $notified = !empty($result['sent']);
            if ($notified) {
                session_record_recent_notification($userId);
            }
        }
    }

    if ($hasFcm && $newFcmToken !== '') {
        if (function_exists('fcm_save_user_token')) {
            fcm_save_user_token($conn, $userId, $newFcmToken);
        } else {
            $fcm = $conn->prepare('UPDATE users SET fcm_token = ? WHERE id = ?');
            if ($fcm) {
                $fcm->bind_param('si', $newFcmToken, $userId);
                $fcm->execute();
                $fcm->close();
            }
        }
    }

    return [
        'token' => $token,
        'previous_notified' => $notified,
        'device_id' => $storeDeviceId,
        'rejected' => false,
    ];
}

function session_deny_shared_device(array $session): array
{
    if (empty($session['rejected'])) {
        return $session;
    }
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode([
        'status' => 'error',
        'code' => 'shared_device_rejected',
        'action' => 'force_logout',
        'message' => 'This device is not allowed for this account.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function session_latest_login_device(mysqli $conn, int $userId): string
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return '';
    }
    $stmt = $conn->prepare(
        'SELECT device_id FROM user_login_ips
         WHERE user_id = ? AND device_id <> ""
         ORDER BY logged_at DESC
         LIMIT 1'
    );
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return trim((string) ($row['device_id'] ?? ''));
}

function session_account_device_allowed(mysqli $conn, int $userId, string $deviceId): bool
{
    $userId = (int) $userId;
    $deviceId = trim($deviceId);
    if ($userId <= 0) {
        return false;
    }
    $last = '';
    $stmt = $conn->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $last = trim((string) ($row['last_device_id'] ?? ''));
    }
    // The phone of the latest login is the active phone. A stale linked id must
    // not keep blocking coin send after the account has already moved.
    $active = session_latest_login_device($conn, $userId);
    if ($active !== '' && ($last === '' || !hash_equals(strtolower($last), strtolower($active)))) {
        $save = $conn->prepare('UPDATE users SET last_device_id = ? WHERE id = ?');
        if ($save) {
            $save->bind_param('si', $active, $userId);
            $save->execute();
            $save->close();
            $last = $active;
        }
    }
    // Coin send often has no device id, and the phone IP changes. The old rule
    // only allowed the same IP for 12 hours, so every seller was blocked the
    // next day. A seller who has logged in can send. A request that brings a
    // device id becomes the linked phone when the account has none yet.
    if ($last !== '' || $active !== '') {
        return true;
    }
    if ($deviceId === '') {
        return false;
    }
    $save = $conn->prepare('UPDATE users SET last_device_id = ? WHERE id = ?');
    if ($save) {
        $save->bind_param('si', $deviceId, $userId);
        $save->execute();
        $save->close();
    }
    return true;
}

/**
 * Validate Bearer token. Returns user row or null.
 * If $exitOnFail is true, sends 401 session_replaced and exits.
 */
function session_validate_bearer_token(mysqli $conn, bool $exitOnFail = true): ?array
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (!is_array($headers)) {
        $headers = [];
    }
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

    if (!$authHeader || !preg_match('/Bearer\s+(\S+)/i', $authHeader, $matches)) {
        if ($exitOnFail) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json');
            }
            echo json_encode([
                'status' => 'error',
                'code' => 'token_missing',
                'message' => 'Authorization token missing',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return null;
    }

    $token = $matches[1];
    $stmt = $conn->prepare('SELECT * FROM users WHERE api_token = ? LIMIT 1');
    if (!$stmt) {
        if ($exitOnFail) {
            session_send_replaced_response(401);
            exit;
        }
        return null;
    }
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        if ($exitOnFail) {
            if (session_is_single_device_enforced($conn)) {
                session_send_replaced_response(401);
            } else {
                if (!headers_sent()) {
                    http_response_code(401);
                    header('Content-Type: application/json');
                }
                echo json_encode([
                    'status' => 'error',
                    'code' => 'unauthorized',
                    'message' => 'Invalid or expired session token',
                ], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }
        return null;
    }

    // Mid-session account + device ban
    if (!function_exists('ban_enforce_exit_if_banned')) {
        $banHelper = __DIR__ . '/ban_enforcement_helper.php';
        if (is_file($banHelper)) {
            require_once $banHelper;
        }
    }
    if (function_exists('ban_enforce_exit_if_banned') && $exitOnFail) {
        ban_enforce_exit_if_banned($conn, (int) ($user['id'] ?? 0));
    }

    return $user;
}
