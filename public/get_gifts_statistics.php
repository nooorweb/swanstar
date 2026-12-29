<?php
/**
 * GET GIFTS STATISTICS API
 * Retrieves statistics about gifts
 * Endpoint: get_gifts_statistics.php
 * Method: GET
 * Parameters: None
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    // ✅ Get total statistics
    $total_stmt = $conn->prepare("SELECT COUNT(*) as total FROM gifts");
    $total_stmt->execute();
    $total_result = $total_stmt->get_result();
    $total_gifts = $total_result->fetch_assoc()['total'];

    $active_stmt = $conn->prepare("SELECT COUNT(*) as active FROM gifts WHERE is_active = 1");
    $active_stmt->execute();
    $active_result = $active_stmt->get_result();
    $active_gifts = $active_result->fetch_assoc()['active'];

    // ✅ Get category statistics
    $category_stmt = $conn->prepare("
        SELECT category, COUNT(*) as count 
        FROM gifts 
        GROUP BY category 
        ORDER BY count DESC
    ");
    $category_stmt->execute();
    $category_result = $category_stmt->get_result();
    
    $categories = [];
    while ($row = $category_result->fetch_assoc()) {
        $categories[] = $row;
    }

    // ✅ Get coin type statistics
    $coin_stmt = $conn->prepare("
        SELECT coin_type, COUNT(*) as count 
        FROM gifts 
        GROUP BY coin_type 
        ORDER BY count DESC
    ");
    $coin_stmt->execute();
    $coin_result = $coin_stmt->get_result();
    
    $coin_types = [];
    while ($row = $coin_result->fetch_assoc()) {
        $coin_types[] = $row;
    }

    // ✅ Get price statistics
    $price_stmt = $conn->prepare("
        SELECT 
            MIN(gift_price) as min_price,
            MAX(gift_price) as max_price,
            AVG(gift_price) as avg_price,
            SUM(gift_price) as total_value
        FROM gifts 
        WHERE is_active = 1
    ");
    $price_stmt->execute();
    $price_result = $price_stmt->get_result();
    $price_stats = $price_result->fetch_assoc();

    // ✅ Get recent gifts
    $recent_stmt = $conn->prepare("
        SELECT gift_name, created_at 
        FROM gifts 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    
    $recent_gifts = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_gifts[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => [
            "total_gifts" => $total_gifts,
            "active_gifts" => $active_gifts,
            "inactive_gifts" => $total_gifts - $active_gifts,
            "categories" => $categories,
            "coin_types" => $coin_types,
            "price_statistics" => $price_stats,
            "recent_gifts" => $recent_gifts,
            "timestamp" => date('Y-m-d H:i:s')
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage(),
        "data" => null
    ], JSON_PRETTY_PRINT);
}
?>