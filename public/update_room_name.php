<?php
include 'config.php';
header('Content-Type: application/json');

// ✅ Handle PATCH/PUT/UPDATE requests
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST' && $method !== 'PUT' && $method !== 'PATCH') {
    echo json_encode([
        "status" => "error",
        "message" => "Only POST, PUT, or PATCH methods are allowed"
    ]);
    exit;
}

// ✅ Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (empty($input)) {
    $input = $_POST;
}

// ✅ Validate required parameters
if (empty($input['user_id']) || empty($input['room_id']) || empty($input['room_name'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: user_id, room_id, and room_name are required"
    ]);
    exit;
}

$user_id = intval($input['user_id']);
$room_id = intval($input['room_id']);
$room_name = trim($input['room_name']);

// ✅ Check if room name is not empty
if (empty($room_name)) {
    echo json_encode([
        "status" => "error",
        "message" => "Room name cannot be empty"
    ]);
    exit;
}

// ✅ Check if room name is too long (adjust as needed)
if (strlen($room_name) > 100) {
    echo json_encode([
        "status" => "error",
        "message" => "Room name cannot exceed 100 characters"
    ]);
    exit;
}

// ✅ Check if user has permission to update this room
$checkPermission = $conn->prepare("
    SELECT r.id, u.id as user_id, r.name as current_name 
    FROM rooms r 
    JOIN users u ON r.creator_id = u.id 
    WHERE r.id = ? AND r.creator_id = ?
");
$checkPermission->bind_param("ii", $room_id, $user_id);
$checkPermission->execute();
$permissionResult = $checkPermission->get_result();

if ($permissionResult->num_rows === 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Room not found or you don't have permission to update it"
    ]);
    exit;
}

$roomData = $permissionResult->fetch_assoc();

// ✅ Check if the new name is different from current name
if ($roomData['current_name'] === $room_name) {
    echo json_encode([
        "status" => "success",
        "message" => "Room name is already set to this value",
        "room" => [
            "room_id" => $room_id,
            "room_name" => $room_name,
            "updated" => false
        ]
    ]);
    exit;
}

// ✅ Update the room name
$updateQuery = $conn->prepare("
    UPDATE rooms 
    SET name = ?, updated_at = ? 
    WHERE id = ? AND creator_id = ?
");
$currentTime = date('Y-m-d H:i:s');
$updateQuery->bind_param("ssii", $room_name, $currentTime, $room_id, $user_id);

if ($updateQuery->execute()) {
    if ($updateQuery->affected_rows > 0) {
        // ✅ Fetch updated room details
        $fetchQuery = $conn->prepare("
            SELECT r.*, u.name as creator_name 
            FROM rooms r 
            JOIN users u ON r.creator_id = u.id 
            WHERE r.id = ?
        ");
        $fetchQuery->bind_param("i", $room_id);
        $fetchQuery->execute();
        $fetchResult = $fetchQuery->get_result();
        $updatedRoom = $fetchResult->fetch_assoc();
        
        // Format room profile URL
        $room_profile_url = null;
        if (!empty($updatedRoom['room_profile'])) {
            if (strpos($updatedRoom['room_profile'], 'http') === 0) {
                $room_profile_url = $updatedRoom['room_profile'];
            } else {
                $room_profile_url = 'https://' . $_SERVER['HTTP_HOST'] . '/' . $updatedRoom['room_profile'];
            }
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "Room name updated successfully",
            "room" => [
                "room_id" => $updatedRoom['id'],
                "room_code" => $updatedRoom['room_code'],
                "room_name" => $updatedRoom['name'],
                "previous_name" => $roomData['current_name'],
                "topic" => $updatedRoom['topic'],
                "room_profile" => $room_profile_url,
                "is_private" => $updatedRoom['is_private'],
                "has_password" => !empty($updatedRoom['password']),
                "max_participants" => $updatedRoom['max_participants'],
                "status" => $updatedRoom['status'],
                "created_by" => $updatedRoom['creator_id'],
                "creator_name" => $updatedRoom['creator_name'],
                "created_at" => $updatedRoom['created_at'],
                "updated_at" => $updatedRoom['updated_at']
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "No changes made or room not found"
        ]);
    }
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to update room name: " . $updateQuery->error
    ]);
}

$updateQuery->close();
$conn->close();
?>












