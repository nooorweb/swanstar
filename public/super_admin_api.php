<?php
/**
 * Super Admin API
 *
 * Actions (GET):
 *   super_admin_stats  — country-scoped user/agency counts
 *   super_admin_users  — paginated user list with ban status
 *   agency_stats       — agency list with member counts and coin totals
 *
 * Actions (POST JSON):
 *   super_admin_ban          — ban a user (same is_banned flags as login.php)
 *   super_admin_unban        — unban only if this staff banned them
 *   super_admin_banned_list  — list users this staff banned
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function sa_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin/src/admin_session_helper.php';
require_once __DIR__ . '/admin/src/app_config.php';
require_once __DIR__ . '/super_admin_center_helper.php';
require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();

admin_load_user_context();

global $user_role, $user_permissions, $API_TOKEN;

$headers = function_exists('getallheaders') ? getallheaders() : [];
$authHeader = (string) ($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '');
$bearerOk = ($authHeader === ('Bearer ' . ($API_TOKEN ?? '')) || $authHeader === ('Bearer' . ($API_TOKEN ?? '')));

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$data = [];
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = (array) json_decode($raw ?: '{}', true);
    if ($data === []) {
        $data = $_POST;
    }
}
$reqAll = array_merge($_GET, $_POST, $data);
$action = strtolower(trim((string) ($reqAll['action'] ?? '')));
$saActionAliases = [
    'center' => 'super_admin_center',
    'whatsapp' => 'super_admin_whatsapp',
    'set_whatsapp' => 'super_admin_set_whatsapp',
    'salary' => 'super_admin_salary',
    'salary_history' => 'super_admin_salary_history',
    'withdraw' => 'super_admin_withdraw',
    'invite_bd' => 'super_admin_invite_bd',
    'bds' => 'super_admin_bds',
    'ban' => 'super_admin_ban',
    'unban' => 'super_admin_unban',
    'banned_list' => 'super_admin_banned_list',
];
if (isset($saActionAliases[$action])) {
    $action = $saActionAliases[$action];
}
if ($action === 'super_admin_whatsapp' && $method === 'POST' && trim((string) ($reqAll['whatsapp'] ?? '')) !== '') {
    $action = 'super_admin_set_whatsapp';
}

$adminUserId   = (int) ($_SESSION['user_id'] ?? 0);
$adminCountry  = trim((string) ($_SESSION['country'] ?? ''));
$isSuperAdmin  = strtolower(trim((string) ($user_role ?? ''))) === 'admin';
$isCountryAdmin = strtolower(trim((string) ($user_role ?? ''))) === 'super_admin';
$isPanelActor  = $adminUserId > 0 && ($isSuperAdmin || $isCountryAdmin || $user_permissions === 'ALL');

$explicitActor = (int) ($reqAll['actor_user_id'] ?? $reqAll['admin_id'] ?? $reqAll['super_admin_user_id'] ?? $reqAll['staff_user_id'] ?? 0);
$appUserId = $explicitActor > 0 ? $explicitActor : (int) ($reqAll['user_id'] ?? $reqAll['userId'] ?? 0);
$isAppActor = false;
$appUser = null;

if (!$isPanelActor) {
    if (!$bearerOk) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Login required']);
        exit;
    }
    if ($appUserId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'user_id is required']);
        exit;
    }
    sa_center_ensure_schema($conn);
    $appUser = sa_center_load_user($conn, $appUserId);
    if (!$appUser) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }
    $appUserId = (int) $appUser['id'];
    // Same source as role_api / get_user_details: user_roles + roles.name ("Super Admin")
    $staffKeys = flutter_staff_role_keys($conn, $appUserId);
    if (!in_array('super_admin', $staffKeys, true) && !sa_center_user_is_super_admin($conn, $appUserId)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Super Admin role required']);
        exit;
    }
    $isAppActor = true;
    $isCountryAdmin = true;
    $isSuperAdmin = false;
    $adminUserId = $appUserId;
    $adminCountry = trim((string) ($appUser['country'] ?? ''));
}

function sa_country_scope(string $col, string &$types, array &$params, bool $godAdmin, string $country): string
{
    if ($godAdmin) return '';
    if ($country === '' || strcasecmp($country, 'Global') === 0) return '';
    $types .= 's';
    $params[] = $country;
    return " AND {$col} = ?";
}

function sa_ensure_admin_tree_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    // Avoid "ADD COLUMN IF NOT EXISTS" (not supported on some MySQL builds; throws under mysqli exceptions)
    try {
        $dbRes = $conn->query('SELECT DATABASE() AS db');
        $dbName = ($dbRes && ($row = $dbRes->fetch_assoc())) ? (string) $row['db'] : '';
        if ($dbName === '') {
            return;
        }
        $hasCol = static function (mysqli $conn, string $db, string $table, string $col): bool {
            $stmt = $conn->prepare(
                'SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
            );
            if (!$stmt) {
                return true;
            }
            $stmt->bind_param('sss', $db, $table, $col);
            $stmt->execute();
            $ok = (bool) $stmt->get_result()->fetch_row();
            $stmt->close();
            return $ok;
        };
        if (!$hasCol($conn, $dbName, 'admins', 'created_by')) {
            $conn->query('ALTER TABLE admins ADD COLUMN created_by INT NULL AFTER country');
        }
        if (!$hasCol($conn, $dbName, 'agencies', 'created_by_admin_id')) {
            $conn->query('ALTER TABLE agencies ADD COLUMN created_by_admin_id INT NULL AFTER user_id');
        }
    } catch (Throwable $e) {
        // Non-fatal for Flutter Center path
    }
}

function sa_owned_agency_scope(mysqli $conn, int $adminUserId, bool $godAdmin): string
{
    if ($godAdmin || $adminUserId <= 0) {
        return '';
    }
    sa_ensure_admin_tree_schema($conn);
    // Country Super Admin: only agencies this account created under the Super Admin hat.
    return " AND a.created_by_admin_id = {$adminUserId}
        AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ('super_admin', 'superadmin')";
}

function sa_own_super_admin_agency_count(mysqli $conn, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }
    $st = $conn->prepare("
        SELECT COUNT(*) AS c
        FROM agencies a
        WHERE a.created_by_admin_id = ?
          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ('super_admin', 'superadmin')
    ");
    if (!$st) {
        return 0;
    }
    $st->bind_param('i', $userId);
    $st->execute();
    $count = (int) ($st->get_result()->fetch_assoc()['c'] ?? 0);
    $st->close();
    return $count;
}

// Resolve country filter: god admin may override via ?country= param, others are locked to their country
$reqCountry = trim((string) ($reqAll['country'] ?? ''));
if ($isSuperAdmin) {
    $scopeCountry = $reqCountry; // god admin: optional filter
} else {
    $scopeCountry = $adminCountry; // country admin: locked
}

sa_ensure_admin_tree_schema($conn);
sa_center_ensure_schema($conn);

/* ===================== ACTIONS ===================== */

// ---- super_admin_stats ----
if ($action === 'super_admin_stats') {
    $types = ''; $params = [];
    $scope = sa_country_scope('u.country', $types, $params, $isSuperAdmin, $scopeCountry);

    $totalQ = $conn->prepare("SELECT COUNT(*) AS c FROM users u WHERE 1=1 {$scope}");
    if ($types && $totalQ) { $totalQ->bind_param($types, ...$params); }
    $totalQ && $totalQ->execute();
    $total = (int) ($totalQ ? $totalQ->get_result()->fetch_assoc()['c'] : 0);
    $totalQ && $totalQ->close();

    $bannedQ = $conn->prepare("SELECT COUNT(*) AS c FROM users u WHERE u.is_banned = 1 {$scope}");
    if ($types && $bannedQ) { $bannedQ->bind_param($types, ...$params); }
    $bannedQ && $bannedQ->execute();
    $banned = (int) ($bannedQ ? $bannedQ->get_result()->fetch_assoc()['c'] : 0);
    $bannedQ && $bannedQ->close();

    $types2 = ''; $params2 = [];
    $scope2 = sa_country_scope('a.country', $types2, $params2, $isSuperAdmin, $scopeCountry)
        . sa_owned_agency_scope($conn, $adminUserId, $isSuperAdmin);
    $agQ = $conn->prepare("SELECT COUNT(*) AS c FROM agencies a WHERE 1=1 {$scope2}");
    if ($types2 && $agQ) { $agQ->bind_param($types2, ...$params2); }
    $agQ && $agQ->execute();
    $agencies = (int) ($agQ ? $agQ->get_result()->fetch_assoc()['c'] : 0);
    $agQ && $agQ->close();

    sa_json(200, ['status' => 'success', 'data' => [
        'total_users'   => $total,
        'active_users'  => $total - $banned,
        'banned_users'  => $banned,
        'total_agencies'=> $agencies,
        'country'       => $scopeCountry ?: 'All',
    ]]);
}

// ---- super_admin_users ----
if ($action === 'super_admin_users') {
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(200, max(1, (int) ($_GET['per_page'] ?? 50)));
    $search  = trim((string) ($_GET['search'] ?? ''));
    $banFilter = strtolower(trim((string) ($_GET['ban_filter'] ?? '')));
    $offset  = ($page - 1) * $perPage;

    $types = ''; $params = [];
    $where = '1=1';
    $where .= sa_country_scope('u.country', $types, $params, $isSuperAdmin, $scopeCountry);

    if ($search !== '') {
        $like = '%' . $search . '%';
        $where .= ' AND (u.name LIKE ? OR u.username LIKE ? OR u.unique_user_id LIKE ?)';
        $types .= 'sss';
        $params[] = $like; $params[] = $like; $params[] = $like;
    }
    if ($banFilter === 'banned') {
        $where .= ' AND u.is_banned = 1';
    } elseif ($banFilter === 'active') {
        $where .= ' AND (u.is_banned = 0 OR u.is_banned IS NULL)';
    }

    $countQ = $conn->prepare("SELECT COUNT(*) AS c FROM users u WHERE {$where}");
    if ($types && $countQ) { $countQ->bind_param($types, ...$params); }
    $countQ && $countQ->execute();
    $total = (int) ($countQ ? $countQ->get_result()->fetch_assoc()['c'] : 0);
    $countQ && $countQ->close();

    $types2 = $types; $params2 = $params;
    $types2 .= 'ii'; $params2[] = $perPage; $params2[] = $offset;
    $listQ = $conn->prepare("
        SELECT u.id, u.name, u.username, u.unique_user_id, u.country, u.is_banned,
               COALESCE(uc.gold_coins,0) AS gold_coins,
               COALESCE(u.level,0) AS level,
               u.created_at
        FROM users u
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE {$where}
        ORDER BY u.id DESC
        LIMIT ? OFFSET ?
    ");
    if ($listQ) {
        $listQ->bind_param($types2, ...$params2);
        $listQ->execute();
        $res = $listQ->get_result();
        $users = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int) $row['id'];
            $row['is_banned'] = (bool) $row['is_banned'];
            $row['gold_coins'] = (float) $row['gold_coins'];
            $row['level'] = (int) $row['level'];
            $users[] = $row;
        }
        $listQ->close();
    } else {
        $users = [];
    }

    sa_json(200, ['status' => 'success', 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'users' => $users]);
}

// ---- agency_stats ----
if ($action === 'agency_stats') {
    $search = trim((string) ($_GET['search'] ?? ''));
    $sortBy = strtolower(trim((string) ($_GET['sort_by'] ?? 'members')));
    $orderMap = [
        'members'    => 'member_count DESC',
        'gold_coins' => 'total_gold_coins DESC',
        'diamonds'   => 'total_diamonds DESC',
        'diamonds_received' => 'total_diamonds_received DESC',
        'created'    => 'a.created_at DESC',
    ];
    $order = $orderMap[$sortBy] ?? 'member_count DESC';

    $types = ''; $params = [];
    $where = '1=1';
    $where .= sa_country_scope('a.country', $types, $params, $isSuperAdmin, $scopeCountry);
    $where .= sa_owned_agency_scope($conn, $adminUserId, $isSuperAdmin);
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where .= ' AND (a.agency_name LIKE ? OR a.agency_code LIKE ?)';
        $types .= 'ss'; $params[] = $like; $params[] = $like;
    }

    $sql = "
        SELECT
            a.id, a.agency_name, a.agency_code, a.country, a.created_at,
            COALESCE(u.username, u.name) AS owner_name,
            a.created_by_admin_id,
            (
                SELECT COUNT(DISTINCT au.uid)
                FROM (
                    SELECT owner_u.id AS uid
                    FROM users owner_u
                    WHERE owner_u.id = a.user_id OR owner_u.unique_user_id = a.user_id
                    UNION
                    SELECT member_u.id AS uid
                    FROM agency_members am2
                    JOIN users member_u ON (member_u.id = am2.user_id OR member_u.unique_user_id = am2.user_id)
                    WHERE am2.agency_id = a.id
                ) au
            ) AS member_count,
            (
                SELECT COALESCE(SUM(COALESCE(uc2.gold_coins, 0)), 0)
                FROM (
                    SELECT owner_u.id AS uid
                    FROM users owner_u
                    WHERE owner_u.id = a.user_id OR owner_u.unique_user_id = a.user_id
                    UNION
                    SELECT member_u.id AS uid
                    FROM agency_members am2
                    JOIN users member_u ON (member_u.id = am2.user_id OR member_u.unique_user_id = am2.user_id)
                    WHERE am2.agency_id = a.id
                ) au
                LEFT JOIN user_coins uc2 ON uc2.user_id = au.uid
            ) AS total_gold_coins,
            (
                SELECT COALESCE(SUM(COALESCE(uc3.diamond_coins, 0)), 0)
                FROM (
                    SELECT owner_u.id AS uid
                    FROM users owner_u
                    WHERE owner_u.id = a.user_id OR owner_u.unique_user_id = a.user_id
                    UNION
                    SELECT member_u.id AS uid
                    FROM agency_members am2
                    JOIN users member_u ON (member_u.id = am2.user_id OR member_u.unique_user_id = am2.user_id)
                    WHERE am2.agency_id = a.id
                ) au
                LEFT JOIN user_coins uc3 ON uc3.user_id = au.uid
            ) AS total_diamonds,
            (
                SELECT COALESCE(SUM(COALESCE(ct.diamond_coins_received, 0)), 0)
                FROM coin_transactions ct
                WHERE ct.receiver_id IN (
                    SELECT au.uid
                    FROM (
                        SELECT owner_u.id AS uid
                        FROM users owner_u
                        WHERE owner_u.id = a.user_id OR owner_u.unique_user_id = a.user_id
                        UNION
                        SELECT member_u.id AS uid
                        FROM agency_members am2
                        JOIN users member_u ON (member_u.id = am2.user_id OR member_u.unique_user_id = am2.user_id)
                        WHERE am2.agency_id = a.id
                    ) au
                )
                AND ct.diamond_coins_received > 0
                AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
            )
            +
            (
                SELECT COALESCE(SUM(gt.gift_price * COALESCE(gt.quantity, 1)), 0)
                FROM gift_transactions gt
                WHERE gt.receiver_id IN (
                    SELECT au.uid
                    FROM (
                        SELECT owner_u.id AS uid
                        FROM users owner_u
                        WHERE owner_u.id = a.user_id OR owner_u.unique_user_id = a.user_id
                        UNION
                        SELECT member_u.id AS uid
                        FROM agency_members am2
                        JOIN users member_u ON (member_u.id = am2.user_id OR member_u.unique_user_id = am2.user_id)
                        WHERE am2.agency_id = a.id
                    ) au
                )
            ) AS total_diamonds_received
        FROM agencies a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE {$where}
        GROUP BY a.id
        ORDER BY {$order}
        LIMIT 500
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        sa_json(500, ['status' => 'error', 'message' => 'DB error: ' . $conn->error]);
    }
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $agencies = [];
    $sumMembers = 0; $sumGold = 0; $sumDiamonds = 0; $sumDiamondsReceived = 0;
    while ($row = $res->fetch_assoc()) {
        $row['member_count']    = (int) $row['member_count'];
        $row['total_gold_coins']= (float) $row['total_gold_coins'];
        $row['total_diamonds']  = (float) $row['total_diamonds'];
        $row['total_diamonds_received'] = (float) $row['total_diamonds_received'];
        $sumMembers  += $row['member_count'];
        $sumGold     += $row['total_gold_coins'];
        $sumDiamonds += $row['total_diamonds'];
        $sumDiamondsReceived += $row['total_diamonds_received'];
        $agencies[] = $row;
    }
    $stmt->close();
    if (!function_exists('agency_month_stats_batch')) {
        require_once __DIR__ . '/agency_salary_helper.php';
    }
    if ($agencies !== []) {
        $monthIds = [];
        foreach ($agencies as $row) {
            $monthIds[] = (int) $row['id'];
        }
        $monthStats = agency_month_stats_batch($conn, $monthIds, 'Asia/Karachi');
        $sumDiamondsReceived = 0.0;
        foreach ($agencies as &$row) {
            $row['total_diamonds_received'] = (float) ($monthStats[(int) $row['id']]['this_month_agency_diamonds'] ?? 0);
            $sumDiamondsReceived += $row['total_diamonds_received'];
        }
        unset($row);
    }

    sa_json(200, [
        'status'   => 'success',
        'summary'  => [
            'total_agencies' => count($agencies),
            'total_members'  => $sumMembers,
            'total_gold_coins' => $sumGold,
            'total_diamonds'   => $sumDiamonds,
            'total_diamonds_received' => $sumDiamondsReceived,
        ],
        'agencies' => $agencies,
    ]);
}

// ---- super_admin_ban ----
if ($action === 'super_admin_ban') {
    if ($method !== 'POST') sa_json(405, ['status' => 'error', 'message' => 'POST required']);
    try {
        $actorCountry = (!$isSuperAdmin && $scopeCountry !== '' && strcasecmp($scopeCountry, 'Global') !== 0)
            ? $scopeCountry : '';
        $found = flutter_staff_ban_target_from_req($conn, $reqAll, $actorCountry, (int) $adminUserId, true);
        if (empty($found['ok'])) {
            sa_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        $targetId = (int) $found['id'];
        [$days, $durLabel] = flutter_staff_parse_ban_days($reqAll);
        $durToken = flutter_staff_ban_duration_token($reqAll, $days);
        $reason = trim((string) ($reqAll['ban_reason'] ?? $reqAll['reason'] ?? ('Policy violation (' . $durLabel . ')')));
        $banRes = flutter_staff_apply_ban($conn, $targetId, $days, $reason, (int) $adminUserId, $durToken, 'super_admin');
        if (empty($banRes['ok'])) {
            sa_json(200, ['status' => 'error', 'message' => (string) ($banRes['message'] ?? 'Ban failed')]);
        }
        sa_json(200, [
            'status' => 'success',
            'message' => $banRes['message'],
            'banned_until' => $banRes['banned_until'],
            'ban_expires_at' => $banRes['ban_expires_at'] ?? null,
            'ban_duration' => $durToken,
        ]);
    } catch (Throwable $e) {
        error_log('super_admin_ban: ' . $e->getMessage());
        sa_json(200, ['status' => 'error', 'message' => 'Ban failed']);
    }
}

// ---- super_admin_unban (only bans created by this staff) ----
if ($action === 'super_admin_unban') {
    if ($method !== 'POST') sa_json(405, ['status' => 'error', 'message' => 'POST required']);
    try {
        $actorCountry = (!$isSuperAdmin && $scopeCountry !== '' && strcasecmp($scopeCountry, 'Global') !== 0)
            ? $scopeCountry : '';
        $found = flutter_staff_ban_target_from_req($conn, $reqAll, $actorCountry, (int) $adminUserId, false);
        if (empty($found['ok'])) {
            sa_json(200, ['status' => 'error', 'message' => (string) ($found['message'] ?? 'User not found')]);
        }
        $unbanRes = flutter_staff_apply_unban($conn, (int) $found['id'], (int) $adminUserId, 'super_admin');
        if (empty($unbanRes['ok'])) {
            sa_json(200, ['status' => 'error', 'message' => (string) ($unbanRes['message'] ?? 'Unban failed')]);
        }
        sa_json(200, ['status' => 'success', 'message' => 'User unbanned successfully.']);
    } catch (Throwable $e) {
        error_log('super_admin_unban: ' . $e->getMessage());
        sa_json(200, ['status' => 'error', 'message' => 'Unban failed']);
    }
}

// ---- super_admin_banned_list (only my bans) ----
if ($action === 'super_admin_banned_list') {
    $limit = (int) ($reqAll['limit'] ?? 50);
    $offset = (int) ($reqAll['offset'] ?? 0);
    $data = flutter_staff_banned_list($conn, (int) $adminUserId, $limit, $offset, 'super_admin');
    sa_json(200, ['status' => 'success', 'data' => $data]);
}

function sa_center_require_app_user(mysqli $conn, bool $isAppActor, ?array $appUser, array $reqAll): array
{
    if ($isAppActor && $appUser) {
        return $appUser;
    }
    $uid = (int) ($reqAll['user_id'] ?? $reqAll['userId'] ?? 0);
    $user = sa_center_load_user($conn, $uid);
    if (!$user || !sa_center_user_is_super_admin($conn, (int) $user['id'])) {
        sa_json(403, ['status' => 'error', 'message' => 'Super Admin app user_id required']);
    }
    return $user;
}

// ---- super_admin_center (Flutter dashboard one-shot) ----
if ($action === 'super_admin_center') {
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $uid = (int) $user['id'];
    $country = trim((string) ($user['country'] ?? $scopeCountry));
    sa_center_upsert_current_month($conn, $uid, $country);
    $counts = sa_center_bd_agency_counts($conn, $uid, $country);
    $whatsapp = trim((string) ($user['sa_whatsapp'] ?? ''));
    if ($whatsapp === '') {
        $whatsapp = trim((string) ($user['phone'] ?? ''));
    }
    $roleFields = user_role_fields_for_user($conn, $uid);
    $tree = function_exists('flutter_staff_tree_totals')
        ? flutter_staff_tree_totals($conn, $uid, 'super_admin')
        : ['tree_this_month_diamonds' => 0, 'tree_last_month_diamonds' => 0, 'tree_active_hosts' => 0];
    if (!function_exists('agency_salary_admin_work_is_zero')) {
        require_once __DIR__ . '/agency_salary_helper.php';
    }
    $zeroSaWork = agency_salary_admin_work_is_zero('super_admin', $country);
    if ($zeroSaWork) {
        $tree['tree_this_month_diamonds'] = 0;
        $tree['tree_last_month_diamonds'] = 0;
    }

    sa_json(200, ['status' => 'success', 'data' => [
        'profile' => [
            'user_id' => $uid,
            'name' => (string) ($user['name'] ?: $user['username']),
            'username' => (string) ($user['username'] ?? ''),
            'unique_user_id' => $user['unique_user_id'],
            'profile_url' => $user['profile_url'],
            'country' => $country,
            'role' => $roleFields['role_name'] ?: 'Super Admin',
            'role_name' => $roleFields['role_name'] ?: 'Super Admin',
            'role_image_url' => $roleFields['role_image_url'],
            'role_png' => $roleFields['role_png'],
            'roles' => $roleFields['roles'],
        ],
        'whatsapp' => $whatsapp,
        'salary' => [
            'balance' => $zeroSaWork ? 0 : sa_center_salary_balance($conn, $uid),
            'currency' => 'USD',
        ],
        'bd_number' => $counts['bd_count'],
        'agency_number' => sa_own_super_admin_agency_count($conn, $uid),
        'bds' => sa_center_list_bds($conn, $uid, $country),
        'tree_this_month_diamonds' => (int) $tree['tree_this_month_diamonds'],
        'tree_last_month_diamonds' => (int) $tree['tree_last_month_diamonds'],
        'tree_active_hosts' => (int) $tree['tree_active_hosts'],
    ]]);
}

// ---- WhatsApp get ----
if ($action === 'super_admin_whatsapp') {
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $whatsapp = trim((string) ($user['sa_whatsapp'] ?? ''));
    if ($whatsapp === '') {
        $whatsapp = trim((string) ($user['phone'] ?? ''));
    }
    sa_json(200, ['status' => 'success', 'data' => [
        'user_id' => (int) $user['id'],
        'whatsapp' => $whatsapp,
    ]]);
}

// ---- WhatsApp update ----
if ($action === 'super_admin_set_whatsapp') {
    if ($method !== 'POST') sa_json(405, ['status' => 'error', 'message' => 'POST required']);
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $whatsapp = sa_center_normalize_whatsapp((string) ($reqAll['whatsapp'] ?? $reqAll['whatsapp_number'] ?? ''));
    if ($whatsapp === '' || strlen(preg_replace('/\D/', '', $whatsapp) ?? '') < 8) {
        sa_json(400, ['status' => 'error', 'message' => 'Valid whatsapp number is required']);
    }
    $uid = (int) $user['id'];
    $upd = $conn->prepare('UPDATE users SET sa_whatsapp = ? WHERE id = ?');
    $upd->bind_param('si', $whatsapp, $uid);
    if (!$upd->execute()) {
        sa_json(500, ['status' => 'error', 'message' => 'Failed to update WhatsApp']);
    }
    $upd->close();
    sa_json(200, ['status' => 'success', 'message' => 'WhatsApp updated', 'data' => [
        'user_id' => $uid,
        'whatsapp' => $whatsapp,
    ]]);
}

// ---- Salary balance ----
if ($action === 'super_admin_salary') {
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $uid = (int) $user['id'];
    sa_json(200, ['status' => 'success', 'data' => [
        'user_id' => $uid,
        'balance' => sa_center_salary_balance($conn, $uid),
        'currency' => 'USD',
        'withdraw_api' => 'withdrawal_system.php',
        'withdraw_action' => 'request_withdrawal_v2',
        'note' => 'Use super_admin_withdraw to move salary into diamond coins, then existing withdrawal_system.php to cash out.',
    ]]);
}

// ---- Salary history ----
if ($action === 'super_admin_salary_history') {
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $uid = (int) $user['id'];
    $country = trim((string) ($user['country'] ?? $scopeCountry));
    sa_center_upsert_current_month($conn, $uid, $country);

    $hist = $conn->prepare("
        SELECT period, status, bd_count, agency_count, team_salary
        FROM super_admin_salary_history
        WHERE user_id = ?
        ORDER BY period DESC
        LIMIT 24
    ");
    $hist->bind_param('i', $uid);
    $hist->execute();
    $res = $hist->get_result();
    $rows = [];
    $totalIncome = 0.0;
    while ($row = $res->fetch_assoc()) {
        $team = (float) $row['team_salary'];
        $totalIncome += $team;
        $statusRaw = strtolower((string) $row['status']);
        $rows[] = [
            'status' => $statusRaw === 'paid' ? 'Paid' : 'In Progress',
            'period' => (string) $row['period'],
            'bd_number' => (int) $row['bd_count'],
            'agency_number' => (int) $row['agency_count'],
            'team_salary' => $team,
        ];
    }
    $hist->close();

    $prevPeriod = date('Y-m', strtotime('first day of last month'));
    $previousIncome = 0.0;
    foreach ($rows as $row) {
        if ($row['period'] === $prevPeriod) {
            $previousIncome = (float) $row['team_salary'];
            break;
        }
    }

    sa_json(200, ['status' => 'success', 'data' => [
        'total_income' => $totalIncome,
        'previous_income' => $previousIncome,
        'history' => $rows,
    ]]);
}

// ---- Withdraw / Exchange salary → diamond coins ----
if ($action === 'super_admin_withdraw') {
    if ($method !== 'POST') sa_json(405, ['status' => 'error', 'message' => 'POST required']);
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $uid = (int) $user['id'];
    $mode = strtolower(trim((string) ($reqAll['mode'] ?? 'exchange')));
    $amount = (float) ($reqAll['amount'] ?? 0);

    $conn->begin_transaction();
    try {
        $w = $conn->prepare('SELECT balance FROM super_admin_salary_wallet WHERE user_id = ? FOR UPDATE');
        $w->bind_param('i', $uid);
        $w->execute();
        $balRow = $w->get_result()->fetch_assoc();
        $w->close();
        $balance = $balRow ? (float) $balRow['balance'] : 0.0;
        if ($amount <= 0) {
            $amount = $balance;
        }
        if ($amount <= 0 || $amount > $balance) {
            $conn->rollback();
            sa_json(400, ['status' => 'error', 'message' => 'Insufficient salary balance', 'data' => [
                'balance' => $balance,
                'requested' => $amount,
            ]]);
        }

        $ins = $conn->prepare('INSERT INTO super_admin_salary_wallet (user_id, balance) VALUES (?, 0) ON DUPLICATE KEY UPDATE balance = balance');
        $ins->bind_param('i', $uid);
        $ins->execute();
        $ins->close();

        $deduct = $conn->prepare('UPDATE super_admin_salary_wallet SET balance = balance - ? WHERE user_id = ? AND balance >= ?');
        $deduct->bind_param('did', $amount, $uid, $amount);
        $deduct->execute();
        if ($deduct->affected_rows < 1) {
            throw new Exception('Failed to deduct salary');
        }
        $deduct->close();

        $conn->query("INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES ({$uid}, 0, 0)");
        $credit = $conn->prepare('UPDATE user_coins SET diamond_coins = diamond_coins + ? WHERE user_id = ?');
        $credit->bind_param('di', $amount, $uid);
        $credit->execute();
        $credit->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        sa_json(500, ['status' => 'error', 'message' => $e->getMessage()]);
    }

    sa_json(200, ['status' => 'success', 'message' => 'Salary exchanged to diamond coins', 'data' => [
        'user_id' => $uid,
        'mode' => $mode,
        'exchanged' => $amount,
        'salary_balance' => sa_center_salary_balance($conn, $uid),
        'next_step' => [
            'api' => 'withdrawal_system.php',
            'action' => 'request_withdrawal_v2',
            'params' => ['user_id', 'bank_id', 'amount', 'user_account', 'account_holder_name'],
        ],
    ]]);
}

// ---- Invite / create BD under this Super Admin ----
if ($action === 'super_admin_invite_bd') {
    if ($method !== 'POST') sa_json(405, ['status' => 'error', 'message' => 'POST required']);
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $saId = (int) $user['id'];
    $saCountry = trim((string) ($user['country'] ?? ''));
    $targetRef = (int) ($reqAll['target_user_id'] ?? $reqAll['bd_user_id'] ?? $reqAll['invite_user_id'] ?? 0);
    if ($targetRef <= 0) {
        sa_json(400, ['status' => 'error', 'message' => 'target_user_id is required']);
    }
    $target = sa_center_load_user($conn, $targetRef);
    if (!$target) {
        sa_json(404, ['status' => 'error', 'message' => 'Target user not found']);
    }
    $targetId = (int) $target['id'];
    if ($targetId === $saId) {
        sa_json(400, ['status' => 'error', 'message' => 'Cannot invite yourself as BD']);
    }
    if ($saCountry !== '' && strcasecmp($saCountry, 'Global') !== 0) {
        if (strcasecmp(trim((string) $target['country']), $saCountry) !== 0) {
            sa_json(403, ['status' => 'error', 'message' => 'You can only invite BDs from your own country']);
        }
    }

    $chk = $conn->prepare('SELECT id FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1');
    $chk->bind_param('i', $targetId);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();
    if ($existing) {
        $bdId = (int) $existing['id'];
        $conn->query('UPDATE bd_developers SET invited_by_user_id = ' . $saId . ' WHERE id = ' . $bdId . ' AND (invited_by_user_id IS NULL OR invited_by_user_id = 0)');
        $assigned = flutter_staff_assign_role($conn, $saId, $targetId, 'bd', 'super_admin');
        if (empty($assigned['ok'])) {
            sa_json((int) ($assigned['http'] ?? 400), ['status' => 'error', 'message' => (string) ($assigned['message'] ?? 'Failed to invite BD')]);
        }
        if (!empty($assigned['already'])) {
            sa_json(200, ['status' => 'error', 'message' => (string) $assigned['message'], 'data' => [
                'bd_id' => $bdId,
                'user_id' => $targetId,
                'name' => (string) ($target['name'] ?: $target['username']),
                'uid' => (string) ($target['unique_user_id'] ?: $targetId),
                'already_bd' => true,
            ]]);
        }
        sa_json(200, ['status' => 'success', 'message' => 'BD invited successfully', 'data' => [
            'bd_id' => $bdId,
            'user_id' => $targetId,
            'name' => (string) ($target['name'] ?: $target['username']),
            'uid' => (string) ($target['unique_user_id'] ?: $targetId),
            'already_bd' => false,
        ]]);
    }

    $ins = $conn->prepare('INSERT INTO bd_developers (user_id, is_bd, invited_by_user_id) VALUES (?, 1, ?)');
    $ins->bind_param('ii', $targetId, $saId);
    if (!$ins->execute()) {
        sa_json(500, ['status' => 'error', 'message' => 'Failed to invite BD']);
    }
    $bdId = (int) $ins->insert_id;
    $ins->close();
    flutter_staff_assign_role($conn, $saId, $targetId, 'bd', 'super_admin');
    sa_json(200, ['status' => 'success', 'message' => 'BD invited successfully', 'data' => [
        'bd_id' => $bdId,
        'user_id' => $targetId,
        'name' => (string) ($target['name'] ?: $target['username']),
        'username' => (string) ($target['username'] ?? ''),
        'uid' => (string) ($target['unique_user_id'] ?: $targetId),
        'unique_user_id' => $target['unique_user_id'],
        'profile_url' => $target['profile_url'],
        'country' => $target['country'],
        'agency_count' => 0,
        'already_bd' => false,
    ]]);
}

// ---- BD list under this Super Admin ----
if ($action === 'super_admin_bds') {
    $user = sa_center_require_app_user($conn, $isAppActor, $appUser, $reqAll);
    $uid = (int) $user['id'];
    $country = trim((string) ($user['country'] ?? $scopeCountry));
    $bds = sa_center_list_bds($conn, $uid, $country);
    $counts = sa_center_bd_agency_counts($conn, $uid, $country);
    sa_json(200, ['status' => 'success', 'data' => [
        'bd_number' => $counts['bd_count'],
        'agency_number' => sa_own_super_admin_agency_count($conn, $uid),
        'bds' => $bds,
    ]]);
}

sa_json(400, ['status' => 'error', 'message' => 'Unknown action', 'available' => [
    'super_admin_stats', 'super_admin_users', 'agency_stats',
    'super_admin_ban', 'super_admin_unban', 'super_admin_banned_list',
    'super_admin_center', 'super_admin_whatsapp', 'super_admin_set_whatsapp',
    'super_admin_salary', 'super_admin_salary_history', 'super_admin_withdraw',
    'super_admin_invite_bd', 'super_admin_bds',
]]);
} catch (Throwable $e) {
    error_log('super_admin_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
