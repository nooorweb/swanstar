<?php
/**
 * USER DIAMOND → GOLD EXCHANGE API
 *
 * Endpoint: user_exchange_api.php
 * Rate: 2 diamond coins = 1 gold coin
 *
 * Actions:
 *   status   GET/POST user_id
 *   exchange POST user_id, diamond_coins  (min 2)
 *   history  GET/POST user_id, optional limit/offset
 *
 * Existing alias: exchange_diamond_to_gold.php
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$raw = file_get_contents('php://input');
$json = [];
if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($req['action'] ?? '')));

if ($action === '' || $action === 'help') {
    echo json_encode([
        'API_Title' => 'User Diamond to Gold Exchange',
        'Description' => 'Exchange diamond coins to gold coins. Admin can block a user from exchanging.',
        'Base_URL' => '/user_exchange_api.php',
        'Exchange_Rate' => '2 diamond = 1 gold',
        'Minimum' => 2,
        'Actions' => [
            'status' => [
                'method' => 'GET/POST',
                'fields' => ['user_id'],
            ],
            'exchange' => [
                'method' => 'POST',
                'fields' => ['user_id', 'diamond_coins'],
                'auth' => 'Bearer user login token (api_token from login)',
                'alias' => 'exchange_diamond_to_gold.php',
            ],
            'history' => [
                'method' => 'GET/POST',
                'fields' => ['user_id', 'limit (optional)', 'offset (optional)'],
            ],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

user_exchange_ensure_schema($conn);

$userRef = $req['user_id'] ?? $req['unique_user_id'] ?? '';
$userId = user_exchange_resolve_user_id($conn, $userRef);

if ($action === 'status') {
    if ($userId <= 0) {
        user_exchange_error('Valid user_id is required', 400);
    }
    $payload = user_exchange_status_payload($conn, $userId);
    if (!$payload) {
        user_exchange_error('User not found', 404);
    }
    user_exchange_success('Exchange status loaded', $payload);
}

if ($action === 'exchange') {
    if ($userId <= 0) {
        user_exchange_error('Valid user_id is required', 400);
    }
    user_exchange_require_user_owner($conn, $userId, $req);
    if (!isset($req['diamond_coins']) || $req['diamond_coins'] === '') {
        user_exchange_error('Missing required parameter: diamond_coins', 400);
    }
    $diamonds = (float) $req['diamond_coins'];
    $result = user_exchange_perform($conn, $userId, $diamonds);
    if (empty($result['ok'])) {
        $extra = [];
        if (!empty($result['data'])) {
            $extra['data'] = $result['data'];
        }
        user_exchange_error((string) $result['message'], (int) ($result['code'] ?? 400), $extra);
    }
    user_exchange_success((string) $result['message'], $result['data']);
}

if ($action === 'history') {
    if ($userId <= 0) {
        user_exchange_error('Valid user_id is required', 400);
    }
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $hist = user_exchange_history($conn, $userId, $limit, $offset);
    user_exchange_success('Exchange history loaded', $hist);
}

user_exchange_error('Invalid action. Use status, exchange, or history', 400);
