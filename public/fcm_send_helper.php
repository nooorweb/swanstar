<?php
/**
 * FCM Push Notification Helper
 * Uses firebase_service_account.json with FCM v1 HTTP API (OAuth2).
 * Load fcm_config.php (defines FCM_SERVICE_ACCOUNT_PATH).
 */

if (!defined('FCM_SERVICE_ACCOUNT_PATH') && is_file(__DIR__ . '/fcm_config.php')) {
    include_once __DIR__ . '/fcm_config.php';
}

/**
 * Load Firebase service account credentials from JSON file.
 * @return array|null Parsed JSON or null if missing/invalid
 */
function get_fcm_credentials() {
    if (!defined('FCM_SERVICE_ACCOUNT_PATH') && is_file(__DIR__ . '/fcm_config.php')) {
        include_once __DIR__ . '/fcm_config.php';
    }
    $path = defined('FCM_SERVICE_ACCOUNT_PATH') ? FCM_SERVICE_ACCOUNT_PATH : (__DIR__ . '/firebase_service_account.json');
    if (!is_file($path)) {
        return null;
    }
    $json = file_get_contents($path);
    $creds = json_decode($json, true);
    return is_array($creds) && !empty($creds['private_key']) && !empty($creds['client_email']) ? $creds : null;
}

/**
 * Get OAuth2 access token using service account JWT (RS256).
 * @param array $creds Service account credentials from get_fcm_credentials()
 * @return string|null Access token or null on failure
 */
function fcm_get_access_token($creds) {
    $emailKey = !empty($creds['client_email']) ? md5((string) $creds['client_email']) : 'default';
    $cache_file = sys_get_temp_dir() . '/fcm_access_token_' . $emailKey . '.json';
    if (file_exists($cache_file)) {
        $cache = @json_decode(file_get_contents($cache_file), true);
        if (is_array($cache) && isset($cache['access_token']) && isset($cache['expires_at']) && $cache['expires_at'] > time() + 60) {
            return $cache['access_token'];
        }
    }

    $now = time();
    $payload = [
        'iss' => $creds['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => $creds['token_uri'],
        'iat' => $now,
        'exp' => $now + 3600,
    ];
    $header = ['alg' => 'RS256', 'typ' => 'JWT'];
    $b64header = rtrim(strtr(base64_encode(json_encode($header)), '+/', '-_'), '=');
    $b64payload = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
    $signature_input = $b64header . '.' . $b64payload;
    $key = $creds['private_key'];
    if (strpos($key, '\\n') !== false) {
        $key = str_replace('\\n', "\n", $key);
    }
    $sig = '';
    openssl_sign($signature_input, $sig, $key, OPENSSL_ALGO_SHA256);
    $b64sig = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
    $jwt = $signature_input . '.' . $b64sig;

    $ch = curl_init($creds['token_uri']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => 'grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer&assertion=' . $jwt,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$response) {
        return null;
    }
    $data = json_decode($response, true);
    if (isset($data['access_token'])) {
        $cache_data = [
            'access_token' => $data['access_token'],
            'expires_at' => $now + (isset($data['expires_in']) ? (int)$data['expires_in'] : 3600)
        ];
        @file_put_contents($cache_file, json_encode($cache_data));
        return $data['access_token'];
    }
    return null;
}

/**
 * Send FCM notification via v1 API using service account.
 * @param string $token FCM device token
 * @param string $title Notification title
 * @param string $body Notification body
 * @param array $data Optional key-value data payload (values must be strings for FCM v1)
 * @return array ['success' => bool, 'message' => string, 'response' => mixed]
 */
function send_fcm_to_token($token, $title, $body, $data = []) {
    $creds = get_fcm_credentials();
    if (!$creds) {
        return ['success' => false, 'message' => 'FCM not configured. Set FCM_SERVICE_ACCOUNT_PATH to firebase_service_account.json.'];
    }
    if ($token === '' || $token === null) {
        return ['success' => false, 'message' => 'Empty FCM token'];
    }

    $access_token = fcm_get_access_token($creds);
    if (!$access_token) {
        return ['success' => false, 'message' => 'Failed to get FCM access token'];
    }

    $project_id = $creds['project_id'];
    $data_str = [];
    foreach ($data as $k => $v) {
        $val = is_string($v) ? $v : json_encode($v);
        $key = (string) $k;
        // FCM v1 disallows reserved words: 'from', 'notification', 'message_type' and words starting with 'google' or 'gcm'
        if ($key === 'message_type') {
            $data_str['chat_message_type'] = $val;
            $data_str['msg_type'] = $val;
            continue;
        }
        if ($key === 'from') {
            $data_str['from_user'] = $val;
            continue;
        }
        $lowerKey = strtolower($key);
        if (str_starts_with($lowerKey, 'google') || str_starts_with($lowerKey, 'gcm')) {
            $data_str['app_' . $key] = $val;
            continue;
        }
        $data_str[$key] = $val;
    }

    // Mirror title/body into data so Flutter can read them in background/killed handlers.
    if (!isset($data_str['title']) || $data_str['title'] === '') {
        $data_str['title'] = (string) $title;
    }
    if (!isset($data_str['body']) || $data_str['body'] === '') {
        $data_str['body'] = (string) $body;
    }

    $message = [
        'token' => $token,
        'notification' => [
            'title' => $title,
            'body' => $body,
        ],
        'android' => [
            'priority' => 'high',
            'notification' => [
                'channel_id' => 'sukoon_chat',
                'sound' => 'default',
                'default_vibrate_timings' => true,
            ],
        ],
        'apns' => [
            'headers' => [
                'apns-priority' => '10',
            ],
            'payload' => [
                'aps' => [
                    'sound' => 'default',
                    'content-available' => 1,
                ],
            ],
        ],
    ];
    if (!empty($data_str)) {
        $message['data'] = $data_str;
    }

    $url = 'https://fcm.googleapis.com/v1/projects/' . $project_id . '/messages:send';
    $body_json = json_encode(['message' => $message]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body_json,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $access_token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['success' => false, 'message' => 'cURL error: ' . $err, 'response' => null];
    }

    $decoded = json_decode($response, true);
    $success = ($http_code >= 200 && $http_code < 300);
    $msg = 'Sent';
    if (!$success && is_array($decoded)) {
        $msg = $decoded['error']['message'] ?? $decoded['error']['status'] ?? $response;
    }

    return [
        'success' => $success,
        'message' => $msg,
        'response' => $decoded,
    ];
}

/**
 * Ensure users.fcm_token exists (same column used by update_fcm_token.php / login).
 * Auto-adds the column when missing so send/update stay aligned with the schema.
 *
 * @param mysqli $conn
 * @return bool true when column is available
 */
function fcm_ensure_users_token_column($conn) {
    static $ready = null;
    if ($ready === true) {
        return true;
    }
    $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'fcm_token'");
    if ($col && $col->num_rows > 0) {
        $ready = true;
        return true;
    }
    @$conn->query("ALTER TABLE users ADD COLUMN fcm_token VARCHAR(1024) NULL DEFAULT NULL");
    $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'fcm_token'");
    $ready = ($col && $col->num_rows > 0);
    if (!$ready) {
        error_log('FCM: failed to ensure users.fcm_token column');
    }
    return $ready;
}

/**
 * Resolve users.id from id / unique_user_id so FCM save/send stay aligned with login.
 *
 * @param mysqli $conn
 * @param int|string $userRef
 * @return int
 */
function fcm_resolve_user_id($conn, $userRef) {
    if (is_file(__DIR__ . '/diamond_return_helper.php')) {
        require_once __DIR__ . '/diamond_return_helper.php';
    }
    if (function_exists('gift_resolve_user_id')) {
        return (int) gift_resolve_user_id($conn, $userRef);
    }
    $nid = (int) $userRef;
    return $nid > 0 ? $nid : 0;
}

/**
 * Resolve FCM device token(s) for a user.
 * Currently one token on users.fcm_token (login / update_fcm_token.php).
 *
 * @param mysqli $conn
 * @param int|string $user_id
 * @return string[]
 */
function fcm_get_user_tokens($conn, $user_id) {
    $user_id = fcm_resolve_user_id($conn, $user_id);
    if ($user_id <= 0 || !fcm_ensure_users_token_column($conn)) {
        return [];
    }
    $tokens = [];
    $stmt = $conn->prepare('SELECT fcm_token FROM users WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        $tok = trim((string) ($row['fcm_token'] ?? ''));
        if ($tok !== '') {
            $tokens[] = $tok;
        }
    }
    return array_values(array_unique($tokens));
}

/**
 * Save / overwrite users.fcm_token for a user (empty string clears).
 *
 * @return array{ok:bool,user_id:int,has_token:bool,message:string}
 */
function fcm_save_user_token($conn, $user_id, $fcm_token) {
    $user_id = fcm_resolve_user_id($conn, $user_id);
    if ($user_id <= 0) {
        return ['ok' => false, 'user_id' => 0, 'has_token' => false, 'message' => 'User not found'];
    }
    if (!fcm_ensure_users_token_column($conn)) {
        return ['ok' => false, 'user_id' => $user_id, 'has_token' => false, 'message' => 'fcm_token column not available'];
    }
    $tok = trim((string) $fcm_token);
    if ($tok === '') {
        $upd = $conn->prepare('UPDATE users SET fcm_token = NULL WHERE id = ?');
        if (!$upd) {
            return ['ok' => false, 'user_id' => $user_id, 'has_token' => false, 'message' => 'Failed to clear FCM token'];
        }
        $upd->bind_param('i', $user_id);
        $ok = $upd->execute();
        $upd->close();
        return [
            'ok' => (bool) $ok,
            'user_id' => $user_id,
            'has_token' => false,
            'message' => $ok ? 'FCM token cleared' : 'Failed to clear FCM token',
        ];
    }
    $upd = $conn->prepare('UPDATE users SET fcm_token = ? WHERE id = ?');
    if (!$upd) {
        return ['ok' => false, 'user_id' => $user_id, 'has_token' => false, 'message' => 'Failed to update FCM token'];
    }
    $upd->bind_param('si', $tok, $user_id);
    $ok = $upd->execute();
    $upd->close();
    return [
        'ok' => (bool) $ok,
        'user_id' => $user_id,
        'has_token' => (bool) $ok,
        'message' => $ok ? 'FCM token updated' : 'Failed to update FCM token',
    ];
}

/**
 * Assistant / system inbox push (get_user_messages feed).
 * Prefer notification+data so background/killed devices show a banner.
 *
 * @param mysqli $conn
 * @param int $user_id
 * @param string $title
 * @param string $body
 * @param array $extra Extra data fields (all coerced to strings)
 * @return array
 */
function fcm_notify_assistant($conn, $user_id, $title = 'Swan Star Assistant', $body = '', array $extra = []) {
    $title = trim((string) $title);
    if ($title === '') {
        $title = 'Swan Star Assistant';
    }
    $body = trim((string) $body);
    if ($body === '') {
        return ['success' => false, 'sent' => false, 'message' => 'Empty body'];
    }
    $preview = strlen($body) > 120 ? substr($body, 0, 117) . '...' : $body;
    $data = array_merge([
        'type' => 'assistant',
        'title' => $title,
        'body' => $preview,
        'sender_name' => $title,
    ], $extra);
    if (!isset($data['type']) || $data['type'] === '') {
        $data['type'] = 'assistant';
    }
    return send_fcm_to_user($conn, $user_id, $title, $preview, $data);
}

/**
 * Send FCM to a user by user_id (reads fcm_token from users table).
 * @param mysqli $conn DB connection
 * @param int $user_id User id
 * @param string $title Notification title
 * @param string $body Notification body
 * @param array $data Optional data payload
 * @return array ['success' => bool, 'message' => string, 'sent' => bool]
 */
function send_fcm_to_user($conn, $user_id, $title, $body, $data = []) {
    $user_id = fcm_resolve_user_id($conn, $user_id);
    if ($user_id <= 0) {
        return ['success' => false, 'message' => 'User not found', 'sent' => false];
    }
    if (!fcm_ensure_users_token_column($conn)) {
        return ['success' => false, 'message' => 'fcm_token column not found', 'sent' => false];
    }
    $tokens = fcm_get_user_tokens($conn, $user_id);
    if (empty($tokens)) {
        error_log("FCM skip: user {$user_id} has no fcm_token");
        return ['success' => true, 'message' => 'User has no FCM token', 'sent' => false, 'user_id' => $user_id];
    }

    $last = null;
    $anySent = false;
    foreach ($tokens as $token) {
        $out = send_fcm_to_token($token, $title, $body, $data);
        $last = $out;
        if (!empty($out['success'])) {
            $anySent = true;
        } else {
            error_log("FCM send failed for user {$user_id}: " . ($out['message'] ?? 'unknown'));
        }
    }
    if (!is_array($last)) {
        return ['success' => false, 'message' => 'FCM send failed', 'sent' => false];
    }
    $last['sent'] = $anySent;
    $last['success'] = $anySent || !empty($last['success']);
    if ($anySent) {
        $last['message'] = $last['message'] ?? 'Sent';
    }
    return $last;
}
