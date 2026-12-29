<?php
/**
 * Unified admin password API — Sukoon + Drozly/Oniza + Kingstar.
 * God admin (role=admin) session only.
 */
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin/src/config.php';
require_once __DIR__ . '/admin/src/admin_session_helper.php';
require_once __DIR__ . '/platform_brands_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function pap_json(string $status, string $message, array $data = [], int $code = 200): void
{
    http_response_code($code);
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

admin_touch_activity_or_expire();
admin_load_user_context();

if (empty($_SESSION['user_id'])) {
    pap_json('error', 'Admin login required', [], 401);
}
if (!admin_is_super_admin()) {
    pap_json('error', 'Only main admin (role=admin) can use Platform Password Centre', [], 403);
}

$raw = file_get_contents('php://input');
$json = [];
if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($req['action'] ?? '')));

if ($action === 'status' || $action === '') {
    $brands = [];
    foreach (array_keys(platform_brands_catalog()) as $key) {
        $brands[] = platform_brand_status($key);
    }
    pap_json('success', 'Platform brands', ['brands' => $brands]);
}

if ($action === 'list_admins') {
    $brand = strtolower(trim((string) ($req['brand'] ?? '')));
    if ($brand === '') {
        pap_json('error', 'brand is required', [], 400);
    }
    $connBrand = platform_brand_connect($brand);
    if (!$connBrand instanceof mysqli) {
        pap_json('error', 'Could not connect to ' . $brand . ' database', [], 502);
    }
    pap_json('success', 'Admins loaded', [
        'brand' => $brand,
        'admins' => platform_brand_list_admins($connBrand),
    ]);
}

if ($action === 'change_password') {
    $newPassword = (string) ($req['new_password'] ?? '');
    $confirmPassword = (string) ($req['confirm_password'] ?? '');
    $currentPassword = (string) ($req['current_password'] ?? '');

    if ($newPassword === '' || $confirmPassword === '') {
        pap_json('error', 'new_password and confirm_password are required', [], 400);
    }
    if ($newPassword !== $confirmPassword) {
        pap_json('error', 'Passwords do not match', [], 400);
    }
    if (strlen($newPassword) < 8) {
        pap_json('error', 'Password must be at least 8 characters', [], 400);
    }

    $actorId = (int) ($_SESSION['user_id'] ?? 0);
    if ($currentPassword === '') {
        pap_json('error', 'current_password is required (your logged-in admin password)', [], 400);
    }
    $actorStmt = $conn->prepare('SELECT password FROM admins WHERE id = ? LIMIT 1');
    if (!$actorStmt) {
        pap_json('error', 'Database error', [], 500);
    }
    $actorStmt->bind_param('i', $actorId);
    $actorStmt->execute();
    $actorRow = $actorStmt->get_result()->fetch_assoc();
    $actorStmt->close();
    if (!$actorRow || !password_verify($currentPassword, (string) $actorRow['password'])) {
        pap_json('error', 'Your current admin password is incorrect', [], 403);
    }

    $targets = $req['targets'] ?? [];
    if (is_string($targets)) {
        $targets = array_filter(array_map('trim', explode(',', $targets)));
    }
    if (!is_array($targets) || $targets === []) {
        pap_json('error', 'Select at least one app (targets)', [], 400);
    }

    $adminId = (int) ($req['admin_id'] ?? 0);
    $username = strtolower(trim((string) ($req['username'] ?? '')));
    $byUsername = !empty($req['match_username']);

    $results = [];
    foreach ($targets as $brandRaw) {
        $brand = strtolower(trim((string) $brandRaw));
        if (!isset(platform_brands_catalog()[$brand])) {
            $results[$brand] = ['ok' => false, 'message' => 'Unknown brand'];
            continue;
        }

        $bconn = platform_brand_connect($brand);
        if (!$bconn instanceof mysqli) {
            $results[$brand] = ['ok' => false, 'message' => 'DB connection failed'];
            continue;
        }

        $targetAdminId = $adminId;
        if ($byUsername && $username !== '') {
            $stmt = $bconn->prepare('SELECT id FROM admins WHERE LOWER(username) = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $username);
                $stmt->execute();
                $urow = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $targetAdminId = (int) ($urow['id'] ?? 0);
            }
        }

        if ($targetAdminId <= 0) {
            $results[$brand] = ['ok' => false, 'message' => 'Admin not found on this app'];
            continue;
        }

        $change = platform_brand_change_admin_password($bconn, $targetAdminId, $newPassword);
        $results[$brand] = array_merge($change, ['admin_id' => $targetAdminId]);
    }

    $okCount = count(array_filter($results, static fn($r) => !empty($r['ok'])));
    pap_json($okCount > 0 ? 'success' : 'error', $okCount . ' app(s) updated', [
        'results' => $results,
        'updated_count' => $okCount,
    ], $okCount > 0 ? 200 : 400);
}

pap_json('error', 'Invalid action. Use: status, list_admins, change_password', [], 400);
