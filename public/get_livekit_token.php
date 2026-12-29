<?php
/**
 * LiveKit Token API — room audio (Sukoon / Kingstar)
 *
 * POST action=get_token
 * Body: user_id, room_id [, user_name] [, expire_time]
 *
 * Secret stays on server only. Flutter gets: url + token + room_name + identity.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/livekit_config_helper.php';
require_once __DIR__ . '/room_voice_engine_helper.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$raw_input = file_get_contents('php://input');
$json_input = null;
if ($raw_input !== false && $raw_input !== '') {
    $decoded = json_decode($raw_input, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $json_input = $decoded;
    }
}

function livekit_param(string $key, $default = null)
{
    global $json_input;
    if (is_array($json_input) && array_key_exists($key, $json_input)) {
        return $json_input[$key];
    }
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    return $default;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) livekit_param('action', ''));
if ($action === '' && trim((string) livekit_param('user_id', '')) !== '') {
    $action = 'get_token';
}

if ($action === 'status' || ($method === 'GET' && $action === '')) {
    $creds = livekit_load_credentials();
    $mode = isset($conn) && $conn instanceof mysqli ? voice_provider_mode_get($conn) : '';
    $useLk = isset($conn) && $conn instanceof mysqli ? voice_client_should_use_livekit($conn) : ($creds['api_secret'] !== '');
    echo json_encode([
        'status' => 'success',
        'message' => 'LiveKit token API',
        'data' => [
            'endpoint' => 'POST get_livekit_token.php',
            'action' => 'get_token',
            'brand' => function_exists('livekit_app_code') ? livekit_app_code() : 'swanstar',
            'url' => $creds['url'],
            'ws_url' => $creds['url'],
            'livekit_url' => $creds['url'],
            'url_configured' => $creds['url'] !== '',
            'api_key_configured' => $creds['api_key'] !== '',
            'api_secret_configured' => $creds['api_secret'] !== '',
            'audio_only' => true,
            'voice_provider_mode' => $mode,
            'use_livekit' => $useLk,
            'use_livekit_for_new_rooms' => $useLk,
            'voice_engine' => $useLk ? 'livekit' : 'zego',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method not allowed. Use POST with action=get_token.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action !== 'get_token') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid or missing action. Use action=get_token.',
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = trim((string) livekit_param('user_id', ''));
$roomId = trim((string) livekit_param('room_id', ''));
$userName = trim((string) livekit_param('user_name', livekit_param('name', '')));
$roleRaw = livekit_param('role', null);
$expireTime = voice_token_expire_seconds((int) livekit_param('expire_time', 43200));

if ($userId === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id is required.',
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($roomId === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'room_id is required.',
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$roomIdInt = (int) $roomId;
$userIdInt = 0;
if (isset($conn) && $conn instanceof mysqli && function_exists('unique_id_resolve_user_id')) {
    $userIdInt = unique_id_resolve_user_id($conn, $userId);
} else {
    $userIdInt = (int) $userId;
}
if ($roomIdInt > 0 && $userIdInt > 0 && isset($conn) && $conn instanceof mysqli) {
    // Same-country gate uses DB profile only — never backfill from spoofable country param first.
    $countryDeny = room_join_country_deny_payload($conn, $userIdInt, $roomIdInt);
    if ($countryDeny !== null) {
        http_response_code(403);
        echo json_encode($countryDeny, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
if ($roomIdInt > 0 && isset($conn) && $conn instanceof mysqli) {
    $forceLivekit = voice_client_should_use_livekit($conn);
    if (!$forceLivekit) {
        $deny = room_voice_engine_assert_token_allowed($conn, $roomIdInt, VOICE_ENGINE_LIVEKIT);
        if ($deny !== null) {
            http_response_code(409);
            echo json_encode($deny, JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

// LiveKit identity + room name (brand-prefixed — shared LiveKit server isolation)
$identity = livekit_participant_identity($userId);
$roomName = livekit_room_name($roomId);
$role = (isset($conn) && $conn instanceof mysqli && $roomIdInt > 0)
    ? voice_engine_resolve_role($conn, $roomIdInt, $userIdInt, $roleRaw)
    : (strtolower(trim((string) ($roleRaw ?? ''))) ?: 'audience');
$canPublish = voice_engine_role_can_publish($role);
if ($userName === '') {
    $userName = 'User ' . $userId;
}

$creds = livekit_load_credentials();
if ($creds['api_secret'] === '') {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'LiveKit API secret not configured on server. Add livekit_local_config.php',
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $token = livekit_generate_access_token(
        $creds,
        $identity,
        $roomName,
        $userName,
        $expireTime > 0 ? $expireTime : 3600,
        true,
        $canPublish
    );
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
        'data' => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$expiresIn = $expireTime > 0 ? $expireTime : 3600;

// Optional audit table
if (isset($conn) && $conn instanceof mysqli) {
    static $lkTableReady = false;
    if (!$lkTableReady) {
        $conn->query("
            CREATE TABLE IF NOT EXISTS livekit_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id VARCHAR(64) NOT NULL,
                room_id VARCHAR(64) NOT NULL,
                room_name VARCHAR(128) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_room (user_id, room_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $lkTableReady = true;
    }
    $expiresAt = date('Y-m-d H:i:s', time() + $expiresIn);
    $stmt = $conn->prepare(
        'INSERT INTO livekit_tokens (user_id, room_id, room_name, expires_at) VALUES (?, ?, ?, ?)'
    );
    if ($stmt) {
        $stmt->bind_param('ssss', $userId, $roomId, $roomName, $expiresAt);
        $stmt->execute();
        $stmt->close();
    }
}

echo json_encode([
    'status' => 'success',
    'message' => 'Token generated',
    'data' => [
        'voice_engine' => VOICE_ENGINE_LIVEKIT,
        'url' => $creds['url'],
        'ws_url' => $creds['url'],
        'token' => $token,
        'identity' => $identity,
        'user_id' => $userId,
        'user_name' => $userName,
        'room_id' => $roomId,
        'room_name' => $roomName,
        'role' => $role,
        'can_publish' => $canPublish,
        'expires_in' => $expiresIn,
        'audio_only' => true,
    ],
], JSON_UNESCAPED_UNICODE);

if (isset($conn) && $conn) {
    $conn->close();
}
