<?php
/**
 * Zego quota status + optional failover trigger (internal/cron).
 *
 * GET  — quota status (public)
 * POST action=failover_room | failover_active | set_quota
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/room_voice_engine_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$raw = file_get_contents('php://input');
$json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($json)) {
    $json = [];
}
$req = array_merge($_GET, $_POST, $json);

if ($method === 'GET') {
    $quota = zego_quota_status($conn);
    $mode = voice_provider_mode_get($conn);
    $useLivekit = voice_client_should_use_livekit($conn);
    echo json_encode([
        'status' => 'success',
        'message' => 'Zego quota status',
        'data' => [
            'voice_provider_mode' => $mode,
            'zego_minutes_limit' => $quota['limit'],
            'zego_minutes_used' => $quota['used'],
            'zego_minutes_remaining' => $quota['remaining'],
            'zego_failover_threshold' => $quota['threshold'],
            'use_livekit' => $useLivekit,
            'use_livekit_for_new_rooms' => $useLivekit,
            'period' => $quota['period'],
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/websocket_push_helper.php';
$token = trim((string) ($req['token'] ?? $req['internal_token'] ?? ''));
if ($token === '' || $token !== ws_internal_token()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$action = trim((string) ($req['action'] ?? ''));

if ($action === 'set_quota') {
    if (isset($req['voice_provider_mode'])) {
        voice_provider_mode_set($conn, (string) $req['voice_provider_mode']);
    }
    if (isset($req['zego_minutes_limit'])) {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_LIMIT, (string) max(0, (int) $req['zego_minutes_limit']));
    }
    if (isset($req['zego_minutes_used'])) {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, (string) max(0, (int) $req['zego_minutes_used']));
    }
    if (isset($req['zego_failover_threshold'])) {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_THRESHOLD, (string) max(0, (int) $req['zego_failover_threshold']));
    }
    $quota = zego_quota_status($conn);
    $mode = voice_provider_mode_get($conn);
    echo json_encode(['status' => 'success', 'message' => 'Quota updated', 'data' => array_merge($quota, ['voice_provider_mode' => $mode])], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'failover_room') {
    $roomId = (int) ($req['room_id'] ?? 0);
    if ($roomId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'room_id required']);
        exit;
    }
    $reason = trim((string) ($req['reason'] ?? 'zego_minutes_exhausted'));
    $result = room_voice_engine_failover_room($conn, $roomId, $reason !== '' ? $reason : 'zego_minutes_exhausted');
    echo json_encode(['status' => 'success', 'message' => 'Failover processed', 'data' => $result], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'failover_active') {
    $reason = trim((string) ($req['reason'] ?? 'zego_minutes_exhausted'));
    $result = room_voice_engine_failover_active_rooms($conn, $reason !== '' ? $reason : 'zego_minutes_exhausted');
    echo json_encode(['status' => 'success', 'message' => 'Active room failover processed', 'data' => $result], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'check_and_failover') {
    $quota = zego_quota_status($conn);
    $data = ['quota' => $quota, 'failover' => null];
    if ($quota['use_livekit']) {
        $switchActive = !empty($req['switch_active_rooms']);
        if ($switchActive) {
            $data['failover'] = room_voice_engine_failover_active_rooms($conn, 'zego_minutes_exhausted');
        } else {
            $data['failover'] = ['changed' => 0, 'rooms' => [], 'note' => 'new_rooms_only_until_switch_active_rooms'];
        }
    }
    echo json_encode(['status' => 'success', 'message' => 'Quota check complete', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode([
    'status' => 'error',
    'message' => 'Invalid action. Use set_quota, failover_room, failover_active, check_and_failover',
]);
