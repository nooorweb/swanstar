<?php
include 'config.php';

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
$user_id = unique_id_from_req($conn, is_array($input) ? $input : [], 'user_id');
$image_url = $input['image_url'] ?? '';

if ($user_id <= 0 || empty($image_url)) {
    echo json_encode([
        "status" => "error", 
        "message" => "User ID and Image URL are required"
    ]);
    exit;
}

try {
    // Check if user exists
    $check_sql = "SELECT id FROM users WHERE id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        exit;
    }
    
    // Insert into backpack
    $sql = "INSERT INTO backpack_profile_pictures (user_id, image_url) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $image_url);
    
    if ($stmt->execute()) {
        $backpack_id = $conn->insert_id;
        
        echo json_encode([
            "status" => "success",
            "message" => "Profile picture added to backpack",
            "data" => [
                "backpack_id" => $backpack_id,
                "user_id" => $user_id,
                "image_url" => $image_url
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to add to backpack"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>









