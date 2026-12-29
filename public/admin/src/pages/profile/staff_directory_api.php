<?php
/**
 * Staff Directory API — Swan Star Admin Dashboard.
 * Returns filtered, paginated staff roster and summary counts.
 */

ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../staff_directory_helper.php';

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

function sdir_fail(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function sdir_ok(array $data = [], string $message = 'OK'): void
{
    echo json_encode(['status' => 'success', 'message' => $message] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    sdir_fail('Unauthorized', 401);
}

if (!check_access('staff_directory')) {
    sdir_fail('Access denied', 403);
}

// Scoping for country admins
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGodAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isGodAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

$action = trim((string) ($_REQUEST['action'] ?? 'fetch_staff'));

if ($action === 'fetch_staff' || $action === 'fetch_summary') {
    $country = trim((string) ($_REQUEST['country'] ?? 'Pakistan'));
    if ($lockedCountry !== '') {
        $country = $lockedCountry;
    }

    $role = trim((string) ($_REQUEST['role'] ?? 'all'));
    $search = trim((string) ($_REQUEST['search'] ?? ''));
    $page = max(1, (int) ($_REQUEST['page'] ?? 1));
    $perPage = (int) ($_REQUEST['per_page'] ?? 25);
    if ($perPage <= 0) {
        $perPage = 25;
    }
    if ($perPage > 500) {
        $perPage = 500;
    }

    $res = staff_directory_fetch($conn, [
        'country' => $country,
        'role' => $role,
        'search' => $search,
        'include_admin_panel' => true,
    ]);

    $total = $res['total'];
    $totalPages = (int) ceil($total / $perPage);
    if ($totalPages < 1) {
        $totalPages = 1;
    }
    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $perPage;
    $pagedData = array_slice($res['staff'], $offset, $perPage);

    sdir_ok([
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'summary' => $res['summary'],
        'countries' => $res['countries'],
        'locked_country' => $lockedCountry,
        'data' => $pagedData,
    ]);
}

sdir_fail('Unknown action: ' . htmlspecialchars($action));
