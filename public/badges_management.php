<?php
/**
 * BADGES MANAGEMENT API
 * Complete system for managing and displaying badge files
 * Endpoint: badges_management.php
 * Method: POST/GET
 * Parameters: action, [badge_id, category, ...other fields]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Define badges directory structure
define('BADGES_BASE_DIR', 'badges/');
define('BADGES_IMAGES_DIR', BADGES_BASE_DIR . 'images/');
define('BADGES_SVGA_DIR', BADGES_BASE_DIR . 'svga/');

/**
 * Create badges directory structure if not exists
 */
function createBadgesDirectories() {
    $directories = [
        BADGES_BASE_DIR,
        BADGES_IMAGES_DIR,
        BADGES_SVGA_DIR
    ];
    
    foreach ($directories as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}

// ✅ Create directories on first run
createBadgesDirectories();

// ✅ Input validation
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ✅ Validate action types
$valid_actions = [
    'upload_badge', 'get_badges', 'get_badge', 'delete_badge', 
    'update_badge', 'get_categories', 'search_badges', 'get_badge_files'
];

if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: upload_badge, get_badges, get_badge, delete_badge, update_badge, get_categories, search_badges, get_badge_files"
    ]);
    exit;
}

/**
 * Handle badge file upload
 */
function handleBadgeUpload($file_key, $category) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'No file uploaded or upload error'];
    }
    
    $file = $_FILES[$file_key];
    $file_name = $file['name'];
    $file_size = $file['size'];
    $file_tmp = $file['tmp_name'];
    $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    // ✅ Validate file type
    $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
    $allowed_svga_extensions = ['svga'];
    
    $is_image = in_array($file_extension, $allowed_image_extensions);
    $is_svga = in_array($file_extension, $allowed_svga_extensions);
    
    if (!$is_image && !$is_svga) {
        return [
            'success' => false, 
            'message' => 'Invalid file type. Allowed: JPG, PNG, GIF, SVG, WEBP, SVGA'
        ];
    }
    
    // ✅ Validate file size (max 10MB)
    $max_file_size = 10 * 1024 * 1024; // 10MB
    if ($file_size > $max_file_size) {
        return [
            'success' => false, 
            'message' => 'File too large. Maximum size: 10MB'
        ];
    }
    
    // ✅ Determine upload directory based on file type
    $upload_dir = $is_svga ? BADGES_SVGA_DIR : BADGES_IMAGES_DIR;
    
    // ✅ Generate unique filename
    $unique_filename = uniqid() . '_' . time() . '.' . $file_extension;
    $target_path = $upload_dir . $unique_filename;
    
    // ✅ Move uploaded file
    if (move_uploaded_file($file_tmp, $target_path)) {
        return [
            'success' => true,
            'file_path' => $target_path,
            'file_name' => $unique_filename,
            'original_name' => $file_name,
            'file_type' => $is_svga ? 'svga' : 'image',
            'file_size' => $file_size,
            'file_extension' => $file_extension
        ];
    } else {
        return [
            'success' => false, 
            'message' => 'Failed to move uploaded file'
        ];
    }
}

/**
 * Get all badge files from directories
 */
function getAllBadgeFiles() {
    $badge_files = [];
    
    // ✅ Scan images directory
    if (is_dir(BADGES_IMAGES_DIR)) {
        $image_files = scandir(BADGES_IMAGES_DIR);
        foreach ($image_files as $file) {
            if ($file !== '.' && $file !== '..') {
                $file_path = BADGES_IMAGES_DIR . $file;
                $file_info = [
                    'file_name' => $file,
                    'file_path' => $file_path,
                    'file_type' => 'image',
                    'file_size' => filesize($file_path),
                    'created_time' => filectime($file_path),
                    'modified_time' => filemtime($file_path),
                    'file_extension' => strtolower(pathinfo($file, PATHINFO_EXTENSION))
                ];
                $badge_files[] = $file_info;
            }
        }
    }
    
    // ✅ Scan SVGA directory
    if (is_dir(BADGES_SVGA_DIR)) {
        $svga_files = scandir(BADGES_SVGA_DIR);
        foreach ($svga_files as $file) {
            if ($file !== '.' && $file !== '..') {
                $file_path = BADGES_SVGA_DIR . $file;
                $file_info = [
                    'file_name' => $file,
                    'file_path' => $file_path,
                    'file_type' => 'svga',
                    'file_size' => filesize($file_path),
                    'created_time' => filectime($file_path),
                    'modified_time' => filemtime($file_path),
                    'file_extension' => 'svga'
                ];
                $badge_files[] = $file_info;
            }
        }
    }
    
    return $badge_files;
}

/**
 * Database table for badges (if you want to store badge metadata)
 */
function createBadgesTable($conn) {
    $create_table_sql = "
        CREATE TABLE IF NOT EXISTS badges (
            id INT AUTO_INCREMENT PRIMARY KEY,
            badge_name VARCHAR(255) NOT NULL,
            badge_description TEXT,
            category VARCHAR(100) DEFAULT 'general',
            file_path VARCHAR(500) NOT NULL,
            file_type ENUM('image', 'svga') NOT NULL,
            file_size INT NOT NULL,
            original_filename VARCHAR(255),
            is_active TINYINT DEFAULT 1,
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ";
    
    return $conn->query($create_table_sql);
}

// ✅ Create badges table if not exists
createBadgesTable($conn);

try {
    switch ($action) {
        case 'upload_badge':
            // ✅ Upload new badge
            $badge_name = $_POST['badge_name'] ?? '';
            $badge_description = $_POST['badge_description'] ?? '';
            $category = $_POST['category'] ?? 'general';
            $created_by = isset($_POST['created_by']) ? intval($_POST['created_by']) : 0;
            
            if (empty($badge_name)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Badge name is required"
                ]);
                exit;
            }
            
            // Handle file upload
            $upload_result = handleBadgeUpload('badge_file', $category);
            
            if (!$upload_result['success']) {
                echo json_encode([
                    "status" => "error", 
                    "message" => $upload_result['message']
                ]);
                exit;
            }
            
            // Insert badge metadata into database
            $insert_stmt = $conn->prepare("
                INSERT INTO badges 
                (badge_name, badge_description, category, file_path, file_type, file_size, original_filename, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param(
                "sssssisi", 
                $badge_name, $badge_description, $category, 
                $upload_result['file_path'], $upload_result['file_type'], 
                $upload_result['file_size'], $upload_result['original_name'],
                $created_by
            );
            
            if ($insert_stmt->execute()) {
                $badge_id = $insert_stmt->insert_id;
                
                // Get created badge
                $get_badge = $conn->prepare("SELECT * FROM badges WHERE id = ?");
                $get_badge->bind_param("i", $badge_id);
                $get_badge->execute();
                $badge_data = $get_badge->get_result()->fetch_assoc();
                
                // Add file info to response
                $badge_data['upload_info'] = $upload_result;
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Badge uploaded successfully",
                    "data" => $badge_data
                ]);
            } else {
                // Delete uploaded file if database insert failed
                if (file_exists($upload_result['file_path'])) {
                    unlink($upload_result['file_path']);
                }
                
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to save badge metadata to database"
                ]);
            }
            break;

        case 'get_badges':
            // ✅ Get all badges from database with filters
            $category_filter = $_POST['category_filter'] ?? $_GET['category_filter'] ?? '';
            $type_filter = $_POST['type_filter'] ?? $_GET['type_filter'] ?? '';
            $status_filter = $_POST['status_filter'] ?? $_GET['status_filter'] ?? '';
            $search_term = $_POST['search_term'] ?? $_GET['search_term'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : (isset($_GET['limit']) ? intval($_GET['limit']) : 50);
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : (isset($_GET['offset']) ? intval($_GET['offset']) : 0);
            
            $query = "SELECT * FROM badges WHERE 1=1";
            $params = [];
            $types = "";
            
            if (!empty($category_filter)) {
                $query .= " AND category = ?";
                $params[] = $category_filter;
                $types .= "s";
            }
            
            if (!empty($type_filter)) {
                $query .= " AND file_type = ?";
                $params[] = $type_filter;
                $types .= "s";
            }
            
            if (!empty($status_filter)) {
                $query .= " AND is_active = ?";
                $params[] = ($status_filter === 'active' ? 1 : 0);
                $types .= "i";
            }
            
            if (!empty($search_term)) {
                $query .= " AND (badge_name LIKE ? OR badge_description LIKE ?)";
                $search_param = "%$search_term%";
                $params[] = $search_param;
                $params[] = $search_param;
                $types .= "ss";
            }
            
            $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $get_badges_stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $get_badges_stmt->bind_param($types, ...$params);
            }
            
            $get_badges_stmt->execute();
            $result = $get_badges_stmt->get_result();
            
            $badges = [];
            while ($row = $result->fetch_assoc()) {
                // Check if file still exists
                $file_exists = file_exists($row['file_path']);
                $row['file_exists'] = $file_exists;
                
                if ($file_exists) {
                    $row['file_url'] = $row['file_path']; // In real app, use CDN URL
                }
                
                $badges[] = $row;
            }
            
            // Get total count
            $count_query = "SELECT COUNT(*) as total FROM badges WHERE 1=1";
            if (!empty($category_filter)) $count_query .= " AND category = '$category_filter'";
            if (!empty($type_filter)) $count_query .= " AND file_type = '$type_filter'";
            if (!empty($status_filter)) $count_query .= " AND is_active = " . ($status_filter === 'active' ? 1 : 0);
            if (!empty($search_term)) $count_query .= " AND (badge_name LIKE '%$search_term%' OR badge_description LIKE '%$search_term%')";
            
            $count_result = $conn->query($count_query);
            $total_count = $count_result->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "Badges retrieved successfully",
                "data" => [
                    "total_badges" => $total_count,
                    "returned_badges" => count($badges),
                    "badges" => $badges
                ]
            ]);
            break;

        case 'get_badge':
            // ✅ Get specific badge
            $badge_id = isset($_POST['badge_id']) ? intval($_POST['badge_id']) : (isset($_GET['badge_id']) ? intval($_GET['badge_id']) : 0);
            
            if ($badge_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid badge_id is required"
                ]);
                exit;
            }
            
            $get_stmt = $conn->prepare("SELECT * FROM badges WHERE id = ?");
            $get_stmt->bind_param("i", $badge_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $badge_data = $result->fetch_assoc();
                
                // Check if file exists
                $file_exists = file_exists($badge_data['file_path']);
                $badge_data['file_exists'] = $file_exists;
                
                if ($file_exists) {
                    $badge_data['file_url'] = $badge_data['file_path'];
                    $badge_data['file_info'] = [
                        'size' => filesize($badge_data['file_path']),
                        'modified' => filemtime($badge_data['file_path']),
                        'created' => filectime($badge_data['file_path'])
                    ];
                }
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Badge retrieved successfully",
                    "data" => $badge_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Badge not found"
                ]);
            }
            break;

        case 'delete_badge':
            // ✅ Delete badge (both file and database record)
            $badge_id = isset($_POST['badge_id']) ? intval($_POST['badge_id']) : 0;
            
            if ($badge_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid badge_id is required"
                ]);
                exit;
            }
            
            // Get badge info first
            $get_badge = $conn->prepare("SELECT * FROM badges WHERE id = ?");
            $get_badge->bind_param("i", $badge_id);
            $get_badge->execute();
            $badge_result = $get_badge->get_result();
            
            if ($badge_result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Badge not found"
                ]);
                exit;
            }
            
            $badge_data = $badge_result->fetch_assoc();
            $file_path = $badge_data['file_path'];
            
            // Delete database record
            $delete_stmt = $conn->prepare("DELETE FROM badges WHERE id = ?");
            $delete_stmt->bind_param("i", $badge_id);
            
            if ($delete_stmt->execute()) {
                // Delete physical file
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Badge deleted successfully",
                    "data" => [
                        "deleted_badge" => $badge_data,
                        "file_deleted" => !file_exists($file_path)
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete badge from database"
                ]);
            }
            break;

        case 'update_badge':
            // ✅ Update badge metadata
            $badge_id = isset($_POST['badge_id']) ? intval($_POST['badge_id']) : 0;
            $badge_name = $_POST['badge_name'] ?? '';
            $badge_description = $_POST['badge_description'] ?? '';
            $category = $_POST['category'] ?? '';
            $is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : null;
            
            if ($badge_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid badge_id is required"
                ]);
                exit;
            }
            
            // Build dynamic update query
            $update_fields = [];
            $params = [];
            $types = "";
            
            if (!empty($badge_name)) {
                $update_fields[] = "badge_name = ?";
                $params[] = $badge_name;
                $types .= "s";
            }
            
            if (!empty($badge_description)) {
                $update_fields[] = "badge_description = ?";
                $params[] = $badge_description;
                $types .= "s";
            }
            
            if (!empty($category)) {
                $update_fields[] = "category = ?";
                $params[] = $category;
                $types .= "s";
            }
            
            if ($is_active !== null) {
                $update_fields[] = "is_active = ?";
                $params[] = $is_active;
                $types .= "i";
            }
            
            if (empty($update_fields)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "No fields to update"
                ]);
                exit;
            }
            
            $update_fields[] = "updated_at = NOW()";
            $params[] = $badge_id;
            $types .= "i";
            
            $update_sql = "UPDATE badges SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param($types, ...$params);
            
            if ($update_stmt->execute()) {
                // Get updated badge
                $get_badge = $conn->prepare("SELECT * FROM badges WHERE id = ?");
                $get_badge->bind_param("i", $badge_id);
                $get_badge->execute();
                $badge_data = $get_badge->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Badge updated successfully",
                    "data" => $badge_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to update badge"
                ]);
            }
            break;

        case 'get_categories':
            // ✅ Get all badge categories with counts
            $categories_stmt = $conn->prepare("
                SELECT 
                    category,
                    COUNT(*) as total_badges,
                    SUM(CASE WHEN file_type = 'image' THEN 1 ELSE 0 END) as image_badges,
                    SUM(CASE WHEN file_type = 'svga' THEN 1 ELSE 0 END) as svga_badges,
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_badges
                FROM badges 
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
            break;

        case 'search_badges':
            // ✅ Search badges by name or description
            $search_term = $_POST['search_term'] ?? $_GET['search_term'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : (isset($_GET['limit']) ? intval($_GET['limit']) : 20);
            
            if (empty($search_term)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Search term is required"
                ]);
                exit;
            }
            
            $search_stmt = $conn->prepare("
                SELECT * FROM badges 
                WHERE (badge_name LIKE ? OR badge_description LIKE ? OR category LIKE ?)
                AND is_active = 1
                ORDER BY 
                    CASE 
                        WHEN badge_name LIKE ? THEN 1
                        WHEN badge_description LIKE ? THEN 2
                        ELSE 3
                    END,
                    created_at DESC
                LIMIT ?
            ");
            
            $search_param = "%$search_term%";
            $search_stmt->bind_param("sssssi", $search_param, $search_param, $search_param, $search_param, $search_param, $limit);
            $search_stmt->execute();
            $result = $search_stmt->get_result();
            
            $search_results = [];
            while ($row = $result->fetch_assoc()) {
                // Check if file exists
                $file_exists = file_exists($row['file_path']);
                $row['file_exists'] = $file_exists;
                
                if ($file_exists) {
                    $row['file_url'] = $row['file_path'];
                }
                
                $search_results[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Search completed successfully",
                "data" => [
                    "search_term" => $search_term,
                    "total_results" => count($search_results),
                    "results" => $search_results
                ]
            ]);
            break;

        case 'get_badge_files':
            // ✅ Get all physical badge files from directories
            $badge_files = getAllBadgeFiles();
            
            // Sort by modification time (newest first)
            usort($badge_files, function($a, $b) {
                return $b['modified_time'] - $a['modified_time'];
            });
            
            // Get file statistics
            $total_files = count($badge_files);
            $image_files = array_filter($badge_files, function($file) {
                return $file['file_type'] === 'image';
            });
            $svga_files = array_filter($badge_files, function($file) {
                return $file['file_type'] === 'svga';
            });
            
            $file_statistics = [
                'total_files' => $total_files,
                'image_files' => count($image_files),
                'svga_files' => count($svga_files),
                'total_size' => array_sum(array_column($badge_files, 'file_size'))
            ];
            
            echo json_encode([
                "status" => "success",
                "message" => "Badge files retrieved successfully",
                "data" => [
                    "statistics" => $file_statistics,
                    "files" => $badge_files
                ]
            ]);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>



<!-- 



🧪 Postman Testing Guide
1. Upload Badge
text
POST: yourdomain.com/badges_management.php
Body (form-data):
- action: upload_badge
- badge_name: Gold Member Badge
- badge_description: Exclusive badge for gold members
- category: premium
- created_by: 1
- badge_file: [select image/svga file]
2. Get All Badges
text
POST: yourdomain.com/badges_management.php
Body (x-www-form-urlencoded):
- action: get_badges
- category_filter: premium
- type_filter: image
- status_filter: active
- limit: 20
- offset: 0
3. Get All Badge Files (Physical Files)
text
GET: yourdomain.com/badges_management.php?action=get_badge_files
4. Search Badges
text
POST: yourdomain.com/badges_management.php
Body (x-www-form-urlencoded):
- action: search_badges
- search_term: gold
- limit: 10
5. Delete Badge
text
POST: yourdomain.com/badges_management.php
Body (x-www-form-urlencoded):
- action: delete_badge
- badge_id: 1
📊 Response Examples
Success Response:

json
{
    "status": "success",
    "message": "Badge uploaded successfully",
    "data": {
        "id": 1,
        "badge_name": "Gold Member Badge",
        "category": "premium",
        "file_path": "badges/images/abc123_gold.png",
        "file_type": "image",
        "file_exists": true,
        "file_url": "badges/images/abc123_gold.png"
    }
}
File List Response:

json
{
    "status": "success",
    "message": "Badge files retrieved successfully",
    "data": {
        "statistics": {
            "total_files": 15,
            "image_files": 12,
            "svga_files": 3,
            "total_size": 5242880
        },
        "files": [
            {
                "file_name": "gold_badge.png",
                "file_path": "badges/images/gold_badge.png",
                "file_type": "image",
                "file_size": 102400,
                "file_extension": "png"
            }
        ]
    }
}
🔧 Key Features:
✅ Complete File Management:

Upload badges (images & SVGA)

Automatic directory creation

File type validation

Size limits (10MB)

✅ Database Integration:

Store badge metadata

Category management

Search functionality

Status management

✅ File Operations:

List all physical files

Delete files & database records

Update badge information

File existence checking

✅ Advanced Features:

Search by name/description

Category filtering

File statistics

Pagination support

-->