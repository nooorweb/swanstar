<?php
/**
 * MOBILE MALL API
 * Returns all categories and items for the mobile app shop screen.
 * Method: GET or POST
 */

include 'config.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';

// 1. Allow Mobile App Access (CORS)
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header('Cache-Control: private, max-age=60');

mall_schema_ensure($conn);

$noCache = isset($_GET['nocache']) && ($_GET['nocache'] === '1' || $_GET['nocache'] === 'true');
$mallCacheKey = api_cache_key('mall_items', ['host' => $_SERVER['HTTP_HOST'] ?? '', 'v' => 'vis_rh_v1']);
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
    $sql = "SELECT * FROM mall_items WHERE status = 'active' AND COALESCE(is_visible, 1) = 1 ORDER BY id DESC";
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $media = mall_item_media_fields($row);
            $row['image_url'] = $media['image_url'];
            if (mall_is_room_headwear($row['category'] ?? '')) {
                $row['svga_url'] = $media['svga_url'];
            } else {
                $row['svga_url'] = !empty($row['svga_url']) ? mall_public_media_url($row['svga_url']) : '';
            }
            $row['animation_url'] = $media['animation_url'];
            $row['frame_url'] = $media['frame_url'];
            $row['is_visible'] = 1;
            $row['is_free'] = (int) ($row['is_free'] ?? 0);
            if (array_key_exists('price_7_days', $row) && $row['price_7_days'] === '') {
                $row['price_7_days'] = null;
            }
            if (array_key_exists('price_30_days', $row) && $row['price_30_days'] === '') {
                $row['price_30_days'] = null;
            }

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
        api_cache_set($mallCacheKey, $response, 60);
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
