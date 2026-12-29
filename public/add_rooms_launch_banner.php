<?php
/**
 * Add Rooms-Tab Launch Banner (Admin API)
 * POST — requires Bearer token
 *
 * Fields: title, country, redirect_url, sort_order, is_active, image (file)
 */
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

include __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/rooms_launch_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/country_visibility_helper.php';

banner_api_require_token();

$title       = trim((string) ($_POST['title']       ?? ''));
$country     = country_visibility_normalize($_POST['country'] ?? '') ?? 'Global';
$redirectUrl = normalize_banner_redirect_url($_POST['redirect_url'] ?? '');
$sortOrder   = max(0, (int) ($_POST['sort_order'] ?? 0));
$isActive    = isset($_POST['is_active']) ? ((int) $_POST['is_active'] > 0 ? 1 : 0) : 1;

if (empty($_FILES['image']['name'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Banner image is required']);
    exit;
}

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

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (function_exists('ensure_db_connection')) {
        $conn = ensure_db_connection();
    }
}

rooms_launch_banner_ensure_schema($conn);

$stmt = $conn->prepare('
    INSERT INTO rooms_launch_banners (title, image_path, redirect_url, country, sort_order, is_active)
    VALUES (?, ?, ?, ?, ?, ?)
');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB prepare failed: ' . $conn->error]);
    exit;
}

$stmt->bind_param('ssssii', $title, $imagePath, $redirectUrl, $country, $sortOrder, $isActive);

if ($stmt->execute()) {
    $newId = $conn->insert_id;
    $stmt->close();
    rooms_launch_banner_clear_cache();
    echo json_encode([
        'status'  => 'success',
        'message' => 'Banner added successfully',
        'banner'  => [
            'id'           => (string) $newId,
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
    echo json_encode(['status' => 'error', 'message' => 'DB insert failed']);
}
