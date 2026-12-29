<?php
/**
 * GET GIFTS API
 * Retrieves gifts with pagination and filtering
 * Endpoint: get_gifts.php
 * Method: GET
 * Parameters: limit, offset, category, coin_type, is_active
 * 
 * @author Saad Developer
 */

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
header('Content-Type: application/json');

try {
    // ✅ Get query parameters with defaults
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    $category = $_GET['category'] ?? '';
    $coin_type = $_GET['coin_type'] ?? '';
    $is_active = $_GET['is_active'] ?? '1';

    // ✅ Build base query
    $base_query = "FROM gifts WHERE 1=1";
    $count_query = "SELECT COUNT(*) as total_gifts FROM gifts WHERE 1=1";

    $params = [];
    $types = '';

    if ($category !== '') {
        $category = normalize_gift_category($category) ?: $category;
    }

    // Exclude lucky from general list only; allow when explicitly filtered.
    if ($category === '') {
        foreach (gift_excluded_categories() as $ex) {
            $base_query .= " AND category != ?";
            $count_query .= " AND category != ?";
            $params[] = $ex;
            $types .= 's';
        }
    } else {
        $base_query .= " AND category = ?";
        $count_query .= " AND category = ?";
        $params[] = $category;
        $types .= 's';
    }

    // ✅ Add remaining filters
    if (!empty($coin_type)) {
        $base_query .= " AND coin_type = ?";
        $count_query .= " AND coin_type = ?";
        $params[] = $coin_type;
        $types .= 's';
    }
    
    if ($is_active !== '-1') {
        $base_query .= " AND is_active = ?";
        $count_query .= " AND is_active = ?";
        $params[] = $is_active;
        $types .= 'i';
    }

    // ✅ Get total count
    $count_stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_gifts = $count_result->fetch_assoc()['total_gifts'];
    
    // ✅ Calculate pagination
    $total_pages = ceil($total_gifts / $limit);
    $current_page = floor($offset / $limit) + 1;

    // ✅ Get gifts data
    $data_query = "SELECT 
                    id, gift_name, gift_price, coin_type, category, 
                    description, gift_image, gift_video, gift_svg, gift_file,
                    is_active, is_global, created_at, updated_at 
                  $base_query 
                  ORDER BY created_at DESC 
                  LIMIT ? OFFSET ?";
    
    $data_stmt = $conn->prepare($data_query);
    
    // Add limit and offset to parameters
    $data_params = $params;
    $data_types = $types . 'ii';
    $data_params[] = $limit;
    $data_params[] = $offset;
    
    $data_stmt->bind_param($data_types, ...$data_params);
    $data_stmt->execute();
    $gifts_result = $data_stmt->get_result();
    
    $gifts = [];
    while ($gift = $gifts_result->fetch_assoc()) {
        $gift['is_global'] = (int) ($gift['is_global'] ?? 0);
        $gifts[] = $gift;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "gifts" => $gifts,
            "total_gifts" => $total_gifts,
            "total_pages" => $total_pages,
            "current_page" => $current_page,
            "limit" => $limit,
            "offset" => $offset
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>









