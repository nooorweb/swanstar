<?php
/**
 * ADMIN ANTIBAN API
 * Platform admin: list all users, set/remove global antiban protection.
 */

include 'config.php';
require_once __DIR__ . '/room_moderation_helpers.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Admin Antiban API',
        'Description' => 'Main web admin only: protect users from room kicks, room bans, and staff account bans.',
        'Method' => 'POST (form or x-www-form-urlencoded)',
        'Base_URL' => '/admin_antiban_kick.php',
        'Actions' => [
            'get_all_users' => [
                'auth' => 'none (read)',
                'fields' => ['search (optional)', 'limit', 'offset', 'protection_filter (all|protected|unprotected)'],
            ],
            'get_kick_ban_protection' => [
                'auth' => 'none (read)',
                'fields' => ['target_user_id'],
            ],
            'get_ban_status' => [
                'auth' => 'none (read)',
                'fields' => ['target_user_id'],
            ],
            'set_anti_ban / remove_anti_ban' => [
                'auth' => 'Active main web-admin session required; app tokens and submitted admin_id alone are insufficient',
                'fields' => ['admin_id (must match session)', 'target_user_id'],
            ],
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
if (is_array($jsonInput)) {
    $_REQUEST = array_merge($_REQUEST, $jsonInput);
}

$action = $_REQUEST['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';
$admin_id = isset($_REQUEST['admin_id']) ? (int) $_REQUEST['admin_id'] : 0;

$readActions = ['get_all_users', 'get_all_room_participants', 'get_room_users', 'get_kick_ban_protection', 'get_ban_status', 'get_rooms_list'];
$validActions = array_merge($readActions, ['set_kick_ban_protection', 'set_anti_ban', 'remove_anti_ban']);

if ($action === '' || !in_array($action, $validActions, true)) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'Invalid action']);
}

if (!in_array($action, $readActions, true)) {
    antiBanRequireMainWebAdmin($conn, $admin_id);
}

$room_id = isset($_REQUEST['room_id']) ? (int) $_REQUEST['room_id'] : 0;
$target_user_id = (int)($_REQUEST['target_user_id'] ?? $_REQUEST['user_id'] ?? 0);
$search = trim($_REQUEST['search'] ?? '');
$limit = isset($_REQUEST['limit']) ? (int) $_REQUEST['limit'] : 50;
$offset = isset($_REQUEST['offset']) ? (int) $_REQUEST['offset'] : 0;
$protected = isset($_REQUEST['protected']) ? (int) $_REQUEST['protected'] : 1;
$protection_filter = trim($_REQUEST['protection_filter'] ?? 'all');

switch ($action) {
    case 'get_all_users':
        $result = fetchAllUsersForAntibanAdmin($conn, $search, $limit, $offset, $protection_filter);
        moderationJsonSuccess('Users loaded', $result);
        break;

    case 'get_all_room_participants':
        $result = fetchAllUsersForAntibanAdmin($conn, $search, $limit, $offset, $protection_filter);
        moderationJsonSuccess('Users loaded', $result);
        break;

    case 'get_rooms_list':
        moderationJsonSuccess('Rooms loaded', ['rooms' => fetchRoomsForModerationFilter($conn, false)]);
        break;

    case 'get_room_users':
        if ($room_id <= 0) {
            moderationJsonError('room_id is required', 400);
        }
        moderationJsonSuccess('Room users loaded', [
            'room_id' => $room_id,
            'users' => fetchRoomUsersForModeration($conn, $room_id, false),
        ]);
        break;

    case 'get_kick_ban_protection':
    case 'get_ban_status':
        respondBanProtectionStatus($conn, $target_user_id);
        break;

    case 'set_kick_ban_protection':
    case 'set_anti_ban':
    case 'remove_anti_ban':
        $flag = $action === 'set_kick_ban_protection' ? $protected : ($action === 'set_anti_ban' ? 1 : 0);
        moderationSendJson(200, antiBanSetProtection($conn, $target_user_id, $flag, $admin_id));
        break;
}

moderationSendJson(500, ['status' => 'error', 'message' => 'Unhandled action']);
