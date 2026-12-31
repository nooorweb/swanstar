<?php
/**
 * App Administrator — Super Admin (and staff) country overview + PDF data.
 */
$asoLibOnly = defined('ASO_LIB_ONLY') && ASO_LIB_ONLY;

if (!$asoLibOnly) {
    ob_start();
}
include_once __DIR__ . '/../../config.php';
if (!$asoLibOnly) {
    include_once __DIR__ . '/../../function.php';
}
require_once __DIR__ . '/../../../../flutter_staff_helper.php';
require_once __DIR__ . '/../../../../agency_country_helper.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
if (!$asoLibOnly) {
    if (ob_get_length()) {
        ob_end_clean();
    } else {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function aso_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

function aso_ok(array $data = [], string $message = 'OK'): void
{
    echo json_encode(['status' => 'success', 'message' => $message] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!$asoLibOnly) {
    if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
        aso_fail('Unauthorized', 401);
    }
}

function aso_staff_bucket(string $roleName): string
{
    $n = flutter_staff_normalize_role($roleName);
    if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
        return 'super_admin';
    }
    if ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
        return 'assistant_manager';
    }
    if ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
        return 'bd';
    }
    if (
        $n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
        || $n === 'countryhead' || $n === 'countryheadmanager'
    ) {
        return 'admin';
    }
    return '';
}

function aso_country_is_all(?string $country): bool
{
    $c = trim((string) $country);
    return $c === '' || strcasecmp($c, 'Global') === 0 || strcasecmp($c, 'all') === 0;
}

/**
 * Current calendar month (Asia/Karachi), same window as Agency Country Salary.
 * Lifetime gift history is not included.
 *
 * @return array{label:string,ym:string,this_start:string,this_end:string}
 */
function aso_current_month_period(): array
{
    $bounds = agency_month_bounds_utc('Asia/Karachi');
    return [
        'label' => (string) ($bounds['label'] ?? ''),
        'ym' => (string) ($bounds['ym'] ?? ''),
        'this_start' => (string) ($bounds['this_start'] ?? ''),
        'this_end' => (string) ($bounds['this_end'] ?? ''),
    ];
}

/** @return array<string, string> */
function aso_period_fields(): array
{
    $period = aso_current_month_period();
    return [
        'period_label' => $period['label'],
        'period_ym' => $period['ym'],
        'period_start' => $period['this_start'],
        'period_end' => $period['this_end'],
    ];
}

/**
 * This-month diamonds, same query the mobile app center sums
 * (flutter_staff_agency_month_stats → agency_month_stats_batch).
 *
 * @return array<int, float>
 */
function aso_agency_diamonds_batch(mysqli $conn, array $agencyIds): array
{
    $out = [];
    $ids = [];
    foreach ($agencyIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
            $out[$id] = 0.0;
        }
    }
    $ids = array_values($ids);
    if ($ids === []) {
        return $out;
    }
    $month = agency_month_stats_batch($conn, $ids, 'Asia/Karachi');
    foreach ($ids as $aid) {
        $out[$aid] = (float) ($month[$aid]['this_month_agency_diamonds'] ?? 0);
    }
    return $out;
}

function aso_work_role_key(string $roleName, string $bucket): string
{
    if ($bucket !== '') {
        return $bucket;
    }
    $n = flutter_staff_normalize_role($roleName);
    if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
        return 'manager';
    }
    return '';
}

/** @param list<array> $agencies @return array<int, array> */
function aso_index_agencies(array $agencies): array
{
    $byId = [];
    foreach ($agencies as $ag) {
        $byId[(int) ($ag['id'] ?? 0)] = $ag;
    }
    unset($byId[0]);
    return $byId;
}

/**
 * Agencies whose diamonds the mobile app shows for this staff hat.
 * Manager = all staff-created agencies in that country. Every other role = agencies that person created under that hat.
 *
 * @param array<int, array> $byId
 * @return list<array>
 */
function aso_app_agencies_for_staff(mysqli $conn, array $byId, int $userId, string $roleKey, string $country): array
{
    if ($roleKey === 'manager') {
        $ids = flutter_staff_country_created_agency_ids($conn, $country);
    } elseif ($userId > 0 && $roleKey !== '') {
        $ids = flutter_staff_tree_agency_ids($conn, $userId, $roleKey);
    } else {
        $ids = [];
    }
    $out = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

function aso_format_person(array $row, string $bucket): array
{
    return [
        'id' => (int) ($row['id'] ?? 0),
        'user_id' => (int) ($row['id'] ?? 0),
        'username' => $row['username'] ?? null,
        'name' => $row['name'] ?? null,
        'unique_user_id' => $row['unique_user_id'] ?? null,
        'country' => $row['country'] ?? null,
        'profile_url' => $row['profile_url'] ?? null,
        'role_key' => $bucket,
        'role_name' => $row['role_name'] ?? $bucket,
        'assigned_by' => (int) ($row['assigned_by'] ?? 0),
        'assigned_by_name' => $row['assigned_by_name'] ?? $row['assigned_by_username'] ?? null,
    ];
}

function aso_country_key(?string $country): string
{
    $c = trim((string) $country);
    return $c === '' ? 'global' : strtolower($c);
}

/** @return array<string, array{admin:array,assistant_manager:array,bd:array,super_admin:array}> */
function aso_staff_grouped_by_country(mysqli $conn): array
{
    $out = [];
    $sql = '
        SELECT u.id, u.username, u.name, u.unique_user_id, u.country, u.profile_url, r.name AS role_name,
               ur.assigned_by, a_u.username AS assigned_by_username, a_u.name AS assigned_by_name
        FROM user_roles ur
        INNER JOIN users u ON u.id = ur.user_id
        INNER JOIN roles r ON r.id = ur.role_id
        LEFT JOIN users a_u ON ur.assigned_by = a_u.id
    ';
    $res = $conn->query($sql);
    $seen = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $bucket = aso_staff_bucket((string) ($row['role_name'] ?? ''));
        if ($bucket === '') {
            continue;
        }
        $ck = aso_country_key($row['country'] ?? '');
        $uid = (int) $row['id'];
        $sk = $ck . ':' . $bucket . ':' . $uid;
        if (isset($seen[$sk])) {
            continue;
        }
        $seen[$sk] = true;
        if (!isset($out[$ck])) {
            $out[$ck] = ['admin' => [], 'assistant_manager' => [], 'bd' => [], 'super_admin' => []];
        }
        $out[$ck][$bucket][] = aso_format_person($row, $bucket);
    }
    return $out;
}

function aso_under_for_user(array $countryStaff, int $excludeUserId): array
{
    $under = [];
    $buckets = ['admin' => [], 'assistant_manager' => [], 'bd' => []];
    foreach (['admin', 'assistant_manager', 'bd'] as $k) {
        foreach ($countryStaff[$k] ?? [] as $p) {
            if ((int) $p['id'] === $excludeUserId) {
                continue;
            }
            $buckets[$k][] = $p;
            $under[] = $p;
        }
    }
    return [
        'counts' => [
            'admin' => count($buckets['admin']),
            'assistant_manager' => count($buckets['assistant_manager']),
            'bd' => count($buckets['bd']),
            'total' => count($under),
        ],
        'admin' => $buckets['admin'],
        'assistant_manager' => $buckets['assistant_manager'],
        'bd' => $buckets['bd'],
        'people' => $under,
    ];
}

function aso_role_label(string $key): string
{
    $map = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'assistant_manager' => 'Assistant Manager',
        'bd' => 'BD',
    ];
    return $map[$key] ?? $key;
}

function aso_load_all_agencies(mysqli $conn): array
{
    $agencies = [];
    $hasCreator = false;
    $col = @$conn->query("SHOW COLUMNS FROM agencies LIKE 'created_by_admin_id'");
    if ($col && $col->num_rows > 0) {
        $hasCreator = true;
    }
    $creatorSql = $hasCreator ? 'a.created_by_admin_id' : '0';
    $sql = "
        SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id, a.created_at,
               {$creatorSql} AS created_by_admin_id,
               u.username AS owner_username, u.name AS owner_name, u.unique_user_id AS owner_unique_id,
               (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
        FROM agencies a
        LEFT JOIN users u ON u.id = a.user_id
        ORDER BY a.id DESC
    ";
    $res = $conn->query($sql);
    $ids = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $aid = (int) $row['id'];
        $ids[] = $aid;
        $agencies[] = [
            'id' => $aid,
            'agency_name' => $row['agency_name'] ?? '',
            'agency_code' => $row['agency_code'] ?? '',
            'country' => $row['country'] ?? '',
            'owner_id' => (int) ($row['user_id'] ?? 0),
            'owner_username' => $row['owner_username'] ?? null,
            'owner_name' => $row['owner_name'] ?? null,
            'owner_unique_id' => $row['owner_unique_id'] ?? null,
            'created_by_admin_id' => (int) ($row['created_by_admin_id'] ?? 0),
            'created_by_name' => '',
            'created_by_role' => '',
            'member_count' => (int) ($row['member_count'] ?? 0),
            'total_diamond_coins' => 0.0,
            'created_at' => $row['created_at'] ?? null,
        ];
    }
    $diamonds = aso_agency_diamonds_batch($conn, $ids);
    $period = aso_current_month_period();
    foreach ($agencies as &$ag) {
        $ag['total_diamond_coins'] = $diamonds[$ag['id']] ?? 0.0;
        $ag['period_label'] = $period['label'];
        $ag['period_ym'] = $period['ym'];
    }
    unset($ag);
    return $agencies;
}

function aso_agencies_for_country(array $allAgencies, ?string $country): array
{
    if (aso_country_is_all($country)) {
        return $allAgencies;
    }
    $want = aso_country_key($country);
    $out = [];
    foreach ($allAgencies as $ag) {
        if (aso_country_key($ag['country'] ?? '') === $want) {
            $out[] = $ag;
        }
    }
    return $out;
}

function aso_agency_sum(array $agencies): array
{
    $total = 0.0;
    foreach ($agencies as $ag) {
        $total += (float) ($ag['total_diamond_coins'] ?? 0);
    }
    return ['agency_count' => count($agencies), 'total_diamonds' => $total];
}

function aso_table_exists(mysqli $conn, string $table): bool
{
    $t = $conn->real_escape_string($table);
    $res = @$conn->query("SHOW TABLES LIKE '{$t}'");
    return $res && $res->num_rows > 0;
}

function aso_list_countries(mysqli $conn): array
{
    $names = [];
    $sql = '
        SELECT DISTINCT TRIM(u.country) AS country
        FROM user_roles ur
        INNER JOIN users u ON u.id = ur.user_id
        WHERE u.country IS NOT NULL AND TRIM(u.country) <> ""
    ';
    $res = $conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $c = trim((string) ($row['country'] ?? ''));
        if ($c !== '' && strcasecmp($c, 'Global') !== 0) {
            $names[$c] = $c;
        }
    }
    $res = $conn->query('SELECT DISTINCT TRIM(country) AS country FROM agencies WHERE country IS NOT NULL AND TRIM(country) <> ""');
    while ($res && ($row = $res->fetch_assoc())) {
        $c = trim((string) ($row['country'] ?? ''));
        if ($c !== '' && strcasecmp($c, 'Global') !== 0 && strcasecmp($c, 'all') !== 0) {
            $names[$c] = $c;
        }
    }
    $list = array_values($names);
    natcasesort($list);
    return array_values($list);
}

function aso_staff_map_from_lists(array $lists): array
{
    $map = [];
    foreach ($lists as $bucket => $rows) {
        foreach ($rows as $p) {
            $id = (int) ($p['id'] ?? 0);
            if ($id > 0) {
                $p['role_key'] = $p['role_key'] ?? $bucket;
                $map[$id] = $p;
            }
        }
    }
    return $map;
}

function aso_agency_is_unassigned(array $ag): bool
{
    $cid = (int) ($ag['created_by_admin_id'] ?? 0);
    if ($cid <= 0) {
        return true;
    }
    $role = strtolower(trim((string) ($ag['created_by_role'] ?? '')));
    return $role === '' || $role === 'owner' || $role === 'unassigned';
}

function aso_agency_is_bd_under(array $ag, array $bdUserIds = []): bool
{
    $role = strtolower(trim((string) ($ag['created_by_role'] ?? '')));
    if ($role === 'bd' || strpos($role, 'bd') === 0) {
        return true;
    }
    $cid = (int) ($ag['created_by_admin_id'] ?? 0);
    return $cid > 0 && isset($bdUserIds[$cid]);
}

/** BD click: all BD agencies + agencies under nobody. */
function aso_filter_bd_and_unassigned(array $agencies, array $bdUserIds = []): array
{
    $out = [];
    foreach ($agencies as $ag) {
        if (aso_agency_is_unassigned($ag) || aso_agency_is_bd_under($ag, $bdUserIds)) {
            $out[] = $ag;
        }
    }
    return $out;
}

function aso_annotate_agency_creators(array $agencies, array $staffById): array
{
    $roleLabels = [
        'manager' => 'Manager',
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'assistant_manager' => 'Assistant Manager',
        'bd' => 'BD',
    ];
    $creators = [];
    foreach ($agencies as &$ag) {
        $cid = (int) ($ag['created_by_admin_id'] ?? 0);
        if ($cid > 0 && isset($staffById[$cid])) {
            $who = $staffById[$cid];
            $ag['created_by_name'] = (string) ($who['username'] ?? $who['name'] ?? $cid);
            $ag['created_by_role'] = $roleLabels[$who['role_key'] ?? ''] ?? (string) ($who['role_name'] ?? '');
            // Only add to creators summary if they are a known staff member in this scope
            if (!isset($creators[$cid])) {
                $creators[$cid] = [
                    'id'           => $cid,
                    'name'         => $ag['created_by_name'],
                    'role'         => $ag['created_by_role'],
                    'agency_count' => 0,
                    'total_diamonds' => 0.0,
                ];
            }
            $creators[$cid]['agency_count']++;
            $creators[$cid]['total_diamonds'] += (float) ($ag['total_diamond_coins'] ?? 0);
        } elseif ($cid > 0) {
            $ag['created_by_name'] = 'User #' . $cid;
            $ag['created_by_role'] = '';
            // Do NOT add to creators summary — not a known/matching-country staff member
        } else {
            $ag['created_by_name'] = $ag['owner_username'] ?: ($ag['owner_name'] ?: '—');
            $ag['created_by_role'] = 'owner';
        }
    }
    unset($ag);
    usort($creators, static function ($a, $b) {
        return ($b['agency_count'] <=> $a['agency_count']);
    });
    return ['agencies' => $agencies, 'creators' => array_values($creators)];
}


function aso_country_staff_block(array $grouped, ?string $country): array
{
    $empty = ['super_admin' => [], 'admin' => [], 'assistant_manager' => [], 'bd' => []];
    if (aso_country_is_all($country)) {
        foreach ($grouped as $part) {
            foreach ($empty as $bk => $_) {
                $empty[$bk] = array_merge($empty[$bk], $part[$bk] ?? []);
            }
        }
        return $empty;
    }
    return $grouped[aso_country_key($country)] ?? $empty;
}

function aso_build_country_report(mysqli $conn, string $country): array
{
    $grouped = aso_staff_grouped_by_country($conn);
    $lists = aso_country_staff_block($grouped, $country);
    $allAgencies = aso_load_all_agencies($conn);
    $ags = aso_agencies_for_country($allAgencies, $country);
    $staffById = aso_staff_map_from_lists($lists);
    $ann = aso_annotate_agency_creators($ags, $staffById);
    $ags = $ann['agencies'];
    $sum = aso_agency_sum($ags);
    $label = aso_country_is_all($country) ? 'All countries' : $country;
    return [
        'mode' => 'country',
        'country' => $label,
        'role' => [
            'id' => 0,
            'name' => $label . ' — staff + agencies',
            'role_key' => 'country',
        ],
        'people' => array_merge($lists['super_admin'], $lists['admin'], $lists['assistant_manager'], $lists['bd']),
        'agencies' => $ags,
        'staff_lists' => $lists,
        'working_people' => array_merge($lists['admin'], $lists['assistant_manager'], $lists['bd']),
        'staff_counts' => [
            'super_admin' => count($lists['super_admin']),
            'admin' => count($lists['admin']),
            'assistant_manager' => count($lists['assistant_manager']),
            'bd' => count($lists['bd']),
        ],
        'creators' => $ann['creators'],
        'totals' => [
            'people' => count($lists['super_admin']) + count($lists['admin']) + count($lists['assistant_manager']) + count($lists['bd']),
            'super_admin' => count($lists['super_admin']),
            'admin' => count($lists['admin']),
            'assistant_manager' => count($lists['assistant_manager']),
            'bd' => count($lists['bd']),
            'agency_count' => $sum['agency_count'],
            'total_diamonds' => $sum['total_diamonds'],
        ],
        'generated_at' => date('Y-m-d H:i:s'),
    ] + aso_period_fields();
}

function aso_build_am_work_report(mysqli $conn, array $staff, int $roleId, string $roleName): array
{
    $userId = (int) ($staff['id'] ?? 0);
    $country = trim((string) ($staff['country'] ?? ''));
    $allAgencies = aso_load_all_agencies($conn);
    $mine = aso_app_agencies_for_staff(
        $conn,
        aso_index_agencies($allAgencies),
        $userId,
        'assistant_manager',
        $country
    );
    $ann = aso_annotate_agency_creators($mine, [
        $userId => [
            'id' => $userId,
            'username' => $staff['username'] ?? null,
            'name' => $staff['name'] ?? null,
            'role_key' => 'assistant_manager',
            'role_name' => $roleName,
        ],
    ]);
    $mine = $ann['agencies'];
    $sum = aso_agency_sum($mine);

    $uidChanges = [];
    if (aso_table_exists($conn, 'unique_id_change_history')) {
        $st = $conn->prepare('
            SELECT h.id, h.user_id, h.old_unique_id, h.new_unique_id, h.created_at,
                   u.username, u.unique_user_id
            FROM unique_id_change_history h
            LEFT JOIN users u ON u.id = h.user_id
            WHERE h.changed_by_admin_id = ?
            ORDER BY h.id DESC
            LIMIT 400
        ');
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $r = $st->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $uidChanges[] = $row;
            }
            $st->close();
        }
    }
    if ($uidChanges === [] && aso_table_exists($conn, 'admin_logs')) {
        $st = $conn->prepare("
            SELECT al.target_user_id AS user_id, al.old_value AS old_unique_id, al.new_value AS new_unique_id,
                   al.created_at, u.username, u.unique_user_id
            FROM admin_logs al
            LEFT JOIN users u ON u.id = al.target_user_id
            WHERE al.admin_id = ? AND al.action IN ('change_user_id','restore_user_id')
            ORDER BY al.id DESC
            LIMIT 400
        ");
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $r = $st->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $uidChanges[] = $row;
            }
            $st->close();
        }
    }

    $mallSends = [];
    if (aso_table_exists($conn, 'mall_send_history')) {
        $st = $conn->prepare('
            SELECT h.id, h.user_id, h.item_id, h.days, h.source_type, h.created_at,
                   u.username, u.unique_user_id, mi.name AS item_name
            FROM mall_send_history h
            LEFT JOIN users u ON u.id = h.user_id
            LEFT JOIN mall_items mi ON mi.id = h.item_id
            WHERE h.sent_by_admin_id = ? AND h.deleted_at IS NULL
            ORDER BY h.id DESC
            LIMIT 400
        ');
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $r = $st->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $mallSends[] = $row;
            }
            $st->close();
        }
    }

    $deletions = [];
    if (aso_table_exists($conn, 'account_deletions')) {
        $st = $conn->prepare('
            SELECT id, user_id, user_name, user_email, deletion_reason, deleted_at AS created_at
            FROM account_deletions
            WHERE deleted_by = ?
            ORDER BY id DESC
            LIMIT 200
        ');
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $r = $st->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $deletions[] = $row;
            }
            $st->close();
        }
    }

    $otherLogs = [];
    if (aso_table_exists($conn, 'admin_logs')) {
        $st = $conn->prepare("
            SELECT action, target_user_id, old_value, new_value, created_at
            FROM admin_logs
            WHERE admin_id = ?
              AND action NOT IN ('change_user_id','restore_user_id')
            ORDER BY id DESC
            LIMIT 200
        ");
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $r = $st->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $otherLogs[] = $row;
            }
            $st->close();
        }
    }

    $display = ($staff['username'] ?? $staff['name'] ?? ('User #' . $userId));
    return [
        'mode' => 'am_work',
        'country' => $country !== '' ? $country : 'Global',
        'role' => [
            'id' => $roleId,
            'name' => $display . ' — Assistant Manager work history',
            'role_key' => 'assistant_manager',
        ],
        'staff' => [
            'id' => $userId,
            'username' => $staff['username'] ?? null,
            'name' => $staff['name'] ?? null,
            'unique_user_id' => $staff['unique_user_id'] ?? null,
            'country' => $country !== '' ? $country : 'Global',
            'profile_url' => $staff['profile_url'] ?? null,
        ],
        'people' => [],
        'agencies' => $mine,
        'staff_lists' => [
            'super_admin' => [],
            'admin' => [],
            'assistant_manager' => [],
            'bd' => [],
        ],
        'creators' => $ann['creators'],
        'work_history' => [
            'unique_id_changes' => $uidChanges,
            'mall_sends' => $mallSends,
            'account_deletions' => $deletions,
            'other_actions' => $otherLogs,
        ],
        'totals' => [
            'agency_count' => $sum['agency_count'],
            'total_diamonds' => $sum['total_diamonds'],
            'unique_id_changes' => count($uidChanges),
            'mall_sends' => count($mallSends),
            'account_deletions' => count($deletions),
            'other_actions' => count($otherLogs),
            'admin' => 0,
            'assistant_manager' => 0,
            'bd' => 0,
        ],
        'generated_at' => date('Y-m-d H:i:s'),
    ] + aso_period_fields();
}

function aso_build_role_report(mysqli $conn, int $roleId, ?string $countryFilter = null): array
{
    $roleRes = $conn->query('SELECT id, name FROM roles WHERE id = ' . $roleId . ' LIMIT 1');
    $roleRow = $roleRes ? $roleRes->fetch_assoc() : null;
    if (!$roleRow) {
        return ['error' => 'Role not found'];
    }
    $roleName = (string) ($roleRow['name'] ?? '');
    $roleBucket = aso_staff_bucket($roleName);

    $users = [];
    $st = $conn->prepare('
        SELECT u.id, u.username, u.name, u.unique_user_id, u.country, u.profile_url,
               ur.assigned_by, a_u.username AS assigned_by_username, a_u.name AS assigned_by_name
        FROM user_roles ur
        INNER JOIN users u ON u.id = ur.user_id
        LEFT JOIN users a_u ON ur.assigned_by = a_u.id
        WHERE ur.role_id = ?
        ORDER BY ur.id DESC
        LIMIT 500
    ');
    $st->bind_param('i', $roleId);
    $st->execute();
    $ur = $st->get_result();
    while ($ur && ($row = $ur->fetch_assoc())) {
        $users[] = $row;
    }
    $st->close();

    if ($countryFilter !== null && $countryFilter !== '' && !aso_country_is_all($countryFilter)) {
        $want = aso_country_key($countryFilter);
        $users = array_values(array_filter($users, static function ($row) use ($want) {
            return aso_country_key($row['country'] ?? '') === $want;
        }));
    }

    $staffByCountry = aso_staff_grouped_by_country($conn);
    $allAgencies = aso_load_all_agencies($conn);
    $agenciesById = aso_index_agencies($allAgencies);
    $workRole = aso_work_role_key($roleName, $roleBucket);
    $people = [];
    $uniqueAgency = [];
    $uniqueStaff = [];
    foreach ($users as $row) {
        $uid = (int) $row['id'];
        $country = trim((string) ($row['country'] ?? ''));
        $ck = aso_country_key($country);
        $countryStaff = $staffByCountry[$ck] ?? ['admin' => [], 'assistant_manager' => [], 'bd' => [], 'super_admin' => []];
        if (aso_country_is_all($country)) {
            $merged = ['admin' => [], 'assistant_manager' => [], 'bd' => [], 'super_admin' => []];
            foreach ($staffByCountry as $block) {
                foreach ($merged as $bk => $_) {
                    $merged[$bk] = array_merge($merged[$bk], $block[$bk] ?? []);
                }
            }
            $countryStaff = $merged;
        }
        $under = aso_under_for_user($countryStaff, $uid);
        $ags = aso_app_agencies_for_staff($conn, $agenciesById, $uid, $workRole, $country);
        $sum = aso_agency_sum($ags);
        foreach ($ags as $ag) {
            $uniqueAgency[(int) $ag['id']] = $ag;
        }
        foreach ($under['people'] as $p) {
            $uniqueStaff[(int) $p['id']] = $p;
        }
        $people[] = [
            'id' => $uid,
            'user_id' => $uid,
            'username' => $row['username'] ?? null,
            'name' => $row['name'] ?? null,
            'unique_user_id' => $row['unique_user_id'] ?? null,
            'country' => $country !== '' ? $country : 'Global',
            'profile_url' => $row['profile_url'] ?? null,
            'assigned_by' => (int) ($row['assigned_by'] ?? 0),
            'assigned_by_name' => $row['assigned_by_name'] ?? $row['assigned_by_username'] ?? null,
            'staff_working' => (int) $under['counts']['total'],
            'staff_admin' => (int) $under['counts']['admin'],
            'staff_am' => (int) $under['counts']['assistant_manager'],
            'staff_bd' => (int) $under['counts']['bd'],
            'agency_count' => $sum['agency_count'],
            'total_diamonds' => $sum['total_diamonds'],
            'working_under' => $under,
            'agencies' => $ags,
        ];
    }
    $roleAgencies = array_values($uniqueAgency);

    $staffById = [];
    foreach ($uniqueStaff as $p) {
        $staffById[(int) $p['id']] = $p;
    }
    foreach ($people as $p) {
        $pid = (int) $p['id'];
        if (!isset($staffById[$pid])) {
            $staffById[$pid] = [
                'id' => $pid,
                'username' => $p['username'] ?? null,
                'name' => $p['name'] ?? null,
                'unique_user_id' => $p['unique_user_id'] ?? null,
                'country' => $p['country'] ?? null,
                'role_key' => $roleBucket,
                'role_name' => $roleName,
            ];
        }
    }

    $roleLabels = [
        'admin' => 'Admin',
        'assistant_manager' => 'Assistant Manager',
        'bd' => 'BD',
        'super_admin' => 'Super Admin',
    ];
    $staffCounts = [
        'super_admin' => 0,
        'admin' => 0,
        'assistant_manager' => 0,
        'bd' => 0,
    ];
    foreach ($staffById as $p) {
        $k = (string) ($p['role_key'] ?? '');
        if (isset($staffCounts[$k])) {
            $staffCounts[$k]++;
        }
    }
    if ($roleBucket !== '' && isset($staffCounts[$roleBucket])) {
        $staffCounts[$roleBucket] = max($staffCounts[$roleBucket], count($people));
    }

    $creators = [];
    foreach ($roleAgencies as &$ag) {
        $cid = (int) ($ag['created_by_admin_id'] ?? 0);
        if ($cid > 0 && isset($staffById[$cid])) {
            $who = $staffById[$cid];
            $ag['created_by_name'] = (string) ($who['username'] ?? $who['name'] ?? $cid);
            $ag['created_by_role'] = $roleLabels[$who['role_key'] ?? ''] ?? (string) ($who['role_name'] ?? '');
            // Only add to creators summary if they are a known staff member in this role's scope
            if (!isset($creators[$cid])) {
                $creators[$cid] = [
                    'id'             => $cid,
                    'name'           => $ag['created_by_name'],
                    'role'           => $ag['created_by_role'],
                    'agency_count'   => 0,
                    'total_diamonds' => 0.0,
                ];
            }
            $creators[$cid]['agency_count']++;
            $creators[$cid]['total_diamonds'] += (float) ($ag['total_diamond_coins'] ?? 0);
        } elseif ($cid > 0) {
            $ag['created_by_name'] = 'User #' . $cid;
            $ag['created_by_role'] = '';
            // Do NOT add to creators summary — not a known staff member in this scope
        } else {
            $ag['created_by_name'] = $ag['owner_username'] ?: ($ag['owner_name'] ?: '—');
            $ag['created_by_role'] = 'owner';
        }
    }
    unset($ag);
    usort($creators, static function ($a, $b) {
        return ($b['agency_count'] <=> $a['agency_count']);
    });

    $roleSum = aso_agency_sum($roleAgencies);
    $staffLists = [
        'super_admin' => $roleBucket === 'super_admin' ? $people : [],
        'admin' => $roleBucket === 'admin' ? $people : [],
        'assistant_manager' => $roleBucket === 'assistant_manager' ? $people : [],
        'bd' => $roleBucket === 'bd' ? $people : [],
    ];
    if ($countryFilter !== null && $countryFilter !== '' && !aso_country_is_all($countryFilter)) {
        $staffLists = aso_country_staff_block($staffByCountry, $countryFilter);
    }
    return [
        'mode' => 'role',
        'country' => ($countryFilter && !aso_country_is_all($countryFilter)) ? $countryFilter : 'All',
        'role' => [
            'id' => (int) $roleRow['id'],
            'name' => $roleName,
            'role_key' => $roleBucket,
        ],
        'staff_lists' => $staffLists,
        'people' => $people,
        'agencies' => $roleAgencies,
        'working_people' => array_values($uniqueStaff),
        'staff_counts' => $staffCounts,
        'creators' => array_values($creators),
        'totals' => [
            'people' => count($people),
            'staff_working' => count($uniqueStaff),
            'admin' => (int) $staffCounts['admin'],
            'assistant_manager' => (int) $staffCounts['assistant_manager'],
            'bd' => (int) $staffCounts['bd'],
            'agency_count' => $roleSum['agency_count'],
            'total_diamonds' => $roleSum['total_diamonds'],
        ],
        'generated_at' => date('Y-m-d H:i:s'),
    ] + aso_period_fields();
}

function aso_build_user_report(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare('SELECT id, username, name, unique_user_id, country, profile_url FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $staff = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$staff) {
        return ['error' => 'User not found'];
    }
    $roleStmt = $conn->prepare('
        SELECT r.id, r.name FROM user_roles ur
        INNER JOIN roles r ON r.id = ur.role_id
        WHERE ur.user_id = ?
        LIMIT 8
    ');
    $roleStmt->bind_param('i', $userId);
    $roleStmt->execute();
    $roleRes = $roleStmt->get_result();
    $roleNames = [];
    $roleId = 0;
    $roleName = 'Staff';
    while ($roleRes && ($rr = $roleRes->fetch_assoc())) {
        $roleNames[] = (string) ($rr['name'] ?? '');
        if ($roleId <= 0) {
            $roleId = (int) ($rr['id'] ?? 0);
            $roleName = (string) ($rr['name'] ?? 'Staff');
        }
    }
    $roleStmt->close();
    $clickedBucket = aso_staff_bucket($roleName);
    if ($clickedBucket === 'assistant_manager' && $roleId > 0) {
        return aso_build_am_work_report($conn, $staff, $roleId, $roleName);
    }
    if ($roleId > 0) {
        $full = aso_build_role_report($conn, $roleId);
        if (!empty($full['error'])) {
            return $full;
        }
        $country = trim((string) ($staff['country'] ?? ''));
        $people = [];
        foreach ($full['people'] as $p) {
            if ((int) $p['id'] === $userId) {
                $people[] = $p;
                if ($country === '') {
                    $country = (string) ($p['country'] ?? '');
                }
            }
        }
        if (!$people) {
            $people = [[
                'id' => $userId,
                'username' => $staff['username'] ?? null,
                'name' => $staff['name'] ?? null,
                'country' => $country !== '' ? $country : 'Global',
            ]];
        }
        $hitPreview = $people[0];
        $ags = $hitPreview['agencies'] ?? [];
        $workKey = aso_work_role_key($roleName, $clickedBucket);
        if ($ags === [] && $workKey !== '') {
            $ags = aso_app_agencies_for_staff(
                $conn,
                aso_index_agencies(aso_load_all_agencies($conn)),
                $userId,
                $workKey,
                $country
            );
        }
        $creators = [];
        foreach ($full['creators'] as $c) {
            $creators[] = $c;
        }
        if (!aso_country_is_all($country)) {
            $creators = [];
            foreach ($ags as $ag) {
                $cid = (int) ($ag['created_by_admin_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                if (!isset($creators[$cid])) {
                    $creators[$cid] = [
                        'id' => $cid,
                        'name' => $ag['created_by_name'] ?? '',
                        'role' => $ag['created_by_role'] ?? '',
                        'agency_count' => 0,
                        'total_diamonds' => 0.0,
                    ];
                }
                $creators[$cid]['agency_count']++;
                $creators[$cid]['total_diamonds'] += (float) ($ag['total_diamond_coins'] ?? 0);
            }
            $creators = array_values($creators);
        }
        $sum = aso_agency_sum($ags);
        $hit = $people[0];
        $grouped = aso_staff_grouped_by_country($conn);
        $ck = aso_country_key($country);
        $block = ['super_admin' => [], 'admin' => [], 'assistant_manager' => [], 'bd' => []];
        if (aso_country_is_all($country)) {
            foreach ($grouped as $part) {
                foreach ($block as $bk => $_) {
                    $block[$bk] = array_merge($block[$bk], $part[$bk] ?? []);
                }
            }
        } else {
            $block = $grouped[$ck] ?? $block;
        }
        $self = [
            'id' => $userId,
            'username' => $staff['username'] ?? null,
            'name' => $staff['name'] ?? null,
            'unique_user_id' => $staff['unique_user_id'] ?? null,
            'country' => $country !== '' ? $country : 'Global',
            'role_key' => 'super_admin',
            'role_name' => $roleName,
        ];
        $saList = $block['super_admin'] ?? [];
        $hasSelf = false;
        foreach ($saList as $p) {
            if ((int) $p['id'] === $userId) {
                $hasSelf = true;
                break;
            }
        }
        if (!$hasSelf) {
            array_unshift($saList, $self);
        }
        $staffLists = [
            'super_admin' => $saList,
            'admin' => $block['admin'] ?? [],
            'assistant_manager' => $block['assistant_manager'] ?? [],
            'bd' => $block['bd'] ?? [],
        ];
        return [
            'mode' => 'user',
            'country' => $country !== '' ? $country : 'Global',
            'role' => [
                'id' => $roleId,
                'name' => ($staff['username'] ?? $staff['name'] ?? 'User') . ' — ' . $roleName . ' (' . ($country !== '' ? $country : 'Global') . ')',
                'role_key' => $full['role']['role_key'] ?? '',
            ],
            'people' => $people,
            'agencies' => $ags,
            'staff_lists' => $staffLists,
            'working_people' => array_merge($staffLists['admin'], $staffLists['assistant_manager'], $staffLists['bd']),
            'staff_counts' => [
                'super_admin' => count($staffLists['super_admin']),
                'admin' => count($staffLists['admin']),
                'assistant_manager' => count($staffLists['assistant_manager']),
                'bd' => count($staffLists['bd']),
            ],
            'creators' => $creators,
            'totals' => [
                'people' => 1,
                'admin' => count($staffLists['admin']),
                'assistant_manager' => count($staffLists['assistant_manager']),
                'bd' => count($staffLists['bd']),
                'agency_count' => $sum['agency_count'],
                'total_diamonds' => $sum['total_diamonds'],
            ],
            'generated_at' => date('Y-m-d H:i:s'),
        ] + aso_period_fields();
    }
    return ['error' => 'No staff role on this user'];
}

if ($asoLibOnly) {
    return;
}

try {
agency_country_ensure_schema($conn);

$asoAction = strtolower(trim((string) ($_POST['action'] ?? $_GET['action'] ?? '')));
if ($asoAction === 'send_staff_coins') {
    aso_fail('Staff rows do not send coins. Assign a role under that staff instead.');
}

if ($asoAction === 'assign_under_staff') {
    require_once __DIR__ . '/../../../../unique_id_history_helpers.php';
    $staffId = function_exists('unique_id_resolve_user_id')
        ? unique_id_resolve_user_id($conn, $_POST['staff_user_id'] ?? $_POST['under_staff_id'] ?? 0)
        : (int) ($_POST['staff_user_id'] ?? 0);
    $targetId = function_exists('unique_id_resolve_user_id')
        ? unique_id_resolve_user_id($conn, $_POST['user_id'] ?? $_POST['target_user_id'] ?? 0)
        : (int) ($_POST['user_id'] ?? 0);
    $rawRole = trim((string) ($_POST['role'] ?? $_POST['staff_key'] ?? $_POST['role_name'] ?? ''));
    $n = flutter_staff_normalize_role($rawRole);
    $targetRole = '';
    if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
        $targetRole = 'super_admin';
    } elseif ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
        $targetRole = 'assistant_manager';
    } elseif ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
        $targetRole = 'bd';
    } elseif ($n === 'admin' || $n === 'subadmin') {
        $targetRole = 'admin';
    } elseif ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
        $targetRole = 'manager';
    }
    if ($staffId <= 0 || $targetId <= 0 || $targetRole === '') {
        aso_fail('staff_user_id, user_id, and role required');
    }
    if ($targetRole === 'manager') {
        aso_fail('Manager cannot be created under another staff row');
    }
    $staffKeys = flutter_staff_role_keys($conn, $staffId);
    $actorKey = flutter_staff_primary_key($staffKeys);
    if ($actorKey === '' || !in_array($actorKey, flutter_staff_hierarchy_keys(), true)) {
        aso_fail('This row is not Manager / Assistant Manager / Admin / Super Admin / BD');
    }
    if (!flutter_staff_can_assign_role($actorKey, $targetRole)) {
        aso_fail(flutter_staff_role_label($actorKey) . ' cannot assign ' . flutter_staff_role_label($targetRole));
    }
    $staffUser = flutter_staff_load_user_by_numeric_id($conn, $staffId);
    $targetUser = flutter_staff_load_user_by_numeric_id($conn, $targetId);
    if (!$staffUser) {
        aso_fail('Staff user not found');
    }
    if (!$targetUser) {
        aso_fail('Target user not found');
    }
    $staffCountry = trim((string) ($staffUser['country'] ?? ''));
    $targetCountry = trim((string) ($targetUser['country'] ?? ''));
    if (!aso_country_is_all($staffCountry) && !flutter_staff_same_country($staffCountry, $targetCountry)) {
        aso_fail('User must be in the same country as this staff');
    }
    $result = flutter_staff_assign_role($conn, $staffId, $targetId, $targetRole, $actorKey);
    if (!$result['ok']) {
        aso_fail((string) $result['message'], (int) ($result['http'] ?? 400));
    }
    if (!empty($result['already'])) {
        aso_fail((string) $result['message']);
    }
    if ($targetRole === 'bd') {
        flutter_staff_sync_bd_developer($conn, $targetId, $staffId);
    }
    aso_ok([
        'staff_user_id' => $staffId,
        'assigned_by' => $staffId,
        'assigned_by_role' => $actorKey,
        'user_id' => $targetId,
        'unique_user_id' => (string) ($targetUser['unique_user_id'] ?? ''),
        'role' => flutter_staff_role_label($targetRole),
        'staff_key' => $targetRole,
        'already' => !empty($result['already']),
    ], (string) $result['message']);
}

if ($asoAction === 'reset_country_roles') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        aso_fail('POST required', 405);
    }
    if (!function_exists('check_access') || !check_access('app_administrator')) {
        aso_fail('Permission denied', 403);
    }
    $country = trim((string) ($_POST['country'] ?? ''));
    if ($country === '' || aso_country_is_all($country)) {
        aso_fail('Select a country first');
    }
    $adminId = (int) ($_SESSION['user_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $logStmt = $conn->prepare("
            INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value)
            SELECT
                ?,
                'bulk_remove_country_staff_role',
                ur.user_id,
                CONCAT('role_id=', r.id, ';role_name=', r.name, ';country=', u.country, ';assigned_by=', COALESCE(ur.assigned_by, 'NULL')),
                'removed'
            FROM user_roles ur
            INNER JOIN users u ON u.id = ur.user_id
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE LOWER(TRIM(COALESCE(u.country, ''))) = LOWER(?)
              AND r.name IN ('Manager', 'Super Admin', 'Admin', 'Assistant Manager', 'BD')
        ");
        if (!$logStmt) {
            throw new RuntimeException('Failed to prepare audit log');
        }
        $logStmt->bind_param('is', $adminId, $country);
        if (!$logStmt->execute()) {
            $err = $logStmt->error;
            $logStmt->close();
            throw new RuntimeException('Audit log failed: ' . $err);
        }
        $logStmt->close();

        $affectedRows = [];
        $affStmt = $conn->prepare("
            SELECT ur.user_id, r.name AS role_name
            FROM user_roles ur
            INNER JOIN users u ON u.id = ur.user_id
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE LOWER(TRIM(COALESCE(u.country, ''))) = LOWER(?)
              AND r.name IN ('Manager', 'Super Admin', 'Admin', 'Assistant Manager', 'BD')
        ");
        if ($affStmt) {
            $affStmt->bind_param('s', $country);
            if ($affStmt->execute()) {
                $affRes = $affStmt->get_result();
                while ($affRow = $affRes->fetch_assoc()) {
                    $affectedRows[] = $affRow;
                }
            }
            $affStmt->close();
        }

        $delStmt = $conn->prepare("
            DELETE ur
            FROM user_roles ur
            INNER JOIN users u ON u.id = ur.user_id
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE LOWER(TRIM(COALESCE(u.country, ''))) = LOWER(?)
              AND r.name IN ('Manager', 'Super Admin', 'Admin', 'Assistant Manager', 'BD')
        ");
        if (!$delStmt) {
            throw new RuntimeException('Failed to prepare role reset');
        }
        $delStmt->bind_param('s', $country);
        if (!$delStmt->execute()) {
            $err = $delStmt->error;
            $delStmt->close();
            throw new RuntimeException('Role reset failed: ' . $err);
        }
        $deleted = (int) $delStmt->affected_rows;
        $delStmt->close();

        $conn->commit();

        if ($affectedRows) {
            try {
                $tagHelper = __DIR__ . '/../../../../user_tag_helper.php';
                if (!function_exists('user_tag_remove_staff_role') && is_file($tagHelper)) {
                    require_once $tagHelper;
                }
                if (function_exists('user_tag_remove_staff_role')) {
                    foreach ($affectedRows as $affRow) {
                        user_tag_remove_staff_role($conn, (int) ($affRow['user_id'] ?? 0), (string) ($affRow['role_name'] ?? ''));
                    }
                }
            } catch (Throwable $tagErr) {
                error_log('country reset tag cleanup error: ' . $tagErr->getMessage());
            }
        }
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    aso_ok(
        ['country' => $country, 'deleted_rows' => $deleted],
        $deleted > 0 ? "Removed {$deleted} staff role(s) for {$country}" : "No staff roles found for {$country}"
    );
}

if (!empty($_GET['list_countries']) || !empty($_POST['list_countries'])) {
    aso_ok(['countries' => aso_list_countries($conn)]);
}

$roleId = (int) ($_GET['role_id'] ?? $_POST['role_id'] ?? 0);
$userId = (int) ($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
$countryFilter = trim((string) ($_GET['country'] ?? $_POST['country'] ?? ''));

if ($userId <= 0 && $roleId <= 0 && $countryFilter !== '' && !aso_country_is_all($countryFilter)) {
    aso_ok(aso_build_country_report($conn, $countryFilter));
}

if ($roleId > 0) {
    $report = aso_build_role_report($conn, $roleId, $countryFilter !== '' ? $countryFilter : null);
    if (!empty($report['error'])) {
        aso_fail((string) $report['error'], 404);
    }
    if ($countryFilter !== '' && !aso_country_is_all($countryFilter)) {
        $countryRep = aso_build_country_report($conn, $countryFilter);
        $report['staff_lists'] = $countryRep['staff_lists'];
        $report['staff_counts'] = $countryRep['staff_counts'];
        $report['country'] = $countryFilter;
        $report['role']['name'] = $countryFilter . ' — ' . ($report['role']['name'] ?? 'Staff');
    }
    aso_ok($report);
}

if ($userId <= 0) {
    aso_fail('role_id, user_id or country required');
}

$report = aso_build_user_report($conn, $userId);
if (!empty($report['error'])) {
    aso_fail((string) $report['error'], 404);
}
aso_ok($report);
} catch (Throwable $e) {
    aso_fail($e->getMessage(), 500);
}
