<?php
include 'config.php';
header('Content-Type: application/json');

/**
 * GET ROOM USERS API
 * Fetches all active users in a specific room
 * Endpoint: get_room_users.php
 * Method: GET/POST
 * Parameters: room_id
 */

// ✅ Input validation
$room_id = isset($_REQUEST['room_id']) ? intval($_REQUEST['room_id']) : 0;

if ($room_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid room_id is required"
    ]);
    exit;
}

try {
    // ✅ Fetch all users in the specified room
    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.username,
            u.name,
            u.email,
            u.country,
            u.gender,
            rp.is_host,
            rp.joined_at
        FROM room_participants rp
        JOIN users u ON rp.user_id = u.id
        WHERE rp.room_id = ?
        ORDER BY rp.is_host DESC, rp.joined_at ASC
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    $total_users = 0;
    $hosts = [];
    $participants = [];
    
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
        $total_users++;
        
        // Separate hosts and regular participants
        if ($row['is_host']) {
            $hosts[] = $row;
        } else {
            $participants[] = $row;
        }
    }
    
    // ✅ Get room information
    $room_stmt = $conn->prepare("
        SELECT name, room_code, creator_id, max_participants 
        FROM rooms 
        WHERE id = ?
    ");
    $room_stmt->bind_param("i", $room_id);
    $room_stmt->execute();
    $room_result = $room_stmt->get_result();
    $room_info = $room_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Room users fetched successfully",
        "room_info" => $room_info,
        "total_users" => $total_users,
        "hosts_count" => count($hosts),
        "participants_count" => count($participants),
        "hosts" => $hosts,
        "participants" => $participants,
        "all_users" => $users
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>