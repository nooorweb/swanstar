<?php
/**
 * ADMIN SEND ITEM API
 * Allows admin to send mall items to users without charging them
 * No admin authentication required for simplicity
 */

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mall_history_helpers.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';
mall_schema_ensure($conn);
if (!isset($conn) || !($conn instanceof mysqli)) {
    die(json_encode(["status" => "error", "message" => "Database connection failed"]));
}
$conn->set_charset("utf8mb4");

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Capture input
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$req = array_merge($_GET, $_POST, $input);

// Get parameters — keep raw receiver id (unique display id), resolve after auth
$user_id_raw = trim((string) ($req['user_id'] ?? $req['target_user_id'] ?? ''));
$user_id = 0;
$item_id = (int) ($req['item_id'] ?? 0);
$days = (int) ($req['days'] ?? 7);
$sent_by_admin_id = (int) ($req['sent_by_admin_id'] ?? $req['actor_user_id'] ?? $req['admin_id'] ?? 0);
$sent_by_role = (string) ($req['sent_by_role'] ?? '');

// For testing without POST data
if ($user_id_raw === '' && $item_id == 0 && isset($_GET['test'])) {
    $user_id_raw = trim((string) ($_GET['user_id'] ?? ''));
    $item_id = (int) ($_GET['item_id'] ?? 0);
    $days = (int) ($_GET['days'] ?? 7);
}

// Validate input
if ($user_id_raw === '' || $user_id_raw === '0') {
    echo json_encode(["status" => "error", "message" => "Invalid User ID"]);
    exit;
}

if ($item_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid Item ID"]);
    exit;
}

$flutterActor = null;
$webAdminRow = ($sent_by_admin_id > 0) ? admin_staff_fetch($conn, $sent_by_admin_id) : null;
$flutterStaffKeys = [];
if ($sent_by_admin_id > 0 && flutter_staff_bearer_ok()) {
    $flutterStaffKeys = flutter_staff_role_keys($conn, $sent_by_admin_id);
}
$isFlutterMallStaff = $flutterStaffKeys !== [] && count(array_intersect(
    $flutterStaffKeys,
    ['manager', 'assistant_manager', 'super_admin', 'admin']
)) > 0;
// App staff uses users.id. Web mall_send uses admins.id + Bearer.
// If the numeric id exists in BOTH tables, prefer Flutter staff so Manager/AM
// are not checked against the wrong admins row (HTTP 403).
if ($isFlutterMallStaff) {
    $flutterActor = flutter_staff_require_actor(
        $conn,
        [
            'actor_user_id' => $sent_by_admin_id,
            'admin_id' => $sent_by_admin_id,
        ],
        ['manager', 'assistant_manager', 'super_admin', 'admin'],
        'mall_send'
    );
    // Prefer display unique (Receiver User ID) so "10" ≠ wrong users.id=10
    $user_id = flutter_staff_require_target_country(
        $conn,
        $flutterActor['country'],
        $user_id_raw,
        true
    );
    $sent_by_admin_id = (int) $flutterActor['user']['id'];
    if ($sent_by_role === '') {
        $sent_by_role = $flutterActor['staff_key'];
    }
} else {
    $sent_by_admin_id = admin_staff_resolve_id($sent_by_admin_id);
    if (function_exists('unique_id_resolve_user_id')) {
        require_once __DIR__ . '/unique_id_history_helpers.php';
        $user_id = unique_id_resolve_user_id($conn, $user_id_raw);
    }
    if ($user_id <= 0 && ctype_digit($user_id_raw)) {
        $user_id = (int) $user_id_raw;
    }
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }
    if ($sent_by_admin_id > 0) {
        $mallAdmin = admin_staff_fetch($conn, $sent_by_admin_id);
        if (!$mallAdmin || (isset($mallAdmin['is_active']) && (int) $mallAdmin['is_active'] === 0)) {
            admin_staff_deny('Admin not found or insufficient privileges');
        }
        $role = admin_staff_role($mallAdmin);
        $mallOk = admin_staff_has_key($conn, $mallAdmin, 'mall_send')
            || admin_staff_has_key($conn, $mallAdmin, 'mall')
            || in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
        if (!$mallOk) {
            admin_staff_deny('Admin not found or insufficient privileges');
        }
        admin_staff_require_user($conn, $mallAdmin, (int) $user_id);
    }
}

$reason = trim((string) ($req['reason'] ?? 'admin send'));
$equipNow = !isset($req['equip']) || ((string) $req['equip'] !== '0' && $req['equip'] !== false && $req['equip'] !== 'false');

// Validate duration
if ($days <= 0) {
    $days = 7;
}

// Start transaction
$conn->begin_transaction();

try {
    // 1. Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        throw new Exception("User not found");
    }
    
    // 2. Get item details
    $item_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
    $item_stmt->bind_param("i", $item_id);
    $item_stmt->execute();
    $item_res = $item_stmt->get_result();
    
    if ($item_res->num_rows === 0) {
        throw new Exception("Mall item not found");
    }
    
    $item_data = $item_res->fetch_assoc();
    if (!empty($isFlutterMallStaff) && (int) ($item_data['is_visible'] ?? 1) !== 1) {
        throw new Exception("This item is not available");
    }
    
    // 3. Calculate expiry date
    $expires_at = date('Y-m-d H:i:s', strtotime("+$days days"));
    
    // 4. Add item to backpack
    $insert_backpack = $conn->prepare("
        INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) 
        VALUES (?, ?, ?, ?, ?)
    ");
    
    $category = $item_data['category'] ?? 'general';
    
    $insert_backpack->bind_param("iisss", 
        $user_id, 
        $item_id, 
        $category, 
        $days, 
        $expires_at
    );
    
    if (!$insert_backpack->execute()) {
        throw new Exception("Failed to add item to user's backpack: " . $conn->error);
    }
    
    $backpack_id = $conn->insert_id;

    mall_history_log($conn, [
        'source_type' => mall_history_resolve_source_type($sent_by_admin_id, $sent_by_role),
        'user_id' => $user_id,
        'item_id' => $item_id,
        'backpack_id' => $backpack_id,
        'sent_by_admin_id' => $sent_by_admin_id > 0 ? $sent_by_admin_id : 0,
        'days' => $days,
        'expires_at' => $expires_at,
    ]);
    mall_log_grant_revoke($conn, 'grant', (int) $sent_by_admin_id, (int) $user_id, (int) $item_id, (int) $backpack_id, (int) $days, $reason);
    if (!empty($equipNow) && mall_is_room_headwear($category)) {
        room_headwear_equip_backpack($conn, (int) $user_id, (int) $backpack_id);
    }

    // 6. Commit transaction
    $conn->commit();

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_mall_item_granted')) {
            $img = (string)($item_data['image_url'] ?? $item_data['thumbnail'] ?? $item_data['image'] ?? $item_data['icon'] ?? '');
            admin_notify_mall_item_granted($conn, (int)$user_id, (int)$item_id, (string)$item_data['item_name'], (string)$category, (int)$days, (string)$expires_at, (int)$sent_by_admin_id, $img);
        }
    } catch (Throwable $notifErr) {
        error_log('admin_send_item notification error: ' . $notifErr->getMessage());
    }
    
    // 7. Return success response
    echo json_encode([
        "status" => "success",
        "message" => "Item sent successfully to user!",
        "data" => [
            "user_id" => $user_id,
            "item_id" => $item_id,
            "item_name" => $item_data['item_name'],
            "category" => $category,
            "days" => $days,
            "expires_at" => $expires_at,
            "backpack_id" => $backpack_id,
            "sent_at" => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
    }
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(["status" => "error", "message" => "Request failed"]);
}





