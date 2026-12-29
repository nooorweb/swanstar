<?php
/**
 * ADMIN USER VERIFICATION API (Sukoon verified tick)
 * Verify / unverify users — sets users.is_verified
 */

include 'config.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'Admin User Verification API',
        'Description' => 'Grant or remove admin verification tick (blue tick) on user profiles.',
        'Base_URL' => '/admin_user_verification_api.php',
        'Actions' => [
            'get_all_users' => ['fields' => ['search', 'limit', 'offset', 'verification_filter (all|verified|unverified)']],
            'get_verification_status' => ['fields' => ['target_user_id']],
            'verify_user' => ['auth' => 'admin_id', 'fields' => ['admin_id', 'target_user_id']],
            'unverify_user' => ['auth' => 'admin_id', 'fields' => ['admin_id', 'target_user_id']],
            'set_verification' => ['auth' => 'admin_id', 'fields' => ['admin_id', 'target_user_id', 'is_verified (0|1)']],
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$admin_id = isset($_REQUEST['admin_id']) ? (int) $_REQUEST['admin_id'] : 0;
$target_user_id = isset($_REQUEST['target_user_id']) ? (int) $_REQUEST['target_user_id'] : 0;
$search = trim($_REQUEST['search'] ?? '');
$limit = isset($_REQUEST['limit']) ? (int) $_REQUEST['limit'] : 50;
$offset = isset($_REQUEST['offset']) ? (int) $_REQUEST['offset'] : 0;
$verification_filter = trim($_REQUEST['verification_filter'] ?? 'all');
$is_verified = isset($_REQUEST['is_verified']) ? (int) $_REQUEST['is_verified'] : 1;

$readActions = ['get_all_users', 'get_verification_status'];
$writeActions = ['verify_user', 'unverify_user', 'set_verification'];
$validActions = array_merge($readActions, $writeActions);

if ($action === '' || !in_array($action, $validActions, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    exit;
}

function verification_verify_platform_admin(mysqli $conn, int $admin_id): bool
{
    $admin_id = admin_staff_resolve_id($admin_id);
    if ($admin_id <= 0) {
        return false;
    }
    $admin = admin_staff_fetch($conn, $admin_id);
    if (!$admin || (isset($admin['is_active']) && (int) $admin['is_active'] === 0)) {
        return false;
    }
    // Panel page maps to user_management; also allow god admin + common staff roles.
    if (admin_staff_has_key($conn, $admin, 'user_management')) {
        return true;
    }
    $role = admin_staff_role($admin);
    return in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
}

if (in_array($action, $writeActions, true)) {
    $admin_id = admin_staff_resolve_id($admin_id);
    if ($admin_id <= 0 || !verification_verify_platform_admin($conn, $admin_id)) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Admin authentication required']);
        exit;
    }
}

switch ($action) {
    case 'get_all_users':
        $data = user_verification_fetch_users_admin($conn, $search, $limit, $offset, $verification_filter);
        echo json_encode(['status' => 'success', 'message' => 'Users loaded', 'data' => $data]);
        break;

    case 'get_verification_status':
        if ($target_user_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'target_user_id is required']);
            break;
        }
        $info = user_verification_get($conn, $target_user_id);
        if (empty($info['ok'])) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => $info['message'] ?? 'User not found']);
            break;
        }
        echo json_encode(['status' => 'success', 'message' => 'Verification status', 'data' => $info]);
        break;

    case 'verify_user':
        if ($target_user_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'target_user_id is required']);
            break;
        }
        $result = user_verification_set($conn, $target_user_id, 1, $admin_id);
        echo json_encode([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'] ?? 'Update failed',
            'data' => $result,
        ]);
        break;

    case 'unverify_user':
        if ($target_user_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'target_user_id is required']);
            break;
        }
        $result = user_verification_set($conn, $target_user_id, 0, $admin_id);
        echo json_encode([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'] ?? 'Update failed',
            'data' => $result,
        ]);
        break;

    case 'set_verification':
        if ($target_user_id <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'target_user_id is required']);
            break;
        }
        $result = user_verification_set($conn, $target_user_id, $is_verified, $admin_id);
        echo json_encode([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'] ?? 'Update failed',
            'data' => $result,
        ]);
        break;
}
