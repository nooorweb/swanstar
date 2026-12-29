<?php
/**
 * MALL MANAGEMENT API
 * Admin panel for managing mall items and categories
 * Endpoint: mall_management.php
 * Method: POST
 * Parameters: action, [item_id, ...other fields]
 * */

include 'config.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';
// Allow CORS
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$mall_log_file = __DIR__ . '/logs/mall_management.log';

// ✅ 1. CAPTURE INPUT (Handles both JSON and FormData)
$json_input = json_decode(file_get_contents('php://input'), true);

// Determine Action
$action = $json_input['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';

// Determine Admin ID (Optional) — Flutter may send APP user id
if (isset($json_input['admin_id'])) {
    $admin_id = intval($json_input['admin_id']);
} elseif (isset($_POST['admin_id'])) {
    $admin_id = intval($_POST['admin_id']);
} elseif (isset($_GET['admin_id'])) {
    $admin_id = intval($_GET['admin_id']);
} else {
    $admin_id = intval($json_input['actor_user_id'] ?? $_POST['actor_user_id'] ?? $_GET['actor_user_id'] ?? 0);
}

// Merge JSON input into POST if valid
if (is_array($json_input) && !empty($json_input)) {
    $_POST = array_merge($_POST, $json_input);
}
$_POST = array_merge($_GET, $_POST);

// ✅ Validate required action
if (empty($action)) {
    logMallManagement('error', 'Missing required field: action', ['post' => $_POST, 'json_input' => $json_input]);
    respondMall([
        "status" => "error", 
        "message" => "Missing required field: action"
    ]);
}

// ✅ Validate action types
$valid_actions = ['create_item', 'update_item', 'delete_item', 'get_item', 'get_all_items', 'get_categories'];
if (!in_array($action, $valid_actions)) {
    logMallManagement('error', 'Invalid action', ['action' => $action]);
    respondMall([
        "status" => "error", 
        "message" => "Invalid action. Use: create_item, update_item, delete_item, get_item, get_all_items, get_categories"
    ]);
}

$readActions = ['get_item', 'get_all_items', 'get_categories'];
$flutterCatalogOk = false;
$webAdminRow = ($admin_id > 0) ? admin_staff_fetch($conn, $admin_id) : null;
$flutterStaffKeys = [];
if ($admin_id > 0 && flutter_staff_bearer_ok()) {
    $flutterStaffKeys = flutter_staff_role_keys($conn, $admin_id);
}
$isFlutterMallStaff = $flutterStaffKeys !== [] && count(array_intersect(
    $flutterStaffKeys,
    ['manager', 'assistant_manager', 'super_admin', 'admin']
)) > 0;
if ($isFlutterMallStaff && in_array($action, $readActions, true)) {
    try {
        flutter_staff_require_actor(
            $conn,
            ['actor_user_id' => $admin_id, 'admin_id' => $admin_id],
            ['manager', 'assistant_manager', 'super_admin', 'admin'],
            ''
        );
        $flutterCatalogOk = true;
    } catch (Throwable $e) {
        $flutterCatalogOk = false;
    }
} elseif (
    !$webAdminRow
    && flutter_staff_bearer_ok()
    && $admin_id > 0
    && in_array($action, $readActions, true)
) {
    try {
        flutter_staff_require_actor(
            $conn,
            ['actor_user_id' => $admin_id, 'admin_id' => $admin_id],
            ['manager', 'assistant_manager', 'super_admin', 'admin'],
            ''
        );
        $flutterCatalogOk = true;
    } catch (Throwable $e) {
        $flutterCatalogOk = false;
    }
}

// ✅ Verify admin privileges (OPTIONAL: Only checks if an admin_id is actually sent)
if ($admin_id > 0 && !$flutterCatalogOk) {
    $needed = in_array($action, $readActions, true) ? 'mall_send' : 'mall';
    $admin = admin_staff_fetch($conn, $admin_id);
    $role = $admin ? admin_staff_role($admin) : '';
    $allowed = $admin && ((int) ($admin['is_active'] ?? 1) === 1) && (
        admin_staff_has_key($conn, $admin, $needed)
        || admin_staff_has_key($conn, $admin, 'mall')
        || admin_staff_has_key($conn, $admin, 'mall_send')
        || in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true)
    );
    if (!$allowed) {
        logMallManagement('error', 'Admin not found or insufficient privileges', ['admin_id' => $admin_id, 'action' => $action]);
        respondMall([
            "status" => "error", 
            "message" => "Admin not found or insufficient privileges"
        ]);
    }
}

/**
 * Handle file upload for mall items
 */
function handleMallFileUpload($file_key, $upload_dir, $allowed_extensions = null) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    
    $file = $_FILES[$file_key];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if ($allowed_extensions === null) {
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    }
    
    if (in_array($file_extension, $allowed_extensions, true)) {
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $filename = uniqid() . '_' . time() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            return $target_path;
        }
    }
    
    return '';
}

/**
 * Handle optional animation upload: one file, either SVGA or MP4.
 * Stored in svga_url column for backward compatibility.
 */
function handleMallAnimationUpload() {
    if (!isset($_FILES['svga_file']) || $_FILES['svga_file']['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $extension = strtolower(pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION));
    if ($extension === 'svga') {
        return handleMallFileUpload('svga_file', 'uploads/mall/svga/', ['svga']);
    }
    if ($extension === 'mp4') {
        return handleMallFileUpload('svga_file', 'uploads/mall/mp4/', ['mp4']);
    }

    return '';
}

function logMallManagement($level, $message, $context = []) {
    global $mall_log_file;

    $log_dir = dirname($mall_log_file);
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }

    $entry = [
        'time' => date('Y-m-d H:i:s'),
        'level' => $level,
        'message' => $message,
        'context' => $context,
    ];

    error_log(json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL, 3, $mall_log_file);
}

function respondMall(array $payload, int $httpCode = 200) {
    http_response_code($httpCode);

    $responseMode = $_POST['response_mode'] ?? '';
    if ($responseMode === 'redirect') {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION['mall_form_flash'] = $payload;

        $returnTo = $_POST['return_to'] ?? '/admin/src/pages/profile/mal.php';
        if (!is_string($returnTo) || $returnTo === '' || strpos($returnTo, '/admin/src/pages/profile/mal.php') !== 0) {
            $returnTo = '/admin/src/pages/profile/mal.php';
        }

        header('Location: ' . $returnTo);
        exit;
    }

    echo json_encode($payload);
    exit;
}

function parseMallPrice($field_name) {
    $raw_value = $_POST[$field_name] ?? null;

    if ($raw_value === null || $raw_value === '') {
        return [null, "Missing required field: {$field_name}"];
    }

    $raw_value = trim((string)$raw_value);

    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $raw_value)) {
        return [null, ucfirst(str_replace('_', ' ', $field_name)) . " must be a valid non-negative number with up to 2 decimal places"];
    }

    return [$raw_value, null];
}

try {
    logMallManagement('info', 'Mall management request started', [
        'action' => $action,
        'admin_id' => $admin_id,
        'post_keys' => array_keys($_POST),
        'files' => array_keys($_FILES),
    ]);
    switch ($action) {
        case 'create_item':
            // ✅ Create new mall item
            $item_name = $_POST['item_name'] ?? '';
            $category = $_POST['category'] ?? '';
            $description = $_POST['description'] ?? '';
            
            // Capture prices (default to 0.00 if missing)
            // $price_7_days = isset($_POST['price_7_days']) ? floatval($_POST['price_7_days']) : 0.00;
            // $price_30_days = isset($_POST['price_30_days']) ? floatval($_POST['price_30_days']) : 0.00;
            [$price_7_days, $price_7_days_error] = parseMallPrice('price_7_days');
            [$price_30_days, $price_30_days_error] = parseMallPrice('price_30_days');
            // Validate required fields
            if (empty($item_name) || empty($category)) {
                logMallManagement('error', 'Create item validation failed', [
                    'reason' => 'missing item_name or category',
                    'item_name' => $item_name,
                    'category' => $category,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Missing required fields: item_name, category"
                ]);
            }

            if ($price_7_days_error !== null || $price_30_days_error !== null) {
                logMallManagement('error', 'Create item validation failed', [
                    'reason' => $price_7_days_error ?? $price_30_days_error,
                    'price_7_days' => $_POST['price_7_days'] ?? null,
                    'price_30_days' => $_POST['price_30_days'] ?? null,
                ]);
                respondMall([
                    "status" => "error",
                    "message" => $price_7_days_error ?? $price_30_days_error
                ]);
            }
            
            // Validate category
            $valid_categories = ['headwear', 'ride', 'unique_id', 'business_card', 'bubble', 'theme', 'room_headwear'];
            if (!in_array($category, $valid_categories)) {
                logMallManagement('error', 'Create item validation failed', [
                    'reason' => 'invalid category',
                    'category' => $category,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Invalid category. Use: headwear, ride, unique_id, business_card, bubble, theme, room_headwear"
                ]);
            }
            
            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', 'uploads/mall/images/');
            $svga_url = handleMallAnimationUpload();
            
            // Prepare Insert
            $insert_stmt = $conn->prepare("
                INSERT INTO mall_items 
                (item_name, category, price_7_days, price_30_days, image_url, svga_url, description) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            // ❌ FIXED ERROR HERE: Was "ssddss" (6 chars) for 7 variables.
            // ✅ NOW: "ssddsss" (7 chars: String, String, Double, Double, String, String, String)
            $insert_stmt->bind_param("sssssss", $item_name, $category, $price_7_days, $price_30_days, $image_url, $svga_url, $description);
            
            if ($insert_stmt->execute()) {
                $item_id = $insert_stmt->insert_id;
                if (is_file(__DIR__ . '/weekly_stars_fulfillment_helper.php')) {
                    try {
                        require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';
                        weekly_stars_deliver_pending_items($conn);
                    } catch (Throwable $e) {
                        // non-fatal
                    }
                }
                logMallManagement('info', 'Mall item created successfully', [
                    'item_id' => $item_id,
                    'item_name' => $item_name,
                    'category' => $category,
                    'price_7_days' => $price_7_days,
                    'price_30_days' => $price_30_days,
                ]);
                
                // Fetch the newly created item to return it
                $get_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
                $get_item->bind_param("i", $item_id);
                $get_item->execute();
                $item_data = $get_item->get_result()->fetch_assoc();
                
                respondMall([
                    "status" => "success",
                    "message" => "Mall item created successfully",
                    "data" => $item_data
                ]);
            } else {
                logMallManagement('error', 'Failed to create mall item', [
                    'item_name' => $item_name,
                    'category' => $category,
                    'price_7_days' => $price_7_days,
                    'price_30_days' => $price_30_days,
                    'db_error' => $insert_stmt->error ?: $conn->error,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Failed to create mall item: " . $conn->error
                ]);
            }
            break;

        case 'update_item':
            // ✅ Update existing mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                logMallManagement('error', 'Update item validation failed', ['reason' => 'invalid item_id', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
            }
            
            // Check if item exists
            $check_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
            $check_item->bind_param("i", $item_id);
            $check_item->execute();
            
            if ($check_item->get_result()->num_rows === 0) {
                logMallManagement('error', 'Update item failed', ['reason' => 'item not found', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Mall item not found"
                ]);
            }
            
            // Build dynamic update query
            $update_fields = [];
            $params = [];
            $types = "";
            
            $fields = [
                'item_name' => 's', 
                'category' => 's', 
                'price_7_days' => 's', 
                'price_30_days' => 's', 
                'description' => 's', 
                'status' => 's'
            ];
            
            foreach ($fields as $field => $type) {
                if (isset($_POST[$field]) && $_POST[$field] !== '') {
                    $update_fields[] = "$field = ?";
                    if ($type === 's' && in_array($field, ['price_7_days', 'price_30_days'], true)) {
                        [$parsed_price, $price_error] = parseMallPrice($field);
                        if ($price_error !== null) {
                            logMallManagement('error', 'Update item validation failed', [
                                'reason' => $price_error,
                                'item_id' => $item_id,
                                'field' => $field,
                                'value' => $_POST[$field] ?? null,
                            ]);
                            respondMall([
                                "status" => "error",
                                "message" => $price_error
                            ]);
                        }
                        $params[] = $parsed_price;
                    } else {
                        $params[] = $_POST[$field];
                    }
                    $types .= $type;
                }
            }
            
            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', 'uploads/mall/images/');
            $svga_url = handleMallAnimationUpload();
            
            if (!empty($image_url)) {
                $update_fields[] = "image_url = ?";
                $params[] = $image_url;
                $types .= "s";
            }
            
            if (!empty($svga_url)) {
                $update_fields[] = "svga_url = ?";
                $params[] = $svga_url;
                $types .= "s";
            }
            
            if (empty($update_fields)) {
                logMallManagement('error', 'Update item failed', ['reason' => 'no fields to update', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "No fields to update"
                ]);
            }
            
            $update_fields[] = "updated_at = NOW()";
            $params[] = $item_id;
            $types .= "i";
            
            $update_sql = "UPDATE mall_items SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param($types, ...$params);
            
            if ($update_stmt->execute()) {
                if (is_file(__DIR__ . '/weekly_stars_fulfillment_helper.php')) {
                    try {
                        require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';
                        weekly_stars_deliver_pending_items($conn);
                    } catch (Throwable $e) {
                        // non-fatal
                    }
                }
                logMallManagement('info', 'Mall item updated successfully', [
                    'item_id' => $item_id,
                    'updated_fields' => $update_fields,
                ]);
                // Get updated item
                $get_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
                $get_item->bind_param("i", $item_id);
                $get_item->execute();
                $item_data = $get_item->get_result()->fetch_assoc();
                
                respondMall([
                    "status" => "success",
                    "message" => "Mall item updated successfully",
                    "data" => $item_data
                ]);
            } else {
                logMallManagement('error', 'Failed to update mall item', [
                    'item_id' => $item_id,
                    'db_error' => $update_stmt->error ?: $conn->error,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Failed to update mall item: " . $update_stmt->error
                ]);
            }
            break;

        case 'delete_item':
            // ✅ Delete mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                logMallManagement('error', 'Delete item validation failed', ['reason' => 'invalid item_id', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
            }
            
            $delete_stmt = $conn->prepare("DELETE FROM mall_items WHERE id = ?");
            $delete_stmt->bind_param("i", $item_id);
            
            if ($delete_stmt->execute()) {
                logMallManagement('info', 'Mall item deleted successfully', ['item_id' => $item_id]);
                respondMall([
                    "status" => "success",
                    "message" => "Mall item deleted successfully"
                ]);
            } else {
                logMallManagement('error', 'Failed to delete mall item', [
                    'item_id' => $item_id,
                    'db_error' => $delete_stmt->error ?: $conn->error,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Failed to delete mall item"
                ]);
            }
            break;

        case 'get_item':
            // ✅ Get specific mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                logMallManagement('error', 'Get item validation failed', ['reason' => 'invalid item_id', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
            }
            
            $get_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
            $get_stmt->bind_param("i", $item_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                logMallManagement('info', 'Mall item retrieved successfully', ['item_id' => $item_id]);
                $item_data = $result->fetch_assoc();
                respondMall([
                    "status" => "success",
                    "message" => "Mall item retrieved successfully",
                    "data" => $item_data
                ]);
            } else {
                logMallManagement('error', 'Get item failed', ['reason' => 'item not found', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Mall item not found"
                ]);
            }
            break;

        case 'get_all_items':
            // ✅ Get all mall items with filters
            $category_filter = $_POST['category_filter'] ?? $_POST['category'] ?? $_POST['type'] ?? '';
            $category_filter = strtolower(trim((string) $category_filter));
            // Flutter aliases
            if ($category_filter === 'frame' || $category_filter === 'frames') {
                $category_filter = 'headwear';
            } elseif ($category_filter === 'car' || $category_filter === 'cars' || $category_filter === 'vehicle') {
                $category_filter = 'ride';
            }
            $status_filter = $_POST['status_filter'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            
            $query = "SELECT * FROM mall_items WHERE 1=1";
            $params = [];
            $types = "";
            
            if (!empty($category_filter)) {
                $query .= " AND category = ?";
                $params[] = $category_filter;
                $types .= "s";
            }
            
            if (!empty($status_filter)) {
                $query .= " AND status = ?";
                $params[] = $status_filter;
                $types .= "s";
            }
            
            $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $get_all_stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $get_all_stmt->bind_param($types, ...$params);
            }
            
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $mall_items = [];
            while ($row = $result->fetch_assoc()) {
                $mall_items[] = $row;
            }
            
            // Get total count for pagination
            $count_query = "SELECT COUNT(*) as total FROM mall_items WHERE 1=1";
            if (!empty($category_filter)) $count_query .= " AND category = '$category_filter'";
            if (!empty($status_filter)) $count_query .= " AND status = '$status_filter'";
            
            $count_result = $conn->query($count_query);
            $total_count = $count_result->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "Mall items retrieved successfully",
                "data" => [
                    "total_items" => $total_count,
                    "returned_items" => count($mall_items),
                    "mall_items" => $mall_items
                ]
            ]);
            logMallManagement('info', 'Mall items retrieved successfully', [
                'returned_items' => count($mall_items),
                'category_filter' => $category_filter,
                'status_filter' => $status_filter,
            ]);
            break;

        case 'get_categories':
            // ✅ Get all categories with item counts
            $categories_stmt = $conn->prepare("
                SELECT 
                    category,
                    COUNT(*) as item_count,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count
                FROM mall_items 
                GROUP BY category 
                ORDER BY category
            ");
            $categories_stmt->execute();
            $result = $categories_stmt->get_result();
            
            $categories = [];
            while ($row = $result->fetch_assoc()) {
                $categories[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Categories retrieved successfully",
                "data" => [
                    "categories" => $categories
                ]
            ]);
            logMallManagement('info', 'Mall categories retrieved successfully', ['count' => count($categories)]);
            break;
    }
    
} catch (Exception $e) {
    logMallManagement('error', 'Unhandled exception in mall management', [
        'action' => $action,
        'exception' => $e->getMessage(),
        'post' => $_POST,
    ]);
    respondMall([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>






























































































































































