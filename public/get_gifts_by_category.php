<?php
/**
 * GET GIFTS BY CATEGORY API
 * Endpoint: get_gifts_by_category.php
 * Method: GET/POST
 * Parameters: category (required)
 */

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$category = normalize_gift_category($_REQUEST['category'] ?? '');

if ($category === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Category parameter is required'
    ]);
    exit;
}

if (!in_array($category, gift_valid_categories(), true)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid category. Use: normal, lucky, tiktok, special, vip, country, unique, event'
    ]);
    exit;
}

try {
    $baseUrl = gift_media_base_url();
    $gifts = fetch_gifts_for_category($conn, $category, $baseUrl);

    echo json_encode([
        'status' => 'success',
        'message' => 'Gifts retrieved successfully',
        'data' => [
            'category' => $category,
            'gifts' => $gifts,
            'total_gifts' => count($gifts),
            'active_gifts' => count($gifts),
        ]
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
        'data' => null
    ], JSON_PRETTY_PRINT);
}
