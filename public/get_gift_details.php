<?php
/**
 * GET GIFT DETAILS API
 * Retrieves detailed information about a specific gift
 * Endpoint: get_gift_details.php
 * Method: GET
 * Parameters: gift_id
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$gift_id = isset($_GET['gift_id']) ? intval($_GET['gift_id']) : 0;

// ✅ Validate gift ID
if ($gift_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid gift ID is required"
    ]);
    exit;
}

try {
    // ✅ Get gift details
    $stmt = $conn->prepare("
        SELECT 
            id, gift_name, gift_price, coin_type, category, 
            description, gift_image, gift_video, gift_svg, gift_file,
            is_active, is_global, created_at, updated_at 
        FROM gifts 
        WHERE id = ?
    ");
    $stmt->bind_param("i", $gift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        exit;
    }
    
    $gift_data = $result->fetch_assoc();
    $gift_data['is_global'] = (int) ($gift_data['is_global'] ?? 0);
    
    // ✅ Get related gifts (same category)
    $related_stmt = $conn->prepare("
        SELECT 
            id, gift_name, gift_price, coin_type, category, 
            gift_image, is_active, is_global
        FROM gifts 
        WHERE category = ? AND id != ? AND is_active = 1
        ORDER BY created_at DESC 
        LIMIT 6
    ");
    $related_stmt->bind_param("si", $gift_data['category'], $gift_id);
    $related_stmt->execute();
    $related_result = $related_stmt->get_result();
    
    $related_gifts = [];
    while ($gift = $related_result->fetch_assoc()) {
        $gift['is_global'] = (int) ($gift['is_global'] ?? 0);
        $related_gifts[] = $gift;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "gift" => $gift_data,
            "related_gifts" => $related_gifts
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>