<?php
/**
 * GET GIFTS API - COMPLETE VERSION
 * Retrieves all gifts with advanced filtering, sorting, and pagination
 * Endpoint: get_gifts.php
 * Method: GET
 * Parameters: 
 *   - limit (optional): Number of gifts per page (default: 50)
 *   - page (optional): Page number (default: 1)
 *   - category (optional): Filter by category
 *   - coin_type (optional): Filter by coin type
 *   - is_active (optional): Filter by status (1=active, 0=inactive, -1=all)
 *   - sort_by (optional): Sort field (name, price, created_at, updated_at)
 *   - sort_order (optional): Sort direction (asc, desc)
 *   - search (optional): Search in gift names and descriptions
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

try {
    // ✅ Get all query parameters with defaults
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $category = $_GET['category'] ?? '';
    $coin_type = $_GET['coin_type'] ?? '';
    $is_active = $_GET['is_active'] ?? '-1';
    $sort_by = $_GET['sort_by'] ?? 'created_at';
    $sort_order = $_GET['sort_order'] ?? 'desc';
    $search = $_GET['search'] ?? '';

    // Validate and sanitize parameters
    $limit = max(1, min(100, $limit)); // Limit between 1 and 100
    $page = max(1, $page);
    
    // Validate sort parameters
    $allowed_sort_fields = ['id', 'gift_name', 'gift_price', 'coin_type', 'category', 'created_at', 'updated_at'];
    $sort_by = in_array($sort_by, $allowed_sort_fields) ? $sort_by : 'created_at';
    $sort_order = in_array(strtolower($sort_order), ['asc', 'desc']) ? strtolower($sort_order) : 'desc';

    // Calculate offset
    $offset = ($page - 1) * $limit;

    // ✅ Build base query with filters
    $base_query = "FROM gifts WHERE 1=1";
    $count_query = "SELECT COUNT(*) as total_gifts FROM gifts WHERE 1=1";
    
    $params = [];
    $types = '';

    // ✅ Add filters
    if (!empty($category)) {
        $base_query .= " AND category = ?";
        $count_query .= " AND category = ?";
        $params[] = $category;
        $types .= 's';
    }
    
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
    
    // ✅ Add search functionality
    if (!empty($search)) {
        $base_query .= " AND (gift_name LIKE ? OR description LIKE ?)";
        $count_query .= " AND (gift_name LIKE ? OR description LIKE ?)";
        $search_term = "%$search%";
        $params[] = $search_term;
        $params[] = $search_term;
        $types .= 'ss';
    }

    // ✅ Get total count
    $count_stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_gifts = $count_result->fetch_assoc()['total_gifts'];
    
    // ✅ Calculate pagination info
    $total_pages = ceil($total_gifts / $limit);
    $current_page = $page;
    $has_next = $page < $total_pages;
    $has_prev = $page > 1;

    // ✅ Get gifts data with sorting
    $data_query = "SELECT 
                    id, gift_name, gift_price, coin_type, category, 
                    description, gift_image, gift_video, gift_svg, gift_file,
                    is_active, created_at, updated_at 
                  $base_query 
                  ORDER BY $sort_by $sort_order 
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
        // Add full URLs for media files
        $gift['gift_image_url'] = $gift['gift_image'] ? "https://swanstarvoice.online/" . $gift['gift_image'] : null;
        $gift['gift_video_url'] = $gift['gift_video'] ? "https://swanstarvoice.online/" . $gift['gift_video'] : null;
        $gift['gift_svg_url'] = $gift['gift_svg'] ? "https://swanstarvoice.online/" . $gift['gift_svg'] : null;
        $gift['gift_file_url'] = $gift['gift_file'] ? "https://swanstarvoice.online/" . $gift['gift_file'] : null;
        
        $gifts[] = $gift;
    }

    // ✅ Get category statistics
    $category_stats = [];
    $category_stmt = $conn->prepare("
        SELECT category, COUNT(*) as count 
        FROM gifts 
        WHERE is_active = 1 
        GROUP BY category 
        ORDER BY count DESC
    ");
    $category_stmt->execute();
    $category_result = $category_stmt->get_result();
    
    while ($row = $category_result->fetch_assoc()) {
        $category_stats[] = $row;
    }

    // ✅ Prepare response
    $response = [
        "status" => "success",
        "data" => [
            "gifts" => $gifts,
            "pagination" => [
                "total_gifts" => $total_gifts,
                "total_pages" => $total_pages,
                "current_page" => $current_page,
                "limit" => $limit,
                "has_next" => $has_next,
                "has_prev" => $has_prev,
                "next_page" => $has_next ? $current_page + 1 : null,
                "prev_page" => $has_prev ? $current_page - 1 : null
            ],
            "filters" => [
                "applied_category" => $category,
                "applied_coin_type" => $coin_type,
                "applied_status" => $is_active,
                "applied_search" => $search,
                "sort_by" => $sort_by,
                "sort_order" => $sort_order
            ],
            "statistics" => [
                "total_active_gifts" => $total_gifts,
                "categories" => $category_stats,
                "active_gifts" => array_sum(array_column($gifts, 'is_active')),
                "inactive_gifts" => count($gifts) - array_sum(array_column($gifts, 'is_active'))
            ]
        ]
    ];
    
    echo json_encode($response, JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage(),
        "data" => null
    ], JSON_PRETTY_PRINT);
}
?>

