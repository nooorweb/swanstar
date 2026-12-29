<?php
/**
 * ADMIN USER EXCHANGE API
 * Block / unblock a user from diamond → gold exchange.
 *
 * Endpoint: admin_user_exchange_api.php
 * Auth: admin session, Bearer token, or admin_id with permission
 *
 * Actions:
 *   lookup / status   user_id
 *   block             user_id, reason (optional)
 *   unblock           user_id, reason (optional)
 *   blocked_list      search, limit, offset
 *   history           user_id (optional), limit, offset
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
        'API_Title' => 'Admin User Exchange',
        'Description' => 'Admin can block a user from exchange, wallet spend, or withdraw.',
        'Base_URL' => '/admin_user_exchange_api.php',
        'Exchange_Rate' => '2 diamond = 1 gold',
        'Auth' => 'Admin session, Bearer token, or admin_id',
        'Actions' => [
            'status' => ['fields' => ['user_id']],
            'lookup' => ['fields' => ['user_id']],
            'block' => ['fields' => ['user_id', 'block_type (exchange|wallet|withdraw)', 'reason (optional)', 'admin_id']],
            'unblock' => ['fields' => ['user_id', 'block_type (exchange|wallet|withdraw)', 'reason (optional)', 'admin_id']],
            'blocked_list' => ['fields' => ['search (optional)', 'limit', 'offset']],
            'history' => ['fields' => ['user_id (optional)', 'limit', 'offset']],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

user_exchange_ensure_schema($conn);

$adminId = (int) ($req['admin_id'] ?? ($_SESSION['user_id'] ?? 0));
$authHeader = user_exchange_auth_header();
$bearerOk = isset($API_TOKEN) && $authHeader === ('Bearer ' . $API_TOKEN);
$sessionOk = isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
$adminOk = user_exchange_verify_admin($conn, $adminId);

if (!$bearerOk && !$sessionOk && !$adminOk) {
    user_exchange_error('Unauthorized access', 401);
}

if ($sessionOk && $adminId <= 0) {
    $adminId = (int) $_SESSION['user_id'];
}

$valid = ['status', 'lookup', 'block', 'unblock', 'blocked_list', 'history'];
if (!in_array($action, $valid, true)) {
    user_exchange_error('Invalid action. Use status, lookup, block, unblock, blocked_list, or history', 400);
}

$userRef = $req['user_id'] ?? $req['target_user_id'] ?? $req['unique_user_id'] ?? '';
$userId = 0;
if ($userRef !== '' && $userRef !== null) {
    $userId = user_exchange_resolve_user_id($conn, $userRef);
}

if (in_array($action, ['status', 'lookup', 'block', 'unblock'], true)) {
    if ($userId <= 0) {
        user_exchange_error('Valid user_id is required', 400);
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $userId)) {
        deny_admin_country_access();
    }
}

if ($action === 'status' || $action === 'lookup') {
    $payload = user_exchange_status_payload($conn, $userId);
    if (!$payload) {
        user_exchange_error('User not found', 404);
    }
    $hist = user_exchange_history($conn, $userId, 20, 0);
    $payload['recent_exchanges'] = $hist['rows'];
    user_exchange_success('User exchange status loaded', $payload);
}

if ($action === 'block' || $action === 'unblock') {
    if (!$bearerOk && !$adminOk && !$sessionOk) {
        user_exchange_error('Admin authentication required', 401);
    }
    $reason = trim((string) ($req['reason'] ?? $req['block_reason'] ?? ''));
    $blockType = strtolower(trim((string) ($req['block_type'] ?? $req['type'] ?? 'exchange')));
    $result = user_exchange_set_block($conn, $userId, $action === 'block', $adminId, $reason, $blockType);
    if (empty($result['ok'])) {
        user_exchange_error((string) $result['message'], 400);
    }
    user_exchange_success((string) $result['message'], $result['data']);
}

if ($action === 'blocked_list') {
    $search = trim((string) ($req['search'] ?? ''));
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $list = user_exchange_blocked_list($conn, $search, $limit, $offset);
    user_exchange_success('Blocked users loaded', $list);
}

if ($action === 'history') {
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $hist = user_exchange_history($conn, $userId, $limit, $offset);
    user_exchange_success('Exchange history loaded', $hist);
}

user_exchange_error('Invalid action', 400);
