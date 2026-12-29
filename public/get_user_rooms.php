<?php
include 'config.php';
header('Content-Type: application/json');

/**
 * GET USER ROOMS API
 * Returns all rooms for a specific user with ban status
 * Endpoint: get_user_rooms.php
 * Method: GET
 * Parameters: user_id
 */

// ✅ Get user_id from query parameters
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid user_id is required"
    ]);
    exit;
}

try {
    // ✅ Get user basic info
    $user_stmt = $conn->prepare("
        SELECT id, username, name, email, phone, country 
        FROM users WHERE id = ?
    ");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    
    if ($user_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        exit;
    }
    
    $user_info = $user_result->fetch_assoc();
    
    // ✅ Get user's rooms with ban status
    $rooms_query = "
        SELECT 
            rp.room_id,
            r.name as room_name,
            r.room_code,
            r.status as room_status,
            rp.is_host,
            rp.joined_at,
            ub.ban_duration_days,
            ub.banned_until,
            ub.ban_reason,
            ub.created_at as banned_at,
            CASE 
                WHEN ub.banned_until IS NULL THEN 'active'
                WHEN ub.banned_until > NOW() THEN 'banned'
                ELSE 'active'
            END as ban_status
        FROM room_participants rp
        JOIN rooms r ON rp.room_id = r.id
        LEFT JOIN user_bans ub ON (
            ub.user_id = rp.user_id AND 
            ub.room_id = rp.room_id AND 
            ub.banned_until > NOW()
        )
        WHERE rp.user_id = ?
        ORDER BY rp.joined_at DESC
    ";
    
    $rooms_stmt = $conn->prepare($rooms_query);
    $rooms_stmt->bind_param("i", $user_id);
    $rooms_stmt->execute();
    $rooms_result = $rooms_stmt->get_result();
    
    $user_rooms = [];
    while ($room = $rooms_result->fetch_assoc()) {
        $user_rooms[] = $room;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "User rooms retrieved successfully",
        "data" => [
            "user_info" => $user_info,
            "total_rooms" => count($user_rooms),
            "rooms" => $user_rooms
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>