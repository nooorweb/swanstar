<?php
/**
 * ROOM SEATS MANAGEMENT API
 * File: Room_Seats_Management_API.php (endpoint: room_seats.php)
 * Manages room seats system (20 seats per room, seat occupation, etc.)
 * Method: POST
 * Parameters: action, room_id, [user_id, seat_number, admin_id]
 *
 * RECEIVING COUNTER: action=get_receiving_counter or get_sending_counter&room_id=X — coins received per seat (receiver).
 */

define('SKIP_SESSION', true);

include 'config.php';
require_once __DIR__ . '/room_seats_schema.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/account_ban_room_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');

// JSON body support
$jsonInput = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonInput)) {
    foreach ($jsonInput as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
}
foreach ($_GET as $k => $v) {
    if (!isset($_POST[$k]) || $_POST[$k] === '' || $_POST[$k] === null) {
        $_POST[$k] = $v;
    }
}

$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$rawSeatAction = $action;
if (in_array($action, ['leave', 'leave_seat', 'leave_mic', 'vacate_seat'], true)) {
    $action = 'vacate';
} elseif (in_array($action, ['switch', 'change_seat'], true)) {
    $action = 'switch_seat';
}

// Browser docs only when no action. Flutter GET ?action=get_seats must return seats.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === '') {
    echo json_encode([
        "API_Title" => "🎯 ROOM SEATS MANAGEMENT API",
        "Description" => "This API manages room seat initialization, occupancy, and administration actions.",
        "Base_URL" => "http://yourserver.com/room_seats.php",
        "Available_Endpoints" => [
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "initialize",
                "parameters" => [
                    "room_id (required)" => "Room ID to initialize 20 seats"
                ],
                "example" => "action=initialize&room_id=789"
            ],
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "occupy",
                "parameters" => [
                    "room_id (required)" => "Room ID",
                    "user_id (required)" => "User ID occupying the seat",
                    "seat_number (required)" => "Seat number (1–20)"
                ],
                "example" => "action=occupy&room_id=789&user_id=123&seat_number=5"
            ],
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "vacate",
                "parameters" => [
                    "room_id (required)" => "Room ID",
                    "user_id (required)" => "User ID vacating the seat"
                ],
                "example" => "action=vacate&room_id=789&user_id=123"
            ],
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "get_seats",
                "parameters" => [
                    "room_id (required)" => "Room ID"
                ],
                "example" => "action=get_seats&room_id=789"
            ],
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "get_receiving_counter",
                "parameters" => [
                    "room_id (required)" => "Room ID"
                ],
                "description" => "Get receiving counter per seat (coins received by user on seat). Also accepts action=get_sending_counter for backward compatibility.",
                "example" => "action=get_receiving_counter&room_id=789"
            ],
            [
                "endpoint" => "/room_seats.php",
                "method" => "POST",
                "action" => "admin_remove",
                "parameters" => [
                    "room_id (required)" => "Room ID",
                    "admin_id (required)" => "Admin ID (must be room host)",
                    "user_id (required)" => "User ID to remove from seat"
                ],
                "example" => "action=admin_remove&room_id=789&admin_id=1&user_id=123"
            ]
        ],
        "Note" => "Send POST requests with 'Content-Type: application/x-www-form-urlencoded' and the appropriate parameters."
    ], JSON_PRETTY_PRINT);
    exit;
}

$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
if ($room_id > 0 && isset($conn) && $conn instanceof mysqli && function_exists('room_resolve_internal_id')) {
    $room_id = room_resolve_internal_id($conn, $room_id);
}

// FIXED: Use filter_var for user_id to handle large numbers properly
$user_id = isset($_POST['user_id']) ? filter_var($_POST['user_id'], FILTER_VALIDATE_INT, 
    ['options' => ['min_range' => 1]]) : null;

$seat_number = isset($_POST['seat_number']) ? intval($_POST['seat_number']) : null;

// FIXED: Use filter_var for admin_id as well
$admin_id = isset($_POST['admin_id']) ? filter_var($_POST['admin_id'], FILTER_VALIDATE_INT, 
    ['options' => ['min_range' => 1]]) : null;

// Validate required fields
if (empty($action) || $room_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: action, room_id"
    ]);
    exit;
}

// Validate action types
$valid_actions = ['initialize', 'occupy', 'vacate', 'switch_seat', 'get_seats', 'get_receiving_counter', 'get_sending_counter', 'admin_remove'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: initialize, occupy, vacate, switch_seat, get_seats, get_receiving_counter, admin_remove"
    ]);
    exit;
}

if (in_array($action, ['occupy', 'vacate', 'switch_seat', 'admin_remove'], true) && empty($user_id)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid user_id is required for this action"
    ]);
    exit;
}

if (in_array($action, ['occupy', 'switch_seat'], true)
    && sukoon_http_reject_if_account_banned($conn, (int) $user_id)) {
    exit;
}

if ($action === 'get_seats') {
    $cachedSeats = api_cache_get(api_cache_key('seat_list_http', ['room' => $room_id]));
    if (is_array($cachedSeats)) {
        echo json_encode($cachedSeats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
if ($action === 'get_receiving_counter' || $action === 'get_sending_counter') {
    $cachedCounters = api_cache_get(api_cache_key('seat_counter', ['room' => $room_id]));
    if (is_array($cachedCounters)) {
        echo json_encode($cachedCounters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

try {
    if ($action === 'initialize') {
        room_seats_ensure_columns($conn);
    }

    switch ($action) {
        case 'initialize':
            // ✅ Initialize 20 seats for a room
            $check_room = $conn->prepare("SELECT id FROM rooms WHERE id = ?");
            $check_room->bind_param("i", $room_id);
            $check_room->execute();
            
            if ($check_room->get_result()->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Room not found"
                ]);
                exit;
            }
            
            // Check if seats already initialized
            $check_seats = $conn->prepare("SELECT id FROM room_seats WHERE room_id = ? LIMIT 1");
            $check_seats->bind_param("i", $room_id);
            $check_seats->execute();
            
            if ($check_seats->get_result()->num_rows > 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Seats already initialized for this room"
                ]);
                exit;
            }
            
            require_once __DIR__ . '/room_mic_seat_helpers.php';
            $seatCount = room_mic_get_room_max_seats($conn, $room_id);
            $insert_seat = $conn->prepare("
                INSERT INTO room_seats (room_id, seat_number, is_occupied, is_reserved) 
                VALUES (?, ?, FALSE, FALSE)
            ");
            
            for ($i = 1; $i <= $seatCount; $i++) {
                $insert_seat->bind_param("ii", $room_id, $i);
                $insert_seat->execute();
            }
            
            echo json_encode([
                "status" => "success",
                "message" => $seatCount . " seats initialized for room",
                "data" => [
                    "room_id" => $room_id,
                    "seats_created" => $seatCount
                ]
            ]);
            break;
            
        case 'occupy':
            if ($seat_number === null || $seat_number < 1) {
                echo json_encode(["status" => "error", "message" => "seat_number is required for occupy action"]);
                exit;
            }
            $reqStart = room_seat_request_started();
            $result = room_seat_occupy($conn, $room_id, (int) $user_id, (int) $seat_number, $reqStart);
            if (empty($result['ok'])) {
                echo json_encode(["status" => "error", "message" => $result['message'] ?? 'Seat occupy failed']);
                exit;
            }
            if (!empty($result['superseded'])) {
                room_seat_notify_seats_refresh($room_id);
                echo json_encode([
                    "status" => "success",
                    "message" => "Leave acknowledged",
                    "data" => ["room_id" => $room_id, "user_id" => $user_id, "superseded" => true],
                ]);
                exit;
            }
            $seatNum = (int) ($result['seat_number'] ?? $result['to_seat'] ?? $seat_number);
            $fromSeat = isset($result['from_seat']) ? (int) $result['from_seat'] : 0;
            if ($fromSeat > 0 && $fromSeat !== $seatNum) {
                room_seat_notify_switch($room_id, (int) $user_id, $fromSeat, $seatNum, $result['user'] ?? room_seat_get_user_row($conn, (int) $user_id) ?: []);
            } elseif (empty($result['already'])) {
                room_seat_notify_seats_refresh($room_id);
            }
            $extra = [
                'user_id' => (int) $user_id,
                'seat_number' => $seatNum,
            ];
            if ($fromSeat > 0 && $fromSeat !== $seatNum) {
                $extra['from_seat'] = $fromSeat;
                $extra['to_seat'] = $seatNum;
            }
            echo json_encode([
                "status" => "success",
                "message" => ($fromSeat > 0 && $fromSeat !== $seatNum) ? 'Seat switched successfully' : (!empty($result['already']) ? 'Already on this seat' : 'Seat occupied successfully'),
                "data" => room_seat_mutation_payload($conn, $room_id, $extra, (int) $user_id),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'switch_seat':
            if ($seat_number === null || $seat_number < 1) {
                echo json_encode(["status" => "error", "message" => "seat_number is required for switch_seat action"]);
                exit;
            }
            $reqStart = room_seat_request_started();
            $result = room_seat_switch($conn, $room_id, (int) $user_id, (int) $seat_number, null, $reqStart);
            if (empty($result['ok'])) {
                echo json_encode(["status" => "error", "message" => $result['message'] ?? 'Seat switch failed']);
                exit;
            }
            if (!empty($result['superseded'])) {
                room_seat_notify_seats_refresh($room_id);
                echo json_encode([
                    "status" => "success",
                    "message" => "Leave acknowledged",
                    "data" => ["room_id" => $room_id, "user_id" => $user_id, "superseded" => true],
                ]);
                exit;
            }
            $fromSeat = (int) $result['from_seat'];
            $toSeat = (int) $result['to_seat'];
            room_seat_notify_switch($room_id, (int) $user_id, $fromSeat, $toSeat, $result['user'] ?? []);
            echo json_encode([
                "status" => "success",
                "message" => "Seat switched successfully",
                "data" => room_seat_mutation_payload($conn, $room_id, [
                    'user_id' => (int) $user_id,
                    'from_seat' => $fromSeat,
                    'to_seat' => $toSeat,
                    'seat_number' => $toSeat,
                ], (int) $user_id),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'vacate':
            $vacatePayload = [
                'reason' => strtolower(trim((string) ($_POST['reason'] ?? ''))),
                'force_vacate' => $_POST['force_vacate'] ?? 0,
                'user_initiated' => $_POST['user_initiated'] ?? 0,
            ];
            $explicitLeave = in_array($rawSeatAction, ['leave_mic', 'leave_seat', 'leave'], true)
                || in_array($vacatePayload['reason'], ['manual', 'user_tap', 'user_leave', 'leave_mic', 'leave_seat'], true)
                || !empty($vacatePayload['force_vacate'])
                || !empty($vacatePayload['user_initiated']);
            if (!$explicitLeave && function_exists('room_seat_vacate_blocked_by_presence_ids')
                && room_seat_vacate_blocked_by_presence_ids($conn, (int) $user_id, $room_id, $vacatePayload)) {
                $preserved = function_exists('room_seat_preserved_vacate_response')
                    ? room_seat_preserved_vacate_response($conn, $room_id, (int) $user_id)
                    : ['ok' => true, 'seat_preserved' => true, 'seat_number' => 0];
                echo json_encode([
                    "status" => "success",
                    "message" => $preserved['message'] ?? 'Seat preserved',
                    "data" => room_seat_mutation_payload($conn, $room_id, [
                        'user_id' => (int) $user_id,
                        'seat_number' => (int) ($preserved['seat_number'] ?? 0),
                        'seat_preserved' => true,
                    ], (int) $user_id),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $reqStart = room_seat_request_started();
            $result = room_seat_vacate_user($conn, $room_id, (int) $user_id, $reqStart);
            if (empty($result['ok'])) {
                echo json_encode(["status" => "error", "message" => $result['message'] ?? 'User is not seated in this room']);
                exit;
            }
            $vacatedSeat = (int) ($result['seat_number'] ?? 0);
            if ($vacatedSeat > 0) {
                room_seat_notify_vacated($room_id, (int) $user_id, $vacatedSeat, 'leave_seat');
            }
            room_seat_notify_seats_refresh($room_id);
            echo json_encode([
                "status" => "success",
                "message" => "Seat vacated successfully",
                "data" => room_seat_mutation_payload($conn, $room_id, [
                    'user_id' => (int) $user_id,
                    'seat_number' => $vacatedSeat,
                ], (int) $user_id),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;
            
        case 'admin_remove':
            // ✅ Admin removes user from seat
            if (empty($admin_id) || empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "admin_id and user_id are required for admin_remove action"
                ]);
                exit;
            }
            
            // Check if admin is authorized (room host or super admin)
            $admin_check = $conn->prepare("
                SELECT rp.id 
                FROM room_participants rp 
                WHERE rp.room_id = ? AND rp.user_id = ? AND rp.is_host = 1
            ");
            $admin_check->bind_param("ii", $room_id, $admin_id);
            $admin_check->execute();
            
            if ($admin_check->get_result()->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Only room hosts can remove users from seats"
                ]);
                exit;
            }
            
            // Remove user from seat; reset receiving_value = 0; clear occupied_at
            $remove_seat = $conn->prepare("
                UPDATE room_seats 
                SET user_id = NULL, is_occupied = FALSE, receiving_value = 0, occupied_at = NULL, updated_at = NOW() 
                WHERE room_id = ? AND user_id = ?
            ");
            $remove_seat->bind_param("ii", $room_id, $user_id);
            $remove_seat->execute();
            
            if ($remove_seat->affected_rows > 0) {
                if (function_exists('api_cache_room_seat_bust')) {
                    api_cache_room_seat_bust($room_id);
                }
                echo json_encode([
                    "status" => "success",
                    "message" => "User removed from seat by admin",
                    "data" => [
                        "room_id" => $room_id,
                        "admin_id" => $admin_id,
                        "user_id" => $user_id,
                        "removed_at" => date("Y-m-d H:i:s")
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User is not seated in this room"
                ]);
            }
            break;
            
        case 'get_seats':
            $seatPayload = room_seat_fetch_room_payload($conn, $room_id);
            $seatsPayload = [
                "status" => "success",
                "message" => "Seats data retrieved successfully",
                "data" => array_merge(['room_id' => $room_id], $seatPayload),
            ];
            api_cache_set(api_cache_key('seat_list_http', ['room' => $room_id]), $seatsPayload, 1);
            echo json_encode($seatsPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'get_receiving_counter':
        case 'get_sending_counter':
            // Same JSON as before. Values come from room_seats.receiving_value
            // (updated on gift send) — no per-poll SUM of gift_transactions.
            // user_id = users.id, unique_user_id = public unique (same contract as seats:update).
            $counter_stmt = $conn->prepare("
                SELECT
                    rs.seat_number,
                    rs.user_id,
                    rs.is_occupied,
                    COALESCE(u.id, u2.id) AS internal_user_id,
                    COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                    COALESCE(rs.receiving_value, 0) AS receiving_value
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
                WHERE rs.room_id = ?
                ORDER BY rs.seat_number ASC
            ");
            if (!$counter_stmt) {
                echo json_encode(["status" => "error", "message" => "Failed to get receiving counter"]);
                exit;
            }
            $counter_stmt->bind_param("i", $room_id);
            $counter_stmt->execute();
            $counter_result = $counter_stmt->get_result();
            $counters = [];
            while ($row = $counter_result->fetch_assoc()) {
                $isOccupied = !empty($row['is_occupied']) && !empty($row['user_id']);
                $internalId = (int) ($row['internal_user_id'] ?? $row['user_id'] ?? 0);
                $ids = $isOccupied
                    ? room_seat_contract_ids($internalId, $row['unique_user_id'] ?? 0, (int) $row['user_id'])
                    : ['user_id' => null, 'unique_user_id' => null];
                $counters[] = [
                    'seat_number' => (int)$row['seat_number'],
                    'user_id' => $ids['user_id'],
                    'unique_user_id' => $ids['unique_user_id'],
                    'receiving_value' => $isOccupied ? (float)($row['receiving_value'] ?? 0) : 0.0,
                ];
            }
            $counterPayload = [
                "status" => "success",
                "message" => "Receiving counter retrieved",
                "data" => [
                    "room_id" => $room_id,
                    "counters" => $counters
                ]
            ];
            api_cache_set(api_cache_key('seat_counter', ['room' => $room_id]), $counterPayload, 2);
            echo json_encode($counterPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;
    }
    
} catch (Exception $e) {
    // FIXED: Better error logging
    error_log("Room Seats API Error: " . $e->getMessage());
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>




























































































