<?php
include 'config.php';
require_once __DIR__ . '/room_moderation_helpers.php';
header('Content-Type: application/json');

/**
 * BAN USER API (JSON)
 * Room owner or room admin can ban a user. Antiban protected users are blocked.
 */

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$admin_user_id = isset($input['admin_user_id']) ? (int) $input['admin_user_id'] : 0;
$target_user_id = isset($input['target_user_id']) ? (int) $input['target_user_id'] : 0;
$room_id = isset($input['room_id']) ? (int) $input['room_id'] : 0;
$ban_duration = isset($input['ban_duration']) ? trim($input['ban_duration']) : '';
$reason = trim($input['reason'] ?? '');

if ($target_user_id <= 0 || $room_id <= 0 || $ban_duration === '') {
    moderationSendJson(400, [
        'status' => 'error',
        'message' => 'Missing required fields: target_user_id, room_id, ban_duration',
    ]);
}

$valid_durations = ['1day', '3days', '7days', '1month', '24hours', '24h', '7d'];
if (!in_array($ban_duration, $valid_durations, true)) {
    moderationSendJson(400, [
        'status' => 'error',
        'message' => 'Invalid ban duration. Use: 1day, 3days, 7days, 1month',
    ]);
}

$is_super_admin = ($admin_user_id === 0);

if (!$is_super_admin && !isRoomCreatorOrAdmin($conn, $room_id, $admin_user_id)) {
    moderationSendJson(403, [
        'status' => 'error',
        'message' => 'Only room owner or room admin can ban users',
    ]);
}

if (isUserActiveSvip8($conn, $target_user_id)) {
    respondSvip8Protected();
}

banUserFromRoom(
    $conn,
    $room_id,
    $target_user_id,
    $is_super_admin ? 0 : $admin_user_id,
    $ban_duration,
    $reason,
    $is_super_admin
);
