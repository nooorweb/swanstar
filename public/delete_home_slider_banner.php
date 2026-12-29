<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/home_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_require_token();
home_banner_ensure_schema($conn);

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid banner id']);
    exit;
}

$check = $conn->query("SELECT id FROM home_banners WHERE id = '$id' LIMIT 1");
if (!$check || $check->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Home slider banner not found']);
    exit;
}

if ($conn->query("DELETE FROM home_banners WHERE id = '$id' LIMIT 1")) {
    home_banner_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Home slider banner deleted successfully',
        'deleted_id' => $id,
    ]);
    exit;
}

http_response_code(500);
echo json_encode(['status' => 'error', 'message' => 'Failed to delete home slider banner']);
