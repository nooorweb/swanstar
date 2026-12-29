<?php
/**
 * Flutter Admin Center (app user with Admin / Sub Admin role + Bearer).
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

function ac_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/super_admin_center_helper.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$raw = file_get_contents('php://input');
$data = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $data);
$action = strtolower(trim((string) ($req['action'] ?? '')));
$actionAliases = [
    'whatsapp' => 'admin_whatsapp',
    'set_whatsapp' => 'admin_set_whatsapp',
    'withdraw' => 'admin_withdraw',
    'salary' => 'admin_salary',
    'salary_history' => 'admin_salary_history',
    'ban' => 'admin_ban',
    'unban' => 'admin_unban',
    'banned_list' => 'admin_banned_list',
];
if (isset($actionAliases[$action])) {
    $action = $actionAliases[$action];
}
if ($action === 'admin_whatsapp' && $method === 'POST' && trim((string) ($req['whatsapp'] ?? '')) !== '') {
    $action = 'admin_set_whatsapp';
}

if ($action === '') {
    ac_json(400, ['status' => 'error', 'message' => 'action required']);
}

$actor = flutter_staff_require_actor($conn, $req, ['admin'], '');
$user = $actor['user'];
$uid = (int) $user['id'];
$country = $actor['country'];
$adminFeatures = flutter_staff_panel_catalog()['admin'];
$adminActions = ['admin_center', 'agency_stats', 'admin_agency_stats'];
if (!in_array($action, $adminActions, true)) {
    ac_json(403, [
        'status' => 'error',
        'message' => 'This action is not part of the Admin panel',
        'features' => $adminFeatures,
    ]);
}

// ---- admin_center dashboard ----
if ($action === 'admin_center') {
    sa_center_ensure_schema($conn);
    $roleFields = user_role_fields_for_user($conn, $uid);
    $agencyCount = 0;
    $roleAliases = function_exists('agency_role_aliases') ? agency_role_aliases('admin') : ['admin', 'sub_admin'];
    $roleAliases = array_values(array_unique(array_filter($roleAliases)));
    if ($roleAliases !== []) {
        $placeholders = implode(',', array_fill(0, count($roleAliases), '?'));
        $sql = "
            SELECT COUNT(*) AS c
            FROM agencies a
            WHERE a.created_by_admin_id = ?
              AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders)
        ";
        $st = $conn->prepare($sql);
        if ($st) {
            $types = 'i' . str_repeat('s', count($roleAliases));
            $params = array_merge([$uid], array_map('strtolower', $roleAliases));
            $st->bind_param($types, ...$params);
            $st->execute();
            $agencyCount = (int) ($st->get_result()->fetch_assoc()['c'] ?? 0);
            $st->close();
        }
    }
    $tree = function_exists('flutter_staff_tree_totals')
        ? flutter_staff_tree_totals($conn, $uid, 'admin')
        : ['tree_this_month_diamonds' => 0, 'tree_last_month_diamonds' => 0, 'tree_active_hosts' => 0];
    if (!function_exists('agency_salary_admin_work_is_zero')) {
        require_once __DIR__ . '/agency_salary_helper.php';
    }
    if (agency_salary_admin_work_is_zero('admin', $country)) {
        $tree['tree_this_month_diamonds'] = 0;
        $tree['tree_last_month_diamonds'] = 0;
    }

    ac_json(200, [
        'status' => 'success',
        'data' => [
            'profile' => [
                'user_id' => $uid,
                'name' => $user['name'] ?? '',
                'unique_user_id' => $user['unique_user_id'] ?? '',
                'profile_url' => $user['profile_url'] ?? '',
                'country' => $country,
                'role' => 'Admin',
                'role_name' => $roleFields['role_name'] ?? 'Admin',
                'role_image_url' => $roleFields['role_image_url'] ?? null,
                'role_png' => $roleFields['role_png'] ?? null,
            ],
            'features' => $adminFeatures,
            'agency_number' => $agencyCount,
            'tree_this_month_diamonds' => (int) $tree['tree_this_month_diamonds'],
            'tree_last_month_diamonds' => (int) $tree['tree_last_month_diamonds'],
            'tree_active_hosts' => (int) $tree['tree_active_hosts'],
        ],
    ]);
}

// ---- WhatsApp ----
if ($action === 'admin_whatsapp') {
    ac_json(200, ['status' => 'success', 'data' => ['whatsapp' => $user['sa_whatsapp'] ?? '']]);
}

if ($action === 'admin_set_whatsapp') {
    if ($method !== 'POST') {
        ac_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    $wa = trim((string) ($req['whatsapp'] ?? ''));
    sa_center_ensure_schema($conn);
    $upd = $conn->prepare('UPDATE users SET sa_whatsapp = ? WHERE id = ?');
    $upd->bind_param('si', $wa, $uid);
    $upd->execute();
    $upd->close();
    ac_json(200, ['status' => 'success', 'message' => 'WhatsApp updated', 'data' => ['whatsapp' => $wa]]);
}

// ---- Salary ----
if ($action === 'admin_salary') {
    sa_center_ensure_schema($conn);
    $bal = 0.0;
    $w = $conn->prepare('SELECT balance FROM super_admin_salary_wallet WHERE user_id = ? LIMIT 1');
    if ($w) {
        $w->bind_param('i', $uid);
        $w->execute();
        $bal = (float) ($w->get_result()->fetch_assoc()['balance'] ?? 0);
        $w->close();
    }
    ac_json(200, ['status' => 'success', 'data' => ['balance' => $bal, 'currency' => 'USD']]);
}

if ($action === 'admin_salary_history') {
    sa_center_ensure_schema($conn);
    $rows = [];
    $st = $conn->prepare('SELECT period, status, bd_count, agency_count, team_salary FROM super_admin_salary_history WHERE user_id = ? ORDER BY period DESC LIMIT 24');
    if ($st) {
        $st->bind_param('i', $uid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'period' => $r['period'],
                'status' => $r['status'],
                'bd_number' => (int) $r['bd_count'],
                'agency_number' => (int) $r['agency_count'],
                'team_salary' => (float) $r['team_salary'],
            ];
        }
        $st->close();
    }
    ac_json(200, ['status' => 'success', 'data' => ['history' => $rows]]);
}

if ($action === 'admin_withdraw') {
    if ($method !== 'POST') {
        ac_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    // Reuse SA withdraw logic via same wallet → diamonds
    $_GET['action'] = 'super_admin_withdraw';
    $req['action'] = 'super_admin_withdraw';
    $req['user_id'] = $uid;
    // inline minimal: convert amount from wallet to diamond_coins
    sa_center_ensure_schema($conn);
    $amount = isset($req['amount']) ? (float) $req['amount'] : null;
    $conn->begin_transaction();
    try {
        $w = $conn->prepare('SELECT balance FROM super_admin_salary_wallet WHERE user_id = ? FOR UPDATE');
        $w->bind_param('i', $uid);
        $w->execute();
        $bal = (float) ($w->get_result()->fetch_assoc()['balance'] ?? 0);
        $w->close();
        if ($amount === null || $amount <= 0) {
            $amount = $bal;
        }
        if ($amount <= 0 || $amount > $bal) {
            throw new RuntimeException('Invalid amount');
        }
        $upd = $conn->prepare('UPDATE super_admin_salary_wallet SET balance = balance - ? WHERE user_id = ? AND balance >= ?');
        $upd->bind_param('did', $amount, $uid, $amount);
        $upd->execute();
        if ($upd->affected_rows < 1) {
            throw new RuntimeException('Insufficient balance');
        }
        $upd->close();
        $diamonds = (int) round($amount);
        $conn->query("INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES ({$uid}, 0, 0)");
        $c = $conn->prepare('UPDATE user_coins SET diamond_coins = diamond_coins + ? WHERE user_id = ?');
        $c->bind_param('ii', $diamonds, $uid);
        $c->execute();
        $c->close();
        $conn->commit();
        ac_json(200, [
            'status' => 'success',
            'message' => 'Salary exchanged to diamonds',
            'data' => ['amount' => $amount, 'diamonds' => $diamonds],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        ac_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

// ---- Agency month stats ----
if ($action === 'agency_stats' || $action === 'admin_agency_stats') {
    $month = trim((string) ($req['month'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        ac_json(400, ['status' => 'error', 'message' => 'month must be YYYY-MM']);
    }
    $start = $month . '-01 00:00:00';
    $end = date('Y-m-d H:i:s', strtotime("{$month}-01 +1 month"));

    $agencyNumber = 0;
    $hostTotal = 0;
    $roleAliases = ['admin', 'sub_admin', 'subadmin'];
    $placeholders = implode(',', array_fill(0, count($roleAliases), '?'));
    $st = $conn->prepare("
        SELECT COUNT(*) AS c
        FROM agencies a
        WHERE a.created_by_admin_id = ?
          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders)
          AND a.created_at >= ? AND a.created_at < ?
    ");
    if ($st) {
        $types = 'i' . str_repeat('s', count($roleAliases)) . 'ss';
        $params = array_merge([$uid], $roleAliases, [$start, $end]);
        $st->bind_param($types, ...$params);
        $st->execute();
        $agencyNumber = (int) ($st->get_result()->fetch_assoc()['c'] ?? 0);
        $st->close();
    }
    $h = $conn->prepare("
        SELECT COUNT(*) AS c
        FROM agency_members am
        INNER JOIN agencies a ON a.id = am.agency_id
        WHERE a.created_by_admin_id = ?
          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders)
    ");
    if ($h) {
        $types = 'i' . str_repeat('s', count($roleAliases));
        $params = array_merge([$uid], $roleAliases);
        $h->bind_param($types, ...$params);
        $h->execute();
        $hostTotal = (int) ($h->get_result()->fetch_assoc()['c'] ?? 0);
        $h->close();
    }

    ac_json(200, [
        'status' => 'success',
        'data' => [
            'month' => $month,
            'agency_number' => $agencyNumber,
            'features' => $adminFeatures,
            'host' => $hostTotal,
            'host_total' => $hostTotal,
        ],
    ]);
}

// ---- Ban / Unban / my banned list ----
if ($action === 'admin_ban' || $action === 'super_admin_ban') {
    if ($method !== 'POST') {
        ac_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    if (!flutter_staff_has_perm($actor['staff_key'], 'ban')) {
        ac_json(200, ['status' => 'error', 'message' => 'Ban permission denied']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, true);
        if (empty($found['ok'])) {
            ac_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        [$days, $label] = flutter_staff_parse_ban_days($req);
        $durToken = flutter_staff_ban_duration_token($req, $days);
        $reason = trim((string) ($req['ban_reason'] ?? ('Policy violation (' . $label . ')')));
        $banRes = flutter_staff_apply_ban($conn, (int) $found['id'], $days, $reason, $uid, $durToken, (string) $actor['staff_key']);
        if (empty($banRes['ok'])) {
            ac_json(200, ['status' => 'error', 'message' => (string) ($banRes['message'] ?? 'Ban failed')]);
        }
        ac_json(200, [
            'status' => 'success',
            'message' => $banRes['message'],
            'banned_until' => $banRes['banned_until'],
            'ban_expires_at' => $banRes['ban_expires_at'] ?? null,
            'ban_duration' => $durToken,
        ]);
    } catch (Throwable $e) {
        error_log('admin_ban: ' . $e->getMessage());
        ac_json(200, ['status' => 'error', 'message' => 'Ban failed']);
    }
}

if ($action === 'admin_unban' || $action === 'super_admin_unban') {
    if ($method !== 'POST') {
        ac_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    try {
        $found = flutter_staff_ban_target_from_req($conn, $req, $country, $uid, false);
        if (empty($found['ok'])) {
            ac_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        $unbanRes = flutter_staff_apply_unban($conn, (int) $found['id'], $uid, (string) $actor['staff_key']);
        if (empty($unbanRes['ok'])) {
            ac_json(200, ['status' => 'error', 'message' => (string) ($unbanRes['message'] ?? 'Unban failed')]);
        }
        ac_json(200, ['status' => 'success', 'message' => 'User unbanned successfully.']);
    } catch (Throwable $e) {
        error_log('admin_unban: ' . $e->getMessage());
        ac_json(200, ['status' => 'error', 'message' => 'Unban failed']);
    }
}

if ($action === 'admin_banned_list' || $action === 'super_admin_banned_list') {
    $limit = (int) ($req['limit'] ?? 50);
    $offset = (int) ($req['offset'] ?? 0);
    $data = flutter_staff_banned_list($conn, $uid, $limit, $offset, (string) $actor['staff_key']);
    ac_json(200, ['status' => 'success', 'data' => $data]);
}

ac_json(400, ['status' => 'error', 'message' => 'Invalid action']);
} catch (Throwable $e) {
    error_log('admin_center_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
