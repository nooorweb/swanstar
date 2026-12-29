<?php
/**
 * HTTP Search API — Users + Rooms (app Search screen).
 * WS alternative: user_search_websocket.php :8087
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/app_search_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_country_helper.php';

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

$action = strtolower(trim((string) ($req['action'] ?? $req['type'] ?? '')));
if (in_array($action, ['users', 'users:search', 'searchusers', 'search_user', 'users_search'], true)) {
    $action = 'search_users';
}
if (in_array($action, ['rooms', 'rooms:search', 'searchrooms', 'search_room', 'rooms_search'], true)) {
    $action = 'search_rooms';
}
if (in_array($action, ['user_rooms', 'search_user_rooms', 'search:user_rooms', 'user:rooms_search'], true)) {
    $action = 'search_user_rooms';
}
$term = trim((string) ($req['q'] ?? $req['search_term'] ?? $req['keyword'] ?? $req['query'] ?? $req['search'] ?? ''));
$userRef = trim((string) ($req['user_id'] ?? $req['target_user_id'] ?? $req['creator_id'] ?? ''));
$viewerId = (int) ($req['viewer_id'] ?? $req['viewer_user_id'] ?? $req['current_user_id'] ?? 0);
if ($viewerId <= 0 && isset($req['user_id']) && $action !== 'search_user_rooms') {
    $viewerId = (int) $req['user_id'];
}
$limit = (int) ($req['limit'] ?? 20);
$offset = (int) ($req['offset'] ?? 0);

if ($action === '') {
    echo json_encode([
        'status' => 'success',
        'message' => 'Search API',
        'data' => [
            'actions' => [
                'search_users' => 'Find user by id / unique / name',
                'search_rooms' => 'Find room by id / room_code / name',
                'search_user_rooms' => 'Find one user + rooms by complete user_id only',
            ],
            'example' => 'search_api.php?action=search_user_rooms&user_id=804',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($term === '' && $action !== 'search_user_rooms') {
    echo json_encode(['status' => 'error', 'message' => 'Search term is required (q)'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'search_user_rooms' && $term === '' && $userRef === '') {
    echo json_encode(['status' => 'error', 'message' => 'Complete user_id is required'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($action === 'search_user_rooms') {
        $lookup = $userRef !== '' ? $userRef : $term;
        if ($lookup === '') {
            echo json_encode(['status' => 'error', 'message' => 'Complete user_id is required'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $pack = app_search_user_rooms($conn, $lookup, room_resolve_search_viewer_country($conn, $req));
        if ($pack['user'] === null) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'User not found',
                'search_user_id' => $pack['search_user_id'],
                'data' => ['user' => null, 'rooms' => [], 'total' => 0],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'status' => 'success',
            'event' => 'user_rooms:search_results',
            'action' => 'search_user_rooms',
            'search_user_id' => $pack['search_user_id'],
            'is_in_room' => $pack['is_in_room'],
            'data' => [
                'user' => $pack['user'],
                'rooms' => $pack['rooms'],
                'total' => count($pack['rooms']),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'search_users') {
        $pack = app_search_users($conn, $term, $viewerId, $limit, $offset);
        echo json_encode([
            'status' => 'success',
            'event' => 'users:search_results',
            'action' => 'search_users',
            'data' => [
                'users' => $pack['results'],
                'results' => $pack['results'],
                'search_term' => $term,
                'total' => $pack['total'],
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'search_rooms') {
        $pack = app_search_rooms($conn, $term, $viewerId, $limit, $offset);
        echo json_encode([
            'status' => 'success',
            'event' => 'rooms:search_results',
            'action' => 'search_rooms',
            'data' => [
                'rooms' => $pack['results'],
                'results' => $pack['results'],
                'search_term' => $term,
                'total' => $pack['total'],
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Unknown action. Use search_users or search_rooms'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
