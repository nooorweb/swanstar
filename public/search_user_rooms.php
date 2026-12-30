<?php
/**
 * Search user rooms by complete public user ID.
 * GET search_user_rooms.php?user_id={complete_user_id}
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/app_search_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$raw = file_get_contents('php://input');
$json = $raw ? json_decode($raw, true) : null;
if (!is_array($json)) {
    $json = [];
}
$req = array_merge($_GET, $_POST, $json);
$userRef = trim((string) ($req['user_id'] ?? $req['q'] ?? $req['search_term'] ?? ''));

if ($userRef === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Complete user_id is required',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $viewerCountry = room_resolve_search_viewer_country($conn, $req);
    $pack = app_search_user_rooms($conn, $userRef, $viewerCountry);
    if (!empty($pack['rooms']) && is_array($pack['rooms'])) {
        $pack['rooms'] = room_headwear_attach_to_rooms($conn, $pack['rooms']);
    }

    if ($pack['user'] === null) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'User not found',
            'search_user_id' => $pack['search_user_id'],
            'data' => [
                'user' => null,
                'rooms' => [],
                'total' => 0,
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'status' => 'success',
        'message' => $pack['rooms'] === [] ? 'User found, no rooms to show' : 'User rooms loaded',
        'search_user_id' => $pack['search_user_id'],
        'is_in_room' => $pack['is_in_room'],
        'data' => [
            'user' => $pack['user'],
            'rooms' => $pack['rooms'],
            'total' => count($pack['rooms']),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
