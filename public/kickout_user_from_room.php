<?php
/**
 * KICKOUT USER FROM ROOM API (Time-based)
 * Room owner or room admin can kick users for a duration.
 */

include 'config.php';
require_once __DIR__ . '/room_moderation_helpers.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'API_Title' => 'Kickout User From Room API',
        'Description' => 'Room owner or room admin kicks a user for a set duration. Antiban protected users are blocked.',
        'Method' => 'POST (form)',
        'Required_Parameters' => [
            'admin_id' => 'Room owner or room admin user id',
            'user_id' => 'Target user id to kick',
            'room_id' => 'Room id',
            'duration' => '5min, 30min, 1hour, 24hours',
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    moderationSendJson(405, ['status' => 'error', 'message' => 'Only POST method is allowed']);
}

$admin_id = isset($_POST['admin_id']) ? (int) $_POST['admin_id'] : 0;
$user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
$room_id = isset($_POST['room_id']) ? (int) $_POST['room_id'] : 0;
$duration = isset($_POST['duration']) ? trim($_POST['duration']) : '';

if ($admin_id <= 0 || $user_id <= 0 || $room_id <= 0 || $duration === '') {
    moderationSendJson(400, [
        'status' => 'error',
        'message' => 'Missing or invalid parameters. Required: admin_id, user_id, room_id, duration (5min, 30min, 1hour, 24hours)',
    ]);
}

$valid_durations = ['5min', '30min', '1hour', '24hours', 'permanent'];
if (!in_array(strtolower($duration), $valid_durations, true)) {
    moderationSendJson(400, [
        'status' => 'error',
        'message' => 'Invalid duration. Must be one of: ' . implode(', ', $valid_durations),
    ]);
}

if (!isRoomCreatorOrAdmin($conn, $room_id, $admin_id)) {
    moderationSendJson(403, [
        'status' => 'error',
        'message' => 'Only room owner or room admin can kick users from the room',
    ]);
}

assertUserNotAntiBanProtected($conn, (int) $user_id);
if (isUserActiveSvip8($conn, $user_id)) {
    respondSvip8Protected();
}

kickUserFromRoom($conn, $room_id, $user_id, $admin_id, strtolower($duration));
