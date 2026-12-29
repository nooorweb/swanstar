<?php
/**
 * ADMIN MIC THEME API
 * Theme + separate duration/price packages (1 day, 2 days, ...).
 *
 * create_theme          admin_id, name, theme_file
 * add_duration_price    admin_id, theme_id, days, price_coins
 * update_duration_price admin_id, duration_id, days?, price_coins?, is_active?
 * delete_duration_price admin_id, duration_id
 * list_themes           admin_id
 * update_theme          admin_id, theme_id, name?, is_active?, files?
 * delete_theme          admin_id, theme_id
 * purchase_report       admin_id
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/mic_theme_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

mic_theme_ensure_tables($conn);
$req = mic_theme_request_data();
$action = trim((string) ($req['action'] ?? $_GET['action'] ?? ''));

if ($action === '') {
    mic_theme_json(200, [
        'API_Title' => 'Admin Mic Theme API',
        'actions' => [
            'add_package', 'create_theme', 'add_duration_price', 'update_duration_price', 'delete_duration_price',
            'list_themes', 'list_packages', 'update_theme', 'delete_theme', 'purchase_report',
        ],
    ]);
}

$adminId = (int) ($req['admin_id'] ?? 0);
if ($adminId <= 0 || !mic_theme_verify_admin($conn, $adminId)) {
    mic_theme_json(403, ['status' => 'error', 'message' => 'Valid admin_id required']);
}

function mic_theme_upload_file(string $field): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $file = $_FILES[$field];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svga', 'mp4'];
    if (!in_array($ext, $allowed, true)) {
        throw new Exception('Invalid file type for ' . $field);
    }
    if ($file['size'] > 15 * 1024 * 1024) {
        throw new Exception('File too large (max 15MB)');
    }
    $dir = __DIR__ . '/uploads/mic_themes/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = 'mic_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $dir . $name;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new Exception('Upload failed');
    }
    return 'uploads/mic_themes/' . $name;
}

if ($action === 'list_themes' || $action === 'list_packages') {
    if ($action === 'list_packages') {
        $packages = mic_theme_list_packages($conn, false);
        mic_theme_json(200, ['status' => 'success', 'data' => ['packages' => $packages, 'count' => count($packages)]]);
    }
    $q = $conn->query('SELECT * FROM mic_themes ORDER BY id DESC');
    $rows = [];
    while ($r = $q->fetch_assoc()) {
        $tid = (int) $r['id'];
        $prices = mic_theme_get_duration_prices($conn, $tid, false);
        $rows[] = mic_theme_format_row($r, $prices);
    }
    mic_theme_json(200, ['status' => 'success', 'data' => ['themes' => $rows, 'count' => count($rows)]]);
}

if ($action === 'add_package') {
    $name = trim((string) ($req['name'] ?? ''));
    $days = (int) ($req['days'] ?? 0);
    $price = (float) ($req['price_coins'] ?? 0);
    $themeKey = trim((string) ($req['theme_key'] ?? ''));
    if ($name === '' || $days < 1 || $days > 365) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'name and days (1-365) are required']);
    }
    if ($price < 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'price_coins must be >= 0']);
    }
    if ($themeKey === '') {
        $themeKey = mic_theme_slug_key($name);
    }
    $zero = 0.0;
    $emptyFile = '';
    $stmt = $conn->prepare('INSERT INTO mic_themes (name, theme_key, price_per_day, theme_file, preview_file, created_by_admin) VALUES (?, ?, ?, ?, ?, ?)');
    $preview = '';
    $stmt->bind_param('ssdssi', $name, $themeKey, $zero, $emptyFile, $preview, $adminId);
    $stmt->execute();
    $themeId = (int) $stmt->insert_id;
    $stmt->close();
    $pstmt = $conn->prepare('INSERT INTO mic_theme_duration_prices (theme_id, days, price_coins) VALUES (?, ?, ?)');
    $pstmt->bind_param('iid', $themeId, $days, $price);
    $pstmt->execute();
    $packageId = (int) $pstmt->insert_id;
    $pstmt->close();
    mic_theme_json(200, [
        'status' => 'success',
        'message' => 'Mic theme package added',
        'data' => mic_theme_format_package([
            'id' => $themeId,
            'name' => $name,
            'theme_key' => $themeKey,
        ], [
            'id' => $packageId,
            'days' => $days,
            'price_coins' => $price,
        ]),
    ]);
}

if ($action === 'create_theme') {
    $name = trim((string) ($req['name'] ?? ''));
    if ($name === '') {
        mic_theme_json(400, ['status' => 'error', 'message' => 'name is required']);
    }
    $themeKey = trim((string) ($req['theme_key'] ?? ''));
    if ($themeKey === '') {
        $themeKey = mic_theme_slug_key($name);
    }
    try {
        $themeFile = mic_theme_upload_file('theme_file');
        $previewFile = mic_theme_upload_file('preview_file') ?? '';
        if (!$themeFile) {
            $themeFile = '';
        }
        $zero = 0.0;
        $stmt = $conn->prepare('INSERT INTO mic_themes (name, theme_key, price_per_day, theme_file, preview_file, created_by_admin) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssdssi', $name, $themeKey, $zero, $themeFile, $previewFile, $adminId);
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
        mic_theme_json(200, [
            'status' => 'success',
            'message' => 'Mic theme created — now add duration prices (1 day, 2 days, etc.)',
            'data' => ['theme_id' => $id, 'name' => $name, 'theme_url' => mic_theme_public_url($themeFile)],
        ]);
    } catch (Throwable $e) {
        mic_theme_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

if ($action === 'add_duration_price') {
    $themeId = (int) ($req['theme_id'] ?? 0);
    $days = (int) ($req['days'] ?? 0);
    $price = (float) ($req['price_coins'] ?? 0);
    if ($themeId <= 0 || $days < 1 || $days > 365) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'theme_id and days (1-365) required']);
    }
    if ($price < 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'price_coins must be >= 0']);
    }
    $chk = $conn->prepare('SELECT id FROM mic_themes WHERE id = ? LIMIT 1');
    $chk->bind_param('i', $themeId);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        mic_theme_json(404, ['status' => 'error', 'message' => 'Theme not found']);
    }
    $chk->close();
    $stmt = $conn->prepare('INSERT INTO mic_theme_duration_prices (theme_id, days, price_coins) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE price_coins = VALUES(price_coins), is_active = 1');
    $stmt->bind_param('iid', $themeId, $days, $price);
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    mic_theme_json(200, [
        'status' => 'success',
        'message' => 'Duration price saved',
        'data' => [
            'duration_id' => $id,
            'theme_id' => $themeId,
            'days' => $days,
            'price_coins' => $price,
            'label' => $days === 1 ? '1 Day' : ($days . ' Days'),
        ],
    ]);
}

if ($action === 'update_duration_price') {
    $durationId = (int) ($req['duration_id'] ?? 0);
    if ($durationId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'duration_id required']);
    }
    $cur = $conn->prepare('SELECT * FROM mic_theme_duration_prices WHERE id = ? LIMIT 1');
    $cur->bind_param('i', $durationId);
    $cur->execute();
    $row = $cur->get_result()->fetch_assoc();
    $cur->close();
    if (!$row) {
        mic_theme_json(404, ['status' => 'error', 'message' => 'Duration price not found']);
    }
    $days = isset($req['days']) ? (int) $req['days'] : (int) $row['days'];
    $price = isset($req['price_coins']) ? (float) $req['price_coins'] : (float) $row['price_coins'];
    $isActive = isset($req['is_active']) ? (int) $req['is_active'] : (int) $row['is_active'];
    $stmt = $conn->prepare('UPDATE mic_theme_duration_prices SET days = ?, price_coins = ?, is_active = ? WHERE id = ?');
    $stmt->bind_param('idii', $days, $price, $isActive, $durationId);
    $stmt->execute();
    $stmt->close();
    mic_theme_json(200, ['status' => 'success', 'message' => 'Duration price updated']);
}

if ($action === 'delete_duration_price') {
    $durationId = (int) ($req['duration_id'] ?? 0);
    if ($durationId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'duration_id required']);
    }
    $stmt = $conn->prepare('UPDATE mic_theme_duration_prices SET is_active = 0 WHERE id = ?');
    $stmt->bind_param('i', $durationId);
    $stmt->execute();
    $stmt->close();
    mic_theme_json(200, ['status' => 'success', 'message' => 'Duration price removed']);
}

if ($action === 'update_theme') {
    $themeId = (int) ($req['theme_id'] ?? 0);
    if ($themeId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'theme_id required']);
    }
    $cur = $conn->prepare('SELECT * FROM mic_themes WHERE id = ? LIMIT 1');
    $cur->bind_param('i', $themeId);
    $cur->execute();
    $row = $cur->get_result()->fetch_assoc();
    $cur->close();
    if (!$row) {
        mic_theme_json(404, ['status' => 'error', 'message' => 'Theme not found']);
    }
    $name = trim((string) ($req['name'] ?? $row['name']));
    $isActive = isset($req['is_active']) ? (int) $req['is_active'] : (int) $row['is_active'];
    $themeFile = $row['theme_file'];
    $previewFile = $row['preview_file'];
    try {
        $newTheme = mic_theme_upload_file('theme_file');
        if ($newTheme) {
            $themeFile = $newTheme;
        }
        $newPreview = mic_theme_upload_file('preview_file');
        if ($newPreview) {
            $previewFile = $newPreview;
        }
        $price = (float) $row['price_per_day'];
        $stmt = $conn->prepare('UPDATE mic_themes SET name = ?, price_per_day = ?, theme_file = ?, preview_file = ?, is_active = ? WHERE id = ?');
        $stmt->bind_param('sdssii', $name, $price, $themeFile, $previewFile, $isActive, $themeId);
        $stmt->execute();
        $stmt->close();
        $prices = mic_theme_get_duration_prices($conn, $themeId, false);
        mic_theme_json(200, [
            'status' => 'success',
            'message' => 'Mic theme updated',
            'data' => mic_theme_format_row(array_merge($row, [
                'name' => $name,
                'theme_file' => $themeFile,
                'preview_file' => $previewFile,
                'is_active' => $isActive,
            ]), $prices),
        ]);
    } catch (Throwable $e) {
        mic_theme_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

if ($action === 'delete_theme') {
    $themeId = (int) ($req['theme_id'] ?? 0);
    if ($themeId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'theme_id required']);
    }
    $stmt = $conn->prepare('UPDATE mic_themes SET is_active = 0 WHERE id = ?');
    $stmt->bind_param('i', $themeId);
    $stmt->execute();
    $stmt->close();
    mic_theme_json(200, ['status' => 'success', 'message' => 'Mic theme deactivated']);
}

if ($action === 'purchase_report') {
    $limit = min(500, max(1, (int) ($req['limit'] ?? 100)));
    $offset = max(0, (int) ($req['offset'] ?? 0));
    $stmt = $conn->prepare('
        SELECT p.*, t.name AS theme_name, u.name AS user_name
        FROM mic_theme_purchases p
        JOIN mic_themes t ON t.id = p.theme_id
        LEFT JOIN users u ON u.id = p.user_id
        ORDER BY p.purchased_at DESC
        LIMIT ? OFFSET ?
    ');
    $stmt->bind_param('ii', $limit, $offset);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $stmt->close();
    mic_theme_json(200, ['status' => 'success', 'data' => ['purchases' => $rows, 'count' => count($rows)]]);
}

mic_theme_json(400, ['status' => 'error', 'message' => 'Invalid action']);
