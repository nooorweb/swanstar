<?php
/**
 * Edit Rooms-Tab Launch Banner (Admin API)
 * POST — requires Bearer token
 *
 * Fields: id (required), title, country, redirect_url, sort_order, is_active, image (file, optional)
 */
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

include __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/rooms_launch_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/country_visibility_helper.php';

banner_api_require_token();

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid banner id']);
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (function_exists('ensure_db_connection')) {
        $conn = ensure_db_connection();
    }
}

rooms_launch_banner_ensure_schema($conn);

// Load existing row
$check = $conn->prepare('SELECT * FROM rooms_launch_banners WHERE id = ? LIMIT 1');
if (!$check) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB error']);
    exit;
}
$check->bind_param('i', $id);
$check->execute();
$row = $check->get_result()->fetch_assoc();
$check->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Banner not found']);
    exit;
}

$title       = trim((string) ($_POST['title']       ?? $row['title']));
$country     = country_visibility_normalize($_POST['country'] ?? $row['country']) ?? 'Global';
$redirectUrl = normalize_banner_redirect_url($_POST['redirect_url'] ?? (string) $row['redirect_url']);
$sortOrder   = isset($_POST['sort_order']) ? max(0, (int) $_POST['sort_order']) : (int) $row['sort_order'];
$isActive    = isset($_POST['is_active'])  ? ((int) $_POST['is_active'] > 0 ? 1 : 0) : (int) $row['is_active'];
$imagePath   = (string) $row['image_path'];

// Replace image if a new file was uploaded
if (!empty($_FILES['image']['name'])) {
    $uploadDir = banner_upload_filesystem_dir();
    $safe      = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['image']['name']));
    $fileName  = time() . '_' . $safe;
    $target    = $uploadDir . $fileName;

    if (!@move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Image upload failed. Check folder permissions.']);
        exit;
    }

    $imagePath = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $fileName;
}

$stmt = $conn->prepare('
    UPDATE rooms_launch_banners
    SET title = ?, image_path = ?, redirect_url = ?, country = ?, sort_order = ?, is_active = ?
    WHERE id = ?
');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB prepare failed']);
    exit;
}

$stmt->bind_param('ssssiii', $title, $imagePath, $redirectUrl, $country, $sortOrder, $isActive, $id);

if ($stmt->execute()) {
    $stmt->close();
    rooms_launch_banner_clear_cache();
    echo json_encode([
        'status'  => 'success',
        'message' => 'Banner updated successfully',
        'banner'  => [
            'id'           => (string) $id,
            'title'        => $title,
            'image_url'    => $imagePath,
            'redirect_url' => $redirectUrl,
            'country'      => $country,
            'sort_order'   => $sortOrder,
            'is_active'    => $isActive,
        ],
    ]);
} else {
    $stmt->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to update banner']);
}
