<?php
/**
 * MASTER MIND API (User App)
 *
 * Actions:
 * - get_coin_rate
 * - get_settings
 * - status
 * - buy
 * - toggle
 *
 * POST JSON or form: action, user_id
 */

include 'config.php';
require_once __DIR__ . '/mastermind_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Master Mind API',
        'Description' => 'Anonymous identity: show display name + country only in rooms.',
        'Base_URL' => '/mastermind_api.php',
        'Actions' => [
            'get_coin_rate' => ['fields' => []],
            'get_settings' => ['fields' => []],
            'status' => ['fields' => ['user_id']],
            'buy' => ['fields' => ['user_id', 'days (7 or 30)']],
            'toggle' => ['fields' => ['user_id', 'is_active (0|1)']],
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
$userRef = $req['user_id'] ?? 0;

ensureMastermindSchema($conn);

switch ($action) {
    case 'get_coin_rate':
        $settings = getMastermindSettings($conn);
        mastermindSuccess('Coin rate loaded', [
            'usd' => 1,
            'coins' => $settings['coins_per_usd'],
            'coins_per_usd' => $settings['coins_per_usd'],
        ]);
        break;

    case 'get_settings':
        mastermindSuccess('Master Mind settings loaded', getMastermindSettings($conn));
        break;

    case 'status':
        $userId = resolveMastermindUserId($conn, $userRef);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required', 400);
        }
        mastermindSuccess('Master Mind status loaded', buildMastermindStatus($conn, $userId));
        break;

    case 'buy':
        $userId = resolveMastermindUserId($conn, $userRef);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required', 400);
        }
        $days = (int) ($req['days'] ?? $req['duration_days'] ?? $req['package_days'] ?? 0);
        $result = buyMastermindSubscription($conn, $userId, $days);
        mastermindSuccess('Master Mind purchased successfully', $result);
        break;

    case 'toggle':
        $userId = resolveMastermindUserId($conn, $userRef);
        if ($userId <= 0) {
            mastermindError('Valid user_id is required', 400);
        }
        if (!isset($req['is_active']) && !isset($req['active']) && !isset($req['enabled'])) {
            mastermindError('is_active (0 or 1) is required', 400);
        }
        $activeRaw = $req['is_active'] ?? $req['active'] ?? $req['enabled'];
        $active = ((int) $activeRaw === 1 || $activeRaw === true || $activeRaw === 'true') ? 1 : 0;
        $result = toggleMastermind($conn, $userId, $active);
        mastermindSuccess($active ? 'Master Mind activated' : 'Master Mind deactivated', $result);
        break;

    default:
        mastermindError('Invalid action. Use: get_coin_rate, get_settings, status, buy, toggle', 400);
}
