<?php
/**
 * Admin API — Staff commission payout transaction records.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../staff_commission_helper.php';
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

function scp_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function scp_ok(array $data = []): void
{
    echo json_encode(['status' => 'success'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    scp_fail('Unauthorized', 401);
}
if (!check_access('staff_payouts')) {
    scp_fail('Access denied', 403);
}

staff_commission_ensure_schema($conn);

$req = array_merge($_GET, $_POST);
$action = strtolower(trim((string) ($req['action'] ?? 'list')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

if ($action === 'meta') {
    $periods = [];
    $res = @$conn->query('SELECT DISTINCT period_ym FROM staff_commission_payouts WHERE dry_run=0 ORDER BY period_ym DESC');
    while ($res && ($row = $res->fetch_assoc())) {
        $periods[] = (string) $row['period_ym'];
    }
    $roles = [];
    $res = @$conn->query('SELECT DISTINCT staff_role FROM staff_commission_payouts WHERE dry_run=0 ORDER BY staff_role ASC');
    while ($res && ($row = $res->fetch_assoc())) {
        $roles[] = (string) $row['staff_role'];
    }
    $countries = [];
    $seen = [];
    $res = @$conn->query("
        SELECT DISTINCT TRIM(u.country) AS country
        FROM staff_commission_payouts p
        JOIN users u ON u.id = p.staff_user_id
        WHERE p.dry_run=0 AND u.country IS NOT NULL AND TRIM(u.country) <> ''
        ORDER BY country ASC
    ");
    while ($res && ($row = $res->fetch_assoc())) {
        $c = trim((string) ($row['country'] ?? ''));
        if ($c === '') {
            continue;
        }
        $canon = function_exists('agency_salary_country_canonical')
            ? agency_salary_country_canonical($c)
            : $c;
        if (isset($seen[$canon])) {
            continue;
        }
        $seen[$canon] = true;
        $countries[] = $canon;
    }
    $cur = agency_salary_period_bounds_utc('Asia/Karachi');
    scp_ok([
        'periods' => $periods,
        'roles' => $roles,
        'countries' => $countries,
        'default_period' => $periods[0] ?? ($cur['last_period_key'] ?? $cur['period_key'] ?? ''),
        'locked_country' => $lockedCountry,
        'rates' => [
            'manager' => 0.12,
            'assistant_manager' => 0.10,
            'super_admin' => 0.03,
            'bd' => 0.05,
            'admin' => 'tier 3.5–10%',
            'agency_salary_per_1m' => 0.80,
            'credit_chart_per_1m' => 0.60,
        ],
    ]);
}

if ($action !== 'list') {
    scp_fail('Invalid action. Use list or meta');
}

$period = trim((string) ($req['period'] ?? ''));
$role = trim((string) ($req['role'] ?? ''));
$country = $lockedCountry !== '' ? $lockedCountry : trim((string) ($req['country'] ?? ''));
$search = trim((string) ($req['search'] ?? ''));
$page = max(1, (int) ($req['page'] ?? 1));
$perPage = (int) ($req['per_page'] ?? 25);
if ($perPage < 10) {
    $perPage = 10;
}
if ($perPage > 100) {
    $perPage = 100;
}
$offset = ($page - 1) * $perPage;

$where = 'p.dry_run = 0';
$types = '';
$params = [];

if ($period !== '') {
    $where .= ' AND p.period_ym = ?';
    $types .= 's';
    $params[] = $period;
}
if ($role !== '' && strcasecmp($role, 'all') !== 0) {
    $where .= ' AND p.staff_role = ?';
    $types .= 's';
    $params[] = $role;
}
if ($country !== '' && strcasecmp($country, 'all') !== 0 && strcasecmp($country, 'Global') !== 0) {
    $aliases = function_exists('agency_salary_country_aliases')
        ? agency_salary_country_aliases($country)
        : [$country];
    $lower = [];
    foreach ($aliases as $a) {
        $lk = strtolower(trim((string) $a));
        if ($lk !== '') {
            $lower[$lk] = $lk;
        }
    }
    $lower = array_values($lower);
    if ($lower === []) {
        $lower = [strtolower($country)];
    }
    $ph = implode(',', array_fill(0, count($lower), '?'));
    $where .= " AND LOWER(TRIM(u.country)) IN ($ph)";
    $types .= str_repeat('s', count($lower));
    foreach ($lower as $lk) {
        $params[] = $lk;
    }
}
if ($search !== '') {
    $where .= ' AND (
        u.name LIKE ? OR CAST(u.id AS CHAR) = ? OR CAST(u.unique_user_id AS CHAR) = ?
        OR CAST(p.id AS CHAR) = ? OR p.staff_role LIKE ?
    )';
    $like = '%' . $search . '%';
    $types .= 'sssss';
    $params[] = $like;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $like;
}

$countSql = "
    SELECT COUNT(*) AS c
    FROM staff_commission_payouts p
    LEFT JOIN users u ON u.id = p.staff_user_id
    WHERE {$where}
";
$countSt = $conn->prepare($countSql);
if (!$countSt) {
    scp_fail('Database error: ' . $conn->error, 500);
}
if ($types !== '') {
    $countSt->bind_param($types, ...$params);
}
$countSt->execute();
$total = (int) ($countSt->get_result()->fetch_assoc()['c'] ?? 0);
$countSt->close();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$sumSql = "
    SELECT
      COUNT(*) AS total_payouts,
      COALESCE(SUM(p.commission_usd), 0) AS total_commission_usd,
      COALESCE(SUM(p.diamonds_credited), 0) AS total_diamonds,
      COALESCE(SUM(p.message_ok), 0) AS messages_ok,
      COALESCE(SUM(p.agency_salary_usd), 0) AS total_agency_salary_usd
    FROM staff_commission_payouts p
    LEFT JOIN users u ON u.id = p.staff_user_id
    WHERE {$where}
";
$sumSt = $conn->prepare($sumSql);
$summary = [
    'total_payouts' => 0,
    'total_commission_usd' => 0.0,
    'total_diamonds' => 0.0,
    'messages_ok' => 0,
    'total_agency_salary_usd' => 0.0,
];
if ($sumSt) {
    if ($types !== '') {
        $sumSt->bind_param($types, ...$params);
    }
    $sumSt->execute();
    $sr = $sumSt->get_result()->fetch_assoc() ?: [];
    $sumSt->close();
    $summary = [
        'total_payouts' => (int) ($sr['total_payouts'] ?? 0),
        'total_commission_usd' => round((float) ($sr['total_commission_usd'] ?? 0), 2),
        'total_diamonds' => round((float) ($sr['total_diamonds'] ?? 0), 2),
        'messages_ok' => (int) ($sr['messages_ok'] ?? 0),
        'total_agency_salary_usd' => round((float) ($sr['total_agency_salary_usd'] ?? 0), 2),
    ];
}

$listSql = "
    SELECT p.*, u.name AS staff_name, u.unique_user_id AS staff_unique_id, u.country
    FROM staff_commission_payouts p
    LEFT JOIN users u ON u.id = p.staff_user_id
    WHERE {$where}
    ORDER BY p.id DESC
    LIMIT ? OFFSET ?
";
$listSt = $conn->prepare($listSql);
if (!$listSt) {
    scp_fail('Database error: ' . $conn->error, 500);
}
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$perPage, $offset]);
$listSt->bind_param($listTypes, ...$listParams);
$listSt->execute();
$res = $listSt->get_result();
$rows = [];
while ($row = $res->fetch_assoc()) {
    $rows[] = [
        'id' => (int) $row['id'],
        'staff_user_id' => (int) $row['staff_user_id'],
        'staff_name' => (string) ($row['staff_name'] ?? ''),
        'staff_unique_id' => (string) ($row['staff_unique_id'] ?? ''),
        'country' => (string) ($row['country'] ?? ''),
        'staff_role' => (string) $row['staff_role'],
        'period_ym' => (string) $row['period_ym'],
        'agency_count' => (int) $row['agency_count'],
        'period_diamonds' => (int) $row['period_diamonds'],
        'agency_salary_usd' => round((float) $row['agency_salary_usd'], 2),
        'commission_rate' => round((float) $row['commission_rate'], 4),
        'commission_usd' => round((float) $row['commission_usd'], 2),
        'diamonds_credited' => round((float) $row['diamonds_credited'], 2),
        'message_ok' => !empty($row['message_ok']),
        'created_at' => (string) ($row['created_at'] ?? ''),
    ];
}
$listSt->close();

scp_ok([
    'filter' => [
        'period' => $period,
        'role' => $role !== '' ? $role : 'all',
        'country' => $country !== '' ? $country : 'all',
        'search' => $search,
    ],
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
    ],
    'summary' => $summary,
    'rows' => $rows,
]);
