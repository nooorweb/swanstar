<?php
include 'config.php';
header('Content-Type: application/json');

/**
 * ADMIN UNBAN USER API
 * Allows admin to unban users from specific rooms
 * Endpoint: admin_unban_user.php
 * Method: POST (raw JSON)
 */

// ✅ Read raw JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ✅ Input validation
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0;
$target_user_id = isset($input['target_user_id']) ? intval($input['target_user_id']) : 0;
$room_ids = isset($input['room_ids']) ? $input['room_ids'] : [];
$unban_all_rooms = isset($input['unban_all_rooms']) ? boolval($input['unban_all_rooms']) : false;

// ✅ Validate required fields
if ($target_user_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required field: target_user_id"
    ]);
    exit;
}

try {
    $unbanned_rooms = [];
    $failed_rooms = [];

    // ✅ If unban_all_rooms is true, get all rooms where user is banned
    if ($unban_all_rooms) {
        $get_banned_rooms_stmt = $conn->prepare("
            SELECT DISTINCT room_id FROM user_bans WHERE user_id = ? AND is_active = 1
        ");
        $get_banned_rooms_stmt->bind_param("i", $target_user_id);
        $get_banned_rooms_stmt->execute();
        $banned_rooms_result = $get_banned_rooms_stmt->get_result();
        
        $room_ids = [];
        while ($row = $banned_rooms_result->fetch_assoc()) {
            $room_ids[] = $row['room_id'];
        }
    }

    // ✅ Process each room for unbanning
    foreach ($room_ids as $room_id) {
        $room_id = intval($room_id);
        
        if ($room_id <= 0) continue;

        // ✅ Update ban record to inactive
        $unban_stmt = $conn->prepare("
            UPDATE user_bans 
            SET is_active = 0, unbanned_at = NOW(), unbanned_by = ?
            WHERE user_id = ? AND room_id = ? AND is_active = 1
        ");
        $unban_stmt->bind_param("iii", $admin_id, $target_user_id, $room_id);
        
        if ($unban_stmt->execute() && $unban_stmt->affected_rows > 0) {
            $unbanned_rooms[] = $room_id;
        } else {
            $failed_rooms[] = $room_id;
        }
    }

    if (count($unbanned_rooms) > 0) {
        echo json_encode([
            "status" => "success",
            "message" => "User unbanned from " . count($unbanned_rooms) . " room(s) successfully",
            "data" => [
                "unbanned_user_id" => $target_user_id,
                "unbanned_rooms" => $unbanned_rooms,
                "failed_rooms" => $failed_rooms,
                "unbanned_by" => $admin_id,
                "unbanned_at" => date("Y-m-d H:i:s")
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "No active bans found for this user in specified rooms"
        ]);
    }

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>