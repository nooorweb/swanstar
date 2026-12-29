<?php
include 'config.php';
require_once __DIR__ . '/user_profile_image_moderation_helper.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Get token from headers
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// Get input
$input = json_decode(file_get_contents('php://input'), true);
$backpack_id = $input['backpack_id'] ?? 0;
$user_id = unique_id_from_req($conn, is_array($input) ? $input : [], 'user_id');

if ($backpack_id <= 0 || $user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Backpack ID and User ID are required"
    ]);
    exit;
}

try {
    // Check if this item belongs to the user
    $check_sql = "SELECT image_url FROM backpack_profile_pictures WHERE id = ? AND user_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ii", $backpack_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Backpack item not found or doesn't belong to user"
        ]);
        exit;
    }
    
    $item = $check_result->fetch_assoc();
    $selected_image = $item['image_url'];

    $dpBan = user_profile_is_user_dp_banned($conn, $user_id);
    if ($dpBan['is_banned']) {
        echo json_encode([
            "status" => "error",
            "message" => "Your profile picture privileges have been suspended. You cannot set a profile picture."
        ]);
        exit;
    }

    $allowed = user_profile_stored_image_allowed($conn, $selected_image);
    if (!$allowed['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $allowed['message']
        ]);
        exit;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // 1. Unselect all other items for this user
        $unselect_sql = "UPDATE backpack_profile_pictures SET is_selected = 0 WHERE user_id = ?";
        $unselect_stmt = $conn->prepare($unselect_sql);
        $unselect_stmt->bind_param("i", $user_id);
        $unselect_stmt->execute();
        
        // 2. Select this item
        $select_sql = "UPDATE backpack_profile_pictures SET is_selected = 1 WHERE id = ?";
        $select_stmt = $conn->prepare($select_sql);
        $select_stmt->bind_param("i", $backpack_id);
        $select_stmt->execute();
        
        // 3. Update user's profile_url
        $user_sql = "UPDATE users SET profile_url = ? WHERE id = ?";
        $user_stmt = $conn->prepare($user_sql);
        $user_stmt->bind_param("si", $selected_image, $user_id);
        $user_stmt->execute();
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Profile picture selected and updated",
            "data" => [
                "backpack_id" => $backpack_id,
                "user_id" => $user_id,
                "selected_image" => $selected_image
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>













