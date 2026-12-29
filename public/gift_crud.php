<?php
/**
 * GIFT CRUD API
 * Complete CRUD operations for gifts management
 * Endpoint: gift_crud.php
 * Methods: GET, POST, PUT, DELETE
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight request
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            handleGetRequest();
            break;
        case 'POST':
            handlePostRequest();
            break;
        case 'PUT':
            handlePutRequest();
            break;
        case 'DELETE':
            handleDeleteRequest();
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Method not allowed"
            ]);
            break;
    }
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Server error: " . $e->getMessage()
    ]);
}

/**
 * Handle GET requests - Retrieve gifts
 */
function handleGetRequest() {
    global $conn;
    
    // Check if requesting specific gift by ID
    if (isset($_GET['id'])) {
        $gift_id = intval($_GET['id']);
        getGiftById($gift_id);
        return;
    }
    
    // Get all gifts with filters
    $category = $_GET['category'] ?? '';
    $coin_type = $_GET['coin_type'] ?? '';
    $is_active = isset($_GET['is_active']) ? intval($_GET['is_active']) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    
    // Validate parameters
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    
    // Build query
    $query = "SELECT * FROM gifts WHERE 1=1";
    $params = [];
    $types = "";
    
    if (!empty($category)) {
        $query .= " AND category = ?";
        $params[] = $category;
        $types .= "s";
    }
    
    if (!empty($coin_type)) {
        $query .= " AND coin_type = ?";
        $params[] = $coin_type;
        $types .= "s";
    }
    
    if ($is_active !== -1) {
        $query .= " AND is_active = ?";
        $params[] = $is_active;
        $types .= "i";
    }
    
    $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    // Execute query
    $stmt = $conn->prepare($query);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $gifts = [];
    while ($row = $result->fetch_assoc()) {
        $gifts[] = $row;
    }
    
    // Get total count
    $count_query = "SELECT COUNT(*) as total FROM gifts WHERE 1=1";
    $count_params = [];
    $count_types = "";
    
    if (!empty($category)) {
        $count_query .= " AND category = ?";
        $count_params[] = $category;
        $count_types .= "s";
    }
    
    if (!empty($coin_type)) {
        $count_query .= " AND coin_type = ?";
        $count_params[] = $coin_type;
        $count_types .= "s";
    }
    
    if ($is_active !== -1) {
        $count_query .= " AND is_active = ?";
        $count_params[] = $is_active;
        $count_types .= "i";
    }
    
    $count_stmt = $conn->prepare($count_query);
    
    if (!empty($count_params)) {
        $count_stmt->bind_param($count_types, ...$count_params);
    }
    
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total'];
    
    // Get category statistics
    $category_stats = [];
    $stats_query = "SELECT category, COUNT(*) as count FROM gifts WHERE is_active = 1 GROUP BY category";
    $stats_result = $conn->query($stats_query);
    
    while ($stat_row = $stats_result->fetch_assoc()) {
        $category_stats[$stat_row['category']] = $stat_row['count'];
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Gifts retrieved successfully",
        "data" => [
            "total_gifts" => $total_count,
            "returned_gifts" => count($gifts),
            "limit" => $limit,
            "offset" => $offset,
            "current_page" => floor($offset / $limit) + 1,
            "total_pages" => ceil($total_count / $limit),
            "filters" => [
                "category" => $category,
                "coin_type" => $coin_type,
                "is_active" => $is_active
            ],
            "category_statistics" => $category_stats,
            "gifts" => $gifts
        ]
    ]);
}

/**
 * Get specific gift by ID
 */
function getGiftById($gift_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM gifts WHERE id = ?");
    $stmt->bind_param("i", $gift_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        return;
    }
    
    $gift = $result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Gift retrieved successfully",
        "data" => $gift
    ]);
}

/**
 * Handle POST requests - Create new gift
 */
function handlePostRequest() {
    global $conn;
    
    // Get input data
    $gift_name = $_POST['gift_name'] ?? '';
    $gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
    $coin_type = $_POST['coin_type'] ?? 'gold';
    $category = $_POST['category'] ?? 'normal';
    $description = $_POST['description'] ?? '';
    
    // Validate required fields
    if (empty($gift_name) || $gift_price <= 0 || empty($category)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Missing required fields: gift_name, gift_price, category"
        ]);
        return;
    }
    
    // Validate coin type
    if (!in_array($coin_type, ['gold', 'diamond'])) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid coin_type. Use: gold or diamond"
        ]);
        return;
    }
    
    // Validate category
    $valid_categories = ['normal', 'lucky', 'luckyspian', 'tiktok', 'special', 'vip', 'country', 'unique', 'agency', 'event'];
    if (!in_array($category, $valid_categories)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid category. Use: normal, lucky, tiktok, special, vip, country, unique, agency, event"
        ]);
        return;
    }
    
    // Handle file uploads
    $gift_image = handleFileUpload('image', 'uploads/gifts/images/', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
    if ($gift_image === false) return;
    
    $gift_file = '';
    $file_type = '';
    $animation_result = handleAnimationUpload('animation_file', 'uploads/gifts/animations/');
    if ($animation_result !== false) {
        $gift_file = $animation_result['path'];
        $file_type = $animation_result['type'];
    }
    
    // Check if gift with same name already exists
    $check_stmt = $conn->prepare("SELECT id FROM gifts WHERE gift_name = ?");
    $check_stmt->bind_param("s", $gift_name);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "A gift with this name already exists"
        ]);
        return;
    }
    
    // Insert new gift
    $insert_stmt = $conn->prepare("
        INSERT INTO gifts (gift_name, gift_price, coin_type, category, description, gift_image, gift_file, file_type, is_active, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
    ");
    $insert_stmt->bind_param("sdssssss", $gift_name, $gift_price, $coin_type, $category, $description, $gift_image, $gift_file, $file_type);
    
    if ($insert_stmt->execute()) {
        $gift_id = $insert_stmt->insert_id;
        
        // Get created gift details
        $get_gift = $conn->prepare("SELECT * FROM gifts WHERE id = ?");
        $get_gift->bind_param("i", $gift_id);
        $get_gift->execute();
        $gift_result = $get_gift->get_result();
        $gift_data = $gift_result->fetch_assoc();
        
        echo json_encode([
            "status" => "success",
            "message" => "Gift added successfully",
            "data" => $gift_data
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to add gift to database"
        ]);
    }
}

/**
 * Handle PUT requests - Update existing gift
 */
function handlePutRequest() {
    global $conn;
    
    // Parse input data
    parse_str(file_get_contents("php://input"), $input_data);
    
    $gift_id = isset($input_data['id']) ? intval($input_data['id']) : 0;
    $gift_name = $input_data['gift_name'] ?? '';
    $gift_price = isset($input_data['gift_price']) ? floatval($input_data['gift_price']) : 0;
    $coin_type = $input_data['coin_type'] ?? 'gold';
    $category = $input_data['category'] ?? 'normal';
    $description = $input_data['description'] ?? '';
    $is_active = isset($input_data['is_active']) ? intval($input_data['is_active']) : 1;
    
    // Validate required fields
    if ($gift_id <= 0 || empty($gift_name) || $gift_price <= 0 || empty($category)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Missing required fields: id, gift_name, gift_price, category"
        ]);
        return;
    }
    
    // Check if gift exists
    $check_stmt = $conn->prepare("SELECT id FROM gifts WHERE id = ?");
    $check_stmt->bind_param("i", $gift_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        return;
    }
    
    // Check if another gift with same name exists
    $check_name_stmt = $conn->prepare("SELECT id FROM gifts WHERE gift_name = ? AND id != ?");
    $check_name_stmt->bind_param("si", $gift_name, $gift_id);
    $check_name_stmt->execute();
    
    if ($check_name_stmt->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Another gift with this name already exists"
        ]);
        return;
    }
    
    // Handle file uploads if provided
    $gift_image = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $gift_image = handleFileUpload('image', 'uploads/gifts/images/', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        if ($gift_image === false) return;
    }
    
    $gift_file = null;
    $file_type = null;
    if (isset($_FILES['animation_file']) && $_FILES['animation_file']['error'] === UPLOAD_ERR_OK) {
        $animation_result = handleAnimationUpload('animation_file', 'uploads/gifts/animations/');
        if ($animation_result !== false) {
            $gift_file = $animation_result['path'];
            $file_type = $animation_result['type'];
        }
    }
    
    // Build update query
    $query = "UPDATE gifts SET gift_name = ?, gift_price = ?, coin_type = ?, category = ?, description = ?, is_active = ?";
    $params = [$gift_name, $gift_price, $coin_type, $category, $description, $is_active];
    $types = "sdsssi";
    
    if ($gift_image !== null) {
        $query .= ", gift_image = ?";
        $params[] = $gift_image;
        $types .= "s";
    }
    
    if ($gift_file !== null) {
        $query .= ", gift_file = ?";
        $params[] = $gift_file;
        $types .= "s";
    }
    
    if ($file_type !== null) {
        $query .= ", file_type = ?";
        $params[] = $file_type;
        $types .= "s";
    }
    
    $query .= ", updated_at = NOW() WHERE id = ?";
    $params[] = $gift_id;
    $types .= "i";
    
    // Execute update
    $update_stmt = $conn->prepare($query);
    $update_stmt->bind_param($types, ...$params);
    
    if ($update_stmt->execute()) {
        // Get updated gift details
        $get_gift = $conn->prepare("SELECT * FROM gifts WHERE id = ?");
        $get_gift->bind_param("i", $gift_id);
        $get_gift->execute();
        $gift_result = $get_gift->get_result();
        $gift_data = $gift_result->fetch_assoc();
        
        echo json_encode([
            "status" => "success",
            "message" => "Gift updated successfully",
            "data" => $gift_data
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to update gift"
        ]);
    }
}

/**
 * Handle DELETE requests - Delete gift
 */
function handleDeleteRequest() {
    global $conn;
    
    // Parse input data
    parse_str(file_get_contents("php://input"), $input_data);
    
    $gift_id = isset($input_data['id']) ? intval($input_data['id']) : 0;
    
    if ($gift_id <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid gift ID"
        ]);
        return;
    }
    
    // Check if gift exists
    $check_stmt = $conn->prepare("SELECT id, gift_name FROM gifts WHERE id = ?");
    $check_stmt->bind_param("i", $gift_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        return;
    }
    
    $gift = $result->fetch_assoc();
    
    // Delete gift
    $delete_stmt = $conn->prepare("DELETE FROM gifts WHERE id = ?");
    $delete_stmt->bind_param("i", $gift_id);
    
    if ($delete_stmt->execute()) {
        echo json_encode([
            "status" => "success",
            "message" => "Gift '{$gift['gift_name']}' deleted successfully",
            "data" => [
                "deleted_id" => $gift_id
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to delete gift"
        ]);
    }
}

/**
 * Handle file upload for gift images
 */
function handleFileUpload($field_name, $upload_dir, $allowed_extensions) {
    if (!isset($_FILES[$field_name]) || $_FILES[$field_name]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $file_extension = strtolower(pathinfo($_FILES[$field_name]['name'], PATHINFO_EXTENSION));
    
    if (!in_array($file_extension, $allowed_extensions)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid file format. Allowed: " . implode(', ', $allowed_extensions)
        ]);
        return false;
    }
    
    $filename = 'gift_' . $field_name . '_' . time() . '_' . uniqid() . '.' . $file_extension;
    $target_path = $upload_dir . $filename;
    
    if (!move_uploaded_file($_FILES[$field_name]['tmp_name'], $target_path)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to upload file"
        ]);
        return false;
    }
    
    return $target_path;
}

/**
 * Handle animation file upload
 */
function handleAnimationUpload($field_name, $upload_dir) {
    if (!isset($_FILES[$field_name]) || $_FILES[$field_name]['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $file_extension = strtolower(pathinfo($_FILES[$field_name]['name'], PATHINFO_EXTENSION));
    $allowed_extensions = ['mp4', 'svga', 'mov', 'avi'];
    
    if (!in_array($file_extension, $allowed_extensions)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid animation format. Allowed: MP4, SVGA, MOV, AVI"
        ]);
        return false;
    }
    
    // Determine file type
    if (in_array($file_extension, ['mp4', 'mov', 'avi'])) {
        $file_type = 'video';
    } else {
        $file_type = 'svga';
    }
    
    $filename = 'gift_animation_' . time() . '_' . uniqid() . '.' . $file_extension;
    $target_path = $upload_dir . $filename;
    
    if (!move_uploaded_file($_FILES[$field_name]['tmp_name'], $target_path)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to upload animation file"
        ]);
        return false;
    }
    
    return [
        'path' => $target_path,
        'type' => $file_type
    ];
}
?>