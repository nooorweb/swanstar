<?php
/**
 * Unified voice token API — routes to Zego or LiveKit based on room voice_engine.
 *
 * POST action=get_token
 * Body: user_id, room_id [, user_name] [, role=speaker|listener] [, expire_time]
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/room_voice_engine_helper.php';
require_once __DIR__ . '/zego_config_helper.php';
require_once __DIR__ . '/livekit_config_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoErrorCodes.php';
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoAssistantToken.php';
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoServerAssistant.php';

use ZEGO\ZegoServerAssistant;
use ZEGO\ZegoErrorCodes;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input');
$json = null;
if ($raw !== false && $raw !== '') {
    $decoded = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $json = $decoded;
    }
}

function voice_param(string $key, $default = null)
{
    global $json;
    if (is_array($json) && array_key_exists($key, $json)) {
        return $json[$key];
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
$action = trim((string) voice_param('action', ''));

if ($action === 'status' || ($method === 'GET' && $action === '')) {
    $quota = zego_quota_status($conn);
    $mode = voice_provider_mode_get($conn);
    $lk = livekit_load_credentials();
    echo json_encode([
        'status' => 'success',
        'message' => 'Voice token API',
        'data' => [
            'endpoint' => 'POST get_voice_token.php',
            'action' => 'get_token',
            'engines' => [VOICE_ENGINE_ZEGO, VOICE_ENGINE_LIVEKIT],
            'voice_provider_mode' => $mode,
            'zego_minutes_remaining' => $quota['remaining'],
            'zego_minutes_limit' => $quota['limit'],
            'zego_minutes_used' => $quota['used'],
            'use_livekit' => voice_client_should_use_livekit($conn),
            'use_livekit_for_new_rooms' => voice_client_should_use_livekit($conn),
            'livekit_configured' => $lk['api_secret'] !== '',
            'livekit_url' => $lk['url'],
            'livekit_brand' => function_exists('livekit_app_code') ? livekit_app_code() : 'swanstar',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed. Use POST.']);
    exit;
}

if ($action !== 'get_token') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Use action=get_token']);
    exit;
}

$userId = trim((string) voice_param('user_id', ''));
$roomIdRaw = trim((string) voice_param('room_id', ''));
$roomId = (int) $roomIdRaw;
$userName = trim((string) voice_param('user_name', voice_param('name', '')));
$roleRaw = voice_param('role', null);
$expireTime = voice_token_expire_seconds((int) voice_param('expire_time', 43200));

if ($userId === '' || $roomId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'user_id and room_id are required.']);
    exit;
}

$userIdInt = unique_id_resolve_user_id($conn, $userId);
if ($userIdInt <= 0) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'User not found.']);
    exit;
}

$countryDeny = room_join_country_deny_payload($conn, $userIdInt, $roomId);
if ($countryDeny !== null) {
    http_response_code(403);
    echo json_encode($countryDeny, JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/check_room_kickout.php';
require_once __DIR__ . '/check_room_ban.php';
require_once __DIR__ . '/room_moderation_helpers.php';
$restriction = getActiveRoomRestriction($conn, $roomId, $userIdInt);
if ($restriction) {
    http_response_code(403);
    echo json_encode(roomModerationRejectPayload($restriction), JSON_UNESCAPED_UNICODE);
    exit;
}

$engine = room_voice_engine_get($conn, $roomId);
$role = voice_engine_resolve_role($conn, $roomId, $userIdInt, $roleRaw);
$canPublish = voice_engine_role_can_publish($role);

if ($engine === VOICE_ENGINE_LIVEKIT) {
    $creds = livekit_load_credentials();
    if ($creds['api_secret'] === '') {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'LiveKit not configured on server.']);
        exit;
    }

    $identity = livekit_participant_identity($userId);
    $roomName = livekit_room_name($roomId);
    if ($userName === '') {
        $userName = 'User ' . $userId;
    }

    // Purge any lingering participant session from previous rooms for this user
    require_once __DIR__ . '/user_room_presence_helper.php';
    if (function_exists('user_room_presence_ensure_schema')) {
        user_room_presence_ensure_schema($conn);
        $oldRes = $conn->query("SELECT current_room_id FROM user_room_presence WHERE user_id = " . $userIdInt . " AND is_in_room = 1 AND current_room_id != " . (int) $roomId);
        if ($oldRes && $row = $oldRes->fetch_assoc()) {
            $oldRoomId = (int) ($row['current_room_id'] ?? 0);
            if ($oldRoomId > 0 && function_exists('livekit_remove_participant')) {
                livekit_remove_participant($creds, livekit_room_name($oldRoomId), $identity);
            }
        }
    }

    try {
        $token = livekit_generate_access_token(
            $creds,
            $identity,
            $roomName,
            $userName,
            $expireTime,
            true,
            $canPublish
        );
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Token generated',
        'data' => [
            'voice_engine' => VOICE_ENGINE_LIVEKIT,
            'provider' => VOICE_ENGINE_LIVEKIT,
            'url' => $creds['url'],
            'ws_url' => $creds['url'],
            'token' => $token,
            'identity' => $identity,
            'user_id' => $userId,
            'user_name' => $userName,
            'room_id' => (string) $roomId,
            'room_name' => $roomName,
            'role' => $role,
            'can_publish' => $canPublish,
            'expires_in' => $expireTime,
            'audio_only' => true,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Zego path
$deny = room_voice_engine_assert_token_allowed($conn, $roomId, VOICE_ENGINE_ZEGO);
if ($deny !== null) {
    http_response_code(409);
    echo json_encode($deny, JSON_UNESCAPED_UNICODE);
    exit;
}

$zegoCreds = zego_load_credentials($conn);
$appId = (int) $zegoCreds['app_id'];
$secret = (string) $zegoCreds['server_secret'];

$payload = json_encode([
    'room_id' => (string) $roomId,
    'privilege' => [
        '1' => $canPublish ? 1 : 0,
        '2' => 1,
    ],
    'stream_id_list' => [],
], JSON_UNESCAPED_UNICODE);

$result = ZegoServerAssistant::generateToken04($appId, $userId, $secret, $expireTime, $payload);
if ($result->code !== ZegoErrorCodes::success) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $result->message ?: 'Zego token failed.']);
    exit;
}

zego_quota_add_minutes($conn, 1);

echo json_encode([
    'status' => 'success',
    'message' => 'Token generated',
    'data' => [
        'voice_engine' => VOICE_ENGINE_ZEGO,
        'provider' => VOICE_ENGINE_ZEGO,
        'app_id' => $appId,
        'token' => $result->token,
        'user_id' => $userId,
        'room_id' => (string) $roomId,
        'role' => $role,
        'can_publish' => $canPublish,
        'expires_in' => $expireTime,
    ],
], JSON_UNESCAPED_UNICODE);

if (isset($conn) && $conn) {
    $conn->close();
}
