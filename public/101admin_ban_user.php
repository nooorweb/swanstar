<?php
include 'config.php';
header('Content-Type: application/json');

/**
 * ADMIN BAN USER API (Enhanced)
 * Allows admin to ban users from specific rooms or all rooms
 * Endpoint: admin_ban_user.php
 * Method: POST (raw JSON)
 */

// ✅ Read raw JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ✅ Input validation
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0;
$target_user_id = isset($input['target_user_id']) ? intval($input['target_user_id']) : 0;
$room_ids = isset($input['room_ids']) ? $input['room_ids'] : [];
$ban_all_rooms = isset($input['ban_all_rooms']) ? boolval($input['ban_all_rooms']) : false;
$ban_duration = isset($input['ban_duration']) ? trim($input['ban_duration']) : '';
$ban_reason = isset($input['ban_reason']) ? trim($input['ban_reason']) : '';

// ✅ Validate required fields
if ($target_user_id <= 0 || empty($ban_duration)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required fields: target_user_id, ban_duration"
    ]);
    exit;
}

// ✅ Validate ban duration
$valid_durations = ['1day', '3days', '7days', '1month', 'permanent'];
if (!in_array($ban_duration, $valid_durations)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid ban duration. Use: 1day, 3days, 7days, 1month, or permanent"
    ]);
    exit;
}

require_once __DIR__ . '/anti_ban_helper.php';
assertUserNotAntiBanProtected($conn, $target_user_id);

try {
    // ✅ Calculate ban expiry time
    $banned_until = null;
    switch ($ban_duration) {
        case '1day':     $banned_until = date('Y-m-d H:i:s', strtotime('+1 day')); break;
        case '3days':    $banned_until = date('Y-m-d H:i:s', strtotime('+3 days')); break;
        case '7days':    $banned_until = date('Y-m-d H:i:s', strtotime('+7 days')); break;
        case '1month':   $banned_until = date('Y-m-d H:i:s', strtotime('+1 month')); break;
        case 'permanent': $banned_until = date('Y-m-d H:i:s', strtotime('+10 years')); break; // Practical permanent
    }

    $banned_rooms = [];
    $failed_rooms = [];

    // ✅ اگر room_ids خالی ہے اور ban_all_rooms بھی false ہے تو مطلب ہے صرف global ban (تمام رومز)
    if (empty($room_ids) && !$ban_all_rooms) {
        // اس کا مطلب ہے صرف global ban (تمام رومز)
        $ban_all_rooms = true;
    }

    // ✅ If ban_all_rooms is true, get all rooms the user is in
    if ($ban_all_rooms) {
        $get_user_rooms_stmt = $conn->prepare("
            SELECT DISTINCT room_id FROM room_participants WHERE user_id = ?
        ");
        $get_user_rooms_stmt->bind_param("i", $target_user_id);
        $get_user_rooms_stmt->execute();
        $user_rooms_result = $get_user_rooms_stmt->get_result();
        
        $room_ids = [];
        while ($row = $user_rooms_result->fetch_assoc()) {
            $room_ids[] = $row['room_id'];
        }
        
        // اگر یوزر کسی بھی روم میں نہیں ہے
        if (empty($room_ids)) {
            echo json_encode([
                "status" => "error",
                "message" => "User is not in any room"
            ]);
            exit;
        }
    }

    // ✅ Process each room for banning
    foreach ($room_ids as $room_id) {
        $room_id = intval($room_id);
        
        if ($room_id <= 0) continue;

        // ✅ Check if user is in this room
        $check_participant_stmt = $conn->prepare("
            SELECT id FROM room_participants WHERE user_id = ? AND room_id = ?
        ");
        $check_participant_stmt->bind_param("ii", $target_user_id, $room_id);
        $check_participant_stmt->execute();
        $participant_result = $check_participant_stmt->get_result();

        if ($participant_result->num_rows > 0) {
            // ✅ Remove user from room participants
            $remove_stmt = $conn->prepare("DELETE FROM room_participants WHERE user_id = ? AND room_id = ?");
            $remove_stmt->bind_param("ii", $target_user_id, $room_id);
            
            if ($remove_stmt->execute()) {
                // ✅ Insert ban record
                $ban_stmt = $conn->prepare("
                    INSERT INTO user_bans (user_id, room_id, banned_by, ban_duration, banned_until, ban_reason, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $ban_stmt->bind_param("iiisss", $target_user_id, $room_id, $admin_id, $ban_duration, $banned_until, $ban_reason);
                
                if ($ban_stmt->execute()) {
                    $banned_rooms[] = $room_id;
                    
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
                } else {
                    $failed_rooms[] = $room_id;
                }
            } else {
                $failed_rooms[] = $room_id;
            }
        } else {
            $failed_rooms[] = $room_id;
        }
    }

    if (count($banned_rooms) > 0) {
        echo json_encode([
            "status" => "success",
            "message" => "User banned from " . count($banned_rooms) . " room(s) successfully",
            "data" => [
                "banned_user_id" => $target_user_id,
                "banned_rooms" => $banned_rooms,
                "failed_rooms" => $failed_rooms,
                "banned_by" => $admin_id,
                "ban_duration" => $ban_duration,
                "banned_until" => $banned_until,
                "ban_reason" => $ban_reason,
                "banned_at" => date("Y-m-d H:i:s"),
                "ban_type" => $ban_all_rooms ? "global_ban" : "specific_rooms_ban"
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to ban user from any rooms. User may not be in specified rooms."
        ]);
    }

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>










