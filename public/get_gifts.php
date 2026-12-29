<?php
/**
 * GET ALL GIFTS API
 * Retrieves all gifts with filtering and pagination options
 * Endpoint: get_gifts.php
 * Method: GET/POST
 * Parameters: [category, coin_type, is_active, limit, offset]
 * 
 * @author Saad Developer
 */

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');
header('Cache-Control: private, max-age=30');

$noCache = isset($_REQUEST['nocache']) && ($_REQUEST['nocache'] === '1' || $_REQUEST['nocache'] === 'true');
$cacheKey = api_cache_key('gifts_list', [
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'q' => $_REQUEST,
]);

if (!$noCache) {
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ✅ Input parameters with defaults
$category = $_REQUEST['category'] ?? '';
if ($category !== '') {
    $category = normalize_gift_category($category);
}
$coin_type = $_REQUEST['coin_type'] ?? '';
$is_active = isset($_REQUEST['is_active']) ? intval($_REQUEST['is_active']) : 1;
$limit = isset($_REQUEST['limit']) ? intval($_REQUEST['limit']) : 50;
$offset = isset($_REQUEST['offset']) ? intval($_REQUEST['offset']) : 0;

// ✅ Validate limit and offset
$limit = max(1, min(100, $limit)); // Limit between 1-100
$offset = max(0, $offset);

// ✅ Validate category if provided
if (!empty($category)) {
    if (!in_array($category, gift_valid_categories(), true)) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid category. Use: normal, lucky, tiktok, special, vip, country, unique, event"
        ]);
        exit;
    }
    // For now, the 'lucky' category is served by its own lucky gift API,
    // so it is excluded from the general gift-getting endpoint.
    if (in_array($category, gift_excluded_categories(), true)) {
        echo json_encode([
            "status" => "error",
            "message" => "Category '" . $category . "' is not available via this endpoint."
        ]);
        exit;
    }
}

// ✅ Validate coin_type if provided
if (!empty($coin_type) && !in_array($coin_type, ['gold', 'diamond'])) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid coin_type. Use: gold or diamond"
    ]);
    exit;
}

try {
    // ✅ Categories excluded from the general gift-getting API (e.g. 'lucky').
    $excluded = gift_excluded_categories();
    $exclude_clause = '';
    $exclude_params = [];
    $exclude_types = '';
    if (!empty($excluded)) {
        $placeholders = implode(',', array_fill(0, count($excluded), '?'));
        $exclude_clause = " AND category NOT IN ($placeholders)";
        foreach ($excluded as $ex) {
            $exclude_params[] = $ex;
            $exclude_types .= 's';
        }
    }

    // ✅ Build dynamic query with filters
    $query = "SELECT * FROM gifts WHERE 1=1" . $exclude_clause;
    $params = $exclude_params;
    $types = $exclude_types;

    if (!empty($category)) {
        $query .= " AND category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    if (!empty($coin_type)) {
        $query .= " AND coin_type = ?";
        $params[] = $coin_type;
        $types .= "s";
    }
    
    if ($is_active !== -1) { // -1 means show all (both active and inactive)
        $query .= " AND is_active = ?";
        $params[] = $is_active;
        $types .= "i";
    }
    
    $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    // ✅ Execute query
    $stmt = $conn->prepare($query);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $gifts = [];
    $total_gifts = 0;
    
    $baseUrl = gift_media_base_url();
    while ($row = $result->fetch_assoc()) {
        $gifts[] = format_gift_row($row, $baseUrl);
        $total_gifts++;
    }
    
    // ✅ Get total count for pagination
    $count_query = "SELECT COUNT(*) as total FROM gifts WHERE 1=1" . $exclude_clause;
    $count_params = $exclude_params;
    $count_types = $exclude_types;

    if (!empty($category)) {
        $count_query .= " AND category = ?";
        $count_params[] = $category;
        $count_types .= "s";
    }
    
    if (!empty($coin_type)) {
        $count_query .= " AND coin_type = ?";
        $count_params[] = $coin_type;
        $count_types .= "s";
    }
    
    if ($is_active !== -1) {
        $count_query .= " AND is_active = ?";
        $count_params[] = $is_active;
        $count_types .= "i";
    }
    
    $count_stmt = $conn->prepare($count_query);
    
    if (!empty($count_params)) {
        $count_stmt->bind_param($count_types, ...$count_params);
    }
    
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total'];
    
    // ✅ Get category statistics
    $category_stats = [];
    $stats_query = "SELECT category, COUNT(*) as count FROM gifts WHERE is_active = 1 GROUP BY category";
    $stats_result = $conn->query($stats_query);
    
    while ($stat_row = $stats_result->fetch_assoc()) {
        $category_stats[$stat_row['category']] = $stat_row['count'];
    }
    
    $payload = [
        "status" => "success",
        "message" => "Gifts retrieved successfully",
        "data" => [
            "total_gifts" => $total_count,
            "returned_gifts" => $total_gifts,
            "limit" => $limit,
            "offset" => $offset,
            "current_page" => floor($offset / $limit) + 1,
            "total_pages" => ceil($total_count / $limit),
            "filters" => [
                "category" => $category,
                "coin_type" => $coin_type,
                "is_active" => $is_active
            ],
            "category_statistics" => $category_stats,
            "gifts" => $gifts
        ]
    ];

    if (!$noCache) {
        api_cache_set($cacheKey, $payload, 60);
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>