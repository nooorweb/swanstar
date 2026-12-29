<?php
/**
 * NEWCOMER SPECIAL OFFER API
 *
 * Actions:
 * - get_settings   Public reward config for popup UI
 * - status         Check if user can claim (user_id required)
 * - claim          Grant one-time newcomer reward (user_id required)
 *
 * POST JSON or form: action, user_id
 */

include 'config.php';
require_once __DIR__ . '/newcomer_reward_helpers.php';
require_once __DIR__ . '/wallet_auth_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    exit(0);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Newcomer Special Offer API',
        'Description' => 'One-time reward for new users: coins + avatar frame + gift.',
        'Base_URL' => '/newcomer_reward_api.php',
        'Actions' => [
            'get_settings' => ['fields' => []],
            'status' => ['fields' => ['user_id']],
            'claim' => ['fields' => ['user_id']],
        ],
        'Flutter_Note' => 'Show popup when can_claim=true. On Receive button call claim. Frame/gift assets are local in app.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$req = newcomer_request_data();
$action = trim((string) ($req['action'] ?? 'status'));

newcomer_ensure_schema($conn);

switch ($action) {
    case 'get_settings':
        newcomer_success('Newcomer reward settings loaded', newcomer_get_settings($conn));
        break;

    case 'status':
        $userId = newcomer_resolve_user_id(
            $conn,
            $req['user_id'] ?? $req['userId'] ?? $req['unique_user_id'] ?? 0
        );
        if ($userId <= 0) {
            newcomer_error('Valid user_id is required', 400);
        }
        newcomer_success('Newcomer reward status loaded', newcomer_build_status($conn, $userId));
        break;

    case 'claim':
        $userId = newcomer_resolve_user_id(
            $conn,
            $req['user_id'] ?? $req['userId'] ?? $req['unique_user_id'] ?? 0
        );
        if ($userId <= 0) {
            newcomer_error('Valid user_id is required', 400);
        }
        $token = function_exists('wallet_extract_bearer_token') ? wallet_extract_bearer_token($req) : '';
        if ($token !== '') {
            wallet_require_user_owner($conn, $userId, $req);
        }
        $result = newcomer_claim_reward($conn, $userId);
        newcomer_success('Newcomer reward claimed successfully', $result);
        break;

    default:
        newcomer_error('Invalid action. Use: get_settings, status, claim', 400);
}
