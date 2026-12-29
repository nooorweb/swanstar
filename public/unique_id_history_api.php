<?php
/**
 * Unique User ID Change History API
 * action=list|delete (delete = remove log only, does not revert user ID)
 */

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!mobile_api_token_valid($API_TOKEN)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

$action = $_GET['action'] ?? $_POST['action'] ?? $input['action'] ?? 'list';

if ($action === 'list') {
    unique_id_history_backfill($conn);

    $page = (int) ($_GET['page'] ?? $input['page'] ?? 1);
    $limit = (int) ($_GET['limit'] ?? $input['limit'] ?? 50);
    $result = unique_id_history_list($conn, $page, $limit);
    echo json_encode([
        'status' => 'success',
        'data' => $result,
    ]);
    exit;
}

if ($action === 'delete') {
    $historyId = (int) ($input['id'] ?? $_POST['id'] ?? $_GET['id'] ?? 0);
    $result = unique_id_history_delete($conn, $historyId);
    echo json_encode($result);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
