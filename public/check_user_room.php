<?php
/**
 * CHECK USER ROOM API
 * Flutter: ApiConstants.checkUserRoomApi
 * Returns ONLY the room the user is currently inside (not owned room when offline).
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_room_presence_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_headwear_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

$user_ref = $input['user_id'] ?? $_POST['user_id'] ?? $_GET['user_id'] ?? '';
$user_id = function_exists('user_room_presence_resolve_user_id')
    ? user_room_presence_resolve_user_id($conn, $user_ref)
    : (int) $user_ref;
if ($user_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Valid user_id is required',
    ]);
    exit;
}

try {
    $payload = user_room_presence_get($conn, $user_id);
    if (!empty($payload['current_room']) && is_array($payload['current_room'])) {
        $payload['current_room'] = room_headwear_attach_to_room($conn, $payload['current_room']);
    }
    $out = [
        'status' => 'success',
        'message' => !empty($payload['is_in_room']) ? 'User is in a room' : 'User is not in any room',
        'is_in_room' => !empty($payload['is_in_room']),
        'is_seated' => !empty($payload['is_seated']),
        'current_room' => $payload['current_room'] ?? null,
        // Legacy nested data for older clients
        'data' => [
            'in_room' => !empty($payload['is_in_room']),
            'is_in_room' => !empty($payload['is_in_room']),
            'is_seated' => !empty($payload['is_seated']),
            'room_id' => $payload['current_room']['room_id'] ?? null,
            'room_name' => $payload['current_room']['room_name'] ?? null,
            'room_profile' => $payload['current_room']['room_profile'] ?? null,
            'creator_id' => $payload['current_room']['creator_id'] ?? null,
            'seat_number' => $payload['seat_number'] ?? null,
            'current_room' => $payload['current_room'] ?? null,
        ],
    ];
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
