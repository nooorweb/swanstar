<?php
include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

/**
 * ADMIN BAN USER API
 * Allows admin to ban users from specific rooms or all rooms
 * Endpoint: admin_ban_user.php
 * Method: POST
 * Parameters: admin_id, target_user_id, room_ids, ban_duration, ban_all_rooms
 */

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// ✅ Read JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ✅ Input validation
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0;
$target_user_id = isset($input['target_user_id']) ? intval($input['target_user_id']) : 0;
$room_ids = isset($input['room_ids']) ? $input['room_ids'] : [];
$ban_duration = isset($input['ban_duration']) ? intval($input['ban_duration']) : 0; // days
$ban_all_rooms = isset($input['ban_all_rooms']) ? boolval($input['ban_all_rooms']) : false;

// ✅ Validate required fields
if ($target_user_id <= 0 || $ban_duration <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: target_user_id, ban_duration"
    ]);
    exit;
}

// ✅ Validate ban duration (1-365 days)
if ($ban_duration < 1 || $ban_duration > 365) {
    echo json_encode([
        "status" => "error", 
        "message" => "Ban duration must be between 1 and 365 days"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $target_user_id)) {
    deny_admin_country_access();
}

require_once __DIR__ . '/room_moderation_guard.php';
assertUserNotAntiBanProtected($conn, (int) $target_user_id);
if (isUserActiveSvip8($conn, $target_user_id)) {
    respondSvip8Protected();
}

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    antiBanLockModerationTarget($conn, $target_user_id);
    
    // ✅ Check if target user exists
    $user_check = $conn->prepare("SELECT id, username FROM users WHERE id = ?");
    $user_check->bind_param("i", $target_user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Target user not found"
        ]);
        exit;
    }
    
    $user_data = $user_result->fetch_assoc();
    $username = $user_data['username'];
    
    // ✅ Get rooms to ban from
    $rooms_to_ban = [];
    
    if ($ban_all_rooms) {
        // Get all rooms the user is currently in
        $all_rooms_stmt = $conn->prepare("
            SELECT DISTINCT rp.room_id, r.name 
            FROM room_participants rp 
            JOIN rooms r ON rp.room_id = r.id 
            WHERE rp.user_id = ?
        ");
        $all_rooms_stmt->bind_param("i", $target_user_id);
        $all_rooms_stmt->execute();
        $all_rooms_result = $all_rooms_stmt->get_result();
        
        while ($room = $all_rooms_result->fetch_assoc()) {
            $rooms_to_ban[] = $room;
        }
    } else {
        // Use provided room IDs
        if (empty($room_ids)) {
            $conn->rollback();
            echo json_encode([
                "status" => "error", 
                "message" => "No rooms specified for banning"
            ]);
            exit;
        }
        
        // Validate provided room IDs
        $placeholders = str_repeat('?,', count($room_ids) - 1) . '?';
        $rooms_check_stmt = $conn->prepare("
            SELECT id, name FROM rooms WHERE id IN ($placeholders)
        ");
        $rooms_check_stmt->bind_param(str_repeat('i', count($room_ids)), ...$room_ids);
        $rooms_check_stmt->execute();
        $rooms_result = $rooms_check_stmt->get_result();
        
        while ($room = $rooms_result->fetch_assoc()) {
            $rooms_to_ban[] = $room;
        }
    }
    
    if (empty($rooms_to_ban)) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "No valid rooms found for banning"
        ]);
        exit;
    }
    
    $banned_rooms_count = 0;
    $ban_results = [];
    
    // ✅ Process each room for banning
    foreach ($rooms_to_ban as $room) {
        $room_id = $room['id'];
        $room_name = $room['name'];
        
        // ✅ Remove user from room participants
        $remove_stmt = $conn->prepare("DELETE FROM room_participants WHERE user_id = ? AND room_id = ?");
        $remove_stmt->bind_param("ii", $target_user_id, $room_id);
        $remove_stmt->execute();
        
        // ✅ Calculate ban expiry time
        $banned_until = date('Y-m-d H:i:s', strtotime("+$ban_duration days"));
        
        // ✅ Insert ban record
        $ban_stmt = $conn->prepare("
            INSERT INTO user_bans (user_id, room_id, banned_by, ban_duration, banned_until, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE 
                banned_by = VALUES(banned_by),
                ban_duration = VALUES(ban_duration),
                banned_until = VALUES(banned_until),
                created_at = NOW()
        ");
        
        $duration_text = $ban_duration . ' day' . ($ban_duration > 1 ? 's' : '');
        $ban_stmt->bind_param("iiiss", $target_user_id, $room_id, $admin_id, $duration_text, $banned_until);
        
        if ($ban_stmt->execute()) {
            // ✅ Update room participant count
            $update_room_stmt = $conn->prepare("
                UPDATE rooms 
                SET participant_count = (
                    SELECT COUNT(*) FROM room_participants WHERE room_id = ?
                ), 
                updated_at = NOW() 
                WHERE id = ?
            ");
            $update_room_stmt->bind_param("ii", $room_id, $room_id);
            $update_room_stmt->execute();
            
            $banned_rooms_count++;
            $ban_results[] = [
                "room_id" => $room_id,
                "room_name" => $room_name,
                "status" => "banned",
                "banned_until" => $banned_until
            ];
        } else {
            $ban_results[] = [
                "room_id" => $room_id,
                "room_name" => $room_name,
                "status" => "failed",
                "error" => "Database error"
            ];
        }
    }
    
    // ✅ Commit transaction
    $conn->commit();
    
    echo json_encode([
        "status" => "success",
        "message" => "User banned from $banned_rooms_count room(s) successfully",
        "data" => [
            "target_user_id" => $target_user_id,
            "target_username" => $username,
            "admin_id" => $admin_id,
            "ban_duration_days" => $ban_duration,
            "banned_rooms_count" => $banned_rooms_count,
            "ban_all_rooms" => $ban_all_rooms,
            "room_results" => $ban_results,
            "banned_at" => date("Y-m-d H:i:s")
        ]
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error", 
        "message" => "Ban operation failed: " . $e->getMessage()
    ]);
}
?>
