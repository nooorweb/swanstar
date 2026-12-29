<?php
/**
 * Admin — country-wise agencies with this-month diamonds + Host/Agent salary $.
 * Paginated list (month stats only for current page) + host/agent $ zero overrides.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
require_once __DIR__ . '/../../../../agency_country_helper.php';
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

function acs_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function acs_ok(array $data = []): void
{
    echo json_encode(['status' => 'success'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    acs_fail('Unauthorized', 401);
}

if (!check_access('agency_country_salary')) {
    acs_fail('Access denied', 403);
}

agency_salary_ensure_schema($conn);

function acs_country_key(?string $country): string
{
    if (function_exists('agency_salary_country_canonical')) {
        return agency_salary_country_canonical($country);
    }
    $c = trim((string) $country);
    if ($c === '' || strcasecmp($c, 'Global') === 0 || strcasecmp($c, 'all') === 0) {
        return 'Global';
    }
    return $c;
}

/**
 * Shared filter builder.
 * @return array{where:string,types:string,params:array,filter_country:string,search:string}
 */
function acs_build_filter(array $req): array
{
    $filterCountry = trim((string) ($req['country'] ?? ''));
    $search = trim((string) ($req['search'] ?? ''));
    $adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
    $isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();

    if (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
        $filterCountry = $adminCountry;
    }

    $where = '1=1';
    $types = '';
    $params = [];
    if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
        $aliases = function_exists('agency_salary_country_aliases')
            ? agency_salary_country_aliases($filterCountry)
            : [$filterCountry];
        if ($aliases === []) {
            $aliases = [$filterCountry];
        }
        // Case-insensitive match so PK/pk/Pakistan/pakistan all hit the same rows.
        $lowerAliases = [];
        $seenLower = [];
        foreach ($aliases as $alias) {
            $lk = strtolower(trim((string) $alias));
            if ($lk === '' || isset($seenLower[$lk])) {
                continue;
            }
            $seenLower[$lk] = true;
            $lowerAliases[] = $lk;
        }
        if ($lowerAliases === []) {
            $lowerAliases = [strtolower($filterCountry)];
        }
        $placeholders = implode(',', array_fill(0, count($lowerAliases), '?'));
        $where .= " AND LOWER(TRIM(a.country)) IN ($placeholders)";
        $types .= str_repeat('s', count($lowerAliases));
        foreach ($lowerAliases as $alias) {
            $params[] = $alias;
        }
    }
    if ($search !== '') {
        $where .= ' AND (a.agency_name LIKE ? OR a.agency_code LIKE ? OR CAST(a.id AS CHAR) = ?)';
        $like = '%' . $search . '%';
        $types .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $search;
    }

    return [
        'where' => $where,
        'types' => $types,
        'params' => $params,
        'filter_country' => $filterCountry,
        'search' => $search,
    ];
}

$req = array_merge($_GET, $_POST);
$rawBody = file_get_contents('php://input');
if ($rawBody) {
    $json = json_decode($rawBody, true);
    if (is_array($json)) {
        $req = array_merge($req, $json);
    }
}
$action = strtolower(trim((string) ($req['action'] ?? 'list')));

if ($action === 'countries') {
    $seen = [];
    $rows = [];
    $res = @$conn->query("SELECT DISTINCT TRIM(country) AS country FROM agencies WHERE country IS NOT NULL AND TRIM(country) <> '' ORDER BY country ASC");
    while ($res && ($row = $res->fetch_assoc())) {
        $c = trim((string) ($row['country'] ?? ''));
        if ($c === '') {
            continue;
        }
        $canon = acs_country_key($c);
        if (isset($seen[$canon])) {
            continue;
        }
        $seen[$canon] = true;
        $rows[] = $canon;
    }
    sort($rows, SORT_NATURAL | SORT_FLAG_CASE);
    acs_ok(['countries' => $rows]);
}

if ($action === 'set_salary_zero') {
    if (!check_access('agency_country_salary')) {
        acs_fail('Access denied', 403);
    }
    $agencyId = (int) ($req['agency_id'] ?? 0);
    $which = strtolower(trim((string) ($req['which'] ?? '')));
    $zeroRaw = $req['zero'] ?? 1;
    $zero = !($zeroRaw === 0 || $zeroRaw === '0' || $zeroRaw === false || $zeroRaw === 'false');
    if ($agencyId <= 0 || !in_array($which, ['host', 'agent', 'diamonds', 'both', 'all'], true)) {
        acs_fail('agency_id and which=host|agent|diamonds|both|all required');
    }
    if (!agency_salary_set_zero($conn, $agencyId, $which, $zero)) {
        acs_fail('Failed to update salary zero flag', 500);
    }
    $flags = agency_salary_flags($conn, $agencyId);
    acs_ok([
        'message' => ($zero ? 'Zeroed' : 'Restored') . ' ' . $which . ' salary for agency #' . $agencyId,
        'agency_id' => $agencyId,
        'which' => $which,
        'zero' => $zero,
        'salary_host_zeroed' => $flags['host_zeroed'],
        'salary_agent_zeroed' => $flags['agent_zeroed'],
        'salary_diamonds_zeroed' => $flags['diamonds_zeroed'],
    ]);
}

if ($action !== 'list' && $action !== 'totals') {
    acs_fail('Invalid action. Use list, totals, countries, or set_salary_zero');
}

$f = acs_build_filter($req);
$where = $f['where'];
$types = $f['types'];
$params = $f['params'];
$filterCountry = $f['filter_country'];
$search = $f['search'];
$bounds = agency_month_bounds_utc('Asia/Karachi');

/**
 * BE overall totals for current filter (all agencies, not browser page sum).
 * @return array{summary:array,countries:list}
 */
function acs_compute_filter_totals(mysqli $conn, string $where, string $types, array $params): array
{
    $sql = "
        SELECT a.id, a.country,
               a.salary_host_zeroed, a.salary_agent_zeroed, a.salary_diamonds_zeroed,
               (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
        FROM agencies a
        WHERE {$where}
        ORDER BY a.country ASC, a.id DESC
        LIMIT 5000
    ";
    $st = $conn->prepare($sql);
    if (!$st) {
        return [
            'summary' => [
                'total_agencies' => 0,
                'total_members' => 0,
                'total_diamonds' => 0,
                'this_month_agency_diamonds' => 0,
                'last_month_agency_diamonds' => 0,
                'host_salary_usd' => 0,
                'agent_salary_usd' => 0,
                'total_salary_usd' => 0,
                'diamonds_scope' => 'filter',
            ],
            'countries' => [],
        ];
    }
    if ($types !== '') {
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    $res = $st->get_result();
    $raw = [];
    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $aid = (int) ($row['id'] ?? 0);
        if ($aid <= 0) {
            continue;
        }
        $ids[] = $aid;
        $raw[] = $row;
    }
    $st->close();

    $monthStats = agency_month_stats_batch($conn, $ids, 'Asia/Karachi');
    $zeroFlags = agency_salary_flags_batch($conn, $ids);

    $sumDiamonds = 0.0;
    $sumLastMonth = 0.0;
    $sumHost = 0.0;
    $sumAgent = 0.0;
    $sumTotal = 0.0;
    $sumMembers = 0;
    $byCountryMap = [];

    foreach ($raw as $row) {
        $aid = (int) $row['id'];
        $rawDiamonds = (int) ($monthStats[$aid]['this_month_agency_diamonds'] ?? 0);
        $lastMonth = (float) ($monthStats[$aid]['last_month_agency_diamonds'] ?? 0);
        $hostZeroed = !empty($zeroFlags[$aid]['host_zeroed']);
        $agentZeroed = !empty($zeroFlags[$aid]['agent_zeroed']);
        $diamondsZeroed = !empty($zeroFlags[$aid]['diamonds_zeroed']);
        $diamonds = (float) agency_salary_apply_diamonds($rawDiamonds, $diamondsZeroed);
        $hostUsd = agency_salary_apply_host(agency_host_salary_usd((int) $diamonds), $hostZeroed);
        $agentUsd = agency_salary_apply_agent(agency_agent_salary_usd((int) $diamonds), $agentZeroed);
        $totalUsd = round($hostUsd + $agentUsd, 2);
        $country = acs_country_key($row['country'] ?? '');
        $members = (int) ($row['member_count'] ?? 0);

        if (!isset($byCountryMap[$country])) {
            $byCountryMap[$country] = [
                'country' => $country,
                'agency_count' => 0,
                'member_count' => 0,
                'total_diamonds' => 0.0,
                'this_month_agency_diamonds' => 0.0,
                'last_month_agency_diamonds' => 0.0,
                'host_salary_usd' => 0.0,
                'agent_salary_usd' => 0.0,
                'total_salary_usd' => 0.0,
            ];
        }
        $byCountryMap[$country]['agency_count']++;
        $byCountryMap[$country]['member_count'] += $members;
        $byCountryMap[$country]['total_diamonds'] += $diamonds;
        $byCountryMap[$country]['this_month_agency_diamonds'] += $diamonds;
        $byCountryMap[$country]['last_month_agency_diamonds'] += $lastMonth;
        $byCountryMap[$country]['host_salary_usd'] += $hostUsd;
        $byCountryMap[$country]['agent_salary_usd'] += $agentUsd;
        $byCountryMap[$country]['total_salary_usd'] += $totalUsd;

        $sumDiamonds += $diamonds;
        $sumLastMonth += $lastMonth;
        $sumHost += $hostUsd;
        $sumAgent += $agentUsd;
        $sumTotal += $totalUsd;
        $sumMembers += $members;
    }

    foreach ($byCountryMap as &$cRow) {
        $cRow['total_diamonds'] = round($cRow['total_diamonds'], 2);
        $cRow['this_month_agency_diamonds'] = round($cRow['this_month_agency_diamonds'], 2);
        $cRow['last_month_agency_diamonds'] = round($cRow['last_month_agency_diamonds'], 2);
        $cRow['host_salary_usd'] = round($cRow['host_salary_usd'], 2);
        $cRow['agent_salary_usd'] = round($cRow['agent_salary_usd'], 2);
        $cRow['total_salary_usd'] = round($cRow['total_salary_usd'], 2);
    }
    unset($cRow);
    ksort($byCountryMap, SORT_NATURAL | SORT_FLAG_CASE);

    return [
        'summary' => [
            'total_agencies' => count($raw),
            'total_members' => $sumMembers,
            'total_diamonds' => round($sumDiamonds, 2),
            'this_month_agency_diamonds' => round($sumDiamonds, 2),
            'last_month_agency_diamonds' => round($sumLastMonth, 2),
            'host_salary_usd' => round($sumHost, 2),
            'agent_salary_usd' => round($sumAgent, 2),
            'total_salary_usd' => round($sumTotal, 2),
            'diamonds_scope' => 'filter',
            'computed_on' => 'backend',
        ],
        'countries' => array_values($byCountryMap),
    ];
}

// ---- totals: overall BE cards (async from UI) ----
if ($action === 'totals') {
    @set_time_limit(120);
    $computed = acs_compute_filter_totals($conn, $where, $types, $params);
    acs_ok([
        'rates' => [
            'host_per_1m' => 0.60,
            'agent_per_1m' => 0.20,
            'total_per_1m' => 0.80,
            'period' => 'salary_half',
            'period_key' => $bounds['period_key'] ?? '',
            'period_label' => $bounds['label'] ?? '',
            'period_tz' => $bounds['tz'],
            'this_month_start' => $bounds['this_start'],
            'this_month_end' => $bounds['this_end'],
        ],
        'filter' => [
            'country' => $filterCountry !== '' ? $filterCountry : 'all',
            'search' => $search,
            'period' => 'salary_half',
        ],
        'summary' => $computed['summary'],
        'countries' => $computed['countries'],
    ]);
}

// ---- list: fast paginated rows only ----
$page = max(1, (int) ($req['page'] ?? 1));
$perPage = (int) ($req['per_page'] ?? 25);
if ($perPage < 10) {
    $perPage = 10;
}
if ($perPage > 100) {
    $perPage = 100;
}
$offset = ($page - 1) * $perPage;

$countSql = "SELECT COUNT(*) AS c FROM agencies a WHERE {$where}";
$countSt = $conn->prepare($countSql);
if (!$countSt) {
    acs_fail('Database error: ' . $conn->error, 500);
}
if ($types !== '') {
    $countSt->bind_param($types, ...$params);
}
$countSt->execute();
$totalAgencies = (int) ($countSt->get_result()->fetch_assoc()['c'] ?? 0);
$countSt->close();
$totalPages = max(1, (int) ceil($totalAgencies / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// Cheap member total
$memberSql = "
    SELECT
      (SELECT COUNT(*) FROM agency_members am INNER JOIN agencies a ON a.id = am.agency_id WHERE {$where}) AS members,
      (SELECT COUNT(*) FROM agencies a WHERE {$where}) AS agencies
";
$memberSt = $conn->prepare($memberSql);
$totalMembers = 0;
if ($memberSt) {
    if ($types !== '') {
        $bindTypes = $types . $types;
        $bindParams = array_merge($params, $params);
        $memberSt->bind_param($bindTypes, ...$bindParams);
    }
    $memberSt->execute();
    $mRow = $memberSt->get_result()->fetch_assoc() ?: [];
    $memberSt->close();
    $totalMembers = (int) ($mRow['members'] ?? 0) + (int) ($mRow['agencies'] ?? 0);
}

$sql = "
    SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id, a.created_at,
           a.created_by_admin_id, a.created_by_role,
           a.salary_host_zeroed, a.salary_agent_zeroed, a.salary_diamonds_zeroed,
           u.username AS owner_username, u.name AS owner_name, u.unique_user_id AS owner_unique_id,
           (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
    FROM agencies a
    LEFT JOIN users u ON u.id = a.user_id
    WHERE {$where}
    ORDER BY a.country ASC, a.id DESC
    LIMIT ? OFFSET ?
";
$st = $conn->prepare($sql);
if (!$st) {
    acs_fail('Database error: ' . $conn->error, 500);
}
$pageTypes = $types . 'ii';
$pageParams = array_merge($params, [$perPage, $offset]);
$st->bind_param($pageTypes, ...$pageParams);
$st->execute();
$res = $st->get_result();
$raw = [];
$ids = [];
while ($row = $res->fetch_assoc()) {
    $aid = (int) ($row['id'] ?? 0);
    if ($aid <= 0) {
        continue;
    }
    $ids[] = $aid;
    $raw[] = $row;
}
$st->close();

// Page-only diamond scan (fast)
$monthStats = agency_month_stats_batch($conn, $ids, 'Asia/Karachi');
$zeroFlags = agency_salary_flags_batch($conn, $ids);
$agencies = [];
foreach ($raw as $row) {
    $aid = (int) $row['id'];
    $rawDiamonds = (int) ($monthStats[$aid]['this_month_agency_diamonds'] ?? 0);
    $lastMonth = (float) ($monthStats[$aid]['last_month_agency_diamonds'] ?? 0);
    $hostZeroed = !empty($zeroFlags[$aid]['host_zeroed']);
    $agentZeroed = !empty($zeroFlags[$aid]['agent_zeroed']);
    $diamondsZeroed = !empty($zeroFlags[$aid]['diamonds_zeroed']);
    $diamonds = (float) agency_salary_apply_diamonds($rawDiamonds, $diamondsZeroed);
    $hostRaw = agency_host_salary_usd((int) $diamonds);
    $agentRaw = agency_agent_salary_usd((int) $diamonds);
    $hostUsd = agency_salary_apply_host($hostRaw, $hostZeroed);
    $agentUsd = agency_salary_apply_agent($agentRaw, $agentZeroed);
    $agencies[] = [
        'id' => $aid,
        'agency_name' => (string) ($row['agency_name'] ?? ''),
        'agency_code' => (string) ($row['agency_code'] ?? ''),
        'country' => acs_country_key($row['country'] ?? ''),
        'owner_id' => (int) ($row['user_id'] ?? 0),
        'owner_name' => (string) ($row['owner_name'] ?? $row['owner_username'] ?? ''),
        'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
        'created_by_admin_id' => (int) ($row['created_by_admin_id'] ?? 0),
        'created_by_role' => (string) ($row['created_by_role'] ?? ''),
        'member_count' => (int) ($row['member_count'] ?? 0),
        'this_month_agency_diamonds' => $diamonds,
        'last_month_agency_diamonds' => $lastMonth,
        'total_diamonds' => $diamonds,
        'host_salary_usd' => $hostUsd,
        'agent_salary_usd' => $agentUsd,
        'total_salary_usd' => round($hostUsd + $agentUsd, 2),
        'host_salary_raw_usd' => $hostRaw,
        'agent_salary_raw_usd' => $agentRaw,
        'salary_host_zeroed' => $hostZeroed,
        'salary_agent_zeroed' => $agentZeroed,
        'salary_diamonds_zeroed' => $diamondsZeroed,
        'created_at' => $row['created_at'] ?? null,
    ];
}

acs_ok([
    'rates' => [
        'host_per_1m' => 0.60,
        'agent_per_1m' => 0.20,
        'total_per_1m' => 0.80,
        'period' => 'salary_half',
        'period_key' => $bounds['period_key'] ?? '',
        'period_label' => $bounds['label'] ?? '',
        'period_tz' => $bounds['tz'],
        'this_month_start' => $bounds['this_start'],
        'this_month_end' => $bounds['this_end'],
    ],
    'filter' => [
        'country' => $filterCountry !== '' ? $filterCountry : 'all',
        'search' => $search,
        'period' => 'salary_half',
    ],
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $totalAgencies,
        'total_pages' => $totalPages,
        'has_prev' => $page > 1,
        'has_next' => $page < $totalPages,
    ],
    // Cheap counts only — diamond/$ cards filled by action=totals (BE)
    'summary' => [
        'total_agencies' => $totalAgencies,
        'total_members' => $totalMembers,
        'totals_pending' => true,
        'diamonds_scope' => 'pending',
    ],
    'agencies' => $agencies,
]);
