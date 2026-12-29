<?php
/**
 * Mall Send / Purchase History API
 * action=list|delete
 */

include 'config.php';
require_once __DIR__ . '/mall_history_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$headers = function_exists('getallheaders') ? getallheaders() : [];
$token = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($token !== "Bearer $API_TOKEN") {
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
    mall_history_backfill($conn);

    $sourceType = $_GET['source_type'] ?? $input['source_type'] ?? null;
    $page = (int) ($_GET['page'] ?? $input['page'] ?? 1);
    $limit = (int) ($_GET['limit'] ?? $input['limit'] ?? 50);

    $allowed = ['user_purchase', 'admin_send', 'sub_admin_send'];
    if ($sourceType !== null && $sourceType !== '' && !in_array($sourceType, $allowed, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid source_type']);
        exit;
    }

    $result = mall_history_list($conn, $sourceType ?: null, $page, $limit);
    echo json_encode([
        'status' => 'success',
        'data' => $result,
    ]);
    exit;
}

if ($action === 'delete') {
    $historyId = (int) ($input['id'] ?? $_POST['id'] ?? $_GET['id'] ?? 0);
    $result = mall_history_delete($conn, $historyId);
    echo json_encode($result);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
