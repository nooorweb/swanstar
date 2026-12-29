<?php
include 'config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

function roomPinInput(): array
{
    $payload = [];
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    return array_merge($_GET, $_POST, $payload);
}

function roomPinResponse(string $status, string $message, array $data = [], int $code = 200): void
{
    http_response_code($code);
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

function roomPinValue(array $input): string
{
    return trim((string)($input['pin_code'] ?? $input['pin'] ?? $input['password'] ?? ''));
}

function roomPinIsValid(string $pin): bool
{
    return (bool)preg_match('/^\d{4,8}$/', $pin);
}

function roomPinFetchRoom(mysqli $conn, int $roomId): ?array
{
    $stmt = $conn->prepare('SELECT id, is_private, password, creator_id, name FROM rooms WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

function roomPinFetchRoomForActor(mysqli $conn, int $roomId, int $userId): ?array
{
    $sql = "SELECT r.id, r.is_private, r.password, r.creator_id, r.name,
                   COALESCE(rp.is_admin, 0) AS room_is_admin
            FROM rooms r
            LEFT JOIN room_participants rp ON rp.room_id = r.id AND rp.user_id = ?
            WHERE r.id = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $userId, $roomId);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

function roomPinCanManage(array $room, int $userId): bool
{
    return (int)$room['creator_id'] === $userId
        || (int)$room['room_is_admin'] === 1;
}

$input = roomPinInput();
$action = strtolower(trim((string)($input['action'] ?? 'status')));
$roomId = isset($input['room_id']) ? (int)$input['room_id'] : 0;
$userId = isset($input['user_id']) ? (int)$input['user_id'] : 0;

if ($roomId <= 0) {
    roomPinResponse('error', 'Missing required parameter: room_id', [], 400);
}

if ($action === 'lock_room' || $action === 'lock') {
    if ($userId <= 0) {
        roomPinResponse('error', 'Missing required parameter: user_id', [], 400);
    }

    $pin = roomPinValue($input);
    if (!roomPinIsValid($pin)) {
        roomPinResponse('error', 'PIN code must be 4 to 8 digits', [], 400);
    }

    $room = roomPinFetchRoomForActor($conn, $roomId, $userId);
    if (!$room) {
        roomPinResponse('error', 'Room not found', [], 404);
    }
    if (!roomPinCanManage($room, $userId)) {
        roomPinResponse('error', 'Only room owner or admin can lock this room', [], 403);
    }

    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE rooms SET password = ?, lock_pin_code = ?, is_private = 1 WHERE id = ?');
    $stmt->bind_param('ssi', $hash, $pin, $roomId);
    if (!$stmt->execute()) {
        roomPinResponse('error', 'Failed to lock room', [], 500);
    }

    roomPinResponse('success', 'Room locked successfully', [
        'room_id' => $roomId,
        'is_locked' => true,
        'requires_pin' => true
    ]);
}

if ($action === 'unlock_room' || $action === 'unlock') {
    if ($userId <= 0) {
        roomPinResponse('error', 'Missing required parameter: user_id', [], 400);
    }

    $room = roomPinFetchRoomForActor($conn, $roomId, $userId);
    if (!$room) {
        roomPinResponse('error', 'Room not found', [], 404);
    }
    if (!roomPinCanManage($room, $userId)) {
        roomPinResponse('error', 'Only room owner or admin can unlock this room', [], 403);
    }

    $emptyPassword = '';
    $stmt = $conn->prepare('UPDATE rooms SET password = ?, lock_pin_code = NULL, is_private = 0 WHERE id = ?');
    $stmt->bind_param('si', $emptyPassword, $roomId);
    if (!$stmt->execute()) {
        roomPinResponse('error', 'Failed to unlock room', [], 500);
    }

    roomPinResponse('success', 'Room unlocked successfully', [
        'room_id' => $roomId,
        'is_locked' => false,
        'requires_pin' => false
    ]);
}

if ($action === 'verify_pin' || $action === 'verify') {
    $room = roomPinFetchRoom($conn, $roomId);
    if (!$room) {
        roomPinResponse('error', 'Room not found', [], 404);
    }
    if (empty($room['password'])) {
        roomPinResponse('success', 'Room is not locked', [
            'room_id' => $roomId,
            'is_locked' => false,
            'requires_pin' => false
        ]);
    }

    $pin = roomPinValue($input);
    if ($pin === '' || !password_verify($pin, $room['password'])) {
        roomPinResponse('error', 'Invalid room PIN', [
            'room_id' => $roomId,
            'is_locked' => true,
            'requires_pin' => true
        ], 403);
    }

    roomPinResponse('success', 'PIN verified successfully', [
        'room_id' => $roomId,
        'is_locked' => true,
        'requires_pin' => true
    ]);
}

$room = roomPinFetchRoom($conn, $roomId);
if (!$room) {
    roomPinResponse('error', 'Room not found', [], 404);
}

$isLocked = !empty($room['password']);
roomPinResponse('success', 'Room lock status retrieved successfully', [
    'room_id' => $roomId,
    'is_locked' => $isLocked,
    'requires_pin' => $isLocked,
    'is_private' => (int)($room['is_private'] ?? 0)
]);
?>
