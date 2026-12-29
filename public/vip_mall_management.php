<?php
/**
 * VIP & MALL MANAGEMENT API
 * Complete system for VIP management, mall categories, and moments management
 * Endpoint: vip_mall_management.php
 * Method: POST
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? '';
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode(["status" => "error", "message" => "Action parameter is required"]);
    exit;
}

// ✅ Validate action types
$valid_actions = [
    'assign_vip', 'get_vip_items', 'create_vip_item', 'update_vip_item', 'delete_vip_item',
    'get_mall_categories', 'create_mall_item', 'update_mall_item', 'delete_mall_item',
    'get_moments', 'approve_moment', 'reject_moment', 'delete_moment', 'feature_moment',
    'create_admin_post', 'get_vip_users', 'get_user_vip_items'
];

if (!in_array($action, $valid_actions)) {
    echo json_encode(["status" => "error", "message" => "Invalid action"]);
    exit;
}

// ✅ Verify admin privileges for admin actions
$admin_actions = [
    'assign_vip', 'create_vip_item', 'update_vip_item', 'delete_vip_item',
    'create_mall_item', 'update_mall_item', 'delete_mall_item',
    'approve_moment', 'reject_moment', 'delete_moment', 'feature_moment',
    'create_admin_post'
];

if (in_array($action, $admin_actions)) {
    if ($admin_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Admin ID required"]);
        exit;
    }
    
    $admin_check = $conn->prepare("SELECT id FROM admins WHERE id = ? AND role = 'admin'");
    $admin_check->bind_param("i", $admin_id);
    $admin_check->execute();
    
    if ($admin_check->get_result()->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Admin access required"]);
        exit;
    }
}

try {
    switch ($action) {
        case 'assign_vip':
            assignVIP($conn);
            break;
            
        case 'get_vip_items':
            getVIPItems($conn);
            break;
            
        case 'create_vip_item':
            createVIPItem($conn);
            break;
            
        case 'update_vip_item':
            updateVIPItem($conn);
            break;
            
        case 'delete_vip_item':
            deleteVIPItem($conn);
            break;
            
        case 'get_mall_categories':
            getMallCategories($conn);
            break;
            
        case 'create_mall_item':
            createMallItem($conn);
            break;
            
        case 'update_mall_item':
            updateMallItem($conn);
            break;
            
        case 'delete_mall_item':
            deleteMallItem($conn);
            break;
            
        case 'get_moments':
            getMoments($conn);
            break;
            
        case 'approve_moment':
            approveMoment($conn);
            break;
            
        case 'reject_moment':
            rejectMoment($conn);
            break;
            
        case 'delete_moment':
            deleteMoment($conn);
            break;
            
        case 'feature_moment':
            featureMoment($conn);
            break;
            
        case 'create_admin_post':
            createAdminPost($conn);
            break;
            
        case 'get_vip_users':
            getVIPUsers($conn);
            break;
            
        case 'get_user_vip_items':
            getUserVIPItems($conn);
            break;
    }
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "System error: " . $e->getMessage()]);
}

// ✅ Assign VIP to User Function
function assignVIP($conn) {
    $admin_id = intval($_POST['admin_id']);
    $user_id = intval($_POST['user_id']);
    $vip_item_id = intval($_POST['vip_item_id']);
    $duration_days = intval($_POST['duration_days'] ?? 30);
    
    if ($user_id <= 0 || $vip_item_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id and vip_item_id are required"]);
        return;
    }
    
    // Get VIP item details
    $vip_stmt = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
    $vip_stmt->bind_param("i", $vip_item_id);
    $vip_stmt->execute();
    $vip_result = $vip_stmt->get_result();
    
    if ($vip_result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "VIP item not found"]);
        return;
    }
    
    $vip_item = $vip_result->fetch_assoc();
    $expires_at = date('Y-m-d H:i:s', strtotime("+$duration_days days"));
    
    // Check if user already has this VIP item
    $check_stmt = $conn->prepare("SELECT id FROM user_vip_items WHERE user_id = ? AND vip_item_id = ?");
    $check_stmt->bind_param("ii", $user_id, $vip_item_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        // Update existing VIP
        $update_stmt = $conn->prepare("UPDATE user_vip_items SET expires_at = ?, updated_at = NOW() WHERE user_id = ? AND vip_item_id = ?");
        $update_stmt->bind_param("sii", $expires_at, $user_id, $vip_item_id);
        $update_stmt->execute();
        $message = "VIP item duration updated";
    } else {
        // Assign new VIP
        $insert_stmt = $conn->prepare("INSERT INTO user_vip_items (user_id, vip_item_id, assigned_by, expires_at, created_at) VALUES (?, ?, ?, ?, NOW())");
        $insert_stmt->bind_param("iiis", $user_id, $vip_item_id, $admin_id, $expires_at);
        $insert_stmt->execute();
        $message = "VIP item assigned successfully";
    }
    
    // Log admin action
    $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, new_value, created_at) VALUES (?, 'assign_vip', ?, ?, NOW())");
    $log_value = "VIP: " . $vip_item['name'] . " for " . $duration_days . " days";
    $log_stmt->bind_param("iis", $admin_id, $user_id, $log_value);
    $log_stmt->execute();
    
    echo json_encode([
        "status" => "success",
        "message" => $message,
        "data" => [
            "vip_name" => $vip_item['name'],
            "duration_days" => $duration_days,
            "expires_at" => $expires_at
        ]
    ]);
}

// ✅ Get VIP Items Function
function getVIPItems($conn) {
    $category = $_POST['category'] ?? '';
    $status = $_POST['status'] ?? 'active';
    
    $query = "SELECT * FROM vip_items WHERE status = ?";
    $params = [$status];
    $types = "s";
    
    if (!empty($category)) {
        $query .= " AND category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    $query .= " ORDER BY display_order, created_at DESC";
    
    $stmt = $conn->prepare($query);
    if (!empty($category)) {
        $stmt->bind_param($types, ...$params);
    } else {
        $stmt->bind_param($types, $status);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $vip_items = [];
    while ($row = $result->fetch_assoc()) {
        $vip_items[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $vip_items
    ]);
}

// ✅ Create VIP Item Function
function createVIPItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $price = floatval($_POST['price'] ?? 0);
    $duration_days = intval($_POST['duration_days'] ?? 30);
    $description = $_POST['description'] ?? '';
    $vip_identity = $_POST['vip_identity'] ?? '';
    
    if (empty($name) || empty($category)) {
        echo json_encode(["status" => "error", "message" => "Name and category are required"]);
        return;
    }
    
    // Handle image upload
    $image_url = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/vip_items/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'vip_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $image_url = $target_path;
        }
    }
    
    // Handle SVGA file upload
    $svga_url = '';
    if (isset($_FILES['svga_file']) && $_FILES['svga_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/vip_animations/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION);
        $filename = 'vip_anim_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['svga_file']['tmp_name'], $target_path)) {
            $svga_url = $target_path;
        }
    }
    
    $stmt = $conn->prepare("INSERT INTO vip_items (name, category, price, duration_days, description, vip_identity, image_url, svga_url, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW())");
    $stmt->bind_param("ssdissssi", $name, $category, $price, $duration_days, $description, $vip_identity, $image_url, $svga_url, $admin_id);
    
    if ($stmt->execute()) {
        $vip_id = $stmt->insert_id;
        
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'create_vip_item', ?, NOW())");
        $log_value = "VIP Item: " . $name . " (ID: " . $vip_id . ")";
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode([
            "status" => "success",
            "message" => "VIP item created successfully",
            "data" => ["vip_item_id" => $vip_id]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to create VIP item"]);
    }
}

// ✅ Update VIP Item Function
function updateVIPItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $vip_item_id = intval($_POST['vip_item_id']);
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $price = floatval($_POST['price'] ?? 0);
    $duration_days = intval($_POST['duration_days'] ?? 30);
    $description = $_POST['description'] ?? '';
    $status = $_POST['status'] ?? 'active';
    
    if ($vip_item_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid vip_item_id is required"]);
        return;
    }
    
    // Build update query dynamically
    $update_fields = [];
    $params = [];
    $types = "";
    
    if (!empty($name)) {
        $update_fields[] = "name = ?";
        $params[] = $name;
        $types .= "s";
    }
    
    if (!empty($category)) {
        $update_fields[] = "category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    if ($price >= 0) {
        $update_fields[] = "price = ?";
        $params[] = $price;
        $types .= "d";
    }
    
    if ($duration_days > 0) {
        $update_fields[] = "duration_days = ?";
        $params[] = $duration_days;
        $types .= "i";
    }
    
    if (!empty($description)) {
        $update_fields[] = "description = ?";
        $params[] = $description;
        $types .= "s";
    }
    
    if (!empty($status)) {
        $update_fields[] = "status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    // Handle image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/vip_items/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'vip_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $update_fields[] = "image_url = ?";
            $params[] = $target_path;
            $types .= "s";
        }
    }
    
    // Handle SVGA file upload
    if (isset($_FILES['svga_file']) && $_FILES['svga_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/vip_animations/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION);
        $filename = 'vip_anim_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['svga_file']['tmp_name'], $target_path)) {
            $update_fields[] = "svga_url = ?";
            $params[] = $target_path;
            $types .= "s";
        }
    }
    
    if (empty($update_fields)) {
        echo json_encode(["status" => "error", "message" => "No fields to update"]);
        return;
    }
    
    $update_fields[] = "updated_at = NOW()";
    
    $query = "UPDATE vip_items SET " . implode(", ", $update_fields) . " WHERE id = ?";
    $params[] = $vip_item_id;
    $types .= "i";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'update_vip_item', ?, NOW())");
        $log_value = "Updated VIP Item ID: " . $vip_item_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "VIP item updated successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to update VIP item"]);
    }
}

// ✅ Delete VIP Item Function
function deleteVIPItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $vip_item_id = intval($_POST['vip_item_id']);
    
    if ($vip_item_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid vip_item_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("UPDATE vip_items SET status = 'deleted', updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("i", $vip_item_id);
    
    if ($stmt->execute()) {
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, old_value, created_at) VALUES (?, 'delete_vip_item', ?, NOW())");
        $log_value = "Deleted VIP Item ID: " . $vip_item_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "VIP item deleted successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to delete VIP item"]);
    }
}

// ✅ Get Mall Categories Function
function getMallCategories($conn) {
    $category = $_POST['category'] ?? '';
    $status = $_POST['status'] ?? 'active';
    
    $query = "SELECT * FROM mall_items WHERE status = ?";
    $params = [$status];
    $types = "s";
    
    if (!empty($category)) {
        $query .= " AND category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    $query .= " ORDER BY display_order, created_at DESC";
    
    $stmt = $conn->prepare($query);
    if (!empty($category)) {
        $stmt->bind_param($types, ...$params);
    } else {
        $stmt->bind_param($types, $status);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $mall_items = [];
    while ($row = $result->fetch_assoc()) {
        $mall_items[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $mall_items
    ]);
}

// ✅ Create Mall Item Function
function createMallItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $price = floatval($_POST['price'] ?? 0);
    $validity_days = intval($_POST['validity_days'] ?? 30);
    $description = $_POST['description'] ?? '';
    
    if (empty($name) || empty($category)) {
        echo json_encode(["status" => "error", "message" => "Name and category are required"]);
        return;
    }
    
    // Handle image upload
    $image_url = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/mall_items/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'mall_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $image_url = $target_path;
        }
    }
    
    // Handle SVGA file upload
    $svga_url = '';
    if (isset($_FILES['svga_file']) && $_FILES['svga_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/mall_animations/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION);
        $filename = 'mall_anim_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['svga_file']['tmp_name'], $target_path)) {
            $svga_url = $target_path;
        }
    }
    
    $stmt = $conn->prepare("INSERT INTO mall_items (name, category, price, validity_days, description, image_url, svga_url, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW())");
    $stmt->bind_param("ssdisssi", $name, $category, $price, $validity_days, $description, $image_url, $svga_url, $admin_id);
    
    if ($stmt->execute()) {
        $item_id = $stmt->insert_id;
        if (is_file(__DIR__ . '/weekly_stars_fulfillment_helper.php')) {
            try {
                require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';
                weekly_stars_deliver_pending_items($conn);
            } catch (Throwable $e) {
                // non-fatal
            }
        }
        
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'create_mall_item', ?, NOW())");
        $log_value = "Mall Item: " . $name . " (ID: " . $item_id . ")";
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode([
            "status" => "success",
            "message" => "Mall item created successfully",
            "data" => ["item_id" => $item_id]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to create mall item"]);
    }
}

// ✅ Update Mall Item Function
function updateMallItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $item_id = intval($_POST['item_id']);
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $price = floatval($_POST['price'] ?? 0);
    $validity_days = intval($_POST['validity_days'] ?? 30);
    $description = $_POST['description'] ?? '';
    $status = $_POST['status'] ?? 'active';
    
    if ($item_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid item_id is required"]);
        return;
    }
    
    // Build update query dynamically
    $update_fields = [];
    $params = [];
    $types = "";
    
    if (!empty($name)) {
        $update_fields[] = "name = ?";
        $params[] = $name;
        $types .= "s";
    }
    
    if (!empty($category)) {
        $update_fields[] = "category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    if ($price >= 0) {
        $update_fields[] = "price = ?";
        $params[] = $price;
        $types .= "d";
    }
    
    if ($validity_days > 0) {
        $update_fields[] = "validity_days = ?";
        $params[] = $validity_days;
        $types .= "i";
    }
    
    if (!empty($description)) {
        $update_fields[] = "description = ?";
        $params[] = $description;
        $types .= "s";
    }
    
    if (!empty($status)) {
        $update_fields[] = "status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    // Handle image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/mall_items/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'mall_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $update_fields[] = "image_url = ?";
            $params[] = $target_path;
            $types .= "s";
        }
    }
    
    // Handle SVGA file upload
    if (isset($_FILES['svga_file']) && $_FILES['svga_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/mall_animations/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['svga_file']['name'], PATHINFO_EXTENSION);
        $filename = 'mall_anim_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['svga_file']['tmp_name'], $target_path)) {
            $update_fields[] = "svga_url = ?";
            $params[] = $target_path;
            $types .= "s";
        }
    }
    
    if (empty($update_fields)) {
        echo json_encode(["status" => "error", "message" => "No fields to update"]);
        return;
    }
    
    $update_fields[] = "updated_at = NOW()";
    
    $query = "UPDATE mall_items SET " . implode(", ", $update_fields) . " WHERE id = ?";
    $params[] = $item_id;
    $types .= "i";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        if (is_file(__DIR__ . '/weekly_stars_fulfillment_helper.php')) {
            try {
                require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';
                weekly_stars_deliver_pending_items($conn);
            } catch (Throwable $e) {
                // non-fatal
            }
        }
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'update_mall_item', ?, NOW())");
        $log_value = "Updated Mall Item ID: " . $item_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "Mall item updated successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to update mall item"]);
    }
}

// ✅ Delete Mall Item Function
function deleteMallItem($conn) {
    $admin_id = intval($_POST['admin_id']);
    $item_id = intval($_POST['item_id']);
    
    if ($item_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid item_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("UPDATE mall_items SET status = 'deleted', updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("i", $item_id);
    
    if ($stmt->execute()) {
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, old_value, created_at) VALUES (?, 'delete_mall_item', ?, NOW())");
        $log_value = "Deleted Mall Item ID: " . $item_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "Mall item deleted successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to delete mall item"]);
    }
}

// ✅ Get Moments Function (Admin)
function getMoments($conn) {
    $admin_id = intval($_POST['admin_id']);
    $status = $_POST['status'] ?? 'pending'; // pending, approved, rejected
    $limit = intval($_POST['limit'] ?? 50);
    $offset = intval($_POST['offset'] ?? 0);
    
    $query = "
        SELECT m.*, u.username, u.unique_user_id,
               (SELECT COUNT(*) FROM moment_likes WHERE post_id = m.id) as like_count,
               (SELECT COUNT(*) FROM moment_comments WHERE post_id = m.id) as comment_count
        FROM moments m
        JOIN users u ON m.user_id = u.id
        WHERE m.status = ?
        ORDER BY m.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sii", $status, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $moments = [];
    while ($row = $result->fetch_assoc()) {
        $moments[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $moments
    ]);
}

// ✅ Approve Moment Function
function approveMoment($conn) {
    $admin_id = intval($_POST['admin_id']);
    $moment_id = intval($_POST['moment_id']);
    
    if ($moment_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid moment_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("UPDATE moments SET status = 'approved', updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("i", $moment_id);
    
    if ($stmt->execute()) {
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'approve_moment', ?, NOW())");
        $log_value = "Approved Moment ID: " . $moment_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "Moment approved successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to approve moment"]);
    }
}

// ✅ Reject Moment Function
function rejectMoment($conn) {
    $admin_id = intval($_POST['admin_id']);
    $moment_id = intval($_POST['moment_id']);
    $rejection_reason = $_POST['rejection_reason'] ?? '';
    
    if ($moment_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid moment_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("UPDATE moments SET status = 'rejected', rejection_reason = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("si", $rejection_reason, $moment_id);
    
    if ($stmt->execute()) {
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'reject_moment', ?, NOW())");
        $log_value = "Rejected Moment ID: " . $moment_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "Moment rejected successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to reject moment"]);
    }
}

// ✅ Delete Moment Function
function deleteMoment($conn) {
    $admin_id = intval($_POST['admin_id']);
    $moment_id = intval($_POST['moment_id']);
    
    if ($moment_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid moment_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("DELETE FROM moments WHERE id = ?");
    $stmt->bind_param("i", $moment_id);
    
    if ($stmt->execute()) {
        // Also delete related likes and comments
        $conn->query("DELETE FROM moment_likes WHERE post_id = $moment_id");
        $conn->query("DELETE FROM moment_comments WHERE post_id = $moment_id");
        
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, old_value, created_at) VALUES (?, 'delete_moment', ?, NOW())");
        $log_value = "Deleted Moment ID: " . $moment_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => "Moment deleted successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to delete moment"]);
    }
}

// ✅ Feature Moment Function
function featureMoment($conn) {
    $admin_id = intval($_POST['admin_id']);
    $moment_id = intval($_POST['moment_id']);
    $featured = intval($_POST['featured'] ?? 1); // 1 for featured, 0 for not featured
    
    if ($moment_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid moment_id is required"]);
        return;
    }
    
    $stmt = $conn->prepare("UPDATE moments SET is_featured = ?, featured_at = NOW(), updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("ii", $featured, $moment_id);
    
    if ($stmt->execute()) {
        $action = $featured ? 'feature_moment' : 'unfeature_moment';
        $message = $featured ? "Moment featured successfully" : "Moment unfeatured successfully";
        
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, ?, ?, NOW())");
        $log_value = ($featured ? "Featured" : "Unfeatured") . " Moment ID: " . $moment_id;
        $log_stmt->bind_param("iss", $admin_id, $action, $log_value);
        $log_stmt->execute();
        
        echo json_encode(["status" => "success", "message" => $message]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to update moment feature status"]);
    }
}

// ✅ Create Admin Post Function
function createAdminPost($conn) {
    $admin_id = intval($_POST['admin_id']);
    $caption = $_POST['caption'] ?? '';
    $visibility = $_POST['visibility'] ?? 'all'; // all, country, vip_only
    $target_country = $_POST['target_country'] ?? '';
    
    if (empty($caption)) {
        echo json_encode(["status" => "error", "message" => "Caption is required"]);
        return;
    }
    
    // Handle image upload
    $image_path = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/admin_posts/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'admin_post_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $image_path = $target_path;
        }
    }
    
    $stmt = $conn->prepare("INSERT INTO admin_posts (admin_id, caption, image_path, visibility, target_country, status, created_at) VALUES (?, ?, ?, ?, ?, 'approved', NOW())");
    $stmt->bind_param("issss", $admin_id, $caption, $image_path, $visibility, $target_country);
    
    if ($stmt->execute()) {
        $post_id = $stmt->insert_id;
        
        // Log admin action
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, new_value, created_at) VALUES (?, 'create_admin_post', ?, NOW())");
        $log_value = "Admin Post ID: " . $post_id;
        $log_stmt->bind_param("is", $admin_id, $log_value);
        $log_stmt->execute();
        
        echo json_encode([
            "status" => "success",
            "message" => "Admin post created successfully",
            "data" => ["post_id" => $post_id]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to create admin post"]);
    }
}

// ✅ Get VIP Users Function
function getVIPUsers($conn) {
    $limit = intval($_POST['limit'] ?? 50);
    $offset = intval($_POST['offset'] ?? 0);
    
    $query = "
        SELECT u.id, u.username, u.unique_user_id, u.country,
               COUNT(uv.id) as vip_items_count,
               MAX(uv.expires_at) as latest_expiry
        FROM users u
        JOIN user_vip_items uv ON u.id = uv.user_id
        WHERE uv.expires_at > NOW()
        GROUP BY u.id
        ORDER BY latest_expiry DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $vip_users = [];
    while ($row = $result->fetch_assoc()) {
        $vip_users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $vip_users
    ]);
}

// ✅ Get User VIP Items Function
function getUserVIPItems($conn) {
    $user_id = intval($_POST['user_id']);
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
        return;
    }
    
    $query = "
        SELECT uvi.*, vi.name, vi.category, vi.image_url, vi.svga_url, vi.vip_identity
        FROM user_vip_items uvi
        JOIN vip_items vi ON uvi.vip_item_id = vi.id
        WHERE uvi.user_id = ? AND uvi.expires_at > NOW()
        ORDER BY uvi.expires_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $vip_items = [];
    while ($row = $result->fetch_assoc()) {
        $vip_items[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $vip_items
    ]);
}
?>

<!-- 
HOW TO CALL THESE APIS:

1. Assign VIP to User:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=assign_vip
&admin_id=1
&user_id=123
&vip_item_id=1
&duration_days=30

2. Get VIP Items:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=get_vip_items
&category=headwear
&status=active

3. Create VIP Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: multipart/form-data

action=create_vip_item
&admin_id=1
&name=VIP Crown
&category=headwear
&price=99.99
&duration_days=30
&description=Exclusive VIP crown
&vip_identity=VIP Crown Badge
&image=@/path/to/image.jpg
&svga_file=@/path/to/animation.svga

4. Update VIP Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: multipart/form-data

action=update_vip_item
&admin_id=1
&vip_item_id=1
&name=Updated VIP Crown
&price=149.99
&status=active

5. Delete VIP Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=delete_vip_item
&admin_id=1
&vip_item_id=1

6. Get Mall Categories:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=get_mall_categories
&category=ride
&status=active

7. Create Mall Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: multipart/form-data

action=create_mall_item
&admin_id=1
&name=Dragon Ride
&category=ride
&price=49.99
&validity_days=15
&description=Epic dragon ride
&image=@/path/to/image.jpg
&svga_file=@/path/to/animation.svga

8. Update Mall Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: multipart/form-data

action=update_mall_item
&admin_id=1
&item_id=1
&name=Updated Dragon Ride
&price=59.99
&status=active

9. Delete Mall Item:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=delete_mall_item
&admin_id=1
&item_id=1

10. Get Moments (Admin):
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=get_moments
&admin_id=1
&status=pending
&limit=50
&offset=0

11. Approve Moment:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=approve_moment
&admin_id=1
&moment_id=1

12. Reject Moment:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=reject_moment
&admin_id=1
&moment_id=1
&rejection_reason=Inappropriate content

13. Delete Moment:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=delete_moment
&admin_id=1
&moment_id=1

14. Feature Moment:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=feature_moment
&admin_id=1
&moment_id=1
&featured=1

15. Create Admin Post:
POST http://yourserver.com/vip_mall_management.php
Content-Type: multipart/form-data

action=create_admin_post
&admin_id=1
&caption=Official announcement
&visibility=all
&target_country=Pakistan
&image=@/path/to/image.jpg

16. Get VIP Users:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=get_vip_users
&limit=50
&offset=0

17. Get User VIP Items:
POST http://yourserver.com/vip_mall_management.php
Content-Type: application/x-www-form-urlencoded

action=get_user_vip_items
&user_id=123

RESPONSE FORMATS:
All APIs return JSON with:
{
    "status": "success/error",
    "message": "Descriptive message",
    "data": { ... } // Optional data
}
-->