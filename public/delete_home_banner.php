<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');

include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_require_token();

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing or invalid banner id']);
    exit;
}

$check = $conn->query("SELECT id FROM banners WHERE id = '$id' LIMIT 1");
if (!$check || $check->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'No banner found with this ID']);
    exit;
}

if ($conn->query("DELETE FROM banners WHERE id = '$id' LIMIT 1")) {
    banner_api_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Banner deleted successfully',
        'deleted_id' => $id,
    ]);
    exit;
}

http_response_code(500);
echo json_encode(['status' => 'error', 'message' => 'Failed to delete banner']);
