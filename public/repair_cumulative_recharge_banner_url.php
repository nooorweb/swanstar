<?php
/**
 * Migration & Repair Script: Ensure Cumulative Recharge banner redirect URLs contain {user_id}.
 *
 * Can be run via browser or CLI.
 * Idempotent: safe to run multiple times.
 */
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/api_cache_helper.php';

$base = rtrim(banner_app_base_url(), '/');
$targetUrl = $base . '/cumulative_recharge.php?user_id={user_id}';

$results = [
    'status' => 'success',
    'target_url' => $targetUrl,
    'updated' => [],
];

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection unavailable',
    ]);
    exit;
}

// 1. Table: banners
$bStmt = $conn->query("
    SELECT id, redirect_url 
    FROM banners 
    WHERE redirect_url LIKE '%cumulative_recharge%'
");
$updatedBanners = 0;
if ($bStmt) {
    while ($r = $bStmt->fetch_assoc()) {
        $id = (int) $r['id'];
        $cur = (string) $r['redirect_url'];
        if ($cur !== $targetUrl) {
            $u = $conn->prepare("UPDATE banners SET redirect_url = ? WHERE id = ?");
            if ($u) {
                $u->bind_param('si', $targetUrl, $id);
                $u->execute();
                $u->close();
                $updatedBanners++;
            }
        }
    }
}
$results['updated']['banners'] = $updatedBanners;

// 2. Table: home_banners
$hbCheck = $conn->query("SHOW TABLES LIKE 'home_banners'");
$updatedHomeBanners = 0;
if ($hbCheck && $hbCheck->num_rows > 0) {
    $hbStmt = $conn->query("
        SELECT id, redirect_url 
        FROM home_banners 
        WHERE redirect_url LIKE '%cumulative_recharge%'
    ");
    if ($hbStmt) {
        while ($r = $hbStmt->fetch_assoc()) {
            $id = (int) $r['id'];
            $cur = (string) $r['redirect_url'];
            if ($cur !== $targetUrl) {
                $u = $conn->prepare("UPDATE home_banners SET redirect_url = ? WHERE id = ?");
                if ($u) {
                    $u->bind_param('si', $targetUrl, $id);
                    $u->execute();
                    $u->close();
                    $updatedHomeBanners++;
                }
            }
        }
    }
}
$results['updated']['home_banners'] = $updatedHomeBanners;

// 3. Table: rooms_launch_banners
$rlbCheck = $conn->query("SHOW TABLES LIKE 'rooms_launch_banners'");
$updatedRoomsBanners = 0;
if ($rlbCheck && $rlbCheck->num_rows > 0) {
    $rlbStmt = $conn->query("
        SELECT id, redirect_url 
        FROM rooms_launch_banners 
        WHERE redirect_url LIKE '%cumulative_recharge%'
    ");
    if ($rlbStmt) {
        while ($r = $rlbStmt->fetch_assoc()) {
            $id = (int) $r['id'];
            $cur = (string) $r['redirect_url'];
            if ($cur !== $targetUrl) {
                $u = $conn->prepare("UPDATE rooms_launch_banners SET redirect_url = ? WHERE id = ?");
                if ($u) {
                    $u->bind_param('si', $targetUrl, $id);
                    $u->execute();
                    $u->close();
                    $updatedRoomsBanners++;
                }
            }
        }
    }
}
$results['updated']['rooms_launch_banners'] = $updatedRoomsBanners;

// Invalidate banner API caches
if (function_exists('banner_api_clear_cache')) {
    banner_api_clear_cache();
}

$results['message'] = "Repair complete. Updated cumulative recharge banners to {$targetUrl}.";
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
