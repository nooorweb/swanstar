<?php
/**
 * ADDITIVE room bootstrap — first-paint snapshot for Flutter.
 * Does NOT replace join_room.php / Leave_Room_API.php / Room_Seats_Management_API.php.
 * Old clients keep the multi-call flow; new clients call this first and fall back on error.
 *
 * Endpoint: room_bootstrap.php
 * Method: GET or POST
 * Params: room_id, user_id
 * Optional: clear_stale_seat=1 (vacate this user from other rooms only — does not change join_room.php)
 * Optional: pin_code / pin / password (if room is locked, required to return full snapshot)
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include __DIR__ . '/config.php';
require_once __DIR__ . '/check_room_kickout.php';
require_once __DIR__ . '/check_room_ban.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/room_theme_resolve_helper.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/room_weekly_level_helper.php';
require_once __DIR__ . '/room_voice_engine_helper.php';
require_once __DIR__ . '/room_mic_seat_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_country_helper.php';
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}
if (is_file(__DIR__ . '/shaheen_public_url.php')) {
    require_once __DIR__ . '/shaheen_public_url.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: private, max-age=2');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit(0);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$req = array_merge($_GET, $_POST, $input);

$room_id = (int) ($req['room_id'] ?? 0);
$user_ref = $req['user_id'] ?? 0;
$user_id = function_exists('unique_id_resolve_user_id')
    ? unique_id_resolve_user_id($conn, $user_ref)
    : (int) $user_ref;
$password = (string) ($req['pin_code'] ?? $req['pin'] ?? $req['password'] ?? '');
$clearStale = isset($req['clear_stale_seat']) && (
    $req['clear_stale_seat'] === 1
    || $req['clear_stale_seat'] === '1'
    || $req['clear_stale_seat'] === true
    || $req['clear_stale_seat'] === 'true'
);

room_mic_ensure_schema($conn);
room_voice_engine_ensure_schema($conn);

if ($room_id <= 0 || $user_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'room_id and user_id are required']);
    exit;
}
if (function_exists('room_resolve_internal_id')) {
    $room_id = room_resolve_internal_id($conn, $room_id);
}

// Same-country gate uses DB profile only — never backfill from spoofable ?country= first.
$countryDeny = room_join_country_deny_payload($conn, $user_id, $room_id);
if ($countryDeny !== null) {
    http_response_code(403);
    echo json_encode($countryDeny);
    exit;
}

$kickout_info = checkRoomKickout($conn, $user_id, $room_id);
if ($kickout_info) {
    http_response_code(403);
    echo json_encode(roomModerationRejectPayload([
        'code' => 'kicked',
        'action' => 'kick',
        'message' => $kickout_info['message'] ?? 'You are kicked from this room',
        'expires_at' => $kickout_info['expires_at'] ?? null,
        'duration' => $kickout_info['duration'] ?? null,
        'restriction_info' => $kickout_info,
    ]));
    exit;
}

$ban_info = checkRoomBan($conn, $user_id, $room_id);
if ($ban_info) {
    http_response_code(403);
    echo json_encode(roomBanErrorPayload($ban_info));
    exit;
}

$roomStmt = $conn->prepare('
    SELECT r.id, r.name, r.creator_id, r.password, r.is_private, r.max_mic_seats,
           u.username AS owner_username, u.name AS owner_name, u.profile_url AS owner_profile_url,
           u.unique_user_id AS owner_unique_user_id
    FROM rooms r
    LEFT JOIN users u ON u.id = r.creator_id
    WHERE r.id = ?
    LIMIT 1
');
if (!$roomStmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error']);
    exit;
}
$roomStmt->bind_param('i', $room_id);
$roomStmt->execute();
$room = $roomStmt->get_result()->fetch_assoc();
$roomStmt->close();

if (!$room) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Room not found']);
    exit;
}

$isLocked = !empty($room['password']);
if ($isLocked) {
    if ($password === '' || !password_verify($password, (string) $room['password'])) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => $password === '' ? 'Room is locked. PIN code required' : 'Invalid room PIN',
            'data' => [
                'room_id' => $room_id,
                'is_locked' => true,
                'requires_pin' => true,
            ],
        ]);
        exit;
    }
}

// Optional: clear this user from seats in OTHER rooms (does not touch join_room.php).
$clearedOther = [];
if ($clearStale && function_exists('room_seat_vacate_other_rooms')) {
    $clearedOther = room_seat_vacate_other_rooms($conn, $user_id, $room_id);
}

$absolutize = static function ($url) {
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (function_exists('mobile_absolutize_url')) {
        $url = mobile_absolutize_url($url);
    } elseif (function_exists('shaheen_public_url')) {
        $url = shaheen_public_url($url);
    }
    if (is_string($url) && stripos($url, 'http://') === 0) {
        $url = 'https://' . substr($url, 7);
    }
    return $url ?: null;
};

$ownerProfile = $absolutize($room['owner_profile_url'] ?? null);
$ownerId = (int) ($room['creator_id'] ?? 0);
$ownerUnique = (int) ($room['owner_unique_user_id'] ?? 0);
$ownerAppId = $ownerUnique > 0 ? $ownerUnique : $ownerId;

$seatsPayload = room_seat_fetch_room_payload($conn, $room_id);
$seats = [];
foreach (($seatsPayload['seats'] ?? []) as $seat) {
    $avatar = $absolutize($seat['profile_url'] ?? null);
    $seats[] = [
        'seat_number' => (int) ($seat['seat_number'] ?? 0),
        'index' => (int) ($seat['seat_number'] ?? 0),
        'is_occupied' => (int) ($seat['is_occupied'] ?? 0),
        'occupied' => (int) ($seat['is_occupied'] ?? 0) === 1,
        'is_reserved' => (int) ($seat['is_reserved'] ?? 0),
        'is_seat_muted' => (int) ($seat['is_seat_muted'] ?? 0),
        'seat_muted' => !empty($seat['is_seat_muted']) || !empty($seat['seat_muted']),
        'user_id' => $seat['user_id'] ?? null,
        'unique_user_id' => $seat['unique_user_id'] ?? null,
        'username' => $seat['username'] ?? null,
        'user_name' => $seat['user_name'] ?? null,
        'display_name' => $seat['user_name'] ?? $seat['username'] ?? null,
        'profile_url' => $avatar,
        'avatar_url' => $avatar,
        'avatar_url_sm' => $avatar,
        'receiving_value' => (float) ($seat['receiving_value'] ?? 0),
        'is_verified' => (int) ($seat['is_verified'] ?? 0),
        // Mic mute is live WS state — not persisted; client uses WS after paint.
        'is_muted' => null,
        'mic_on' => null,
        'frame' => null,
        'level' => null,
    ];
}

$powers = function_exists('getRoomModerationPowers')
    ? getRoomModerationPowers($conn, $room_id, $user_id)
    : [];

$levelFields = function_exists('rwl_room_display_fields')
    ? rwl_room_display_fields($conn, $room_id)
    : [];

$meta = [
    'room_id' => $room_id,
    'id' => $room_id,
    'name' => (string) ($room['name'] ?? ''),
    'owner_id' => $ownerAppId,
    'owner_user_id' => $ownerId,
    'owner_name' => (string) ($room['owner_name'] ?? $room['owner_username'] ?? ''),
    'owner_username' => (string) ($room['owner_username'] ?? ''),
    'owner_avatar' => $ownerProfile,
    'owner_profile_url' => $ownerProfile,
    'is_locked' => $isLocked ? 1 : 0,
    'is_private' => (int) ($room['is_private'] ?? 0),
    'requires_pin' => $isLocked ? 1 : 0,
    'mic_count' => room_mic_normalize_count($seatsPayload['mic_count'] ?? $room['max_mic_seats'] ?? 0),
    'seat_count' => room_mic_normalize_count($seatsPayload['total_seats'] ?? $room['max_mic_seats'] ?? 0),
    'max_mic_seats' => room_mic_normalize_count($seatsPayload['mic_count'] ?? $room['max_mic_seats'] ?? 0),
];
$meta = array_merge($meta, $levelFields);
if (function_exists('room_effects_attach_to_payload')) {
    $meta = room_effects_attach_to_payload($meta, $conn, $room_id);
}
if (function_exists('room_theme_attach_to_payload')) {
    $meta = room_theme_attach_to_payload($meta, $conn, $room_id);
}
if (function_exists('room_voice_engine_attach_to_payload_safe')) {
    $meta = room_voice_engine_attach_to_payload_safe($meta, $conn, $room_id);
}

$theme = is_array($meta['room_theme'] ?? null) ? $meta['room_theme'] : null;
$themeVersion = null;
if (is_array($theme)) {
    $themeVersion = $theme['applied_at'] ?? $theme['theme_id'] ?? null;
}

$welcome = [
    'enabled' => true,
    'use_client_copy' => true,
    'message' => null,
];

$inRoom = false;
$part = $conn->prepare('SELECT id FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1');
if ($part) {
    $part->bind_param('ii', $room_id, $user_id);
    $part->execute();
    $inRoom = $part->get_result()->num_rows > 0;
    $part->close();
}

$data = [
    'room' => $meta,
    'theme' => $theme,
    'theme_id' => $meta['theme_id'] ?? ($theme['theme_id'] ?? null),
    'theme_image' => $meta['theme_image'] ?? ($theme['theme_image'] ?? null),
    'theme_name' => $meta['theme_name'] ?? ($theme['theme_name'] ?? null),
    'theme_version' => $themeVersion,
    'seats' => $seats,
    'seats_snapshot' => [
        'room_id' => $room_id,
        'mic_count' => room_mic_normalize_count($seatsPayload['mic_count'] ?? 0),
        'total_seats' => room_mic_normalize_count($seatsPayload['total_seats'] ?? 0),
        'occupied_seats' => (int) ($seatsPayload['occupied_seats'] ?? 0),
        'available_seats' => (int) ($seatsPayload['available_seats'] ?? 0),
        'seats' => $seats,
    ],
    'current_user' => array_merge([
        'user_id' => $user_id,
        'in_room' => $inRoom ? 1 : 0,
    ], $powers),
    'powers' => $powers,
    'welcome' => $welcome,
    'gift_special_effects_enabled' => $meta['gift_special_effects_enabled'] ?? true,
    'frame_effects_enabled' => $meta['frame_effects_enabled'] ?? true,
    'room_entry_special_effects_enabled' => $meta['room_entry_special_effects_enabled'] ?? true,
    'gift_banner_notification_enabled' => $meta['gift_banner_notification_enabled'] ?? true,
    'red_envelope_banner_enabled' => $meta['red_envelope_banner_enabled'] ?? true,
    'game_win_banner_enabled' => $meta['game_win_banner_enabled'] ?? true,
    'global_gifts_enabled' => $meta['global_gifts_enabled'] ?? true,
    'chat_muted' => (bool) ($powers['chat_muted'] ?? $powers['is_chat_muted'] ?? false),
    'is_chat_muted' => (bool) ($powers['is_chat_muted'] ?? $powers['chat_muted'] ?? false),
    'cleared_other_seats' => $clearedOther,
    'api' => 'room_bootstrap',
    'version' => 1,
    'voice_engine' => $meta['voice_engine'] ?? null,
    'use_livekit' => !empty($meta['use_livekit']),
    'voice_token_api' => $meta['voice_token_api'] ?? 'get_voice_token.php',
    'voice_provider_mode' => $meta['voice_provider_mode'] ?? null,
    'zego_minutes_remaining' => $meta['zego_minutes_remaining'] ?? null,
];

echo json_encode([
    'status' => 'success',
    'message' => 'Room bootstrap loaded',
    'voice_engine' => $meta['voice_engine'] ?? null,
    'use_livekit' => !empty($meta['use_livekit']),
    'voice_token_api' => $meta['voice_token_api'] ?? 'get_voice_token.php',
    'voice_provider_mode' => $meta['voice_provider_mode'] ?? null,
    'data' => $data,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
