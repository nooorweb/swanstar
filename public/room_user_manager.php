<?php
/**
 * ROOM USER MANAGEMENT API
 * Handles adding and removing users from rooms
 * Endpoint: room_user_manager.php
 * Method: POST
 * Parameters: action, room_id, user_id, target_user_id, admin_id
 * 
 */

include 'config.php';
require_once __DIR__ . '/room_country_helper.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? ''; // 'add_member', 'remove_member', 'get_room_members', 'search_users'
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$target_user_id = isset($_POST['target_user_id']) ? intval($_POST['target_user_id']) : 0;
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
$search_term = $_POST['search_term'] ?? '';

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['add_member', 'remove_member', 'get_room_members', 'search_users', 'get_all_users'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: " . implode(', ', $valid_actions)
    ]);
    exit;
}

try {
    switch ($action) {
        case 'add_member':
            addMemberToRoom($conn, $room_id, $target_user_id, $admin_id);
            break;
            
        case 'remove_member':
            removeMemberFromRoom($conn, $room_id, $target_user_id, $admin_id);
            break;
            
        case 'get_room_members':
            getRoomMembers($conn, $room_id);
            break;
            
        case 'search_users':
            searchUsersForRoom($conn, $search_term, $room_id);
            break;
            
        case 'get_all_users':
            getAllUsersForRoom($conn, $room_id);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}

// ✅ Add Member to Room Function
function addMemberToRoom($conn, $room_id, $user_id, $admin_id) {
    // Validate inputs
    if ($room_id <= 0 || $user_id <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Valid room_id and target_user_id are required"
        ]);
        return;
    }

    // Check if room exists and is open
    $room_check = $conn->prepare("SELECT id, status, max_participants FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    $room_result = $room_check->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
        return;
    }
    
    $room_data = $room_result->fetch_assoc();
    if ($room_data['status'] !== 'open') {
        echo json_encode([
            "status" => "error", 
            "message" => "Room is not open for joining"
        ]);
        return;
    }

    // Check current participant count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as current_count FROM room_participants WHERE room_id = ?");
    $count_stmt->bind_param("i", $room_id);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $current_count = $count_result->fetch_assoc()['current_count'];
    
    if ($current_count >= $room_data['max_participants']) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room has reached maximum participants limit"
        ]);
        return;
    }

    // Check if user exists
    $user_check = $conn->prepare("SELECT id, username, name FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        return;
    }
    
    $user_data = $user_result->fetch_assoc();

    $countryDeny = room_join_country_deny_payload($conn, $user_id, $room_id);
    if ($countryDeny !== null) {
        echo json_encode($countryDeny);
        return;
    }

    // Check if user is already in room
    $participant_check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
    $participant_check->bind_param("ii", $room_id, $user_id);
    $participant_check->execute();
    
    if ($participant_check->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is already in this room"
        ]);
        return;
    }

    // Add user to room
    $insert_stmt = $conn->prepare("
        INSERT INTO room_participants (room_id, user_id, is_host, joined_at) 
        VALUES (?, ?, 0, NOW())
    ");
    $insert_stmt->bind_param("ii", $room_id, $user_id);
    
    if ($insert_stmt->execute()) {
        // Update participant count in rooms table
        updateRoomParticipantCount($conn, $room_id);
        
        echo json_encode([
            "status" => "success",
            "message" => "User added to room successfully",
            "data" => [
                "room_id" => $room_id,
                "user_id" => $user_id,
                "username" => $user_data['username'],
                "name" => $user_data['name'],
                "joined_at" => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to add user to room"
        ]);
    }
}

// ✅ Remove Member from Room Function
function removeMemberFromRoom($conn, $room_id, $user_id, $admin_id) {
    require_once __DIR__ . '/anti_ban_helper.php';
    assertUserNotAntiBanProtected($conn, (int) $user_id);
    // Validate inputs
    if ($room_id <= 0 || $user_id <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Valid room_id and target_user_id are required"
        ]);
        return;
    }

    // Check if user is in room
    $participant_check = $conn->prepare("
        SELECT rp.id, u.username, u.name 
        FROM room_participants rp 
        JOIN users u ON rp.user_id = u.id 
        WHERE rp.room_id = ? AND rp.user_id = ?
    ");
    $participant_check->bind_param("ii", $room_id, $user_id);
    $participant_check->execute();
    $participant_result = $participant_check->get_result();
    
    if ($participant_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is not in this room"
        ]);
        return;
    }
    
    $participant_data = $participant_result->fetch_assoc();

    // Check if user is room creator (prevent removing creator)
    $creator_check = $conn->prepare("SELECT creator_id FROM rooms WHERE id = ? AND creator_id = ?");
    $creator_check->bind_param("ii", $room_id, $user_id);
    $creator_check->execute();
    
    if ($creator_check->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Cannot remove room creator from the room"
        ]);
        return;
    }

    // Remove user from room
    $delete_stmt = $conn->prepare("DELETE FROM room_participants WHERE room_id = ? AND user_id = ?");
    $delete_stmt->bind_param("ii", $room_id, $user_id);
    
    if ($delete_stmt->execute()) {
        // Remove user from seats if seated
        $remove_seat = $conn->prepare("UPDATE room_seats SET user_id = NULL, is_occupied = FALSE WHERE room_id = ? AND user_id = ?");
        $remove_seat->bind_param("ii", $room_id, $user_id);
        $remove_seat->execute();
        
        // Update participant count
        updateRoomParticipantCount($conn, $room_id);
        
        echo json_encode([
            "status" => "success",
            "message" => "User removed from room successfully",
            "data" => [
                "room_id" => $room_id,
                "user_id" => $user_id,
                "username" => $participant_data['username'],
                "name" => $participant_data['name'],
                "removed_at" => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to remove user from room"
        ]);
    }
}

// ✅ Get Room Members Function
function getRoomMembers($conn, $room_id) {
    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Valid room_id is required"
        ]);
        return;
    }

    $stmt = $conn->prepare("
        SELECT 
            rp.*,
            u.username,
            u.name,
            u.email,
            u.country,
            u.gender,
            rs.seat_number,
            rs.is_occupied as has_seat
        FROM room_participants rp
        JOIN users u ON rp.user_id = u.id
        LEFT JOIN room_seats rs ON rp.room_id = rs.room_id AND rp.user_id = rs.user_id
        WHERE rp.room_id = ?
        ORDER BY rp.is_host DESC, rp.joined_at ASC
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $members = [];
    $hosts = [];
    $participants = [];
    
    while ($row = $result->fetch_assoc()) {
        $members[] = $row;
        
        if ($row['is_host']) {
            $hosts[] = $row;
        } else {
            $participants[] = $row;
        }
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Room members retrieved successfully",
        "data" => [
            "total_members" => count($members),
            "hosts_count" => count($hosts),
            "participants_count" => count($participants),
            "hosts" => $hosts,
            "participants" => $participants,
            "all_members" => $members
        ]
    ]);
}

// ✅ Search Users for Room Function
function searchUsersForRoom($conn, $search_term, $room_id) {
    if (empty($search_term)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Search term is required"
        ]);
        return;
    }

    $search_like = "%$search_term%";
    
    // Search users not in this room
    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.unique_user_id,
            u.username,
            u.name,
            u.email,
            u.country,
            u.created_at,
            (SELECT COUNT(*) FROM room_participants rp WHERE rp.user_id = u.id AND rp.room_id = ?) as in_this_room
        FROM users u
        WHERE (u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ?
               OR CAST(u.id AS CHAR) = ? OR u.unique_user_id = ?)
        HAVING in_this_room = 0
        ORDER BY u.created_at DESC
        LIMIT 50
    ");
    $stmt->bind_param("isssss", $room_id, $search_like, $search_like, $search_like, $search_term, $search_term);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users search completed",
        "data" => [
            "search_term" => $search_term,
            "total_results" => count($users),
            "users" => $users
        ]
    ]);
}

// ✅ Get All Users for Room Function
function getAllUsersForRoom($conn, $room_id) {
    // Get users not in this room
    $stmt = $conn->prepare("
        SELECT 
            u.id,
            u.username,
            u.name,
            u.email,
            u.country,
            u.created_at
        FROM users u
        WHERE NOT EXISTS (
            SELECT 1 FROM room_participants rp 
            WHERE rp.user_id = u.id AND rp.room_id = ?
        )
        ORDER BY u.created_at DESC
        LIMIT 100
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Available users retrieved successfully",
        "data" => [
            "total_users" => count($users),
            "users" => $users
        ]
    ]);
}

// ✅ Helper Function to Update Room Participant Count
function updateRoomParticipantCount($conn, $room_id) {
    $count_stmt = $conn->prepare("
        UPDATE rooms 
        SET participant_count = (SELECT COUNT(*) FROM room_participants WHERE room_id = ?),
            updated_at = NOW() 
        WHERE id = ?
    ");
    $count_stmt->bind_param("ii", $room_id, $room_id);
    $count_stmt->execute();
}
?>
