<?php
/**
 * ADMIN CONTROLS API
 * Admin management for room seats and user controls
 * Endpoint: admin_controls.php
 * Method: POST
 * Parameters: action, admin_id, room_id, [user_id, target_user_id, duration]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? ''; // 'remove_from_seat', 'reset_seats', 'disable_seats', 'ban_user'
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : null;
$target_user_id = isset($_POST['target_user_id']) ? intval($_POST['target_user_id']) : null;
$duration = $_POST['duration'] ?? null;

// Validate required fields
if (empty($action) || $admin_id <= 0 || $room_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: action, admin_id, room_id"
    ]);
    exit;
}

// Validate action types
$valid_actions = ['remove_from_seat', 'reset_seats', 'disable_seats', 'ban_user'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: remove_from_seat, reset_seats, disable_seats, ban_user"
    ]);
    exit;
}

try {
    // ✅ Verify admin privileges (room host or super admin)
    $admin_check = $conn->prepare("
        SELECT 
            u.is_admin as is_super_admin,
            rp.is_host as is_room_host
        FROM users u
        LEFT JOIN room_participants rp ON rp.user_id = u.id AND rp.room_id = ?
        WHERE u.id = ?
    ");
    $admin_check->bind_param("ii", $room_id, $admin_id);
    $admin_check->execute();
    $admin_result = $admin_check->get_result();
    
    if ($admin_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Admin user not found"
        ]);
        exit;
    }
    
    $admin_data = $admin_result->fetch_assoc();
    
    if (!$admin_data['is_super_admin'] && !$admin_data['is_room_host']) {
        echo json_encode([
            "status" => "error", 
            "message" => "Insufficient privileges. Only room hosts or super admins can perform this action."
        ]);
        exit;
    }
    
    switch ($action) {
        case 'remove_from_seat':
            // ✅ Remove specific user from seat
            if (empty($target_user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "target_user_id is required for remove_from_seat action"
                ]);
                exit;
            }
            
            $remove_stmt = $conn->prepare("
                UPDATE room_seats 
                SET user_id = NULL, is_occupied = FALSE, updated_at = NOW() 
                WHERE room_id = ? AND user_id = ?
            ");
            $remove_stmt->bind_param("ii", $room_id, $target_user_id);
            $remove_stmt->execute();
            
            if ($remove_stmt->affected_rows > 0) {
                echo json_encode([
                    "status" => "success",
                    "message" => "User removed from seat successfully",
                    "data" => [
                        "admin_id" => $admin_id,
                        "room_id" => $room_id,
                        "target_user_id" => $target_user_id,
                        "action" => "removed_from_seat"
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User is not seated in this room"
                ]);
            }
            break;
            
        case 'reset_seats':
            // ✅ Reset all seats in the room (vacate all)
            $reset_stmt = $conn->prepare("
                UPDATE room_seats 
                SET user_id = NULL, is_occupied = FALSE, is_reserved = FALSE, updated_at = NOW() 
                WHERE room_id = ?
            ");
            $reset_stmt->bind_param("i", $room_id);
            $reset_stmt->execute();
            
            $affected_rows = $reset_stmt->affected_rows;
            
            echo json_encode([
                "status" => "success",
                "message" => "All seats reset successfully",
                "data" => [
                    "admin_id" => $admin_id,
                    "room_id" => $room_id,
                    "seats_reset" => $affected_rows,
                    "action" => "seats_reset"
                ]
            ]);
            break;
            
        case 'disable_seats':
            // ✅ Temporarily disable seat functionality
            // This would be implemented by setting a flag in rooms table
            // For now, we'll create a temporary setting
            
            $disable_stmt = $conn->prepare("
                INSERT INTO room_settings (room_id, setting_key, setting_value, updated_at) 
                VALUES (?, 'seats_disabled', 'true', NOW()) 
                ON DUPLICATE KEY UPDATE setting_value = 'true', updated_at = NOW()
            ");
            $disable_stmt->bind_param("i", $room_id);
            $disable_stmt->execute();
            
            echo json_encode([
                "status" => "success",
                "message" => "Seat functionality disabled for this room",
                "data" => [
                    "admin_id" => $admin_id,
                    "room_id" => $room_id,
                    "action" => "seats_disabled",
                    "disabled_until" => "manual_re-enable"
                ]
            ]);
            break;
            
        case 'ban_user':
            // ✅ Ban user from room
            if (empty($target_user_id) || empty($duration)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "target_user_id and duration are required for ban_user action"
                ]);
                exit;
            }

            require_once __DIR__ . '/room_moderation_guard.php';
            assertUserNotAntiBanProtected($conn, (int) $target_user_id);
            if (isUserActiveSvip8($conn, $target_user_id)) {
                respondSvip8Protected();
            }
            
            // Calculate ban duration
            $banned_until = null;
            switch ($duration) {
                case '1h':
                    $banned_until = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    break;
                case '24h':
                    $banned_until = date('Y-m-d H:i:s', strtotime('+24 hours'));
                    break;
                case '7d':
                    $banned_until = date('Y-m-d H:i:s', strtotime('+7 days'));
                    break;
                case 'permanent':
                    $banned_until = date('Y-m-d H:i:s', strtotime('+100 years')); // Practical permanent
                    break;
                default:
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Invalid duration. Use: 1h, 24h, 7d, permanent"
                    ]);
                    exit;
            }
            
            // Remove from seat first
            $remove_from_seat = $conn->prepare("
                UPDATE room_seats 
                SET user_id = NULL, is_occupied = FALSE, updated_at = NOW() 
                WHERE room_id = ? AND user_id = ?
            ");
            $remove_from_seat->bind_param("ii", $room_id, $target_user_id);
            $remove_from_seat->execute();
            
            // Record ban
            $ban_stmt = $conn->prepare("
                INSERT INTO user_bans (user_id, room_id, banned_by, ban_duration, banned_until) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $ban_stmt->bind_param("iiiss", $target_user_id, $room_id, $admin_id, $duration, $banned_until);
            $ban_stmt->execute();
            
            echo json_encode([
                "status" => "success",
                "message" => "User banned from room successfully",
                "data" => [
                    "admin_id" => $admin_id,
                    "room_id" => $room_id,
                    "target_user_id" => $target_user_id,
                    "ban_duration" => $duration,
                    "banned_until" => $banned_until,
                    "action" => "user_banned"
                ]
            ]);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Admin action failed: " . $e->getMessage()
    ]);
}
?>

<!-- 
HOW TO CALL THIS API:

1. Remove from seat:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=remove_from_seat&admin_id=1&room_id=789&target_user_id=123

2. Reset all seats:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=reset_seats&admin_id=1&room_id=789

3. Disable seats:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=disable_seats&admin_id=1&room_id=789

4. Ban user:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=ban_user&admin_id=1&room_id=789&target_user_id=123&duration=24h

RESPONSE:
{
    "status": "success",
    "message": "User banned from room successfully",
    "data": {
        "admin_id": 1,
        "room_id": 789,
        "target_user_id": 123,
        "ban_duration": "24h",
        "banned_until": "2025-01-21 15:45:30",
        "action": "user_banned"
    }
}
<!-- 
HOW TO CALL THIS API:

1. Remove from seat:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=remove_from_seat&admin_id=1&room_id=789&target_user_id=123

2. Reset all seats:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=reset_seats&admin_id=1&room_id=789

3. Disable seats:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=disable_seats&admin_id=1&room_id=789

4. Ban user:
POST http://yourserver.com/admin_controls.php
Content-Type: application/x-www-form-urlencoded

action=ban_user&admin_id=1&room_id=789&target_user_id=123&duration=24h

RESPONSE:
{
    "status": "success",
    "message": "User banned from room successfully",
    "data": {
        "admin_id": 1,
        "room_id": 789,
        "target_user_id": 123,
        "ban_duration": "24h",
        "banned_until": "2025-01-21 15:45:30",
        "action": "user_banned"
    }
}
-->