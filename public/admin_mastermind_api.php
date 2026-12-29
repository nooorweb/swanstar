<?php
/**
 * ADMIN MASTER MIND API
 *
 * Actions:
 * - get_settings / update_settings
 * - update_coin_rate
 * - grant_free
 * - deactivate
 * - activate
 * - list_subscribers
 *
 * Auth: admin_id (super admin or mastermind permission)
 */

include 'config.php';
require_once __DIR__ . '/mastermind_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Admin Master Mind API',
        'Description' => 'Manage coin rate, Master Mind settings, and grant free subscriptions.',
        'Base_URL' => '/admin_mastermind_api.php',
        'Auth' => 'admin_id required for write actions',
        'Actions' => [
            'get_settings' => ['auth' => 'optional'],
            'update_settings' => ['fields' => ['admin_id', 'price_usd_7', 'price_usd_30', 'display_name', 'is_enabled']],
            'update_coin_rate' => ['fields' => ['admin_id', 'coins_per_usd']],
            'grant_free' => ['fields' => ['admin_id', 'user_id', 'duration_days (7 or 30)', 'grant_note']],
            'deactivate' => ['fields' => ['admin_id', 'user_id']],
            'activate' => ['fields' => ['admin_id', 'user_id']],
            'list_subscribers' => ['fields' => ['filter (active|all|expired)', 'limit', 'offset']],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$raw = file_get_contents('php://input');
$json = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
if (!is_array($json)) {
    $json = [];
}
$req = array_merge($_GET, $_POST, $json);

$action = trim((string) ($req['action'] ?? ''));
$adminId = (int) ($req['admin_id'] ?? ($_SESSION['user_id'] ?? 0));

ensureMastermindSchema($conn);

$readActions = ['get_settings', 'list_subscribers'];
$writeActions = ['update_settings', 'update_coin_rate', 'grant_free', 'deactivate', 'activate'];
$validActions = array_merge($readActions, $writeActions);

if ($action === '' || !in_array($action, $validActions, true)) {
    mastermindError('Invalid action', 400);
}

if (in_array($action, $writeActions, true)) {
    if (!verifyMastermindAdmin($conn, $adminId)) {
        mastermindError('Admin authentication required', 401);
    }
}

switch ($action) {
    case 'get_settings':
        mastermindSuccess('Settings loaded', getMastermindSettings($conn));
        break;

    case 'update_settings':
        if (isset($req['price_usd_7'])) {
            setAppSetting($conn, 'mastermind_price_usd_7', (string) max(0, (float) $req['price_usd_7']));
        }
        if (isset($req['price_usd_30'])) {
            setAppSetting($conn, 'mastermind_price_usd_30', (string) max(0, (float) $req['price_usd_30']));
        }
        if (isset($req['display_name'])) {
            setAppSetting($conn, 'mastermind_display_name', trim((string) $req['display_name']));
        }
        if (isset($req['is_enabled'])) {
            setAppSetting($conn, 'mastermind_is_enabled', (int) $req['is_enabled'] === 1 ? '1' : '0');
        }
        mastermindSuccess('Master Mind settings updated', getMastermindSettings($conn));
        break;

    case 'update_coin_rate':
        $rate = (float) ($req['coins_per_usd'] ?? 0);
        if ($rate <= 0) {
            mastermindError('coins_per_usd must be greater than 0');
        }
        setAppSetting($conn, 'coins_per_usd', (string) $rate);
        mastermindSuccess('Coin rate updated', [
            'usd' => 1,
            'coins' => $rate,
            'coins_per_usd' => $rate,
        ]);
        break;

    case 'grant_free':
        $userId = resolveMastermindUserId($conn, $req['user_id'] ?? 0);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required');
        }
        $durationDays = isset($req['duration_days']) ? (int) $req['duration_days'] : 30;
        if (!in_array($durationDays, mastermindAllowedDays(), true)) {
            mastermindError('duration_days must be 7 or 30');
        }
        $grantNote = trim((string) ($req['grant_note'] ?? 'Free grant by admin'));
        $result = grantMastermindSubscription($conn, $userId, $durationDays, 0.0, $adminId, $grantNote);
        mastermindSuccess('Master Mind granted for free', $result);
        break;

    case 'deactivate':
        $userId = resolveMastermindUserId($conn, $req['user_id'] ?? 0);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required');
        }
        $result = deactivateMastermindSubscription($conn, $userId);
        mastermindSuccess('Master Mind deactivated for user', $result);
        break;

    case 'activate':
        $userId = resolveMastermindUserId($conn, $req['user_id'] ?? 0);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required');
        }
        $result = toggleMastermind($conn, $userId, 1);
        mastermindSuccess('Master Mind activated for user', $result);
        break;

    case 'list_subscribers':
        $filter = trim((string) ($req['filter'] ?? 'active'));
        if (!in_array($filter, ['active', 'all', 'expired'], true)) {
            $filter = 'active';
        }
        $limit = isset($req['limit']) ? (int) $req['limit'] : 50;
        $offset = isset($req['offset']) ? (int) $req['offset'] : 0;
        $result = fetchMastermindSubscribers($conn, $filter, $limit, $offset);
        mastermindSuccess('Subscribers loaded', $result);
        break;
}

mastermindError('Unhandled action', 500);
