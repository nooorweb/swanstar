<?php
/**
 * Discover → Game tab: rooms with an active in-room game session.
 * GET /get_game_rooms.php?country=&page=1&per_page=20&user_id=
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include 'config.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/room_active_game_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: private, max-age=3');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$params = array_merge($_GET, $_POST);
$viewerUserId = room_resolve_viewer_user_id($conn);
if ($viewerUserId <= 0 && !empty($params['user_id'])) {
    $viewerUserId = (int) $params['user_id'];
}

$country = isset($params['country']) ? trim((string) $params['country']) : null;
if ($country === '') {
    $country = null;
}
if ($country === null && function_exists('resolve_room_country_filter')) {
    $country = resolve_room_country_filter($conn);
}

$page = max(1, (int) ($params['page'] ?? 1));
$perPage = (int) ($params['per_page'] ?? $params['perPage'] ?? $params['limit'] ?? 20);
if ($perPage <= 0) {
    $perPage = 20;
}

try {
    $result = rag_list_active_rooms($conn, $country, $page, $perPage, $viewerUserId);
    echo json_encode([
        'status' => 'success',
        'message' => 'Game rooms retrieved successfully',
        'filtered_by_country' => $country,
        'data' => [
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
            'last_page' => $result['last_page'],
            'has_more' => $result['has_more'],
            'rooms' => $result['rooms'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
