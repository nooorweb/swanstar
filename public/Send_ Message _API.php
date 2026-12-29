<?php
include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_moderation_helpers.php';
header('Content-Type: application/json');

/**
 * SEND MESSAGE API (JSON version)
 * Allows users to send messages in chatrooms
 * Endpoint: send_message.php
 * Method: POST
 * Body: JSON { "user_id": 123, "room_id": 456, "message": "Hello everyone!" }
 */

// ✅ Decode JSON body
$input = json_decode(file_get_contents("php://input"), true);
$user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;
$room_id = isset($input['room_id']) ? intval($input['room_id']) : 0;
$message = trim($input['message'] ?? '');
if (function_exists('unique_id_resolve_user_id') && $user_id > 0) {
    $resolved = unique_id_resolve_user_id($conn, $user_id);
    if ($resolved > 0) {
        $user_id = $resolved;
    }
}

// ✅ Input validation
if ($user_id <= 0 || $room_id <= 0 || empty($message)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required fields: user_id, room_id, message"
    ]);
    exit;
}

// ✅ Check message length
if (strlen($message) > 1000) {
    echo json_encode([
        "status" => "error",
        "message" => "Message too long. Maximum 1000 characters allowed."
    ]);
    exit;
}

try {
    // ✅ Check if user is in the room and not banned
    $check_stmt = $conn->prepare("
        SELECT rp.id 
        FROM room_participants rp
        LEFT JOIN user_bans ub ON (
            ub.user_id = rp.user_id AND 
            ub.room_id = rp.room_id AND 
            ub.banned_until > NOW()
        )
        WHERE rp.user_id = ? AND rp.room_id = ? AND ub.id IS NULL
    ");
    $check_stmt->bind_param("ii", $user_id, $room_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "You are not in this room or you are banned"
        ]);
        exit;
    }

    if (function_exists('roomChatMuteBlocksSender') && roomChatMuteBlocksSender($conn, $room_id, $user_id)) {
        echo json_encode(roomChatMuteErrorPayload());
        exit;
    }

    // ✅ Insert message into database
    $insert_stmt = $conn->prepare("
        INSERT INTO room_messages (room_id, user_id, message, created_at) 
        VALUES (?, ?, ?, NOW())
    ");
    $insert_stmt->bind_param("iis", $room_id, $user_id, $message);

    if ($insert_stmt->execute()) {
        $message_id = $insert_stmt->insert_id;

        // ✅ Get user details for response
        $user_stmt = $conn->prepare("SELECT username, name FROM users WHERE id = ?");
        $user_stmt->bind_param("i", $user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        $user_data = $user_result->fetch_assoc();

        echo json_encode([
            "status" => "success",
            "message" => "Message sent successfully",
            "data" => [
                "message_id" => $message_id,
                "room_id" => $room_id,
                "user_id" => $user_id,
                "username" => $user_data['username'],
                "user_name" => $user_data['name'],
                "message" => $message,
                "sent_at" => date("Y-m-d H:i:s")
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to send message"
        ]);
    }

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
