<?php
include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

/**
 * ADMIN USER ROOMS API
 * Shows all users with their room participation details
 * Endpoint: admin_user_rooms.php
 * Method: GET
 * Parameters: user_id (optional)
 */

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

try {
    // ✅ Get optional user_id filter
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    $admin_country_filter = admin_country_filter();
    
    // ✅ Build query based on whether user_id is provided
    if ($user_id > 0) {
        if (!admin_can_access_user($conn, $user_id)) {
            deny_admin_country_access();
        }

        // Get specific user with room details
        $query = "
            SELECT 
                u.id as user_id,
                u.username,
                u.name,
                u.email,
                u.country,
                u.created_at as user_created,
                r.id as room_id,
                r.name as room_name,
                r.room_code,
                r.status as room_status,
                rp.is_host,
                rp.joined_at,
                ub.ban_duration,
                ub.banned_until,
                ub.created_at as banned_at
            FROM users u
            LEFT JOIN room_participants rp ON u.id = rp.user_id
            LEFT JOIN rooms r ON rp.room_id = r.id
            LEFT JOIN user_bans ub ON (u.id = ub.user_id AND r.id = ub.room_id AND ub.banned_until > NOW())
            WHERE u.id = ?
            ORDER BY rp.joined_at DESC
        ";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $user_id);
    } else {
        // Get all users with room participation counts
        $query = "
            SELECT 
                u.id as user_id,
                u.username,
                u.name,
                u.email,
                u.phone,
                u.country,
                u.gender,
                u.created_at as user_created,
                COUNT(DISTINCT rp.room_id) as total_rooms,
                COUNT(DISTINCT CASE WHEN rp.is_host = 1 THEN rp.room_id END) as hosted_rooms,
                GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ') as room_names,
                MAX(rp.joined_at) as last_activity
            FROM users u
            LEFT JOIN room_participants rp ON u.id = rp.user_id
            LEFT JOIN rooms r ON rp.room_id = r.id
            " . ($admin_country_filter !== null ? "WHERE u.country = ?" : "") . "
            GROUP BY u.id
            ORDER BY u.created_at DESC
        ";
        
        $stmt = $conn->prepare($query);
        if ($admin_country_filter !== null) {
            $stmt->bind_param("s", $admin_country_filter);
        }
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    $total_users = 0;
    
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
        $total_users++;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users and rooms data retrieved successfully",
        "data" => [
            "total_users" => $total_users,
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
