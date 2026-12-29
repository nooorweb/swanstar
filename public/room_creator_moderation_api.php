<?php
/**
 * ROOM CREATOR MODERATION API (User-side)
 * Room owner assigns admins. Owner + room admins can kick/ban (with antiban check).
 *
 * Actions:
 * - get_room_powers
 * - get_room_admins
 * - get_room_users
 * - get_ban_status / check_kick_ban_allowed
 * - kick_user
 * - ban_user
 * - add_room_admin (owner only)
 * - remove_room_admin (owner only)
 * - set_room_chat_mute (owner only)
 * - get_room_chat_mute
 * - clear_room_chat (owner + room admin)
 */

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_moderation_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Room Creator Moderation API',
        'Description' => 'Room owner manages admins. Owner and room admins can kick/ban members. Antiban protected users are blocked.',
        'Method' => 'POST (JSON or form)',
        'Base_URL' => '/room_creator_moderation_api.php',
        'Required_Fields' => ['action', 'user_id', 'room_id'],
        'Owner_Powers' => [
            'assign_room_admin', 'remove_room_admin', 'kick_user', 'ban_user',
            'list_room_users', 'list_room_admins', 'check_ban_status',
            'set_room_chat_mute',
        ],
        'Room_Admin_Powers' => [
            'kick_user', 'ban_user', 'list_room_users', 'check_ban_status',
        ],
        'Restrictions' => [
            'Cannot kick/ban room owner',
            'Room admin cannot kick/ban another room admin',
            'Antiban protected users return app-owner message (HTTP 403)',
        ],
        'Actions' => [
            'get_room_powers' => ['fields' => ['user_id', 'room_id']],
            'get_room_admins' => ['fields' => ['user_id', 'room_id']],
            'get_room_users' => ['fields' => ['user_id', 'room_id']],
            'get_ban_status' => ['fields' => ['user_id', 'room_id', 'target_user_id']],
            'kick_user' => ['fields' => ['user_id', 'room_id', 'target_user_id', 'duration']],
            'ban_user' => ['fields' => ['user_id', 'room_id', 'target_user_id', 'duration', 'reason']],
            'add_room_admin' => ['fields' => ['user_id', 'room_id', 'target_user_id'], 'owner_only' => true],
            'remove_room_admin' => ['fields' => ['user_id', 'room_id', 'target_user_id'], 'owner_only' => true],
            'set_room_chat_mute' => ['fields' => ['user_id', 'room_id', 'chat_muted'], 'owner_only' => true],
            'get_room_chat_mute' => ['fields' => ['user_id', 'room_id']],
            'clear_room_chat' => ['fields' => ['user_id', 'room_id']],
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = array_merge($_GET, $_POST);
}

$action = $input['action'] ?? '';
$user_id = function_exists('unique_id_resolve_user_id')
    ? unique_id_resolve_user_id($conn, $input['user_id'] ?? 0)
    : (int) ($input['user_id'] ?? 0);
$room_id = isset($input['room_id']) ? (int) $input['room_id'] : 0;
$target_user_id = function_exists('unique_id_resolve_user_id')
    ? unique_id_resolve_user_id($conn, $input['target_user_id'] ?? 0)
    : (int) ($input['target_user_id'] ?? 0);
$duration = $input['duration'] ?? '';
$reason = trim($input['reason'] ?? '');

$validActions = [
    'get_room_powers',
    'get_room_admins',
    'get_room_users',
    'check_kick_ban_allowed',
    'get_ban_status',
    'kick_user',
    'ban_user',
    'add_room_admin',
    'remove_room_admin',
    'set_room_chat_mute',
    'get_room_chat_mute',
    'clear_room_chat',
    'get_room_block_list',
    'unban_user',
];

$ownerOnlyActions = ['add_room_admin', 'remove_room_admin'];
$moderationActions = ['kick_user', 'ban_user', 'get_ban_status', 'check_kick_ban_allowed', 'clear_room_chat', 'get_room_block_list', 'unban_user'];
$readActions = ['get_room_admins', 'get_room_users'];

if ($action === '' || !in_array($action, $validActions, true)) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'Invalid action']);
}

if ($user_id <= 0 || $room_id <= 0) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'user_id and room_id are required']);
}

if ($action === 'set_room_chat_mute') {
    if (!isRoomCreator($conn, $room_id, $user_id)) {
        moderationSendJson(403, ['status' => 'error', 'message' => 'Only the room owner can mute or unmute chat']);
    }
} elseif ($action !== 'get_room_powers' && $action !== 'get_room_chat_mute') {
    if (in_array($action, $ownerOnlyActions, true)) {
        if (!isRoomCreator($conn, $room_id, $user_id)) {
            moderationSendJson(403, ['status' => 'error', 'message' => 'Only the room owner can manage room admins']);
        }
    } elseif ($action === 'get_room_admins') {
        if (!userIsInRoom($conn, $room_id, $user_id)) {
            moderationSendJson(403, ['status' => 'error', 'message' => 'You must be in the room to view room admins']);
        }
    } elseif (in_array($action, array_merge($moderationActions, $readActions), true)) {
        if (!isRoomCreatorOrAdmin($conn, $room_id, $user_id)) {
            moderationSendJson(403, ['status' => 'error', 'message' => 'Only room owner or room admin can use this action']);
        }
    }
}

switch ($action) {
    case 'get_room_powers':
        $powers = array_merge(
            ['room_id' => $room_id, 'user_id' => $user_id],
            getRoomModerationPowers($conn, $room_id, $user_id)
        );
        $muted = (bool) ($powers['chat_muted'] ?? false);
        moderationSendJson(200, array_merge(roomChatMuteFlags($muted), [
            'status' => 'success',
            'message' => 'Room powers loaded',
            'room_id' => $room_id,
            'data' => $powers,
        ]));
        break;

    case 'get_room_admins':
        moderationJsonSuccess('Room admins loaded', fetchRoomAdminsForUserApi($conn, $room_id));
        break;

    case 'get_room_users':
        moderationJsonSuccess('Room users loaded', [
            'room_id' => $room_id,
            'powers' => getRoomModerationPowers($conn, $room_id, $user_id),
            'users' => fetchRoomUsersForModeration($conn, $room_id),
        ]);
        break;

    case 'check_kick_ban_allowed':
    case 'get_ban_status':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        respondBanProtectionStatus($conn, $target_user_id);
        break;

    case 'kick_user':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        assertUserNotAntiBanProtected($conn, (int) $target_user_id);
        if (isUserActiveSvip8($conn, $target_user_id)) {
            respondSvip8Protected();
        }
        kickUserFromRoom($conn, $room_id, $target_user_id, $user_id, $duration !== '' ? $duration : '30min');
        break;

    case 'ban_user':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        assertUserNotAntiBanProtected($conn, (int) $target_user_id);
        if (isUserActiveSvip8($conn, $target_user_id)) {
            respondSvip8Protected();
        }
        banUserFromRoom($conn, $room_id, $target_user_id, $user_id, $duration !== '' ? $duration : '1day', $reason);
        break;

    case 'add_room_admin':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        addRoomAdmin($conn, $room_id, $target_user_id, $user_id);
        break;

    case 'remove_room_admin':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        removeRoomAdmin($conn, $room_id, $target_user_id, $user_id);
        break;

    case 'set_room_chat_mute':
        $muted = parseRoomChatMuteInput($input);
        if ($muted === null) {
            moderationJsonError('chat_muted is required', 400);
        }
        setRoomChatMuted($conn, $room_id, $user_id, $muted);
        break;

    case 'get_room_chat_mute':
        respondRoomChatMuteState($conn, $room_id);
        break;

    case 'clear_room_chat':
        clearRoomChat($conn, $room_id, $user_id);
        break;

    case 'get_room_block_list':
        $list = fetchRoomBlockListForApi($conn, $room_id);
        moderationSendJson(200, array_merge([
            'status' => 'success',
            'message' => 'Block list loaded',
            'data' => $list,
        ], $list));
        break;

    case 'unban_user':
        if ($target_user_id <= 0) {
            moderationJsonError('target_user_id is required', 400);
        }
        unbanUserFromRoom($conn, $room_id, $target_user_id, $user_id);
        break;
}

moderationSendJson(500, ['status' => 'error', 'message' => 'Unhandled action']);
