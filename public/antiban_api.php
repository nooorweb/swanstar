<?php
/**
 * ANTIBAN / BAN STATUS API (User-side)
 * Returns short ban protection status for a user.
 */

include 'config.php';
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
        'API_Title' => 'Ban Status API',
        'Method' => 'POST',
        'Base_URL' => '/antiban_api.php',
        'Actions' => ['check_antiban', 'get_ban_status'],
        'Example_Request' => [
            'action' => 'get_ban_status',
            'user_id' => 100,
            'room_id' => 55,
            'target_user_id' => 200,
        ],
        'Example_Response' => [
            'status' => 'success',
            'ban_protected' => 1,
            'message' => getRoomKickBanProtectionMessage(),
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = array_merge($_GET, $_POST);
}

$action = $input['action'] ?? '';
$user_id = isset($input['user_id']) ? (int) $input['user_id'] : 0;
$room_id = isset($input['room_id']) ? (int) $input['room_id'] : 0;
$target_user_id = isset($input['target_user_id']) ? (int) $input['target_user_id'] : 0;

if (!in_array($action, ['check_antiban', 'get_ban_status'], true)) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'Invalid action. Use get_ban_status']);
}

if ($user_id <= 0 || $room_id <= 0 || $target_user_id <= 0) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'user_id, room_id and target_user_id are required']);
}

if (!isRoomCreatorOrAdmin($conn, $room_id, $user_id)) {
    moderationSendJson(403, ['status' => 'error', 'message' => 'Only room creator or room admin can use this API']);
}

respondBanProtectionStatus($conn, $target_user_id);
