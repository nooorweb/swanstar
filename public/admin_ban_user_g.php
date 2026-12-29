<?php
include 'config.php';
require_once __DIR__ . '/account_ban_room_helper.php';
require_once __DIR__ . '/user_ban_history_helper.php';
ban_history_ensure_schema($conn);
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

/**
 * ADMIN BAN USER API (Enhanced with account banning)
 * Allows admin to ban users from specific rooms or globally (account ban)
 * Endpoint: admin_ban_user_g.php
 * Method: POST (raw JSON)
 */

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// ✅ Read raw JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ✅ Input validation
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0;
$target_user_id = isset($input['target_user_id']) ? intval($input['target_user_id']) : 0;
$ban_type = isset($input['ban_type']) ? $input['ban_type'] : 'account_ban'; // account_ban, room_ban, global_ban
$room_ids = isset($input['room_ids']) ? $input['room_ids'] : [];
$ban_duration = isset($input['ban_duration']) ? trim($input['ban_duration']) : '';
$ban_reason = isset($input['ban_reason']) ? trim($input['ban_reason']) : 'Violation of community guidelines';

// ✅ Validate required fields
if ($target_user_id <= 0 || empty($ban_duration)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required fields: target_user_id, ban_duration"
    ]);
    exit;
}

// ✅ Validate ban duration
$valid_durations = ['1hour', '1day', '3days', '7days', '1month', 'permanent'];
if (!in_array($ban_duration, $valid_durations)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid ban duration. Use: 1hour, 1day, 3days, 7days, 1month, or permanent"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $target_user_id)) {
    deny_admin_country_access();
}

require_once __DIR__ . '/room_moderation_guard.php';
if (in_array($ban_type, ['account_ban', 'global_ban'], true)) {
    $mainAdminId = assertUserCanBeAccountBanned($conn, $target_user_id, $admin_id);
    if ($mainAdminId > 0) {
        $admin_id = $mainAdminId;
    }
} else {
    assertUserCanBeRoomKickedOrBanned($conn, $target_user_id);
}

try {
    // ✅ Calculate ban expiry time
    $banned_until = null;
    switch ($ban_duration) {
        case '1hour':    $banned_until = date('Y-m-d H:i:s', strtotime('+1 hour')); break;
        case '1day':     $banned_until = date('Y-m-d H:i:s', strtotime('+1 day')); break;
        case '3days':    $banned_until = date('Y-m-d H:i:s', strtotime('+3 days')); break;
        case '7days':    $banned_until = date('Y-m-d H:i:s', strtotime('+7 days')); break;
        case '1month':   $banned_until = date('Y-m-d H:i:s', strtotime('+1 month')); break;
        case 'permanent': $banned_until = date('Y-m-d H:i:s', strtotime('+10 years')); break;
    }

    $current_time = date('Y-m-d H:i:s');
    
    // ✅ Check if user exists
    $check_user_stmt = $conn->prepare("
        SELECT id, unique_user_id, username, email
        FROM users
        WHERE id = ?
    ");
    $check_user_stmt->bind_param("i", $target_user_id);
    $check_user_stmt->execute();
    $user_result = $check_user_stmt->get_result();
    
    if ($user_result->num_rows == 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }
    
    $user_data = $user_result->fetch_assoc();
    $username = $user_data['username'];
    // App login / profile ID is users.id (not unique_user_id).
    $public_user_id = (string) $user_data['id'];
    
    $banned_rooms = [];
    $failed_rooms = [];
    
    // ✅ ACCOUNT BAN (Global Ban)
    if ($ban_type == 'account_ban' || $ban_type == 'global_ban') {
        // Update user's account status
        $update_user_stmt = $conn->prepare("
            UPDATE users 
            SET is_banned = 1, 
                ban_reason = ?, 
                banned_by = ?, 
                banned_at = NOW(), 
                ban_expires_at = ?,
                total_bans = total_bans + 1
            WHERE id = ?
        ");
        $update_user_stmt->bind_param("sisi", $ban_reason, $admin_id, $banned_until, $target_user_id);
        
        if ($update_user_stmt->execute()) {
            // Log ban history
            $history_stmt = $conn->prepare("
                INSERT INTO user_ban_history 
                (user_id, banned_by, ban_type, ban_duration, ban_expires_at, ban_reason, is_active, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ");
            $history_stmt->bind_param("iissss", 
                $target_user_id, 
                $admin_id, 
                $ban_type, 
                $ban_duration, 
                $banned_until, 
                $ban_reason
            );
            $history_stmt->execute();

            $ejected_rooms = sukoon_eject_user_from_live_rooms($conn, $target_user_id, [
                'reason' => 'account_ban',
                'message' => 'Your account has been banned',
            ]);

            // Mid-session kick: invalidate api_token + FCM ban push
            $kick = ['ok' => false];
            try {
                require_once __DIR__ . '/ban_enforcement_helper.php';
                $banPayload = ban_enforce_payload_user(
                    (int) $target_user_id,
                    $ban_reason,
                    $banned_until,
                    $current_time
                );
                $kick = ban_enforce_kick_user($conn, (int) $target_user_id, $banPayload);
            } catch (Throwable $kickErr) {
                $kick = ['ok' => false, 'message' => $kickErr->getMessage()];
            }

            try {
                require_once __DIR__ . '/account_status_mail.php';
                $mail_result = sukoon_send_ban_email(
                    (string) ($user_data['email'] ?? ''),
                    $public_user_id,
                    $ban_duration,
                    $banned_until
                );
            } catch (Throwable $mail_error) {
                $mail_result = ['ok' => false, 'message' => $mail_error->getMessage()];
            }

            // Account ban only — device/IP bans are managed separately in IP/Device Ban Management.
            echo json_encode([
                "status" => "success",
                "message" => "User account banned successfully",
                "data" => [
                    "banned_user_id" => $target_user_id,
                    "username" => $username,
                    "ban_type" => $ban_type,
                    "ban_duration" => $ban_duration,
                    "ban_expires_at" => $banned_until,
                    "ban_reason" => $ban_reason,
                    "banned_by" => $admin_id,
                    "banned_at" => $current_time,
                    "device_ban" => [
                        'success' => false,
                        'message' => 'skipped — account ban does not ban device',
                        'device_id' => null,
                    ],
                    "session_kick" => $kick,
                    "removed_from_all_rooms" => true,
                    "ejected_room_ids" => $ejected_rooms,
                    "email_sent" => !empty($mail_result['ok'])
                ]
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to ban user account"
            ]);
        }
        exit;
    }
    
    // ✅ ROOM BAN (Specific rooms)
    if ($ban_type == 'room_ban') {
        if (empty($room_ids)) {
            echo json_encode([
                "status" => "error",
                "message" => "Room IDs required for room ban"
            ]);
            exit;
        }
        
        foreach ($room_ids as $room_id) {
            $room_id = intval($room_id);
            if ($room_id <= 0) continue;
            
            // Check if room exists
            $check_room_stmt = $conn->prepare("SELECT id, name FROM rooms WHERE id = ?");
            $check_room_stmt->bind_param("i", $room_id);
            $check_room_stmt->execute();
            $room_result = $check_room_stmt->get_result();
            
            if ($room_result->num_rows == 0) {
                $failed_rooms[] = $room_id;
                continue;
            }
            
            $room_data = $room_result->fetch_assoc();
            $room_name = $room_data['name'];

            sukoon_eject_user_from_live_rooms($conn, $target_user_id, [
                'reason' => 'room_ban',
                'message' => 'You are banned from this room',
            ], [$room_id]);

            $history_stmt = $conn->prepare("
                INSERT INTO user_ban_history 
                (user_id, banned_by, ban_type, ban_duration, ban_expires_at, ban_reason, room_id, is_active, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
            ");
            $history_stmt->bind_param("iissssi",
                $target_user_id,
                $admin_id,
                $ban_type,
                $ban_duration,
                $banned_until,
                $ban_reason,
                $room_id
            );
            $history_stmt->execute();

            $banned_rooms[] = [
                'room_id' => $room_id,
                'room_name' => $room_name
            ];
        }
        
        if (count($banned_rooms) > 0) {
            echo json_encode([
                "status" => "success",
                "message" => "User banned from " . count($banned_rooms) . " room(s) successfully",
                "data" => [
                    "banned_user_id" => $target_user_id,
                    "username" => $username,
                    "banned_rooms" => $banned_rooms,
                    "failed_rooms" => $failed_rooms,
                    "ban_type" => $ban_type,
                    "ban_duration" => $ban_duration,
                    "ban_expires_at" => $banned_until,
                    "ban_reason" => $ban_reason,
                    "banned_by" => $admin_id,
                    "banned_at" => $current_time
                ]
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to ban user from any rooms"
            ]);
        }
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
