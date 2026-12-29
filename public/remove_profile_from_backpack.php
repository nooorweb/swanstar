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
    $check_sql = "SELECT id FROM backpack_profile_pictures WHERE id = ? AND user_id = ?";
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
    
    // Get the item to check if it's selected
    $item_sql = "SELECT is_selected FROM backpack_profile_pictures WHERE id = ?";
    $item_stmt = $conn->prepare($item_sql);
    $item_stmt->bind_param("i", $backpack_id);
    $item_stmt->execute();
    $item_result = $item_stmt->get_result();
    $item = $item_result->fetch_assoc();
    
    $was_selected = $item['is_selected'] == 1;
    
    // Delete the item
    $sql = "DELETE FROM backpack_profile_pictures WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $backpack_id);
    
    if ($stmt->execute()) {
        $response = [
            "status" => "success",
            "message" => "Profile picture removed from backpack",
            "data" => [
                "backpack_id" => $backpack_id,
                "was_selected" => $was_selected
            ]
        ];
        
        // If the deleted item was selected, update user's profile_url
        if ($was_selected) {
            // Get the next available picture from backpack or set to default
            $next_sql = "SELECT image_url FROM backpack_profile_pictures WHERE user_id = ? ORDER BY id ASC";
            $next_stmt = $conn->prepare($next_sql);
            $next_stmt->bind_param("i", $user_id);
            $next_stmt->execute();
            $next_result = $next_stmt->get_result();
            
            $new_profile_url = null;
            while ($next_item = $next_result->fetch_assoc()) {
                $candidate = (string) ($next_item['image_url'] ?? '');
                $allowed = user_profile_stored_image_allowed($conn, $candidate);
                if ($allowed['ok']) {
                    $new_profile_url = $candidate;
                    break;
                }
            }

            if ($new_profile_url !== null) {
                
                // Mark as selected
                $update_sql = "UPDATE backpack_profile_pictures SET is_selected = 1 WHERE user_id = ? AND image_url = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("is", $user_id, $new_profile_url);
                $update_stmt->execute();
                
                // Update user's profile_url
                $user_sql = "UPDATE users SET profile_url = ? WHERE id = ?";
                $user_stmt = $conn->prepare($user_sql);
                $user_stmt->bind_param("si", $new_profile_url, $user_id);
                $user_stmt->execute();
                
                $response['data']['new_selected_image'] = $new_profile_url;
            } else {
                // No eligible pictures remain in the backpack; preserve the existing default behavior.
                $default_image = "default_profile.jpg";
                $user_sql = "UPDATE users SET profile_url = ? WHERE id = ?";
                $user_stmt = $conn->prepare($user_sql);
                $user_stmt->bind_param("si", $default_image, $user_id);
                $user_stmt->execute();
                
                $response['data']['new_selected_image'] = $default_image;
                $response['data']['message'] = "No eligible pictures remain in the backpack, default set";
            }
        }
        
        echo json_encode($response);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to remove from backpack"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>









