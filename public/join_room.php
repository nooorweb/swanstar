<?php
include 'config.php';
include 'check_room_kickout.php';
require_once __DIR__ . '/check_room_ban.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/room_weekly_level_helper.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/room_theme_resolve_helper.php';
require_once __DIR__ . '/account_ban_room_helper.php';
require_once __DIR__ . '/room_voice_engine_helper.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_country_helper.php';

$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

// ✅ Get POST / JSON data
$user_id = intval($input['user_id'] ?? $_POST['user_id'] ?? $_GET['user_id'] ?? 0);
if ($user_id > 0 && isset($conn) && $conn instanceof mysqli && function_exists('unique_id_resolve_user_id')) {
    $user_id = unique_id_resolve_user_id($conn, $user_id);
}
$room_id = intval($input['room_id'] ?? $_POST['room_id'] ?? $_GET['room_id'] ?? 0);
if ($room_id > 0 && isset($conn) && $conn instanceof mysqli && function_exists('room_resolve_internal_id')) {
    $room_id = room_resolve_internal_id($conn, $room_id);
}
$password = $input['pin_code'] ?? $input['pin'] ?? $input['password'] ?? $_POST['pin_code'] ?? $_POST['pin'] ?? $_POST['password'] ?? '';

// ✅ Validate required fields
if ($user_id <= 0 || $room_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing required fields (user_id or room_id)"]);
    exit;
}

if (sukoon_http_reject_if_account_banned($conn, $user_id)) {
    exit;
}

// ✅ Same-country enforcement (owner always allowed; Global rooms open)
// Do NOT backfill users.country from request before this check (spoofable).
$countryDeny = room_join_country_deny_payload($conn, $user_id, $room_id);
if ($countryDeny !== null) {
    http_response_code(403);
    echo json_encode($countryDeny);
    exit;
}

// ✅ Check if user is kicked or blocked from this room
$kickout_info = checkRoomKickout($conn, $user_id, $room_id);
if ($kickout_info) {
    echo json_encode(roomModerationRejectPayload([
        'code' => 'kicked',
        'action' => 'kick',
        'message' => $kickout_info['message'],
        'expires_at' => $kickout_info['expires_at'],
        'duration' => $kickout_info['duration'] ?? null,
        'restriction_info' => $kickout_info,
    ]));
    exit;
}

$ban_info = checkRoomBan($conn, $user_id, $room_id);
if ($ban_info) {
    echo json_encode(roomBanErrorPayload($ban_info));
    exit;
}

// ✅ Check if room exists
$stmt = $conn->prepare("SELECT id, is_private, password, creator_id, name FROM rooms WHERE id = ?");
$stmt->bind_param("i", $room_id);
$stmt->execute();
$result = $stmt->get_result();
$room = $result->fetch_assoc();

if (!$room) {
    echo json_encode(["status" => "error", "message" => "Room not found"]);
    exit;
}

// ✅ Check password if room has password
if (!empty($room['password'])) {
    if (empty($password) || !password_verify($password, $room['password'])) {
        echo json_encode([
            "status" => "error",
            "message" => empty($password) ? "Room is locked. PIN code required" : "Invalid room PIN",
            "data" => [
                "room_id" => $room_id,
                "is_locked" => true,
                "requires_pin" => true
            ]
        ]);
        exit;
    }
}

// One person, one row: store users.id and drop the public-id copy in this room.
$storeId = room_seat_resolve_store_id($conn, $user_id);
if ($storeId > 0) {
    $user_id = $storeId;
}
$candidates = room_seat_user_id_candidates($conn, $user_id);
if ($candidates !== []) {
    $candList = implode(',', array_map('intval', $candidates));
    $conn->query(
        "DELETE FROM room_participants WHERE user_id IN ({$candList}) AND (room_id != " . (int) $room_id . " OR user_id != " . (int) $user_id . ")"
    );
}

// ✅ Check if user already joined this room
$check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1");
$check->bind_param('ii', $room_id, $user_id);
$check->execute();
$check_result = $check->get_result();

if ($check_result->num_rows > 0) {
    $row = $check_result->fetch_assoc();
    if (function_exists('restoreRoomAdminFlagOnJoin')) {
        restoreRoomAdminFlagOnJoin($conn, $room_id, $user_id);
    }
    require_once __DIR__ . '/user_room_presence_helper.php';
    user_room_presence_set($conn, $user_id, $room_id, true, false, null, true);
    $levelFields = rwl_room_display_fields($conn, $room_id);
    $joinData = array_merge([
        "id" => isset($row['id']) ? (int) $row['id'] : 0,
        "room_id" => $room_id, 
        "user_id" => $user_id,
        "joined_at" => $row['joined_at'] ?? date("Y-m-d H:i:s")
    ], $levelFields);
    if (function_exists('room_seat_attach_contract_ids')) {
        $joinData = room_seat_attach_contract_ids($joinData, $conn, $user_id);
    }
    if (function_exists('getRoomModerationPowers')) {
        $joinData = array_merge($joinData, getRoomModerationPowers($conn, $room_id, $user_id));
    }
    if (function_exists('fetchRoomAdminUserIds')) {
        $joinData['admin_user_ids'] = fetchRoomAdminUserIds($conn, $room_id);
    }
    if (function_exists('attachRoomChatMuteToPayload')) {
        $joinData = attachRoomChatMuteToPayload($joinData, $conn, $room_id);
    }
    $effects = room_effects_get_settings($conn, $room_id);
    $joinData = array_replace($joinData, $effects);
    // Rejoin: attach entry_effect for joiner; do not re-broadcast (avoids car spam).
    $joinData = room_effects_attach_entry_to_join_payload($joinData, $conn, $room_id, $user_id, false);
    $joinData = room_theme_attach_to_payload($joinData, $conn, $room_id);
    $joinData = room_voice_engine_attach_to_payload_safe($joinData, $conn, $room_id);
    echo json_encode([
        "status" => "success",
        "message" => "Joined room successfully",
        ...$effects,
        "chat_muted" => (bool) ($joinData['chat_muted'] ?? false),
        "is_chat_muted" => (bool) ($joinData['is_chat_muted'] ?? false),
        "voice_engine" => $joinData['voice_engine'] ?? null,
        "use_livekit" => !empty($joinData['use_livekit']),
        "voice_token_api" => $joinData['voice_token_api'] ?? 'get_voice_token.php',
        "voice_provider_mode" => $joinData['voice_provider_mode'] ?? null,
        "zego_minutes_remaining" => $joinData['zego_minutes_remaining'] ?? null,
        "entry_effect" => $joinData['entry_effect'] ?? null,
        "vip_level" => (int) ($joinData['vip_level'] ?? 0),
        "data" => $joinData,
    ]);
    exit;
}

// ✅ Insert user into room_participants (restore persistent room admin immediately)
$is_host = 0;
$is_admin = (function_exists('hasPersistedRoomAdmin') && hasPersistedRoomAdmin($conn, $room_id, $user_id)) ? 1 : 0;
$insert = $conn->prepare("INSERT INTO room_participants (room_id, user_id, is_host, is_admin, joined_at) VALUES (?, ?, ?, ?, NOW())");
$insert->bind_param("iiii", $room_id, $user_id, $is_host, $is_admin);

if ($insert->execute()) {
    $update_room_stmt = $conn->prepare('
        UPDATE rooms
        SET participant_count = (
            SELECT COUNT(*) FROM room_participants WHERE room_id = ?
        ),
        updated_at = NOW()
        WHERE id = ?
    ');
    if ($update_room_stmt) {
        $update_room_stmt->bind_param('ii', $room_id, $room_id);
        $update_room_stmt->execute();
        $update_room_stmt->close();
    }

    $creator_id = isset($room['creator_id']) ? (int)$room['creator_id'] : 0;
    $room_name = isset($room['name']) && $room['name'] !== '' ? (string)$room['name'] : 'Room';
    require_once __DIR__ . '/user_room_presence_helper.php';
    user_room_presence_set($conn, $user_id, $room_id, true, false, null, true);
    $levelFields = rwl_room_display_fields($conn, $room_id);
    require_once __DIR__ . '/room_mic_seat_helpers.php';
    $micCount = room_mic_get_room_max_seats($conn, $room_id);
    $joinData = array_merge([
        "room_id" => $room_id,
        "user_id" => $user_id,
        "joined_at" => date("Y-m-d H:i:s"),
        "mic_count" => $micCount,
        "seat_count" => $micCount,
        "max_mic_seats" => $micCount
    ], $levelFields);
    if (function_exists('room_seat_attach_contract_ids')) {
        $joinData = room_seat_attach_contract_ids($joinData, $conn, $user_id);
    }
    if (function_exists('getRoomModerationPowers')) {
        $joinData = array_merge($joinData, getRoomModerationPowers($conn, $room_id, $user_id));
    }
    if (function_exists('fetchRoomAdminUserIds')) {
        $joinData['admin_user_ids'] = fetchRoomAdminUserIds($conn, $room_id);
    }
    if (function_exists('attachRoomChatMuteToPayload')) {
        $joinData = attachRoomChatMuteToPayload($joinData, $conn, $room_id);
    }
    $effects = room_effects_get_settings($conn, $room_id);
    $joinData = array_replace($joinData, $effects);
    // Fresh join: attach for joiner + WS-push room:entry_effect to peers.
    $joinData = room_effects_attach_entry_to_join_payload($joinData, $conn, $room_id, $user_id, false);
    $joinData = room_theme_attach_to_payload($joinData, $conn, $room_id);
    $joinData = room_voice_engine_attach_to_payload_safe($joinData, $conn, $room_id);
    echo json_encode([
        "status" => "success",
        "message" => "Joined room successfully",
        ...$effects,
        "chat_muted" => (bool) ($joinData['chat_muted'] ?? false),
        "is_chat_muted" => (bool) ($joinData['is_chat_muted'] ?? false),
        "voice_engine" => $joinData['voice_engine'] ?? null,
        "use_livekit" => !empty($joinData['use_livekit']),
        "voice_token_api" => $joinData['voice_token_api'] ?? 'get_voice_token.php',
        "voice_provider_mode" => $joinData['voice_provider_mode'] ?? null,
        "zego_minutes_remaining" => $joinData['zego_minutes_remaining'] ?? null,
        "entry_effect" => $joinData['entry_effect'] ?? null,
        "vip_level" => (int) ($joinData['vip_level'] ?? 0),
        "data" => $joinData,
    ]);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    if (function_exists('api_cache_rooms_bust')) {
        api_cache_rooms_bust();
    }
    // Push entry car FX after HTTP response (works even before seat WS restart).
    try {
        $userInfo = room_effects_fetch_user_info($conn, $user_id);
        room_effects_broadcast_user_entry($conn, $room_id, $user_id, $userInfo);
    } catch (Throwable $e) {
        // non-fatal
    }
    // Push after HTTP response so join feels instant on slow DB links.
    send_fcm_to_user($conn, $user_id, 'You joined the room', 'Welcome to ' . $room_name, [
        'type' => 'room_join',
        'room_id' => (string)$room_id,
        'room_name' => $room_name,
        'room_creator_id' => (string)$creator_id,
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to join room"]);
}
?>
