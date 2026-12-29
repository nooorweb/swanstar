<?php
/**
 * Flutter Assistant Manager Center (app user + Bearer).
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

function am_json(int $code, array $payload): void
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
    'center' => 'am_center',
    'ban' => 'am_ban',
    'unban' => 'am_unban',
    'banned_list' => 'am_banned_list',
    'transfer_country' => 'am_transfer_country',
    'transfer_user_country' => 'am_transfer_country',
];
if (isset($actionAliases[$action])) {
    $action = $actionAliases[$action];
}

if ($action === '') {
    am_json(400, ['status' => 'error', 'message' => 'action required']);
}

$actor = flutter_staff_require_actor($conn, $req, ['assistant_manager'], '');
$user = $actor['user'];
$uid = (int) $user['id'];
$country = $actor['country'];

if ($action === 'am_center') {
    $roleFields = user_role_fields_for_user($conn, $uid);
    $tree = function_exists('flutter_staff_tree_totals')
        ? flutter_staff_tree_totals($conn, $uid, 'assistant_manager')
        : ['tree_this_month_diamonds' => 0, 'tree_last_month_diamonds' => 0, 'tree_active_hosts' => 0];

    $thisDiamonds = (float) $tree['tree_this_month_diamonds'];
    $lastDiamonds = (float) $tree['tree_last_month_diamonds'];
    $activeHosts = (int) $tree['tree_active_hosts'];
    if (!function_exists('agency_salary_admin_work_is_zero')) {
        require_once __DIR__ . '/agency_salary_helper.php';
    }
    if (agency_salary_admin_work_is_zero('assistant_manager', $country)) {
        $thisDiamonds = 0;
        $lastDiamonds = 0;
    }
    $growth = $lastDiamonds > 0
        ? round((($thisDiamonds - $lastDiamonds) / $lastDiamonds) * 100, 2)
        : ($thisDiamonds > 0 ? 100.0 : 0.0);

    am_json(200, [
        'status' => 'success',
        'data' => [
            'profile' => [
                'user_id' => $uid,
                'name' => $user['name'] ?? '',
                'unique_user_id' => $user['unique_user_id'] ?? '',
                'profile_url' => $user['profile_url'] ?? '',
                'country' => $country,
                'role_name' => $roleFields['role_name'] ?? 'Assistant Manager',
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
        ],
    ]);
}

if ($action === 'am_ban' || $action === 'admin_ban') {
    if ($method !== 'POST') {
        am_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, true);
        if (empty($found['ok'])) {
            am_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        [$days, $label] = flutter_staff_parse_ban_days($req);
        $durToken = flutter_staff_ban_duration_token($req, $days);
        $reason = trim((string) ($req['ban_reason'] ?? ('Policy violation (' . $label . ')')));
        $banRes = flutter_staff_apply_ban($conn, (int) $found['id'], $days, $reason, $uid, $durToken, 'assistant_manager');
        if (empty($banRes['ok'])) {
            am_json(200, ['status' => 'error', 'message' => (string) ($banRes['message'] ?? 'Ban failed')]);
        }
        am_json(200, [
            'status' => 'success',
            'message' => $banRes['message'],
            'banned_until' => $banRes['banned_until'],
            'ban_expires_at' => $banRes['ban_expires_at'] ?? null,
            'ban_duration' => $durToken,
        ]);
    } catch (Throwable $e) {
        error_log('am_ban: ' . $e->getMessage());
        am_json(200, ['status' => 'error', 'message' => 'Ban failed']);
    }
}

if ($action === 'am_unban' || $action === 'admin_unban') {
    if ($method !== 'POST') {
        am_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, false);
        if (empty($found['ok'])) {
            am_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        $unbanRes = flutter_staff_apply_unban($conn, (int) $found['id'], $uid, 'assistant_manager');
        if (empty($unbanRes['ok'])) {
            am_json(200, ['status' => 'error', 'message' => (string) ($unbanRes['message'] ?? 'Unban failed')]);
        }
        am_json(200, ['status' => 'success', 'message' => 'User unbanned successfully.']);
    } catch (Throwable $e) {
        error_log('am_unban: ' . $e->getMessage());
        am_json(200, ['status' => 'error', 'message' => 'Unban failed']);
    }
}

if ($action === 'am_banned_list' || $action === 'admin_banned_list') {
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $data = flutter_staff_banned_list($conn, $uid, $limit, $offset, 'assistant_manager');
    am_json(200, ['status' => 'success', 'data' => $data]);
}

if ($action === 'am_transfer_country') {
    if ($method !== 'POST') {
        am_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    $actorPosted = (int) ($req['actor_user_id'] ?? $req['admin_id'] ?? 0);
    $targetId = (int) ($req['target_user_id'] ?? 0);
    if ($targetId <= 0) {
        $maybe = (int) ($req['user_id'] ?? $req['userId'] ?? 0);
        if ($actorPosted > 0 && $maybe > 0 && $maybe !== $actorPosted) {
            $targetId = $maybe;
        }
    }
    if ($targetId <= 0 || $targetId === $uid) {
        am_json(400, ['status' => 'error', 'message' => 'target_user_id required']);
    }
    $dest = trim((string) ($req['to_country'] ?? $req['country'] ?? $req['new_country'] ?? ''));
    if ($dest === '' || strcasecmp($dest, 'Global') === 0) {
        am_json(400, ['status' => 'error', 'message' => 'country required']);
    }
    flutter_staff_require_target_country($conn, $country, $targetId);
    $target = flutter_staff_load_user($conn, $targetId);
    if (!$target) {
        am_json(404, ['status' => 'error', 'message' => 'User not found']);
    }
    $fromCountry = trim((string) ($target['country'] ?? ''));
    if (strcasecmp($fromCountry, $dest) === 0) {
        am_json(200, ['status' => 'error', 'message' => 'Cannot transfer to the same country']);
    }
    $upd = $conn->prepare('UPDATE users SET country = ? WHERE id = ?');
    if (!$upd) {
        am_json(200, ['status' => 'error', 'message' => 'Transfer failed']);
    }
    $upd->bind_param('si', $dest, $targetId);
    $upd->execute();
    $upd->close();
    am_json(200, [
        'status' => 'success',
        'message' => 'User country updated',
        'data' => [
            'user_id' => $targetId,
            'from_country' => $fromCountry,
            'country' => $dest,
        ],
    ]);
}

am_json(400, [
    'status' => 'error',
    'message' => 'Invalid action. Use center, ban, unban, banned_list, transfer_country (or am_center, am_ban, am_unban, am_banned_list, am_transfer_country). VIP: vip_system_api.php action=send_vip',
]);
} catch (Throwable $e) {
    error_log('assistant_manager_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
