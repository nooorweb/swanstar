<?php
/**
 * KICK USER FROM ROOM API
 * Room creator or room admin can kick a user from the room.
 * POST: user_id (actor), target_user_id, room_id, optional duration
 */

include 'config.php';
require_once __DIR__ . '/room_moderation_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    moderationSendJson(405, ['status' => 'error', 'message' => 'Only POST is allowed']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$actor_id = 0;
$target_user_id = 0;

if (isset($input['target_user_id'])) {
    $actor_id = (int) ($input['user_id'] ?? $input['admin_id'] ?? 0);
    $target_user_id = (int) $input['target_user_id'];
} else {
    // Legacy: admin_id + user_id (target)
    $actor_id = (int) ($input['admin_id'] ?? $input['user_id'] ?? 0);
    $target_user_id = (int) ($input['user_id'] ?? 0);
    if (isset($input['admin_id']) && isset($input['user_id'])) {
        $actor_id = (int) $input['admin_id'];
        $target_user_id = (int) $input['user_id'];
    }
}
$room_id = isset($input['room_id']) ? (int) $input['room_id'] : 0;
$duration = $input['duration'] ?? '30min';

if ($actor_id <= 0 || $target_user_id <= 0 || $room_id <= 0) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'user_id/admin_id, target_user_id and room_id are required']);
}

if ($actor_id === $target_user_id) {
    moderationSendJson(400, ['status' => 'error', 'message' => 'You cannot kick yourself']);
}

if (!isRoomCreatorOrAdmin($conn, $room_id, $actor_id)) {
    moderationSendJson(403, ['status' => 'error', 'message' => 'Only room creator or room admin can kick users']);
}

if (isUserActiveSvip8($conn, $target_user_id)) {
    respondSvip8Protected();
}

kickUserFromRoom($conn, $room_id, $target_user_id, $actor_id, $duration);
