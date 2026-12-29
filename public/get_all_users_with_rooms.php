<?php
include 'config.php';
header('Content-Type: application/json');

/**
 * GET ALL USERS WITH ROOMS API
 * Returns all users with their room information and ban status
 * Endpoint: get_all_users_with_rooms.php
 * Method: GET
 */

try {
    // ✅ Get all users with their room counts and ban status
    $users_query = "
        SELECT 
            u.id,
            u.username,
            u.name,
            u.email,
            u.phone,
            u.country,
            u.gender,
            u.created_at,
            u.last_activity,
            
            -- Room statistics
            (SELECT COUNT(*) FROM room_participants rp WHERE rp.user_id = u.id) as total_rooms,
            (SELECT COUNT(*) FROM room_participants rp WHERE rp.user_id = u.id AND rp.is_host = 1) as hosted_rooms,
            
            -- Ban statistics
            (SELECT COUNT(*) FROM user_bans ub WHERE ub.user_id = u.id AND ub.banned_until > NOW()) as active_bans,
            (SELECT MAX(banned_until) FROM user_bans ub WHERE ub.user_id = u.id AND ub.banned_until > NOW()) as latest_ban_until
            
        FROM users u
        ORDER BY u.created_at DESC
    ";
    
    $users_result = $conn->query($users_query);
    
    $users = [];
    while ($user = $users_result->fetch_assoc()) {
        // Get user's current rooms with details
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
                ub.created_at as banned_at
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
        $rooms_stmt->bind_param("i", $user['id']);
        $rooms_stmt->execute();
        $rooms_result = $rooms_stmt->get_result();
        
        $user_rooms = [];
        while ($room = $rooms_result->fetch_assoc()) {
            $user_rooms[] = $room;
        }
        
        $user['rooms'] = $user_rooms;
        $users[] = $user;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users data retrieved successfully",
        "data" => [
            "total_users" => count($users),
            "users" => $users
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>