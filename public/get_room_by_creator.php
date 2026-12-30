<?php
/**
 * GET ROOM BY CREATOR ID API
 * Retrieves a single room created by a specific user (creator_id)
 * Endpoint: get_room_by_creator.php
 * Method: GET/POST
 * 
 * Parameters:
 *   - creator_id (required): The creator/user ID to get the room for
 *   - latest (optional): If true, returns the most recent room. If false, returns the first room found (default: true)
 * 
 * Response Format:
 * {
 *   "status": "success",
 *   "message": "Room retrieved successfully",
 *   "data": {
 *     "room": {
 *       "room_id": 123,
 *       "room_code": "ABC123",
 *       "room_name": "My Room",
 *       "topic": "Room Topic",
 *       "room_profile": "https://example.com/profile.jpg",
 *       "is_private": 0,
 *       "has_password": false,
 *       "max_participants": 50,
 *       "status": "open",
 *       "created_by": 456,
 *       "creator_name": "John Doe",
 *       "created_at": "2026-01-27 12:00:00",
 *       "updated_at": "2026-01-27 12:00:00"
 *     }
 *   }
 * }
 */

include 'config.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/room_moderation_helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Read and parse input
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$creator_id = getParam('creator_id');

// Validate required parameters
if ($creator_id === null || $creator_id === '') {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: creator_id"
    ]);
    exit;
}

require_once __DIR__ . '/unique_id_history_helpers.php';
$creator_internal_id = function_exists('unique_id_resolve_user_id')
    ? (int) unique_id_resolve_user_id($conn, $creator_id)
    : (int) $creator_id;

// Validate creator_id
if ($creator_internal_id <= 0) {
    http_response_code(404);
    echo json_encode([
        "status" => "error",
        "message" => "Creator/user not found",
        "creator_id" => $creator_id
    ]);
    exit;
}

$creator_id = $creator_internal_id;

try {
    // Check if creator/user exists
    $user_check = $conn->prepare("SELECT id, name FROM users WHERE id = ?");
    $user_check->bind_param("i", $creator_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Creator/user not found",
            "creator_id" => $creator_id
        ]);
        exit;
    }
    
    $user_data = $user_result->fetch_assoc();
    $user_check->close();
    
    // Build query to get room by creator_id or host_user_id (open first)
    $activeWhere = room_list_active_where_sql('r');
    $query = "
        SELECT 
            r.*,
            u.name as creator_name,
            u.username as creator_username,
            COUNT(rp.user_id) as participant_count
        FROM rooms r
        LEFT JOIN users u ON r.creator_id = u.id
        LEFT JOIN room_participants rp ON r.id = rp.room_id
        WHERE (r.creator_id = ? OR r.host_user_id = ?)
        GROUP BY r.id
        ORDER BY (CASE WHEN {$activeWhere} THEN 0 ELSE 1 END), r.created_at DESC
        LIMIT 1
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $stmt->bind_param("ii", $creator_id, $creator_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "No room found for this creator",
            "creator_id" => $creator_id,
            "creator_name" => $user_data['name'] ?? null
        ]);
        exit;
    }
    
    $room = $result->fetch_assoc();
    $stmt->close();
    
    // Format room profile URL
    $room_profile_url = null;
    if (!empty($room['room_profile'])) {
        if (strpos($room['room_profile'], 'http') === 0) {
            $room_profile_url = $room['room_profile'];
        } else {
            $room_profile_url = 'https://' . $_SERVER['HTTP_HOST'] . '/' . ltrim($room['room_profile'], '/');
        }
    }
    
    // Format room data
    $formatted_room = [
        "room_id" => intval($room['id']),
        "room_code" => $room['room_code'],
        "room_name" => $room['name'],
        "topic" => $room['topic'],
        "room_profile" => $room_profile_url,
        "is_private" => intval($room['is_private']),
        "has_password" => !empty($room['password']),
        "max_participants" => intval($room['max_participants']),
        "status" => $room['status'],
        "created_by" => intval($room['creator_id']),
        "creator_name" => $room['creator_name'] ?? null,
        "creator_username" => $room['creator_username'] ?? null,
        "participant_count" => intval($room['participant_count'] ?? 0),
        "created_at" => $room['created_at'],
        "updated_at" => $room['updated_at'] ?? null
    ];
    $formatted_room = room_effects_attach_to_payload($formatted_room, $conn, (int) $room['id']);
    if (function_exists('attachRoomChatMuteToPayload')) {
        $formatted_room = attachRoomChatMuteToPayload($formatted_room, $conn, (int) $room['id']);
    }
    require_once __DIR__ . '/room_headwear_helper.php';
    $formatted_room['creator_id'] = intval($room['creator_id']);
    $formatted_room = room_headwear_attach_to_room($conn, $formatted_room);
    
    // Return success response
    echo json_encode([
        "status" => "success",
        "message" => "Room retrieved successfully",
        "data" => [
            "room" => $formatted_room,
            "creator_info" => [
                "id" => intval($creator_id),
                "name" => $user_data['name'] ?? null
            ]
        ],
        "timestamp" => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while retrieving the room",
        "error_details" => $e->getMessage()
    ], JSON_PRETTY_PRINT);
    
    error_log("get_room_by_creator.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
