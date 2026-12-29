<?php
/**
 * Top Rechargers API — Swan Star Admin Dashboard.
 * Supports Global & Country filtering, individual DP downloads, and DP zip export.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (ob_get_length()) {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? 'list'));

function resolve_dp_path(?string $profileUrl): array
{
    $publicDir = realpath(__DIR__ . '/../../../../');
    $u = trim((string) $profileUrl);
    
    if ($u === '' || $u === 'logo.png' || $u === '/logo.png') {
        return [
            'web_url' => '/logo.png',
            'abs_path' => $publicDir ? $publicDir . DIRECTORY_SEPARATOR . 'logo.png' : '',
            'is_default' => true,
        ];
    }
    
    if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://')) {
        return [
            'web_url' => $u,
            'abs_path' => '',
            'is_default' => false,
        ];
    }
    
    $cleanRel = ltrim($u, '/\\');
    $abs = $publicDir ? $publicDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cleanRel) : '';
    
    if ($abs !== '' && file_exists($abs)) {
        return [
            'web_url' => '/' . str_replace('\\', '/', $cleanRel),
            'abs_path' => $abs,
            'is_default' => false,
        ];
    }
    
    return [
        'web_url' => '/' . str_replace('\\', '/', $cleanRel),
        'abs_path' => $abs,
        'is_default' => false,
    ];
}

// -------------------------------------------------------------
// ACTION: DOWNLOAD SINGLE DP
// -------------------------------------------------------------
if ($action === 'download_dp') {
    $userId = (int) ($_GET['user_id'] ?? 0);
    if ($userId <= 0) {
        http_response_code(400);
        exit('Invalid user ID');
    }
    
    $stmt = $conn->prepare("SELECT id, username, name, profile_url FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        http_response_code(500);
        exit('DB error');
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$user) {
        http_response_code(404);
        exit('User not found');
    }
    
    $dpInfo = resolve_dp_path($user['profile_url'] ?? '');
    $absPath = $dpInfo['abs_path'];
    
    if ($absPath === '' || !file_exists($absPath)) {
        $publicDir = realpath(__DIR__ . '/../../../../');
        $absPath = $publicDir ? $publicDir . DIRECTORY_SEPARATOR . 'logo.png' : '';
    }
    
    if (!file_exists($absPath)) {
        http_response_code(404);
        exit('DP file not found on disk');
    }
    
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => 'image/jpeg',
    };
    
    $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) ($user['name'] ?: $user['username'] ?: 'user'));
    $downloadName = "DP_{$userId}_{$safeName}.{$ext}";
    
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($absPath));
    header('Cache-Control: private, max-age=86400');
    readfile($absPath);
    exit;
}

// -------------------------------------------------------------
// ACTION: DOWNLOAD ALL DPS (ZIP)
// -------------------------------------------------------------
if ($action === 'download_zip') {
    $country = trim((string) ($_GET['country'] ?? ''));
    $period = trim((string) ($_GET['period'] ?? '30days'));
    if ($period === '') {
        $period = '30days';
    }
    $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
    
    $where = ["ct.transaction_type IN ('merchant_to_user', 'play_store_purchase', 'recharge')", "ct.gold_coins_sent > 0"];
    $types = '';
    $params = [];
    
    if ($country !== '' && strcasecmp($country, 'all') !== 0 && strcasecmp($country, 'global') !== 0) {
        $where[] = "u.country = ?";
        $types .= 's';
        $params[] = $country;
    }
    
    if ($period === '30days' || $period === '1month') {
        $where[] = "ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    } elseif ($period === 'month') {
        $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00')";
    } elseif ($period === 'today') {
        $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00')";
    }
    
    $sql = "
        SELECT 
            ct.receiver_id AS user_id,
            COALESCE(u.unique_user_id, ct.receiver_id) AS unique_user_id,
            COALESCE(u.name, 'User') AS name,
            COALESCE(u.country, 'Unknown') AS country,
            COALESCE(u.profile_url, '') AS profile_url,
            SUM(ct.gold_coins_sent) AS total_coins
        FROM coin_transactions ct
        LEFT JOIN users u ON u.id = ct.receiver_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY ct.receiver_id, u.unique_user_id, u.name, u.country, u.profile_url
        ORDER BY total_coins DESC
        LIMIT ?
    ";
    
    $types .= 'i';
    $params[] = $limit;
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $users = [];
    }
    
    if (empty($users)) {
        http_response_code(404);
        exit('No recharge users found for the selected filter');
    }
    
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('ZipArchive not supported on this PHP server');
    }
    
    $tmpZip = tempnam(sys_get_temp_dir(), 'swanstar_dps_');
    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        exit('Failed to create zip archive');
    }
    
    $rank = 1;
    $added = 0;
    foreach ($users as $u) {
        $dpInfo = resolve_dp_path($u['profile_url'] ?? '');
        $abs = $dpInfo['abs_path'];
        if ($abs !== '' && file_exists($abs)) {
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION)) ?: 'jpg';
            $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $u['name']);
            $entryName = sprintf("Rank_%02d_ID_%d_%s.%s", $rank, $u['user_id'], $safeName, $ext);
            $zip->addFile($abs, $entryName);
            $added++;
        }
        $rank++;
    }
    $zip->close();
    
    if ($added === 0 || !file_exists($tmpZip)) {
        @unlink($tmpZip);
        http_response_code(404);
        exit('No profile images could be packaged');
    }
    
    $tag = ($country !== '' && strcasecmp($country, 'all') !== 0 && strcasecmp($country, 'global') !== 0)
        ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $country)
        : 'Global';
    $zipDownloadName = "SwanStar_Top_Rechargers_DPs_{$tag}_" . date('Ymd_His') . ".zip";
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zipDownloadName . '"');
    header('Content-Length: ' . filesize($tmpZip));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    readfile($tmpZip);
    @unlink($tmpZip);
    exit;
}

// -------------------------------------------------------------
// JSON RESPONSES
// -------------------------------------------------------------
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// ACTION: COUNTRIES LIST
if ($action === 'countries') {
    $res = $conn->query("
        SELECT 
            COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country,
            COUNT(DISTINCT ct.receiver_id) AS user_count,
            SUM(ct.gold_coins_sent) AS total_recharge
        FROM coin_transactions ct
        LEFT JOIN users u ON u.id = ct.receiver_id
        WHERE ct.transaction_type IN ('merchant_to_user', 'play_store_purchase', 'recharge')
          AND ct.gold_coins_sent > 0
        GROUP BY country
        ORDER BY total_recharge DESC
    ");
    
    $countries = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $countries[] = [
                'country' => $row['country'],
                'user_count' => (int) $row['user_count'],
                'total_coins' => (float) $row['total_recharge'],
                'total_usd' => round(((float) $row['total_recharge']) / 1000000, 2),
            ];
        }
    }
    
    echo json_encode(['status' => 'success', 'data' => $countries], JSON_UNESCAPED_UNICODE);
    exit;
}

// ACTION: LIST (DEFAULT)
$country = trim((string) ($_GET['country'] ?? ''));
$period = trim((string) ($_GET['period'] ?? '30days'));
if ($period === '') {
    $period = '30days';
}
$limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
$search = trim((string) ($_GET['search'] ?? ''));

$where = ["ct.transaction_type IN ('merchant_to_user', 'play_store_purchase', 'recharge')", "ct.gold_coins_sent > 0"];
$types = '';
$params = [];

if ($country !== '' && strcasecmp($country, 'all') !== 0 && strcasecmp($country, 'global') !== 0) {
    $where[] = "u.country = ?";
    $types .= 's';
    $params[] = $country;
}

if ($period === '30days' || $period === '1month') {
    $where[] = "ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($period === 'month') {
    $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00')";
} elseif ($period === 'today') {
    $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00')";
}

if ($search !== '') {
    $where[] = "(u.name LIKE ? OR u.username LIKE ? OR ct.receiver_id = ? OR u.unique_user_id = ?)";
    $like = '%' . $search . '%';
    $intSearch = (int) $search;
    $types .= 'ssis';
    $params[] = $like;
    $params[] = $like;
    $params[] = $intSearch;
    $params[] = $search;
}

$sql = "
    SELECT 
        ct.receiver_id AS user_id,
        COALESCE(u.unique_user_id, ct.receiver_id) AS unique_user_id,
        COALESCE(u.name, 'User') AS name,
        COALESCE(u.username, '') AS username,
        COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country,
        COALESCE(u.profile_url, '') AS profile_url,
        COALESCE(u.wealth_level, 1) AS wealth_level,
        COALESCE(u.vip_level, 0) AS vip_level,
        COALESCE(u.svip_level, 0) AS svip_level,
        SUM(ct.gold_coins_sent) AS total_coins,
        COUNT(*) AS tx_count,
        MAX(ct.created_at) AS last_recharge_at
    FROM coin_transactions ct
    LEFT JOIN users u ON u.id = ct.receiver_id
    WHERE " . implode(' AND ', $where) . "
    GROUP BY ct.receiver_id, u.unique_user_id, u.name, u.username, u.country, u.profile_url, u.wealth_level, u.vip_level, u.svip_level
    ORDER BY total_coins DESC
    LIMIT ?
";

$types .= 'i';
$params[] = $limit;

$stmt = $conn->prepare($sql);
$data = [];
$totalRechargeCoins = 0.0;

if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $rank = 1;
    foreach ($rows as $row) {
        $coins = (float) $row['total_coins'];
        $totalRechargeCoins += $coins;
        $dpInfo = resolve_dp_path($row['profile_url'] ?? '');
        
        $data[] = [
            'rank' => $rank,
            'user_id' => (int) $row['user_id'],
            'unique_user_id' => (string) $row['unique_user_id'],
            'name' => (string) $row['name'],
            'username' => (string) $row['username'],
            'country' => (string) $row['country'],
            'dp_url' => $dpInfo['web_url'],
            'dp_has_file' => !empty($dpInfo['abs_path']) && file_exists($dpInfo['abs_path']),
            'wealth_level' => (int) $row['wealth_level'],
            'vip_level' => (int) $row['vip_level'],
            'svip_level' => (int) $row['svip_level'],
            'total_coins' => $coins,
            'total_coins_formatted' => number_format($coins, 0),
            'total_usd' => round($coins / 1000000, 2),
            'total_usd_formatted' => '$' . number_format($coins / 1000000, 2),
            'tx_count' => (int) $row['tx_count'],
            'last_recharge_at' => $row['last_recharge_at'],
            'download_dp_url' => 'top_rechargers_api.php?action=download_dp&user_id=' . $row['user_id'],
        ];
        $rank++;
    }
}

$summary = [
    'count' => count($data),
    'total_coins' => $totalRechargeCoins,
    'total_coins_formatted' => number_format($totalRechargeCoins, 0),
    'total_usd' => round($totalRechargeCoins / 1000000, 2),
    'total_usd_formatted' => '$' . number_format($totalRechargeCoins / 1000000, 2),
    'top_user' => !empty($data) ? $data[0]['name'] : 'N/A',
    'filter_country' => $country !== '' ? $country : 'Global (All Countries)',
    'filter_period' => $period,
];

echo json_encode([
    'status' => 'success',
    'data' => $data,
    'summary' => $summary,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
