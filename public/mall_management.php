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
require_once __DIR__ . '/room_headwear_helper.php';
require_once __DIR__ . '/mall_history_helpers.php';
mall_schema_ensure($conn);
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
$valid_actions = ['create_item', 'update_item', 'delete_item', 'archive_item', 'get_item', 'get_all_items', 'get_categories', 'set_visibility', 'grant_item', 'revoke_item'];
if (!in_array($action, $valid_actions)) {
    logMallManagement('error', 'Invalid action', ['action' => $action]);
    respondMall([
        "status" => "error", 
        "message" => "Invalid action. Use: create_item, update_item, delete_item, archive_item, get_item, get_all_items, get_categories, set_visibility, grant_item, revoke_item"
    ]);
}

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$readActions = ['get_item', 'get_all_items', 'get_categories'];
$needed = in_array($action, $readActions, true) ? 'mall_send' : 'mall';

// Web admin status comes ONLY from the authenticated PHP session (never spoofable POST/GET admin_id)
$sessionAdminId = (int) ($_SESSION['user_id'] ?? 0);
$webAdminRow = ($sessionAdminId > 0) ? admin_staff_fetch($conn, $sessionAdminId) : null;
$isWebAdminSession = false;
if ($webAdminRow && (!isset($webAdminRow['is_active']) || (int) $webAdminRow['is_active'] === 1)) {
    $role = admin_staff_role($webAdminRow);
    $isWebAdminSession = admin_staff_has_key($conn, $webAdminRow, $needed)
        || admin_staff_has_key($conn, $webAdminRow, 'mall')
        || admin_staff_has_key($conn, $webAdminRow, 'mall_send')
        || in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
}

if ($isWebAdminSession) {
    $admin_id = (int) $webAdminRow['id'];
} else {
    $webAdminRow = null;
}

if (!in_array($action, $readActions, true) && !$isWebAdminSession) {
    logMallManagement('error', 'Admin authentication required for write action', ['action' => $action, 'admin_id' => $admin_id]);
    respondMall([
        "status" => "error",
        "message" => "Admin authentication required"
    ], 401);
}

$flutterCatalogOk = false;
if (!$isWebAdminSession && in_array($action, $readActions, true) && $admin_id > 0 && flutter_staff_bearer_ok()) {
    $flutterStaffKeys = flutter_staff_role_keys($conn, $admin_id);
    $isFlutterMallStaff = $flutterStaffKeys !== [] && count(array_intersect(
        $flutterStaffKeys,
        ['manager', 'assistant_manager', 'super_admin', 'admin']
    )) > 0;
    if ($isFlutterMallStaff) {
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
}

if ($admin_id > 0 && !$isWebAdminSession && !$flutterCatalogOk) {
    logMallManagement('error', 'Admin not found or insufficient privileges', ['admin_id' => $admin_id, 'action' => $action]);
    respondMall([
        "status" => "error",
        "message" => "Admin not found or insufficient privileges"
    ], 403);
}

$hideHidden = !$isWebAdminSession;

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
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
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
function handleMallAnimationUpload($category = '') {
    if (!isset($_FILES['svga_file']) || $_FILES['svga_file']['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $extension = strtolower(pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION));
    $roomDir = 'uploads/mall/room_headwear/';
    if (mall_is_room_headwear($category)) {
        if (in_array($extension, ['svga', 'webp', 'gif', 'png'], true)) {
            return handleMallFileUpload('svga_file', $roomDir, ['svga', 'webp', 'gif', 'png']);
        }
        return '';
    }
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
            $price_7_days = null;
            $price_30_days = null;
            $price_7_days_error = null;
            $price_30_days_error = null;
            if (isset($_POST['price_7_days']) && $_POST['price_7_days'] !== '') {
                [$price_7_days, $price_7_days_error] = parseMallPrice('price_7_days');
            }
            if (isset($_POST['price_30_days']) && $_POST['price_30_days'] !== '') {
                [$price_30_days, $price_30_days_error] = parseMallPrice('price_30_days');
            }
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
            
            $price = isset($_POST['price']) && $_POST['price'] !== '' ? $_POST['price'] : null;
            $validity_days = isset($_POST['validity_days']) && $_POST['validity_days'] !== '' ? intval($_POST['validity_days']) : null;
            $is_visible = isset($_POST['is_visible']) ? (intval($_POST['is_visible']) ? 1 : 0) : 1;
            $is_free = isset($_POST['is_free']) ? (intval($_POST['is_free']) ? 1 : 0) : 0;
            $uploadDir = mall_is_room_headwear($category) ? 'uploads/mall/room_headwear/' : 'uploads/mall/images/';

            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', $uploadDir);
            $svga_url = handleMallAnimationUpload($category);
            
            // Prepare Insert
            $insert_stmt = $conn->prepare("
                INSERT INTO mall_items 
                (item_name, category, price, validity_days, price_7_days, price_30_days, image_url, svga_url, description, is_visible, is_free) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $validity_days_bind = $validity_days !== null ? (string) $validity_days : null;
            $insert_stmt->bind_param("sssssssssii", $item_name, $category, $price, $validity_days_bind, $price_7_days, $price_30_days, $image_url, $svga_url, $description, $is_visible, $is_free);
            
            if ($insert_stmt->execute()) {
                $item_id = $insert_stmt->insert_id;
                mall_bust_catalog_cache();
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
            $existing_item = $check_item->get_result()->fetch_assoc();
            
            if (!$existing_item) {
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
                'price' => 's',
                'validity_days' => 's',
                'price_7_days' => 's', 
                'price_30_days' => 's', 
                'description' => 's', 
                'status' => 's',
                'is_visible' => 'i',
                'is_free' => 'i'
            ];
            
            foreach ($fields as $field => $type) {
                if (isset($_POST[$field]) && $_POST[$field] !== '') {
                    $update_fields[] = "$field = ?";
                    if ($type === 'i' && in_array($field, ['is_visible', 'is_free'], true)) {
                        $params[] = intval($_POST[$field]) ? 1 : 0;
                    } elseif ($type === 's' && in_array($field, ['price', 'price_7_days', 'price_30_days'], true)) {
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
            
            $updateCategory = (string) ($_POST['category'] ?? ($existing_item['category'] ?? ''));
            $uploadDir = mall_is_room_headwear($updateCategory) ? 'uploads/mall/room_headwear/' : 'uploads/mall/images/';
            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', $uploadDir);
            $svga_url = handleMallAnimationUpload($updateCategory);
            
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
                mall_bust_catalog_cache();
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
        case 'archive_item':
            // Archive instead of deleting files while users may still own the item.
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                logMallManagement('error', 'Archive item validation failed', ['reason' => 'invalid item_id', 'item_id' => $item_id]);
                respondMall([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
            }
            
            $delete_stmt = $conn->prepare("UPDATE mall_items SET status = 'archived', is_visible = 0, updated_at = NOW() WHERE id = ?");
            $delete_stmt->bind_param("i", $item_id);
            
            if ($delete_stmt->execute()) {
                mall_bust_catalog_cache();
                logMallManagement('info', 'Mall item archived successfully', ['item_id' => $item_id]);
                respondMall([
                    "status" => "success",
                    "message" => "Mall item archived successfully"
                ]);
            } else {
                logMallManagement('error', 'Failed to archive mall item', [
                    'item_id' => $item_id,
                    'db_error' => $delete_stmt->error ?: $conn->error,
                ]);
                respondMall([
                    "status" => "error", 
                    "message" => "Failed to archive mall item"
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
                $item_data = $result->fetch_assoc();
                if ($hideHidden && ((int) ($item_data['is_visible'] ?? 1) !== 1 || strtolower((string) ($item_data['status'] ?? 'active')) !== 'active')) {
                    respondMall([
                        "status" => "error",
                        "message" => "This item is not available"
                    ]);
                }
                logMallManagement('info', 'Mall item retrieved successfully', ['item_id' => $item_id]);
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
            
            $whereSql = " WHERE 1=1";
            $filterParams = [];
            $filterTypes = "";
            if ($hideHidden) {
                $whereSql .= " AND COALESCE(is_visible, 1) = 1 AND status = 'active'";
            }
            
            if (!empty($category_filter)) {
                $whereSql .= " AND category = ?";
                $filterParams[] = $category_filter;
                $filterTypes .= "s";
            }
            
            if (!empty($status_filter)) {
                $whereSql .= " AND status = ?";
                $filterParams[] = $status_filter;
                $filterTypes .= "s";
            }
            
            $query = "SELECT * FROM mall_items" . $whereSql . " ORDER BY created_at DESC LIMIT ? OFFSET ?";
            $params = array_merge($filterParams, [$limit, $offset]);
            $types = $filterTypes . "ii";
            
            $get_all_stmt = $conn->prepare($query);
            $get_all_stmt->bind_param($types, ...$params);
            
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $mall_items = [];
            while ($row = $result->fetch_assoc()) {
                $mall_items[] = $row;
            }
            
            // Get total count for pagination
            $count_query = "SELECT COUNT(*) as total FROM mall_items" . $whereSql;
            $count_stmt = $conn->prepare($count_query);
            if (!empty($filterParams)) {
                $count_stmt->bind_param($filterTypes, ...$filterParams);
            }
            $count_stmt->execute();
            $total_count = $count_stmt->get_result()->fetch_assoc()['total'];
            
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
            $catWhere = $hideHidden ? " WHERE COALESCE(is_visible, 1) = 1 AND status = 'active'" : "";
            $categories_stmt = $conn->prepare("
                SELECT 
                    category,
                    COUNT(*) as item_count,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count
                FROM mall_items 
                {$catWhere}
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

        case 'set_visibility':
            if (empty($webAdminRow)) {
                respondMall(["status" => "error", "message" => "Admin not found or insufficient privileges"]);
            }
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            if ($item_id <= 0 || !isset($_POST['is_visible'])) {
                respondMall(["status" => "error", "message" => "item_id and is_visible are required"]);
            }
            $is_visible = intval($_POST['is_visible']) ? 1 : 0;
            $vis_stmt = $conn->prepare("UPDATE mall_items SET is_visible = ?, updated_at = NOW() WHERE id = ?");
            $vis_stmt->bind_param("ii", $is_visible, $item_id);
            if (!$vis_stmt->execute()) {
                respondMall(["status" => "error", "message" => "Failed to update visibility"]);
            }
            mall_bust_catalog_cache();
            respondMall(["status" => "success", "message" => "Visibility updated", "data" => ["item_id" => $item_id, "is_visible" => $is_visible]]);
            break;

        case 'grant_item':
            if (empty($webAdminRow)) {
                respondMall(["status" => "error", "message" => "Admin not found or insufficient privileges"]);
            }
            $target_user = intval($_POST['user_id'] ?? 0);
            $item_id = intval($_POST['item_id'] ?? 0);
            $days = intval($_POST['days'] ?? 0);
            $equip_now = !empty($_POST['equip']) && (string) $_POST['equip'] !== '0';
            $reason = trim((string) ($_POST['reason'] ?? 'admin grant'));
            if ($target_user <= 0 || $item_id <= 0) {
                respondMall(["status" => "error", "message" => "user_id and item_id are required"]);
            }
            $grant = mall_grant_item_to_user($conn, $target_user, $item_id, $days, $equip_now, (int) $admin_id, $reason);
            if (empty($grant['ok'])) {
                respondMall(["status" => "error", "message" => $grant['message']]);
            }
            mall_history_log($conn, [
                'source_type' => 'admin_send',
                'user_id' => $target_user,
                'item_id' => $item_id,
                'backpack_id' => $grant['backpack_id'],
                'sent_by_admin_id' => (int) $admin_id,
                'days' => $days > 0 ? $days : 7,
                'expires_at' => $grant['expires_at'],
            ]);
            respondMall(["status" => "success", "message" => "Item granted", "data" => $grant]);
            break;

        case 'revoke_item':
            if (empty($webAdminRow)) {
                respondMall(["status" => "error", "message" => "Admin not found or insufficient privileges"]);
            }
            $target_user = intval($_POST['user_id'] ?? 0);
            $item_id = intval($_POST['item_id'] ?? 0);
            $backpack_id = intval($_POST['backpack_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? 'admin revoke'));
            if ($target_user <= 0 || ($item_id <= 0 && $backpack_id <= 0)) {
                respondMall(["status" => "error", "message" => "user_id and item_id are required"]);
            }
            $revoke = mall_revoke_item_from_user($conn, $target_user, $item_id, (int) $admin_id, $reason, $backpack_id);
            if (empty($revoke['ok'])) {
                respondMall(["status" => "error", "message" => $revoke['message']]);
            }
            respondMall(["status" => "success", "message" => "Item revoked"]);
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






























































































































































