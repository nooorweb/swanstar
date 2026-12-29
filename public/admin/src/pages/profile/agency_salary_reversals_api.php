<?php
/**
 * Admin API — Agency Salary Reversals and Pre-Reversal Withdrawal Audit.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
require_once __DIR__ . '/../../../../agency_salary_reversal_helper.php';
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

function asr_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function asr_ok(array $data = []): void
{
    echo json_encode(['status' => 'success'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    asr_fail('Unauthorized', 401);
}
if (!check_access('agency_salary_payouts')) {
    asr_fail('Access denied', 403);
}

agency_salary_ensure_schema($conn);

$req = array_merge($_GET, $_POST);
$action = strtolower(trim((string) ($req['action'] ?? 'list')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

// Primary backup table for 2026-09-H2 reversal
$backupTable = 'agency_host_salary_payouts_backup_2026_09_H2';

// Check if backup table exists
$chkTable = $conn->query("SHOW TABLES LIKE '$backupTable'");
$hasBackupTable = ($chkTable && $chkTable->num_rows > 0);

if (!$hasBackupTable) {
    if ($action === 'meta') {
        asr_ok([
            'periods' => ['2026-09-H2'],
            'countries' => [],
            'default_period' => '2026-09-H2',
            'locked_country' => $lockedCountry,
            'has_table' => false
        ]);
    } else {
        asr_fail('Reversal backup table not found in database.', 404);
    }
}

if ($action === 'meta') {
    // Distinct countries from backup table
    $countries = [];
    $seen = [];
    $res = $conn->query("
        SELECT DISTINCT TRIM(a.country) AS country
        FROM `$backupTable` b
        JOIN agencies a ON a.id = b.agency_id
        WHERE a.country IS NOT NULL AND TRIM(a.country) <> ''
        ORDER BY country ASC
    ");
    while ($res && ($row = $res->fetch_assoc())) {
        $c = trim((string) $row['country']);
        if ($c === '') continue;
        $canon = function_exists('agency_salary_country_canonical') ? agency_salary_country_canonical($c) : $c;
        if (!isset($seen[$canon])) {
            $seen[$canon] = true;
            $countries[] = $canon;
        }
    }
    asr_ok([
        'periods' => ['2026-09-H2'],
        'countries' => $countries,
        'default_period' => '2026-09-H2',
        'locked_country' => $lockedCountry,
        'has_table' => true
    ]);
}

if ($action !== 'list') {
    asr_fail('Invalid action. Use list or meta');
}

$period = trim((string) ($req['period'] ?? '2026-09-H2'));
$country = $lockedCountry !== '' ? $lockedCountry : trim((string) ($req['country'] ?? ''));
$filterType = trim((string) ($req['filter_type'] ?? 'withdrawn_minus'));
$search = trim((string) ($req['search'] ?? ''));
$page = max(1, (int) ($req['page'] ?? 1));
$perPage = (int) ($req['per_page'] ?? 25);
if ($perPage < 5) $perPage = 25;
if ($perPage > 500) $perPage = 500;

// Fetch processed audit rows using asr_fetch_data()
$processedRows = asr_fetch_data($conn, $country, $filterType, $search, $period);

// Summary across filtered rows
$summary = asr_calculate_summary($processedRows);
$totalCount = $summary['total_agencies'];

// Pagination slice
$totalPages = max(1, (int) ceil($totalCount / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$pageRows = array_slice($processedRows, $offset, $perPage);

asr_ok([
    'period' => $period,
    'country' => $country,
    'filter_type' => $filterType,
    'summary' => $summary,
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $totalCount,
        'total_pages' => $totalPages,
    ],
    'rows' => $pageRows
]);
