<?php
include 'config.php';
require_once __DIR__ . '/room_profile_moderation_helper.php';
header('Content-Type: application/json');

// ✅ Handle multipart/form-data for file uploads
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST' && $method !== 'PUT') {
    echo json_encode([
        "status" => "error",
        "message" => "Only POST or PUT methods are allowed"
    ]);
    exit;
}

// ✅ Get input data
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;

// ✅ Check if required parameters are provided
if ($user_id <= 0 || $room_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing or invalid required parameters: user_id and room_id are required"
    ]);
    exit;
}

// ✅ Check if user has permission to update this room
$checkPermission = $conn->prepare("
    SELECT r.id, u.id as user_id, r.room_profile as current_profile 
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
$oldProfilePath = $roomData['current_profile'];

$roomDpBan = room_profile_is_room_dp_banned($conn, $room_id);
if (empty($roomDpBan['ok'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Room picture moderation is temporarily unavailable. Please try again later."
    ]);
    exit;
}
if ($roomDpBan['is_banned']) {
    echo json_encode([
        "status" => "error",
        "message" => "This room's picture privileges have been suspended. You cannot upload a new room picture until an administrator lifts the ban.",
        "reason" => $roomDpBan['reason'] ?? null,
        "ban_id" => $roomDpBan['ban_id'] ?? null
    ]);
    exit;
}

// ✅ Function to delete old profile picture
function deleteOldProfilePicture($oldProfilePath) {
    room_profile_backup_and_delete($oldProfilePath);
}

// ✅ Handle different types of image uploads
$newProfilePath = null;

// Option 1: File upload via $_FILES
if (isset($_FILES['room_profile']) && $_FILES['room_profile']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = 'uploads/room_profiles/';
    
    // Create directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $file_tmp = $_FILES['room_profile']['tmp_name'];
    $inspection = room_profile_inspect_file((string) $file_tmp);
    if (!$inspection['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $inspection['message']
        ]);
        exit;
    }
    $allowedUpload = room_profile_upload_allowed($conn, $inspection['sha256']);
    if (!$allowedUpload['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $allowedUpload['message']
        ]);
        exit;
    }
    $file_ext = $inspection['extension'];
    
    // Generate unique filename
    $unique_name = 'room_profile_' . $room_id . '_' . time() . '_' . uniqid() . '.' . $file_ext;
    $destination = $upload_dir . $unique_name;
    
    // Move uploaded file
    if (move_uploaded_file($file_tmp, $destination)) {
        $newProfilePath = $destination;
        
        // Delete old profile picture
        deleteOldProfilePicture($oldProfilePath);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to upload file"
        ]);
        exit;
    }
} 
// Option 2: Base64 image data
elseif (isset($_POST['room_profile']) && !empty(trim($_POST['room_profile']))) {
    $imageData = trim($_POST['room_profile']);
    $decoded = room_profile_decode_data_uri($imageData);
    if (!$decoded['ok']) {
        echo json_encode(["status" => "error", "message" => $decoded['message']]);
        exit;
    }
    $allowedUpload = room_profile_upload_allowed($conn, $decoded['sha256']);
    if (!$allowedUpload['ok']) {
        echo json_encode(["status" => "error", "message" => $allowedUpload['message']]);
        exit;
    }

    $upload_dir = 'uploads/room_profiles/';
    if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        echo json_encode(["status" => "error", "message" => "Failed to create upload directory"]);
        exit;
    }
    $file_name = 'room_profile_' . $room_id . '_' . time() . '_' . uniqid() . '.' . $decoded['extension'];
    $file_path = $upload_dir . $file_name;
    if (file_put_contents($file_path, $decoded['bytes']) === false) {
        echo json_encode(["status" => "error", "message" => "Failed to save image file"]);
        exit;
    }
    $newProfilePath = $file_path;
    deleteOldProfilePicture($oldProfilePath);
} else {
    echo json_encode([
        "status" => "error",
        "message" => "No room profile image provided"
    ]);
    exit;
}

// ✅ Update the room profile in database
// Support updating multiple fields including is_pin
$updateFields = [];
$updateTypes = "";
$updateValues = [];

// Always allow room_profile update (existing functionality)
if ($newProfilePath !== null) {
    $updateFields[] = "room_profile = ?";
    $updateTypes .= "s";
    $updateValues[] = $newProfilePath;
}

// Support updating room_name
if (isset($_POST['room_name']) && !empty(trim($_POST['room_name']))) {
    $updateFields[] = "name = ?";
    $updateTypes .= "s";
    $updateValues[] = trim($_POST['room_name']);
}

// Support updating topic
if (isset($_POST['topic'])) {
    $updateFields[] = "topic = ?";
    $updateTypes .= "s";
    $updateValues[] = trim($_POST['topic']);
}

// Support updating is_private
if (isset($_POST['is_private'])) {
    $updateFields[] = "is_private = ?";
    $updateTypes .= "i";
    $updateValues[] = intval($_POST['is_private']) ? 1 : 0;
}

// Support updating password
if (isset($_POST['password']) && !empty(trim($_POST['password']))) {
    $updateFields[] = "password = ?";
    $updateTypes .= "s";
    $updateValues[] = password_hash(trim($_POST['password']), PASSWORD_DEFAULT);
}

// Support updating max_participants
if (isset($_POST['max_participants'])) {
    $updateFields[] = "max_participants = ?";
    $updateTypes .= "i";
    $updateValues[] = intval($_POST['max_participants']);
}

// Support updating status
if (isset($_POST['status']) && in_array($_POST['status'], ['open','closed','ended'])) {
    $updateFields[] = "status = ?";
    $updateTypes .= "s";
    $updateValues[] = $_POST['status'];
}

// Support updating is_pin (true/false)
if (isset($_POST['is_pin'])) {
    $updateFields[] = "is_pin = ?";
    $updateTypes .= "i";
    $updateValues[] = filter_var($_POST['is_pin'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
}

// Always update timestamp
$updateFields[] = "updated_at = ?";
$updateTypes .= "s";
$updateValues[] = date('Y-m-d H:i:s');

// Also include room_id and user_id for WHERE clause
$updateTypes .= "ii";
$updateValues[] = $room_id;
$updateValues[] = $user_id;

$updateQuery = $conn->prepare("
    UPDATE rooms
    SET " . implode(', ', $updateFields) . "
    WHERE id = ? AND creator_id = ? AND is_room_dp_banned = 0
");
$updateQuery->bind_param($updateTypes, ...$updateValues);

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
            "message" => "Room profile picture updated successfully",
            "room" => [
                "room_id" => $updatedRoom['id'],
                "room_code" => $updatedRoom['room_code'],
                "room_name" => $updatedRoom['name'],
                "topic" => $updatedRoom['topic'],
                "room_profile" => $room_profile_url,
                "previous_profile" => $oldProfilePath,
                "is_private" => $updatedRoom['is_private'],
                "has_password" => !empty($updatedRoom['password']),
                "max_participants" => $updatedRoom['max_participants'],
                "status" => $updatedRoom['status'],
                "is_pin" => (bool)($updatedRoom['is_pin'] ?? false),
                "created_by" => $updatedRoom['creator_id'],
                "creator_name" => $updatedRoom['creator_name'],
                "created_at" => $updatedRoom['created_at'],
                "updated_at" => $updatedRoom['updated_at']
            ],
            "profile_info" => [
                "file_path" => $newProfilePath,
                "full_url" => $room_profile_url,
                "upload_time" => $currentTime
            ]
        ]);
    } else {
        if ($newProfilePath !== null) {
            room_profile_backup_and_delete($newProfilePath);
        }
        $latestRoomDpBan = room_profile_is_room_dp_banned($conn, $room_id);
        echo json_encode([
            "status" => "error",
            "message" => !empty($latestRoomDpBan['is_banned'])
                ? "This room's picture privileges have been suspended. You cannot upload a new room picture until an administrator lifts the ban."
                : "No changes made or room not found"
        ]);
    }
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to update room profile: " . $updateQuery->error
    ]);
}

$updateQuery->close();
$conn->close();
?>









