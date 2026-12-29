<?php
/**
 * Flutter Manager Center (app user + Bearer).
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function manager_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/user_role_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$raw = file_get_contents('php://input');
$data = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $data);
$action = strtolower(trim((string) ($req['action'] ?? '')));
$actionAliases = [
    'center' => 'manager_center',
    'ban' => 'manager_ban',
    'unban' => 'manager_unban',
    'banned_list' => 'manager_banned_list',
];
if (isset($actionAliases[$action])) {
    $action = $actionAliases[$action];
}

if ($action === '') {
    manager_json(400, ['status' => 'error', 'message' => 'action required']);
}

$actor = flutter_staff_require_actor($conn, $req, ['manager'], '');
$user = $actor['user'];
$uid = (int) $user['id'];
$country = $actor['country'];

if ($action === 'manager_center') {
    $roleFields = user_role_fields_for_user($conn, $uid);
    $tree = function_exists('flutter_staff_country_created_totals')
        ? flutter_staff_country_created_totals($conn, $country)
        : ['tree_this_month_diamonds' => 0, 'tree_last_month_diamonds' => 0, 'tree_active_hosts' => 0];
    $countryStaff = function_exists('flutter_staff_country_staff')
        ? flutter_staff_country_staff($conn, $country, ['super_admin', 'admin', 'assistant_manager', 'bd'])
        : [];
    $staffCounts = ['super_admin' => 0, 'admin' => 0, 'assistant_manager' => 0, 'bd' => 0];
    foreach ($countryStaff as $person) {
        $key = (string) ($person['staff_key'] ?? '');
        if (isset($staffCounts[$key])) {
            $staffCounts[$key]++;
        }
    }

    $thisDiamonds = (float) $tree['tree_this_month_diamonds'];
    $lastDiamonds = (float) $tree['tree_last_month_diamonds'];
    $activeHosts = (int) $tree['tree_active_hosts'];
    $growth = $lastDiamonds > 0
        ? round((($thisDiamonds - $lastDiamonds) / $lastDiamonds) * 100, 2)
        : ($thisDiamonds > 0 ? 100.0 : 0.0);

    manager_json(200, [
        'status' => 'success',
        'data' => [
            'profile' => [
                'user_id' => $uid,
                'name' => $user['name'] ?? '',
                'unique_user_id' => $user['unique_user_id'] ?? '',
                'profile_url' => $user['profile_url'] ?? '',
                'country' => $country,
                'role_name' => $roleFields['role_name'] ?? 'Manager',
                'role_image_url' => $roleFields['role_image_url'] ?? null,
                'role_png' => $roleFields['role_png'] ?? null,
            ],
            'this_month_diamonds' => $thisDiamonds,
            'last_month_diamonds' => $lastDiamonds,
            'active_hosts' => $activeHosts,
            'growth_percent' => $growth,
            'tree_this_month_diamonds' => (int) $thisDiamonds,
            'tree_last_month_diamonds' => (int) $lastDiamonds,
            'tree_active_hosts' => (int) $activeHosts,
            'scope' => 'country_created',
            'agency_count' => count($tree['agency_ids'] ?? []),
            'staff_counts' => $staffCounts,
            'staff' => $countryStaff,
        ],
    ]);
}

if ($action === 'manager_ban') {
    if ($method !== 'POST') {
        manager_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, true);
        if (empty($found['ok'])) {
            manager_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        [$days, $label] = flutter_staff_parse_ban_days($req);
        $durToken = flutter_staff_ban_duration_token($req, $days);
        $reason = trim((string) ($req['ban_reason'] ?? ('Policy violation (' . $label . ')')));
        $banRes = flutter_staff_apply_ban($conn, (int) $found['id'], $days, $reason, $uid, $durToken, 'manager');
        if (empty($banRes['ok'])) {
            manager_json(200, ['status' => 'error', 'message' => (string) ($banRes['message'] ?? 'Ban failed')]);
        }
        manager_json(200, [
            'status' => 'success',
            'message' => $banRes['message'],
            'banned_until' => $banRes['banned_until'],
            'ban_expires_at' => $banRes['ban_expires_at'] ?? null,
            'ban_duration' => $durToken,
        ]);
    } catch (Throwable $e) {
        error_log('manager_ban: ' . $e->getMessage());
        manager_json(200, ['status' => 'error', 'message' => 'Ban failed']);
    }
}

if ($action === 'manager_unban') {
    if ($method !== 'POST') {
        manager_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, false);
        if (empty($found['ok'])) {
            manager_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        $unbanRes = flutter_staff_apply_unban($conn, (int) $found['id'], $uid, 'manager');
        if (empty($unbanRes['ok'])) {
            manager_json(200, ['status' => 'error', 'message' => (string) ($unbanRes['message'] ?? 'Unban failed')]);
        }
        manager_json(200, ['status' => 'success', 'message' => 'User unbanned successfully.']);
    } catch (Throwable $e) {
        error_log('manager_unban: ' . $e->getMessage());
        manager_json(200, ['status' => 'error', 'message' => 'Unban failed']);
    }
}

if ($action === 'manager_banned_list') {
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $data = flutter_staff_banned_list($conn, $uid, $limit, $offset, 'manager');
    manager_json(200, ['status' => 'success', 'data' => $data]);
}

manager_json(400, [
    'status' => 'error',
    'message' => 'Invalid action. Use center, ban, unban, banned_list (or manager_center, manager_ban, manager_unban, manager_banned_list)',
]);
} catch (Throwable $e) {
    error_log('manager_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
