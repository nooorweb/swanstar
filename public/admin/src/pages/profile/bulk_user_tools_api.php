<?php
/**
 * Bulk wallet / diamond / VIP / user tools (Super Admin + country Super Admin).
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
if (ob_get_length()) {
    ob_end_clean();
} else {
    ob_end_clean();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function but_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

function but_ok(array $data = [], string $message = 'OK'): void
{
    echo json_encode(['status' => 'success', 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function but_can_access(): bool
{
    return admin_is_super_admin() || admin_is_country_super_admin();
}

if (!isset($_SESSION['user_id'])) {
    but_fail('Unauthorized', 401);
}
if (!but_can_access()) {
    but_fail('Only Super Admin can use this page', 403);
}

$raw = file_get_contents('php://input');
$json = [];
$trimmed = is_string($raw) ? ltrim($raw) : '';
if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $json);
$action = trim((string) ($req['action'] ?? ''));

function but_table_exists(mysqli $conn, string $table): bool
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $res = $conn->query("SHOW TABLES LIKE '{$table}'");
    return $res && $res->num_rows > 0;
}

function but_col_exists(mysqli $conn, string $table, string $col): bool
{
    static $cache = [];
    $key = $table . '.' . $col;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $col = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'");
    $cache[$key] = $res && $res->num_rows > 0;
    return $cache[$key];
}

/** @return int[] */
function but_protected_ids(mysqli $conn): array
{
    $ids = [];
    if (but_table_exists($conn, 'user_roles')) {
        $res = $conn->query('SELECT DISTINCT user_id FROM user_roles WHERE user_id IS NOT NULL');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ids[(int) $row['user_id']] = true;
            }
        }
    }
    return array_map('intval', array_keys($ids));
}

function but_locked_country(): ?string
{
    if (admin_is_super_admin()) {
        return null;
    }
    $c = trim(admin_get_country());
    if ($c === '' || strcasecmp($c, 'Global') === 0) {
        return null;
    }
    return $c;
}

function but_normalize_country($value): string
{
    return trim((string) $value);
}

/**
 * @return array{sql:string,types:string,params:array}
 */
function but_user_where(mysqli $conn, string $country, array $ids = []): array
{
    $locked = but_locked_country();
    if ($locked !== null) {
        $country = $locked;
    }

    $parts = ['1=1'];
    $types = '';
    $params = [];

    if ($country !== '' && strcasecmp($country, 'all') !== 0) {
        $parts[] = 'TRIM(u.country) = ?';
        $types .= 's';
        $params[] = $country;
    } elseif ($locked !== null) {
        $parts[] = 'TRIM(u.country) = ?';
        $types .= 's';
        $params[] = $locked;
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
        return $id > 0;
    })));
    if ($ids !== []) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $parts[] = "u.id IN ({$ph})";
        $types .= str_repeat('i', count($ids));
        $params = array_merge($params, $ids);
    }

    $protected = but_protected_ids($conn);
    if ($protected !== []) {
        $ph = implode(',', array_fill(0, count($protected), '?'));
        $parts[] = "u.id NOT IN ({$ph})";
        $types .= str_repeat('i', count($protected));
        $params = array_merge($params, $protected);
    }

    return ['sql' => implode(' AND ', $parts), 'types' => $types, 'params' => $params];
}

function but_bind(mysqli_stmt $stmt, string $types, array $params): void
{
    if ($types === '') {
        return;
    }
    $refs = [$types];
    foreach ($params as $i => $v) {
        $refs[] = $params[$i];
    }
    $bind = [];
    foreach ($refs as $k => $_) {
        $bind[$k] = &$refs[$k];
    }
    call_user_func_array([$stmt, 'bind_param'], $bind);
}

function but_log(mysqli $conn, string $action, array $payload): void
{
    if (!but_table_exists($conn, 'admin_logs')) {
        return;
    }
    $adminId = (int) ($_SESSION['user_id'] ?? 0);
    $stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value) VALUES (?, ?, NULL, NULL, ?)');
    if (!$stmt) {
        return;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $stmt->bind_param('iss', $adminId, $action, $json);
    $stmt->execute();
    $stmt->close();
}

function but_target_ids(mysqli $conn, string $whereSql, string $types, array $params, int $limit = 8000): array
{
    $sql = "SELECT u.id FROM users u WHERE {$whereSql} LIMIT " . (int) $limit;
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    but_bind($stmt, $types, $params);
    $stmt->execute();
    $res = $stmt->get_result();
    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['id'];
    }
    $stmt->close();
    return $ids;
}

if ($action === 'countries') {
    $locked = but_locked_country();
    $rows = [];
    if ($locked !== null) {
        $stmt = $conn->prepare('SELECT TRIM(country) AS country, COUNT(*) AS users FROM users WHERE TRIM(country) = ? GROUP BY TRIM(country)');
        $stmt->bind_param('s', $locked);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $rows[] = ['country' => $row['country'] ?: 'Unknown', 'users' => (int) $row['users']];
        }
        $stmt->close();
    } else {
        $res = $conn->query("SELECT COALESCE(NULLIF(TRIM(country), ''), 'Unknown') AS country, COUNT(*) AS users FROM users GROUP BY COALESCE(NULLIF(TRIM(country), ''), 'Unknown') ORDER BY users DESC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = ['country' => $row['country'], 'users' => (int) $row['users']];
            }
        }
    }
    but_ok(['countries' => $rows, 'locked_country' => $locked, 'is_god' => admin_is_super_admin()]);
}

if ($action === 'preview') {
    $country = but_normalize_country($req['country'] ?? 'all');
    $w = but_user_where($conn, $country);
    $sql = "
        SELECT
            COUNT(*) AS users,
            COALESCE(SUM(COALESCE(uc.gold_coins, u.gold_coins, 0)), 0) AS gold,
            COALESCE(SUM(COALESCE(uc.diamond_coins, u.diamond_coins, 0)), 0) AS diamonds,
            SUM(CASE WHEN COALESCE(u.vip_level, 0) > 0 THEN 1 ELSE 0 END) AS vip_users
        FROM users u
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE {$w['sql']}
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        but_fail('Preview query failed');
    }
    but_bind($stmt, $w['types'], $w['params']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    $activeVip = 0;
    if (but_table_exists($conn, 'user_vips')) {
        $vsql = "
            SELECT COUNT(DISTINCT uv.user_id) AS c
            FROM user_vips uv
            INNER JOIN users u ON u.id = uv.user_id
            WHERE uv.is_active = 1 AND {$w['sql']}
        ";
        $st = $conn->prepare($vsql);
        if ($st) {
            but_bind($st, $w['types'], $w['params']);
            $st->execute();
            $activeVip = (int) (($st->get_result()->fetch_assoc()['c'] ?? 0));
            $st->close();
        }
    }

    but_ok([
        'country' => $country,
        'users' => (int) ($row['users'] ?? 0),
        'gold' => (float) ($row['gold'] ?? 0),
        'diamonds' => (float) ($row['diamonds'] ?? 0),
        'vip_users' => (int) ($row['vip_users'] ?? 0),
        'active_vip' => $activeVip,
        'protected_skipped' => count(but_protected_ids($conn)),
    ]);
}

if ($action === 'datatable') {
    try {
    $country = but_normalize_country($req['country'] ?? 'all');
    $searchRaw = $req['search'] ?? '';
    if (is_array($searchRaw)) {
        $search = trim((string) ($searchRaw['value'] ?? ''));
    } else {
        $search = trim((string) $searchRaw);
    }
    $userIdQ = trim((string) ($req['user_id'] ?? ''));
    $nameQ = trim((string) ($req['name_q'] ?? ''));
    if ($nameQ !== '') {
        $search = $nameQ;
    }
    $start = max(0, (int) ($req['start'] ?? 0));
    $length = (int) ($req['length'] ?? 25);
    if ($length <= 0 || $length > 100) {
        $length = 25;
    }
    $draw = (int) ($req['draw'] ?? 1);

    $w = but_user_where($conn, $country);
    if ($userIdQ !== '') {
        if (ctype_digit($userIdQ)) {
            $uid = (int) $userIdQ;
            $w['sql'] .= ' AND (u.id = ? OR u.unique_user_id = ?)';
            $w['types'] .= 'ii';
            array_push($w['params'], $uid, $uid);
        } else {
            $w['sql'] .= ' AND (CAST(u.id AS CHAR) = ? OR CAST(u.unique_user_id AS CHAR) = ?)';
            $w['types'] .= 'ss';
            array_push($w['params'], $userIdQ, $userIdQ);
        }
    }
    if ($search !== '') {
        $w['sql'] .= ' AND (u.username LIKE ? OR u.name LIKE ? OR CAST(u.id AS CHAR) LIKE ? OR CAST(u.unique_user_id AS CHAR) LIKE ?)';
        $like = '%' . $search . '%';
        $w['types'] .= 'ssss';
        array_push($w['params'], $like, $like, $like, $like);
    }

    $countSql = "SELECT COUNT(*) AS c FROM users u WHERE {$w['sql']}";
    $cst = $conn->prepare($countSql);
    if (!$cst) {
        but_fail('Count query failed');
    }
    but_bind($cst, $w['types'], $w['params']);
    $cst->execute();
    $total = (int) ($cst->get_result()->fetch_assoc()['c'] ?? 0);
    $cst->close();

    $listSql = "
        SELECT u.id, u.unique_user_id, u.username, u.name, u.country, u.vip_level, u.svip_level,
               COALESCE(uc.gold_coins, u.gold_coins, 0) AS gold_coins,
               COALESCE(uc.diamond_coins, u.diamond_coins, 0) AS diamond_coins
        FROM users u
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE {$w['sql']}
        ORDER BY u.id DESC
        LIMIT ?, ?
    ";
    $w['types'] .= 'ii';
    $w['params'][] = $start;
    $w['params'][] = $length;
    $lst = $conn->prepare($listSql);
    if (!$lst) {
        but_fail('List query failed');
    }
    but_bind($lst, $w['types'], $w['params']);
    $lst->execute();
    $res = $lst->get_result();
    $data = [];
    while ($row = $res->fetch_assoc()) {
        $data[] = [
            'id' => (int) $row['id'],
            'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
            'username' => $row['username'] ?? '',
            'name' => $row['name'] ?? '',
            'country' => $row['country'] ?? '',
            'gold_coins' => (float) $row['gold_coins'],
            'diamond_coins' => (float) $row['diamond_coins'],
            'vip_level' => (int) ($row['vip_level'] ?? 0),
            'svip_level' => (int) ($row['svip_level'] ?? 0),
        ];
    }
    $lst->close();

    echo json_encode([
        'draw' => $draw,
        'recordsTotal' => $total,
        'recordsFiltered' => $total,
        'data' => $data,
        'status' => 'success',
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
    } catch (Throwable $e) {
        but_fail('Table query failed: ' . $e->getMessage(), 500);
    }
}

function but_id_list(array $ids): string
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
        return $id > 0;
    })));
    return implode(',', $ids);
}

function but_exec(mysqli $conn, string $sql): int
{
    if (!$conn->query($sql)) {
        throw new RuntimeException($conn->error ?: $sql);
    }
    return (int) $conn->affected_rows;
}

if ($action === 'apply') {
    @set_time_limit(180);
    $country = but_normalize_country($req['country'] ?? 'all');
    $ops = $req['ops'] ?? [];
    if (is_string($ops)) {
        $ops = preg_split('/[,\s]+/', $ops, -1, PREG_SPLIT_NO_EMPTY);
    }
    if (!is_array($ops)) {
        $ops = [];
    }
    $ops = array_values(array_intersect($ops, ['wallet', 'diamonds', 'vip', 'delete']));
    if ($ops === []) {
        but_fail('Select wallet, diamonds, VIP, or delete');
    }

    $ids = $req['user_ids'] ?? $req['user_id'] ?? [];
    if (is_string($ids) || is_numeric($ids)) {
        $ids = preg_split('/[,\s]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY);
    }
    if (!is_array($ids)) {
        $ids = [];
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
        return $id > 0;
    })));

    $confirm = strtoupper(trim((string) ($req['confirm'] ?? '')));
    $isAll = ($country === '' || strcasecmp($country, 'all') === 0) && $ids === [];
    if (in_array('delete', $ops, true)) {
        if ($isAll) {
            but_fail('All-country delete is blocked. Select a country, or delete selected users only.');
        }
        if ($confirm !== 'DELETE') {
            but_fail('Confirm delete failed');
        }
    } else {
        if ($confirm !== 'RESET') {
            but_fail('Confirm reset failed');
        }
    }

    $w = but_user_where($conn, $country, $ids);
    $targetIds = but_target_ids($conn, $w['sql'], $w['types'], $w['params'], 20000);
    if ($targetIds === []) {
        but_ok(['affected' => 0, 'ops' => $ops], 'No users found to update');
    }

    $notes = [];
    $changed = 0;
    try {
        foreach (array_chunk($targetIds, 500) as $chunk) {
            $in = but_id_list($chunk);
            if ($in === '') {
                continue;
            }
            if (in_array('wallet', $ops, true) || in_array('delete', $ops, true)) {
                if (but_table_exists($conn, 'user_coins') && but_col_exists($conn, 'user_coins', 'gold_coins')) {
                    $changed += but_exec($conn, "UPDATE user_coins SET gold_coins = 0 WHERE user_id IN ({$in})");
                }
                $sets = [];
                if (but_col_exists($conn, 'users', 'gold_coins')) {
                    $sets[] = 'gold_coins = 0';
                }
                if (but_col_exists($conn, 'users', 'gold')) {
                    $sets[] = 'gold = 0';
                }
                if (but_col_exists($conn, 'users', 'available_coins')) {
                    $sets[] = 'available_coins = 0';
                }
                if ($sets) {
                    $changed += but_exec($conn, 'UPDATE users SET ' . implode(', ', $sets) . " WHERE id IN ({$in})");
                }
            }
            if (in_array('diamonds', $ops, true) || in_array('delete', $ops, true)) {
                if (but_table_exists($conn, 'user_coins') && but_col_exists($conn, 'user_coins', 'diamond_coins')) {
                    $changed += but_exec($conn, "UPDATE user_coins SET diamond_coins = 0 WHERE user_id IN ({$in})");
                }
                if (but_col_exists($conn, 'users', 'diamond_coins')) {
                    $changed += but_exec($conn, "UPDATE users SET diamond_coins = 0 WHERE id IN ({$in})");
                }
            }
            if (in_array('vip', $ops, true) || in_array('delete', $ops, true)) {
                if (but_table_exists($conn, 'user_vips')) {
                    $sql = 'UPDATE user_vips SET is_active = 0';
                    if (but_col_exists($conn, 'user_vips', 'expires_at')) {
                        $sql .= ', expires_at = NOW()';
                    }
                    $changed += but_exec($conn, $sql . " WHERE user_id IN ({$in})");
                }
                if (but_col_exists($conn, 'users', 'vip_level')) {
                    $changed += but_exec($conn, "UPDATE users SET vip_level = 0 WHERE id IN ({$in})");
                }
            }
            if (in_array('delete', $ops, true)) {
                $conn->query('SET FOREIGN_KEY_CHECKS=0');
                if (but_table_exists($conn, 'user_coins')) {
                    but_exec($conn, "DELETE FROM user_coins WHERE user_id IN ({$in})");
                }
                if (but_table_exists($conn, 'device_accounts')) {
                    but_exec($conn, "DELETE FROM device_accounts WHERE user_id IN ({$in})");
                }
                $changed += but_exec($conn, "DELETE FROM users WHERE id IN ({$in})");
                $conn->query('SET FOREIGN_KEY_CHECKS=1');
            }
        }
    } catch (Throwable $e) {
        @$conn->query('SET FOREIGN_KEY_CHECKS=1');
        but_fail('DB error: ' . $e->getMessage(), 500);
    }

    $count = count($targetIds);
    $notes[] = implode(',', $ops);
    but_ok([
        'affected' => $count,
        'ops' => $ops,
        'country' => $country,
        'sql_rows' => $changed,
    ], 'Database updated. Users: ' . $count . ' | action: ' . implode(', ', $ops));
}

but_fail('Invalid action');
