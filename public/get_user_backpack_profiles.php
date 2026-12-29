<?php
include 'config.php';
require_once __DIR__ . '/shaheen_public_url.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");

// Get token from headers
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// Get input
$user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? 0;

if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "User ID is required"
    ]);
    exit;
}

try {
    // Get user's backpack profile pictures
    $sql = "
        SELECT 
            id as backpack_id,
            user_id,
            image_url,
            is_selected,
            created_at
        FROM backpack_profile_pictures 
        WHERE user_id = ?
        ORDER BY 
            is_selected DESC,
            created_at DESC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $backpack_items = [];
    $selected_item = null;
    
    while ($row = $result->fetch_assoc()) {
        // Fix image URL if needed
        if (!empty($row['image_url'])) {
            $row['image_url'] = shaheen_public_url($row['image_url']);
        }
        
        if ($row['is_selected'] == 1) {
            $selected_item = $row;
        }
        
        $backpack_items[] = $row;
    }
    
    // Get user info
    $user_sql = "SELECT id, name, profile_url FROM users WHERE id = ?";
    $user_stmt = $conn->prepare($user_sql);
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_info = $user_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Backpack retrieved successfully",
        "data" => [
            "user" => $user_info,
            "selected_item" => $selected_item,
            "total_items" => count($backpack_items),
            "items" => $backpack_items
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>








