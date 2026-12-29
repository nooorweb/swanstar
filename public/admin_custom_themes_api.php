<?php
/**
 * ADMIN CUSTOM THEMES API
 * Handles admin approval/rejection of user themes and admin theme management
 */

// Enable error reporting but don't display errors
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Set error handler to return JSON errors
set_error_handler(function($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Server error: " . $message . " in " . basename($file) . " on line " . $line
        ]);
        exit;
    }
});

// Set exception handler
set_exception_handler(function($exception) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Exception: " . $exception->getMessage() . " in " . basename($exception->getFile()) . " on line " . $exception->getLine()
    ]);
    exit;
});

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

try {
    include 'config.php';
    require_once __DIR__ . '/room_theme_resolve_helper.php';
    
    // Check database connection
    if (!isset($conn) || !$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . (isset($conn) ? $conn->connect_error : "Connection not established"));
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Configuration error: " . $e->getMessage()
    ]);
    exit;
}

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        handlePostRequest();
    } elseif ($method === 'GET') {
        handleGetRequest();
    } else {
        http_response_code(405);
        echo json_encode([
            "status" => "error",
            "message" => "Method not allowed. Use POST or GET."
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Unexpected error: " . $e->getMessage()
    ]);
}

function handlePostRequest() {
    global $conn;
    
    try {
        $action = $_POST['action'] ?? '';
        
        if (empty($action)) {
            echo json_encode([
                "status" => "error",
                "message" => "Action parameter is required"
            ]);
            return;
        }
        
        switch ($action) {
            case 'approve_theme':
                approveTheme($conn);
                break;
            case 'reject_theme':
                rejectTheme($conn);
                break;
            case 'create_admin_theme':
                createAdminTheme($conn);
                break;
            case 'update_admin_theme':
                updateAdminTheme($conn);
                break;
            case 'delete_theme':
                deleteTheme($conn);
                break;
            case 'update_theme_status':
                updateThemeStatus($conn);
                break;
            case 'set_global_default':
            case 'set_default_theme':
                setGlobalDefaultTheme($conn);
                break;
            default:
                echo json_encode([
                    "status" => "error",
                    "message" => "Invalid action"
                ]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Request handling error: " . $e->getMessage()
        ]);
    }
}

function handleGetRequest() {
    global $conn;
    
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_pending_themes':
            getPendingThemes($conn);
            break;
        case 'get_all_themes':
            getAllThemes($conn);
            break;
        case 'get_theme_details':
            getThemeDetails($conn);
            break;
        case 'get_purchase_history':
            getPurchaseHistory($conn);
            break;
        case 'get_stats':
            getStats($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action"
            ]);
    }
}

/**
 * Approve user-uploaded theme
 */
function approveTheme($conn) {
    $theme_id = intval($_POST['theme_id'] ?? 0);
    $admin_message = trim($_POST['admin_message'] ?? '');
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    // Get theme details
    $theme_stmt = $conn->prepare("
        SELECT id, user_id, name, status, theme_type, room_id, validity_days
        FROM custom_room_themes 
        WHERE id = ? AND theme_type = 'user_upload'
    ");
    $theme_stmt->bind_param("i", $theme_id);
    $theme_stmt->execute();
    $theme_result = $theme_stmt->get_result();
    
    if ($theme_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or not a user upload"
        ]);
        return;
    }
    
    $theme = $theme_result->fetch_assoc();
    $theme_stmt->close();
    
    if ($theme['status'] !== 'pending') {
        echo json_encode([
            "status" => "error",
            "message" => "Theme is not pending approval"
        ]);
        return;
    }
    
    // Approve only. Do NOT rewrite to admin_official, and do NOT clear room_id / user_id / price_coins.
    $owner_id = (int) ($theme['user_id'] ?? 0);
    $theme_room_id = (int) ($theme['room_id'] ?? 0);
    if ($theme_room_id <= 0 && $owner_id > 0) {
        $theme_room_id = room_theme_infer_owner_room($conn, $owner_id);
        if ($theme_room_id > 0) {
            room_theme_bind_custom_room($conn, $theme_id, $theme_room_id);
        }
    }

    $update_stmt = $conn->prepare("
        UPDATE custom_room_themes 
        SET status = 'approved', 
            admin_message = ?,
            approved_at = NOW(),
            updated_at = NOW()
        WHERE id = ?
          AND theme_type = 'user_upload'
    ");
    $update_stmt->bind_param("si", $admin_message, $theme_id);
    $update_stmt->execute();
    $update_stmt->close();

    $keep = $conn->prepare("
        SELECT id, user_id, room_id, name, theme_type, price_coins, validity_days, status
        FROM custom_room_themes
        WHERE id = ?
        LIMIT 1
    ");
    $keep->bind_param("i", $theme_id);
    $keep->execute();
    $approved = $keep->get_result()->fetch_assoc();
    $keep->close();

    $theme_room_id = (int) ($approved['room_id'] ?? $theme_room_id);
    $owner_id = (int) ($approved['user_id'] ?? $owner_id);
    $purchase = null;
    if ($theme_room_id > 0 && $owner_id > 0) {
        $days = max(1, (int) ($approved['validity_days'] ?? 7));
        $purchase = room_theme_ensure_purchase(
            $conn,
            $owner_id,
            $theme_id,
            $theme_room_id,
            'user_upload',
            floatval($approved['price_coins'] ?? 15000),
            $days,
            null
        );
        if ($purchase) {
            $freshExpiry = date('Y-m-d H:i:s', strtotime("+{$days} days"));
            $pid = (int) $purchase['id'];
            $touch = $conn->prepare('UPDATE room_theme_purchases SET is_active = 1, expires_at = ? WHERE id = ?');
            if ($touch) {
                $touch->bind_param('si', $freshExpiry, $pid);
                $touch->execute();
                $touch->close();
                $purchase['expires_at'] = $freshExpiry;
            }
        }
        $purchase_id = $purchase ? (int) $purchase['id'] : 0;
        $expires_at = $purchase['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+7 days'));
        room_theme_apply($conn, $theme_room_id, $theme_id, $purchase_id, $expires_at);
        room_theme_broadcast($theme_room_id, room_theme_resolve($conn, $theme_room_id));
    }
    
    // Send notification to user
    sendNotificationToUser($conn, $theme['user_id'], 'theme_approved', [
        'theme_id' => $theme_id,
        'theme_name' => $theme['name'],
        'admin_message' => $admin_message
    ]);
    
    echo json_encode([
        "status" => "success",
        "message" => "Theme approved successfully",
        "data" => [
            "theme_id" => $theme_id,
            "status" => "approved",
            "theme_type" => $approved['theme_type'] ?? 'user_upload',
            "room_id" => $theme_room_id > 0 ? $theme_room_id : null,
            "user_id" => $owner_id > 0 ? $owner_id : null,
            "price_coins" => floatval($approved['price_coins'] ?? 0),
            "is_free" => false,
            "purchase_id" => $purchase ? (int) $purchase['id'] : null
        ]
    ]);
}

/**
 * Reject user-uploaded theme
 * Note: Coins are already deducted (non-refundable)
 */
function rejectTheme($conn) {
    $theme_id = intval($_POST['theme_id'] ?? 0);
    $rejection_reason = trim($_POST['rejection_reason'] ?? '');
    $admin_message = trim($_POST['admin_message'] ?? '');
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    if (empty($rejection_reason)) {
        echo json_encode([
            "status" => "error",
            "message" => "Rejection reason is required"
        ]);
        return;
    }
    
    // Get theme details
    $theme_stmt = $conn->prepare("
        SELECT id, user_id, name, status, theme_type, theme_image 
        FROM custom_room_themes 
        WHERE id = ? AND theme_type = 'user_upload'
    ");
    $theme_stmt->bind_param("i", $theme_id);
    $theme_stmt->execute();
    $theme_result = $theme_stmt->get_result();
    
    if ($theme_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or not a user upload"
        ]);
        return;
    }
    
    $theme = $theme_result->fetch_assoc();
    $theme_stmt->close();
    
    // Allow rejecting both pending and approved themes (revoke approval)
    if (!in_array($theme['status'], ['pending', 'approved'], true)) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme cannot be rejected (already rejected or invalid status)"
        ]);
        return;
    }
    
    // Update theme status (admin_id removed from custom themes)
    $update_stmt = $conn->prepare("
        UPDATE custom_room_themes 
        SET status = 'rejected', 
            rejection_reason = ?,
            admin_message = ?,
            rejected_at = NOW(),
            updated_at = NOW()
        WHERE id = ?
    ");
    $update_stmt->bind_param("ssi", $rejection_reason, $admin_message, $theme_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    // Send notification to user
    sendNotificationToUser($conn, $theme['user_id'], 'theme_rejected', [
        'theme_id' => $theme_id,
        'theme_name' => $theme['name'],
        'rejection_reason' => $rejection_reason,
        'admin_message' => $admin_message
    ]);
    
    echo json_encode([
        "status" => "success",
        "message" => "Theme rejected successfully",
        "data" => [
            "theme_id" => $theme_id,
            "status" => "rejected"
        ]
    ]);
}

/**
 * Create admin official theme
 */
function createAdminTheme($conn) {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price_coins = floatval($_POST['price_coins'] ?? 0);
    $validity_days = intval($_POST['validity_days'] ?? 7);
    $is_global_default = intval($_POST['is_global_default'] ?? $_POST['is_default'] ?? 0) === 1 ? 1 : 0;
    
    if (empty($name)) {
        echo json_encode([
            "status" => "error",
            "message" => "name is required"
        ]);
        return;
    }
    
    // Handle file upload
    if (!isset($_FILES['theme_image']) || $_FILES['theme_image']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme image is required"
        ]);
        return;
    }
    
    $file = $_FILES['theme_image'];
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 10 * 1024 * 1024; // 10MB
    
    if (!in_array($file['type'], $allowed_types)) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid file type. Only JPG, PNG, GIF allowed"
        ]);
        return;
    }
    
    if ($file['size'] > $max_size) {
        echo json_encode([
            "status" => "error",
            "message" => "File size exceeds 10MB limit"
        ]);
        return;
    }
    
    // Create upload directory
    $upload_dir = __DIR__ . '/uploads/admin_themes/';
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to create upload directory: " . $upload_dir
            ]);
            return;
        }
    }
    
    // Check if directory is writable
    if (!is_writable($upload_dir)) {
        echo json_encode([
            "status" => "error",
            "message" => "Upload directory is not writable: " . $upload_dir
        ]);
        return;
    }
    
    // Generate unique filename
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid file extension: " . $extension
        ]);
        return;
    }
    
    $unique_name = 'admin_theme_' . time() . '_' . uniqid() . '.' . $extension;
    $file_path = $upload_dir . $unique_name;
    $relative_path = 'uploads/admin_themes/' . $unique_name;
    
    if (!move_uploaded_file($file['tmp_name'], $file_path)) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to move uploaded file. Check directory permissions."
        ]);
        return;
    }
    
    $media_type = room_theme_media_type_from_path($relative_path);
    room_theme_ensure_schema($conn);

    // Insert theme (auto-approved for admin themes; admin_id not stored)
    $insert_stmt = $conn->prepare("
        INSERT INTO custom_room_themes 
        (user_id, name, description, theme_image, media_type, theme_type, status, price_coins, validity_days, is_active, is_global_default, created_at) 
        VALUES (NULL, ?, ?, ?, ?, 'admin_official', 'approved', ?, ?, 1, 0, NOW())
    ");
    
    if (!$insert_stmt) {
        // Delete uploaded file on error
        if (file_exists($file_path)) {
            @unlink($file_path);
        }
        echo json_encode([
            "status" => "error",
            "message" => "Failed to prepare database query: " . $conn->error
        ]);
        return;
    }
    
    $insert_stmt->bind_param("ssssdi", $name, $description, $relative_path, $media_type, $price_coins, $validity_days);
    
    if (!$insert_stmt->execute()) {
        // Delete uploaded file on error
        if (file_exists($file_path)) {
            @unlink($file_path);
        }
        echo json_encode([
            "status" => "error",
            "message" => "Failed to insert theme: " . $insert_stmt->error
        ]);
        $insert_stmt->close();
        return;
    }
    
    $theme_id = $insert_stmt->insert_id;
    $insert_stmt->close();

    if ($is_global_default === 1) {
        room_theme_set_global_default($conn, (int) $theme_id);
    }
    
    $theme_image_url = room_theme_full_url($relative_path);
    
    echo json_encode([
        "status" => "success",
        "message" => "Admin theme created successfully",
        "data" => [
            "theme_id" => $theme_id,
            "name" => $name,
            "theme_image" => $theme_image_url,
            "price_coins" => $price_coins,
            "validity_days" => $validity_days,
            "is_global_default" => $is_global_default === 1,
            "is_free" => $price_coins == 0,
            "media_type" => $media_type
        ]
    ]);
}

/**
 * Update admin theme
 */
function updateAdminTheme($conn) {
    $theme_id = intval($_POST['theme_id'] ?? 0);
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }

    $type_stmt = $conn->prepare("SELECT theme_type FROM custom_room_themes WHERE id = ? LIMIT 1");
    $type_stmt->bind_param("i", $theme_id);
    $type_stmt->execute();
    $type_row = $type_stmt->get_result()->fetch_assoc();
    $type_stmt->close();
    if (!$type_row) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found"
        ]);
        return;
    }
    if (($type_row['theme_type'] ?? '') !== 'admin_official') {
        echo json_encode([
            "status" => "error",
            "message" => "Only admin official catalog themes can be edited here"
        ]);
        return;
    }
    
    // Build update query dynamically
    $updates = [];
    $params = [];
    $types = "";
    
    if (isset($_POST['name'])) {
        $updates[] = "name = ?";
        $params[] = trim($_POST['name']);
        $types .= "s";
    }
    
    if (isset($_POST['description'])) {
        $updates[] = "description = ?";
        $params[] = trim($_POST['description'] ?? '');
        $types .= "s";
    }
    
    if (isset($_POST['price_coins'])) {
        $updates[] = "price_coins = ?";
        $params[] = floatval($_POST['price_coins']);
        $types .= "d";
    }
    
    if (isset($_POST['validity_days'])) {
        $updates[] = "validity_days = ?";
        $params[] = intval($_POST['validity_days']);
        $types .= "i";
    }
    
    if (isset($_POST['is_active'])) {
        $updates[] = "is_active = ?";
        $params[] = intval($_POST['is_active']);
        $types .= "i";
    }
    
    // Handle image update
    if (isset($_FILES['theme_image']) && $_FILES['theme_image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['theme_image'];
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        
        if (in_array($file['type'], $allowed_types) && $file['size'] <= 10 * 1024 * 1024) {
            // Get old image
            $old_image_stmt = $conn->prepare("SELECT theme_image FROM custom_room_themes WHERE id = ?");
            $old_image_stmt->bind_param("i", $theme_id);
            $old_image_stmt->execute();
            $old_image_result = $old_image_stmt->get_result();
            $old_image = $old_image_result->fetch_assoc()['theme_image'];
            $old_image_stmt->close();
            
            // Upload new image
            $upload_dir = __DIR__ . '/uploads/admin_themes/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $unique_name = 'admin_theme_' . time() . '_' . uniqid() . '.' . $extension;
            $file_path = $upload_dir . $unique_name;
            $relative_path = 'uploads/admin_themes/' . $unique_name;
            
            if (move_uploaded_file($file['tmp_name'], $file_path)) {
                $updates[] = "theme_image = ?";
                $params[] = $relative_path;
                $types .= "s";
                
                // Delete old image
                if ($old_image && file_exists(__DIR__ . '/' . $old_image)) {
                    unlink(__DIR__ . '/' . $old_image);
                }
            }
        }
    }
    
    if (empty($updates)) {
        echo json_encode([
            "status" => "error",
            "message" => "No fields to update"
        ]);
        return;
    }
    
    $updates[] = "updated_at = NOW()";
    $params[] = $theme_id;
    $types .= "i";
    
    $query = "UPDATE custom_room_themes SET " . implode(", ", $updates) . " WHERE id = ?";
    $update_stmt = $conn->prepare($query);
    
    if (!$update_stmt) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to prepare update query: " . $conn->error
        ]);
        return;
    }
    
    $update_stmt->bind_param($types, ...$params);
    
    if (!$update_stmt->execute()) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to update theme: " . $update_stmt->error
        ]);
        $update_stmt->close();
        return;
    }
    
    $update_stmt->close();
    
    echo json_encode([
        "status" => "success",
        "message" => "Theme updated successfully"
    ]);
}

/**
 * Delete theme
 */
function deleteTheme($conn) {
    $theme_id = intval($_POST['theme_id'] ?? 0);
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    // Check if theme exists and get details
    $check_theme = $conn->prepare("SELECT theme_image, theme_type FROM custom_room_themes WHERE id = ?");
    $check_theme->bind_param("i", $theme_id);
    $check_theme->execute();
    $theme_result = $check_theme->get_result();
    
    if ($theme_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found"
        ]);
        $check_theme->close();
        return;
    }
    
    $theme_data = $theme_result->fetch_assoc();
    $check_theme->close();
    
    // Check if theme is in use (only for approved themes)
    if ($theme_data['theme_type'] === 'admin_official') {
        $check_use = $conn->prepare("
            SELECT COUNT(*) as usage_count 
            FROM room_theme_purchases 
            WHERE theme_id = ? AND expires_at > NOW() AND is_active = 1
        ");
        $check_use->bind_param("i", $theme_id);
        $check_use->execute();
        $use_result = $check_use->get_result();
        $use_row = $use_result->fetch_assoc();
        $check_use->close();
        
        if ($use_row['usage_count'] > 0) {
            echo json_encode([
                "status" => "error",
                "message" => "Cannot delete theme that is currently in use by " . $use_row['usage_count'] . " active purchase(s)"
            ]);
            return;
        }
    }
    
    // Delete theme
    $delete_stmt = $conn->prepare("DELETE FROM custom_room_themes WHERE id = ?");
    
    if (!$delete_stmt) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to prepare delete query: " . $conn->error
        ]);
        return;
    }
    
    $delete_stmt->bind_param("i", $theme_id);
    
    if (!$delete_stmt->execute()) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete theme: " . $delete_stmt->error
        ]);
        $delete_stmt->close();
        return;
    }
    
    $delete_stmt->close();
    
    // Delete image file
    if ($theme_data['theme_image'] && file_exists(__DIR__ . '/' . $theme_data['theme_image'])) {
        @unlink(__DIR__ . '/' . $theme_data['theme_image']);
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Theme deleted successfully"
    ]);
}

/**
 * Update theme status (activate/deactivate)
 */
function updateThemeStatus($conn) {
    $theme_id = intval($_POST['theme_id'] ?? 0);
    $is_active = intval($_POST['is_active'] ?? 0);
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    $update_stmt = $conn->prepare("
        UPDATE custom_room_themes 
        SET is_active = ?, updated_at = NOW() 
        WHERE id = ?
    ");
    $update_stmt->bind_param("ii", $is_active, $theme_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    echo json_encode([
        "status" => "success",
        "message" => "Theme status updated successfully"
    ]);
}

/**
 * Get pending themes (user uploads awaiting approval)
 */
function getPendingThemes($conn) {
    $search = trim($_GET['search'] ?? '');
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    $search_like = "%$search%";
    
    $query = "
        SELECT 
            crt.id,
            crt.name,
            crt.description,
            crt.theme_image,
            crt.price_coins,
            crt.created_at,
            u.id as user_id,
            u.username,
            u.name as user_name
        FROM custom_room_themes crt
        LEFT JOIN users u ON crt.user_id = u.id
        WHERE crt.status = 'pending' AND crt.theme_type = 'user_upload'
    ";
    
    $params = [];
    $types = "";
    
    if (!empty($search)) {
        $query .= " AND (crt.name LIKE ? OR crt.description LIKE ? OR u.username LIKE ?)";
        $params[] = $search_like;
        $params[] = $search_like;
        $params[] = $search_like;
        $types .= "sss";
    }
    
    $query .= " ORDER BY crt.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $result->fetch_assoc()) {
        $themes[] = [
            "theme_id" => intval($row['id']),
            "name" => $row['name'],
            "description" => $row['description'],
            "theme_image" => $base_url . $row['theme_image'],
            "price_coins" => floatval($row['price_coins']),
            "created_at" => $row['created_at'],
            "user" => [
                "user_id" => intval($row['user_id']),
                "username" => $row['username'],
                "name" => $row['user_name']
            ]
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $themes,
        "page" => $page,
        "limit" => $limit
    ]);
}

/**
 * Get all themes (admin view)
 */
function getAllThemes($conn) {
    $status = $_GET['status'] ?? '';
    $theme_type = $_GET['theme_type'] ?? '';
    $search = trim($_GET['search'] ?? '');
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    $query = "
        SELECT 
            crt.*,
            u.username as user_username,
            u.name as user_name,
            a.username as admin_username,
            (SELECT COUNT(*) FROM room_theme_purchases WHERE theme_id = crt.id) as purchase_count,
            (SELECT COUNT(*) FROM room_active_themes WHERE theme_id = crt.id AND is_active = 1) as active_rooms
        FROM custom_room_themes crt
        LEFT JOIN users u ON crt.user_id = u.id
        LEFT JOIN admins a ON crt.admin_id = a.id
        WHERE 1=1
    ";
    
    $params = [];
    $types = "";
    
    if (!empty($status)) {
        $query .= " AND crt.status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    if (!empty($theme_type)) {
        $query .= " AND crt.theme_type = ?";
        $params[] = $theme_type;
        $types .= "s";
    }
    
    if (!empty($search)) {
        $query .= " AND (crt.name LIKE ? OR crt.description LIKE ?)";
        $search_like = "%$search%";
        $params[] = $search_like;
        $params[] = $search_like;
        $types .= "ss";
    }
    
    $query .= " ORDER BY crt.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $result->fetch_assoc()) {
        $themes[] = [
            "theme_id" => intval($row['id']),
            "name" => $row['name'],
            "description" => $row['description'],
            "theme_image" => $base_url . $row['theme_image'],
            "theme_type" => $row['theme_type'],
            "status" => $row['status'],
            "is_active" => intval($row['is_active']) == 1,
            "price_coins" => floatval($row['price_coins']),
            "validity_days" => intval($row['validity_days']),
            "room_id" => isset($row['room_id']) && (int) $row['room_id'] > 0 ? (int) $row['room_id'] : null,
            "created_at" => $row['created_at'],
            "approved_at" => $row['approved_at'],
            "rejected_at" => $row['rejected_at'],
            "admin_message" => $row['admin_message'],
            "rejection_reason" => $row['rejection_reason'],
            "user" => $row['user_id'] ? [
                "user_id" => intval($row['user_id']),
                "username" => $row['user_username'],
                "name" => $row['user_name']
            ] : null,
            "admin" => $row['admin_id'] ? [
                "admin_id" => intval($row['admin_id']),
                "username" => $row['admin_username']
            ] : null,
            "stats" => [
                "purchase_count" => intval($row['purchase_count']),
                "active_rooms" => intval($row['active_rooms'])
            ]
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $themes,
        "page" => $page,
        "limit" => $limit
    ]);
}

/**
 * Get theme details
 */
function getThemeDetails($conn) {
    $theme_id = intval($_GET['theme_id'] ?? 0);
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            crt.*,
            u.username as user_username,
            u.name as user_name,
            a.username as admin_username
        FROM custom_room_themes crt
        LEFT JOIN users u ON crt.user_id = u.id
        LEFT JOIN admins a ON crt.admin_id = a.id
        WHERE crt.id = ?
    ");
    $stmt->bind_param("i", $theme_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found"
        ]);
        return;
    }
    
    $row = $result->fetch_assoc();
    $stmt->close();
    
    $base_url = "https://swanstarvoice.online/";
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "theme_id" => intval($row['id']),
            "name" => $row['name'],
            "description" => $row['description'],
            "theme_image" => $base_url . $row['theme_image'],
            "theme_type" => $row['theme_type'],
            "status" => $row['status'],
            "is_active" => intval($row['is_active']) == 1,
            "price_coins" => floatval($row['price_coins']),
            "validity_days" => intval($row['validity_days']),
            "created_at" => $row['created_at'],
            "approved_at" => $row['approved_at'],
            "rejected_at" => $row['rejected_at'],
            "admin_message" => $row['admin_message'],
            "rejection_reason" => $row['rejection_reason'],
            "user" => $row['user_id'] ? [
                "user_id" => intval($row['user_id']),
                "username" => $row['user_username'],
                "name" => $row['user_name']
            ] : null,
            "admin" => $row['admin_id'] ? [
                "admin_id" => intval($row['admin_id']),
                "username" => $row['admin_username']
            ] : null
        ]
    ]);
}

/**
 * Get purchase history
 */
function getPurchaseHistory($conn) {
    $user_id = intval($_GET['user_id'] ?? 0);
    $theme_id = intval($_GET['theme_id'] ?? 0);
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    $query = "
        SELECT 
            tph.*,
            crt.name as theme_name,
            crt.theme_image,
            u.username,
            u.name as user_name,
            r.name as room_name,
            r.room_code
        FROM theme_purchase_history tph
        JOIN custom_room_themes crt ON tph.theme_id = crt.id
        JOIN users u ON tph.user_id = u.id
        LEFT JOIN rooms r ON tph.room_id = r.id
        WHERE 1=1
    ";
    
    $params = [];
    $types = "";
    
    if ($user_id > 0) {
        $query .= " AND tph.user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
    
    if ($theme_id > 0) {
        $query .= " AND tph.theme_id = ?";
        $params[] = $theme_id;
        $types .= "i";
    }
    
    $query .= " ORDER BY tph.purchased_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $purchases = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $result->fetch_assoc()) {
        $purchases[] = [
            "purchase_id" => intval($row['id']),
            "user_id" => intval($row['user_id']),
            "username" => $row['username'],
            "user_name" => $row['user_name'],
            "theme_id" => intval($row['theme_id']),
            "theme_name" => $row['theme_name'],
            "theme_image" => $base_url . $row['theme_image'],
            "room_id" => intval($row['room_id']),
            "room_name" => $row['room_name'],
            "room_code" => $row['room_code'],
            "purchase_type" => $row['purchase_type'],
            "coins_paid" => floatval($row['coins_paid']),
            "validity_days" => intval($row['validity_days']),
            "purchased_at" => $row['purchased_at'],
            "expired_at" => $row['expired_at']
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $purchases,
        "page" => $page,
        "limit" => $limit
    ]);
}

/**
 * Get statistics
 */
function getStats($conn) {
    $stats = [];
    
    // Total themes
    $total_stmt = $conn->query("SELECT COUNT(*) as total FROM custom_room_themes");
    $stats['total_themes'] = intval($total_stmt->fetch_assoc()['total']);
    
    // Pending themes
    $pending_stmt = $conn->query("SELECT COUNT(*) as total FROM custom_room_themes WHERE status = 'pending'");
    $stats['pending_themes'] = intval($pending_stmt->fetch_assoc()['total']);
    
    // Approved themes
    $approved_stmt = $conn->query("SELECT COUNT(*) as total FROM custom_room_themes WHERE status = 'approved'");
    $stats['approved_themes'] = intval($approved_stmt->fetch_assoc()['total']);
    
    // Rejected themes
    $rejected_stmt = $conn->query("SELECT COUNT(*) as total FROM custom_room_themes WHERE status = 'rejected'");
    $stats['rejected_themes'] = intval($rejected_stmt->fetch_assoc()['total']);
    
    // Total purchases
    $purchases_stmt = $conn->query("SELECT COUNT(*) as total, SUM(coins_paid) as total_coins FROM theme_purchase_history");
    $purchases_row = $purchases_stmt->fetch_assoc();
    $stats['total_purchases'] = intval($purchases_row['total']);
    $stats['total_revenue'] = floatval($purchases_row['total_coins'] ?? 0);
    
    // Active room themes
    $active_stmt = $conn->query("SELECT COUNT(*) as total FROM room_active_themes WHERE is_active = 1 AND expires_at > NOW()");
    $stats['active_room_themes'] = intval($active_stmt->fetch_assoc()['total']);
    
    echo json_encode([
        "status" => "success",
        "data" => $stats
    ]);
}

function setGlobalDefaultTheme($conn) {
    $theme_id = intval($_POST['theme_id'] ?? $_GET['theme_id'] ?? 0);
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    room_theme_ensure_schema($conn);
    if (!room_theme_set_global_default($conn, $theme_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to set global default. Theme must be an admin official theme."
        ]);
        return;
    }
    echo json_encode([
        "status" => "success",
        "message" => "Global default theme updated. Rooms without their own theme will use this.",
        "data" => [
            "theme_id" => $theme_id,
            "is_global_default" => true
        ]
    ]);
}

/**
 * Send notification to user
 */
function sendNotificationToUser($conn, $user_id, $type, $data) {
    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_custom_theme_status')) {
            $themeId = (int)($data['theme_id'] ?? 0);
            $themeName = (string)($data['theme_name'] ?? 'Custom Theme');
            $status = $type === 'theme_approved' ? 'approved' : 'rejected';
            $msg = (string)($data['admin_message'] ?? $data['rejection_reason'] ?? '');
            admin_notify_custom_theme_status($conn, (int)$user_id, $themeId, $themeName, $status, $msg);
        }
    } catch (Throwable $notifErr) {
        error_log('admin_custom_themes_api sendNotificationToUser error: ' . $notifErr->getMessage());
    }
}

?>
