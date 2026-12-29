<?php
/**
 * Lucky Bag HTTP API — Sukoon + Oniza (Drozly).
 *
 * POST action=send        room_id, sender_id, bag_type (room|world), total_coins, total_pieces
 * POST action=open        lucky_bag_id, user_id, room_id?
 * POST action=claim       alias of open
 * GET/POST action=status  lucky_bag_id, user_id?
 * GET/POST action=active  room_id
 * GET/POST action=claims  lucky_bag_id — public receive details list (app)
 * GET  action=admin_list  (admin session)
 * GET  action=admin_claims lucky_bag_id (admin session)
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/lucky_bag_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if (!lucky_bag_is_sukoon()) {
    lucky_bag_json_response('error', 'Lucky Bag is not available on this app', ['code' => 'disabled'], 403);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$req = array_merge($_GET, $_POST, $input);
$action = strtolower(trim((string) ($req['action'] ?? '')));

if ($action === '') {
    lucky_bag_json_response('success', 'Lucky Bag API', [
        'base' => 'lucky_bag_api.php',
        'timer_seconds' => lucky_bag_duration_seconds(),
        'actions' => [
            'send' => 'POST room_id, sender_id, bag_type (room|world), total_coins, total_pieces',
            'open' => 'POST lucky_bag_id, user_id, room_id (optional)',
            'claim' => 'alias of open',
            'status' => 'GET lucky_bag_id, user_id (optional)',
            'active' => 'GET room_id — active bag in room if any',
            'claims' => 'GET lucky_bag_id — public claim list for View receive details',
            'preview_split' => 'GET/POST total_coins, total_pieces — validate split before send',
            'admin_list' => 'GET limit, offset — admin panel history',
            'admin_claims' => 'GET lucky_bag_id — who claimed how much',
        ],
        'rules' => [
            'one_claim_per_user' => true,
            'expire_seconds' => lucky_bag_duration_seconds(),
            'finished_when_empty' => true,
            'company_cut_ratio' => lucky_bag_company_cut_ratio(),
            'company_cut' => '20% of total_coins retained by company on send',
            'distribute_pool' => '80% split among claimers',
            'claim_order' => '1st clicker gets largest piece, then descending',
            'wallet' => 'user_coins.gold_coins — full amount deducted on send',
            'allowed_room_amounts' => lucky_bag_allowed_room_amounts(),
            'allowed_world_amounts' => lucky_bag_allowed_world_amounts(),
            'allowed_pieces' => lucky_bag_allowed_pieces(),
            'world_broadcast' => 'global_message + lucky_bag:global via WebSocket port 8084 (rooms WS)',
            'ws_required_fields' => [
                'lucky_bag_id', 'room_id', 'remaining_seconds', 'expire_time',
                'total_coins', 'total_pieces', 'sender_id', 'sender_name',
                'sender_profile_url', 'bag_type',
            ],
        ],
    ]);
}

lucky_bag_ensure_schema($conn);

/**
 * App sends Authorization: Bearer <static API token> plus sender_id.
 * A real per-user login token is still checked against that user.
 * Missing credentials stay rejected.
 */
if (!function_exists('lucky_bag_authorize_actor')) {
    function lucky_bag_authorize_actor(mysqli $conn, int $userId, array $req): void
    {
        if (wallet_extract_bearer_token($req) !== '') {
            wallet_require_user_owner($conn, $userId, $req);
            return;
        }

        global $API_TOKEN;
        $static = trim((string) ($API_TOKEN ?? ''));
        $presented = '';
        $auth = wallet_read_auth_header();
        if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
            $presented = trim($m[1]);
        } elseif ($auth !== '') {
            $presented = $auth;
        }
        if ($presented === '') {
            foreach (['api_token', 'token', 'login_token', 'auth_token', 'user_token'] as $key) {
                $candidate = trim((string) ($req[$key] ?? ''));
                if ($candidate !== '') {
                    $presented = $candidate;
                    break;
                }
            }
        }
        if ($static === '' || $presented === '' || !hash_equals($static, $presented)) {
            wallet_require_user_owner($conn, $userId, $req);
            return;
        }

        $user = lucky_bag_get_user_row($conn, $userId);
        if (!$user) {
            lucky_bag_json_response('error', 'Sender not found');
        }
    }
}

$expireRoomId = (int) ($req['room_id'] ?? 0);
if ($expireRoomId > 0) {
    lucky_bag_expire_stale_for_room($conn, $expireRoomId);
} elseif (in_array($action, ['send', 'open', 'claim', 'status', 'claims', 'claim_list', 'receive_details'], true)
    && lucky_bag_should_run_global_expire(3)) {
    lucky_bag_expire_all_stale($conn, 25);
}

if ($action === 'send') {
    $roomId = (int) ($req['room_id'] ?? 0);
    $senderId = (int) ($req['sender_id'] ?? $req['user_id'] ?? 0);
    if ($senderId <= 0) {
        lucky_bag_json_response('error', 'sender_id is required');
    }
    $senderRow = lucky_bag_get_user_row($conn, $senderId);
    if (!$senderRow) {
        lucky_bag_json_response('error', 'Sender not found');
    }
    $senderId = (int) $senderRow['id'];
    try {
        lucky_bag_authorize_actor($conn, $senderId, $req);
        user_feature_block_exit_if($conn, $senderId, 'wallet');
        $bagType = (string) ($req['bag_type'] ?? 'room');
        $totalCoins = (float) ($req['total_coins'] ?? $req['amount'] ?? 0);
        $totalPieces = (int) ($req['total_pieces'] ?? $req['max_participants'] ?? 0);
        $result = lucky_bag_send($conn, $roomId, $senderId, $bagType, $totalCoins, $totalPieces);
    } catch (Throwable $e) {
        error_log('lucky_bag send: ' . $e->getMessage());
        lucky_bag_json_response('error', 'Could not send lucky bag');
    }
    if (empty($result['ok'])) {
        $extra = $result;
        unset($extra['ok'], $extra['message']);
        lucky_bag_json_response('error', $result['message'] ?? 'Send failed', $extra ?: null);
    }
    lucky_bag_json_response('success', 'Lucky bag sent', $result['data']);
}

if ($action === 'open' || $action === 'claim') {
    $bagId = trim((string) ($req['lucky_bag_id'] ?? $req['bag_id'] ?? ''));
    $userId = (int) ($req['user_id'] ?? 0);
    $roomId = (int) ($req['room_id'] ?? 0);
    if ($bagId === '' || $userId <= 0) {
        lucky_bag_json_response('error', 'lucky_bag_id and user_id are required');
    }
    $claimer = lucky_bag_get_user_row($conn, $userId);
    if (!$claimer) {
        lucky_bag_json_response('error', 'User not found');
    }
    $userId = (int) $claimer['id'];
    try {
        lucky_bag_authorize_actor($conn, $userId, $req);
        $result = lucky_bag_claim($conn, $bagId, $userId, $roomId);
    } catch (Throwable $e) {
        error_log('lucky_bag claim: ' . $e->getMessage());
        lucky_bag_json_response('error', 'Could not open lucky bag');
    }
    if (empty($result['ok'])) {
        lucky_bag_json_response('error', $result['message'] ?? 'Claim failed', $result['data'] ?? null);
    }
    lucky_bag_json_response('success', 'Coins received', $result['data']);
}

if ($action === 'status') {
    $bagId = trim((string) ($req['lucky_bag_id'] ?? $req['bag_id'] ?? ''));
    $userId = (int) ($req['user_id'] ?? 0);
    if ($bagId === '') {
        lucky_bag_json_response('error', 'lucky_bag_id is required');
    }
    $result = lucky_bag_get_status($conn, $bagId, $userId);
    if (empty($result['ok'])) {
        lucky_bag_json_response('error', $result['message'] ?? 'Not found');
    }
    lucky_bag_json_response('success', 'Lucky bag status', $result['data']);
}

if ($action === 'active') {
    $roomId = (int) ($req['room_id'] ?? 0);
    if ($roomId <= 0) {
        lucky_bag_json_response('error', 'room_id is required');
    }
    $stmt = $conn->prepare("SELECT * FROM lucky_bags WHERE room_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        lucky_bag_json_response('success', 'No active lucky bag', ['room_id' => $roomId, 'active' => false]);
    }
    lucky_bag_expire_if_needed($conn, $row);
    $row = lucky_bag_fetch_by_public_id($conn, $row['public_bag_id']) ?: $row;
    $sender = lucky_bag_get_user_row($conn, (int) $row['owner_user_id']);
    lucky_bag_json_response('success', 'Active lucky bag', [
        'active' => ($row['status'] ?? '') === 'active',
        'bag' => lucky_bag_row_to_payload($row, $sender),
    ]);
}

if ($action === 'preview_split' || $action === 'validate_split') {
    $totalCoins = (float) ($req['total_coins'] ?? $req['amount'] ?? 0);
    $totalPieces = (int) ($req['total_pieces'] ?? $req['max_participants'] ?? 0);
    $bagType = (string) ($req['bag_type'] ?? 'room');
    $validated = lucky_bag_validate_send_inputs($totalCoins, $totalPieces, $bagType);
    if (empty($validated['ok'])) {
        $extra = $validated;
        unset($extra['ok'], $extra['message']);
        lucky_bag_json_response('error', $validated['message'] ?? 'Invalid split', $extra ?: null);
    }
    $split = $validated['split'];
    $pieces = $validated['pieces'];
    $preview = [];
    foreach ($pieces as $idx => $amt) {
        $preview[] = [
            'claim_order' => $idx + 1,
            'coins' => $amt,
            'label' => $idx === 0 ? '1st click (most)' : ($idx === count($pieces) - 1 ? 'last click (least)' : ($idx + 1) . 'th click'),
        ];
    }
    lucky_bag_json_response('success', 'Split preview', [
        'bag_type' => $bagType,
        'total_coins' => $split['total'],
        'company_cut' => $split['company'],
        'company_cut_ratio' => lucky_bag_company_cut_ratio(),
        'distribute_pool' => $split['pool'],
        'total_pieces' => $totalPieces,
        'pieces_preview' => $preview,
        'wallet' => 'gold_coins',
        'note' => 'Actual piece amounts vary slightly per bag (random jitter). Order is always descending by claim order.',
        'allowed_room_amounts' => lucky_bag_allowed_room_amounts(),
        'allowed_world_amounts' => lucky_bag_allowed_world_amounts(),
        'allowed_pieces' => lucky_bag_allowed_pieces(),
    ]);
}

if ($action === 'claims' || $action === 'claim_list' || $action === 'receive_details') {
    $bagId = trim((string) ($req['lucky_bag_id'] ?? $req['bag_id'] ?? ''));
    if ($bagId === '') {
        lucky_bag_json_response('error', 'lucky_bag_id is required');
    }
    $result = lucky_bag_get_claims($conn, $bagId);
    if (empty($result['ok'])) {
        lucky_bag_json_response('error', $result['message'] ?? 'Not found');
    }
    lucky_bag_json_response('success', 'Lucky bag receive details', $result['data']);
}

if ($action === 'admin_list' || $action === 'admin_claims') {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $isAdmin = !empty($_SESSION['user_id']) || !empty($_SESSION['admin_id']);
    if (!$isAdmin && empty($req['admin_token'])) {
        lucky_bag_json_response('error', 'Admin access required', null, 401);
    }
    if ($action === 'admin_list') {
        $limit = (int) ($req['limit'] ?? 50);
        $offset = (int) ($req['offset'] ?? 0);
        lucky_bag_json_response('success', 'Lucky bag history', [
            'bags' => lucky_bag_admin_list($conn, $limit, $offset),
        ]);
    }
    $bagId = trim((string) ($req['lucky_bag_id'] ?? ''));
    if ($bagId === '') {
        lucky_bag_json_response('error', 'lucky_bag_id is required');
    }
    lucky_bag_json_response('success', 'Claim log', [
        'lucky_bag_id' => $bagId,
        'claims' => lucky_bag_admin_claims($conn, $bagId),
    ]);
}

lucky_bag_json_response('error', 'Invalid action. Use: send, open, claim, status, active, claims, preview_split, admin_list, admin_claims');
