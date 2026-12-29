<?php
/**
 * Delete Rooms-Tab Launch Banner (Admin API)
 * POST — requires Bearer token
 *
 * Fields: id (required)
 */
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

include __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/rooms_launch_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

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

$check = $conn->prepare('SELECT id FROM rooms_launch_banners WHERE id = ? LIMIT 1');
if (!$check) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB error']);
    exit;
}
$check->bind_param('i', $id);
$check->execute();
$exists = $check->get_result()->num_rows > 0;
$check->close();

if (!$exists) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'No banner found with this ID']);
    exit;
}

$stmt = $conn->prepare('DELETE FROM rooms_launch_banners WHERE id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB prepare failed']);
    exit;
}
$stmt->bind_param('i', $id);

if ($stmt->execute()) {
    $stmt->close();
    rooms_launch_banner_clear_cache();
    echo json_encode([
        'status'     => 'success',
        'message'    => 'Banner deleted successfully',
        'deleted_id' => $id,
    ]);
} else {
    $stmt->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to delete banner']);
}
