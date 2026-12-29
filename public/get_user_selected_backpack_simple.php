<?php
include 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");

// Open API - no authentication required
$user_id = $_GET['user_id'] ?? 0;

if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "User ID is required",
        "example" => "/api/get_user_selected_backpack_simple.php?user_id=100423"
    ]);
    exit;
}

try {
    // Simple query to get selected backpack item
    $sql = "
        SELECT 
            bpp.id as backpack_id,
            bpp.user_id,
            bpp.image_url,
            bpp.created_at,
            u.name as user_name
        FROM backpack_profile_pictures bpp
        LEFT JOIN users u ON bpp.user_id = u.id
        WHERE bpp.user_id = ? 
        AND bpp.is_selected = 1
        LIMIT 1
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $item = $result->fetch_assoc();
        
        // Fix image URL
        if (!empty($item['image_url']) && !preg_match("~^(?:f|ht)tps?://~i", $item['image_url'])) {
            $item['image_url'] = "https://swanstarvoice.online/" . $item['image_url'];
        }
        
        echo json_encode([
            "status" => "success",
            "timestamp" => date('Y-m-d H:i:s'),
            "selected_item" => $item
        ], JSON_PRETTY_PRINT);
    } else {
        echo json_encode([
            "status" => "success",
            "timestamp" => date('Y-m-d H:i:s'),
            "selected_item" => null,
            "message" => "No selected backpack item found"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error"
    ]);
}
?>


























