<?php
/**
 * MOBILE MALL API
 * Returns all categories and items for the mobile app shop screen.
 * Method: GET or POST
 */

include 'config.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
require_once __DIR__ . '/api_cache_helper.php';

// 1. Allow Mobile App Access (CORS)
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header('Cache-Control: private, max-age=90');

$noCache = isset($_GET['nocache']) && ($_GET['nocache'] === '1' || $_GET['nocache'] === 'true');
$mallCacheKey = api_cache_key('mall_items', ['host' => $_SERVER['HTTP_HOST'] ?? '']);
if (!$noCache) {
    $cachedMall = api_cache_get($mallCacheKey);
    if ($cachedMall !== null) {
        echo json_encode($cachedMall, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// 2. Define Available Categories (Matches your Database ENUM)
$categories_list = [
    'headwear', 
    'ride', 
    'unique_id', 
    'business_card', 
    'bubble', 
    'theme', 
    'room_headwear',
    'cp'
];

try {
    // 3. Prepare the Response Structure
    $response = [
        "status" => "success",
        "message" => "Mall data fetched successfully",
        "data" => [
            "categories" => [],      // List of category names for Tabs
            "items_by_category" => [] // Items grouped by category for easy display
        ]
    ];

    // 4. Fill Categories
    foreach ($categories_list as $cat) {
        $response['data']['categories'][] = [
            "id" => $cat,
            "name" => ucfirst(str_replace('_', ' ', $cat)) // e.g., "room_headwear" -> "Room Headwear"
        ];
        // Initialize empty array for each category
        $response['data']['items_by_category'][$cat] = [];
    }
    $response['data']['items_by_category']['others'] = [];

    // 5. Fetch Active Mall Items
    // We use SELECT * so it works whether you use 'price' or 'price_7_days'
    $sql = "SELECT * FROM mall_items WHERE status = 'active' ORDER BY id DESC";
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (!empty($row['image_url'])) {
                $row['image_url'] = mobile_absolutize_url($row['image_url']);
            }
            if (!empty($row['svga_url'])) {
                $row['svga_url'] = mobile_absolutize_url($row['svga_url']);
            }
            $row['animation_url'] = $row['svga_url'] ?? '';

            // Group item into the correct category bucket
            $cat_key = $row['category'];
            if (isset($response['data']['items_by_category'][$cat_key])) {
                $response['data']['items_by_category'][$cat_key][] = $row;
            } else {
                // Fallback for items with categories not in our hardcoded list
                $response['data']['items_by_category']['others'][] = $row;
            }
        }
    }

    if (!$noCache) {
        api_cache_set($mallCacheKey, $response, 120);
    }
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error: " . $e->getMessage()
    ]);
}
?>




