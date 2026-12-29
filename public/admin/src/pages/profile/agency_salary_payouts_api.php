<?php
/**
 * Admin API — Agency Agent $ salary payout transaction records.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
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

function asp_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function asp_ok(array $data = []): void
{
    echo json_encode(['status' => 'success'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    asp_fail('Unauthorized', 401);
}
if (!check_access('agency_salary_payouts')) {
    asp_fail('Access denied', 403);
}

agency_salary_ensure_schema($conn);
$payoutFrom = '(' . agency_salary_payout_source_sql($conn) . ') p';

$req = array_merge($_GET, $_POST);
$action = strtolower(trim((string) ($req['action'] ?? 'list')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

if ($action === 'meta') {
    $periods = [];
    $res = @$conn->query("SELECT DISTINCT period_ym FROM {$payoutFrom} WHERE dry_run=0 ORDER BY period_ym DESC");
    while ($res && ($row = $res->fetch_assoc())) {
        $periods[] = (string) $row['period_ym'];
    }
    $countries = [];
    $seen = [];
    $res = @$conn->query("
        SELECT DISTINCT TRIM(a.country) AS country
        FROM {$payoutFrom}
        JOIN agencies a ON a.id = p.agency_id
        WHERE p.dry_run=0 AND a.country IS NOT NULL AND TRIM(a.country) <> ''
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
    $defaultPeriod = $periods[0] ?? date('Y-m');
    asp_ok([
        'periods' => $periods,
        'countries' => $countries,
        'default_period' => $defaultPeriod,
        'locked_country' => $lockedCountry,
    ]);
}

if ($action !== 'list') {
    asp_fail('Invalid action. Use list or meta');
}

$period = trim((string) ($req['period'] ?? ''));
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
    $where .= " AND LOWER(TRIM(a.country)) IN ($ph)";
    $types .= str_repeat('s', count($lower));
    foreach ($lower as $lk) {
        $params[] = $lk;
    }
}
if ($search !== '') {
    $where .= ' AND (
        a.agency_name LIKE ? OR a.agency_code LIKE ? OR CAST(a.id AS CHAR) = ?
        OR u.name LIKE ? OR CAST(u.id AS CHAR) = ? OR CAST(u.unique_user_id AS CHAR) = ?
        OR CAST(p.id AS CHAR) = ?
    )';
    $like = '%' . $search . '%';
    $types .= 'sssssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $search;
    $params[] = $like;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$countSql = "
    SELECT COUNT(*) AS c
    FROM {$payoutFrom}
    LEFT JOIN agencies a ON a.id = p.agency_id
    LEFT JOIN users u ON u.id = p.owner_user_id
    WHERE {$where}
";
$countSt = $conn->prepare($countSql);
if (!$countSt) {
    asp_fail('Database error: ' . $conn->error, 500);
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
      COALESCE(SUM(p.agent_salary_usd), 0) AS total_agent_usd,
      COALESCE(SUM(p.diamonds_credited), 0) AS total_diamonds,
      COALESCE(SUM(p.message_ok), 0) AS messages_ok
    FROM {$payoutFrom}
    LEFT JOIN agencies a ON a.id = p.agency_id
    LEFT JOIN users u ON u.id = p.owner_user_id
    WHERE {$where}
";
$sumSt = $conn->prepare($sumSql);
$summary = [
    'total_payouts' => 0,
    'total_agent_usd' => 0.0,
    'total_diamonds' => 0.0,
    'messages_ok' => 0,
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
        'total_agent_usd' => round((float) ($sr['total_agent_usd'] ?? 0), 2),
        'total_diamonds' => round((float) ($sr['total_diamonds'] ?? 0), 2),
        'messages_ok' => (int) ($sr['messages_ok'] ?? 0),
    ];
}

$listSql = "
    SELECT p.id, p.agency_id, p.owner_user_id, p.period_ym,
           p.agent_salary_usd, p.diamonds_credited, p.this_month_diamonds,
           p.message_ok, p.agent_zeroed, p.created_at, p.salary_kind,
           a.agency_name, a.agency_code, a.country,
           u.name AS owner_name, u.unique_user_id AS owner_unique_id
    FROM {$payoutFrom}
    LEFT JOIN agencies a ON a.id = p.agency_id
    LEFT JOIN users u ON u.id = p.owner_user_id
    WHERE {$where}
    ORDER BY p.id DESC
    LIMIT ? OFFSET ?
";
$listSt = $conn->prepare($listSql);
if (!$listSt) {
    asp_fail('Database error: ' . $conn->error, 500);
}
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$perPage, $offset]);
$listSt->bind_param($listTypes, ...$listParams);
$listSt->execute();
$res = $listSt->get_result();
$rows = [];
while ($row = $res->fetch_assoc()) {
    $countryRaw = (string) ($row['country'] ?? '');
    $rows[] = [
        'id' => (int) $row['id'],
        'agency_id' => (int) $row['agency_id'],
        'agency_name' => (string) ($row['agency_name'] ?? ''),
        'agency_code' => (string) ($row['agency_code'] ?? ''),
        'country' => function_exists('agency_salary_country_canonical')
            ? agency_salary_country_canonical($countryRaw)
            : $countryRaw,
        'owner_user_id' => (int) $row['owner_user_id'],
        'owner_name' => (string) ($row['owner_name'] ?? ''),
        'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
        'period_ym' => (string) $row['period_ym'],
        'agent_salary_usd' => round((float) $row['agent_salary_usd'], 2),
        'diamonds_credited' => round((float) $row['diamonds_credited'], 2),
        'this_month_diamonds' => (int) $row['this_month_diamonds'],
        'message_ok' => !empty($row['message_ok']),
        'agent_zeroed' => !empty($row['agent_zeroed']),
        'salary_kind' => (string) ($row['salary_kind'] ?? 'agent'),
        'created_at' => (string) ($row['created_at'] ?? ''),
    ];
}
$listSt->close();

asp_ok([
    'filter' => [
        'period' => $period,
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
