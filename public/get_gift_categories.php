<?php
/**
 * GET GIFT CATEGORIES API
 * Returns active gift categories with nested active gifts.
 * Method: GET or POST
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: private, max-age=60');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$noCache = isset($_GET['nocache']) && ($_GET['nocache'] === '1' || $_GET['nocache'] === 'true');
$cacheKey = api_cache_key('gift_categories', ['host' => $_SERVER['HTTP_HOST'] ?? '']);

if (!$noCache) {
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

try {
    $payload = [
        'status' => 'success',
        'message' => 'Gift categories retrieved successfully',
        'data' => build_gift_categories_payload($conn),
    ];
    if (!$noCache) {
        api_cache_set($cacheKey, $payload, 180);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch gift categories',
        'error' => $e->getMessage(),
    ]);
}
