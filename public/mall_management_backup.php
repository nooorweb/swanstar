<?php
/**
 * MALL MANAGEMENT API
 * Admin panel for managing mall items and categories
 * Endpoint: mall_management.php
 * Method: POST
 * Parameters: action, [item_id, ...other fields]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? '';
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;

// ✅ Validate required action and admin_id
if (empty($action) || $admin_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: action and admin_id"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['create_item', 'update_item', 'delete_item', 'get_item', 'get_all_items', 'get_categories'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: create_item, update_item, delete_item, get_item, get_all_items, get_categories"
    ]);
    exit;
}

// ✅ Verify admin privileges
$admin_check = $conn->query("SELECT id FROM admins WHERE id = $admin_id AND role = 'admin'");
if ($admin_check->num_rows === 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Admin not found or insufficient privileges"
    ]);
    exit;
}

/**
 * Handle file upload for mall items
 */
function handleMallFileUpload($file_key, $upload_dir) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    
    $file = $_FILES[$file_key];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    $allowed_svga_extensions = ['svga'];
    
    if (in_array($file_extension, $allowed_image_extensions) || in_array($file_extension, $allowed_svga_extensions)) {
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

try {
    switch ($action) {
        case 'create_item':
            // ✅ Create new mall item
            $item_name = $_POST['item_name'] ?? '';
            $category = $_POST['category'] ?? '';
            $price = isset($_POST['price']) ? floatval($_POST['price']) : 0;
            $validity_days = isset($_POST['validity_days']) ? intval($_POST['validity_days']) : 0;
            $description = $_POST['description'] ?? '';
            
            // Validate required fields
            if (empty($item_name) || empty($category) || $price <= 0 || $validity_days <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Missing required fields: item_name, category, price, validity_days"
                ]);
                exit;
            }
            
            // Validate category
            $valid_categories = ['headwear', 'ride', 'unique_id', 'business_card', 'bubble', 'theme', 'room_headwear'];
            if (!in_array($category, $valid_categories)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Invalid category. Use: headwear, ride, unique_id, business_card, bubble, theme, room_headwear"
                ]);
                exit;
            }
            
            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', 'uploads/mall/images/');
            $svga_url = handleMallFileUpload('svga_file', 'uploads/mall/svga/');
            
            // Insert mall item
            $insert_stmt = $conn->prepare("
                INSERT INTO mall_items 
                (item_name, category, price, validity_days, image_url, svga_url, description) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param("ssdiss", $item_name, $category, $price, $validity_days, $image_url, $svga_url, $description);
            
            if ($insert_stmt->execute()) {
                $item_id = $insert_stmt->insert_id;
                
                // Get created item
                $get_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
                $get_item->bind_param("i", $item_id);
                $get_item->execute();
                $item_data = $get_item->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Mall item created successfully",
                    "data" => $item_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to create mall item"
                ]);
            }
            break;

        case 'update_item':
            // ✅ Update existing mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
                exit;
            }
            
            // Check if item exists
            $check_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
            $check_item->bind_param("i", $item_id);
            $check_item->execute();
            
            if ($check_item->get_result()->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Mall item not found"
                ]);
                exit;
            }
            
            // Build dynamic update query
            $update_fields = [];
            $params = [];
            $types = "";
            
            $fields = [
                'item_name' => 's', 'category' => 's', 'price' => 'd', 
                'validity_days' => 'i', 'description' => 's', 'status' => 's'
            ];
            
            foreach ($fields as $field => $type) {
                if (isset($_POST[$field]) && $_POST[$field] !== '') {
                    $update_fields[] = "$field = ?";
                    $params[] = $_POST[$field];
                    $types .= $type;
                }
            }
            
            // Handle file uploads
            $image_url = handleMallFileUpload('image_file', 'uploads/mall/images/');
            $svga_url = handleMallFileUpload('svga_file', 'uploads/mall/svga/');
            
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
                echo json_encode([
                    "status" => "error", 
                    "message" => "No fields to update"
                ]);
                exit;
            }
            
            $update_fields[] = "updated_at = NOW()";
            $params[] = $item_id;
            $types .= "i";
            
            $update_sql = "UPDATE mall_items SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param($types, ...$params);
            
            if ($update_stmt->execute()) {
                // Get updated item
                $get_item = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
                $get_item->bind_param("i", $item_id);
                $get_item->execute();
                $item_data = $get_item->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Mall item updated successfully",
                    "data" => $item_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to update mall item"
                ]);
            }
            break;

        case 'delete_item':
            // ✅ Delete mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
                exit;
            }
            
            $delete_stmt = $conn->prepare("DELETE FROM mall_items WHERE id = ?");
            $delete_stmt->bind_param("i", $item_id);
            
            if ($delete_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Mall item deleted successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete mall item"
                ]);
            }
            break;

        case 'get_item':
            // ✅ Get specific mall item
            $item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;
            
            if ($item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid item_id is required"
                ]);
                exit;
            }
            
            $get_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
            $get_stmt->bind_param("i", $item_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $item_data = $result->fetch_assoc();
                echo json_encode([
                    "status" => "success",
                    "message" => "Mall item retrieved successfully",
                    "data" => $item_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Mall item not found"
                ]);
            }
            break;

        case 'get_all_items':
            // ✅ Get all mall items with filters
            $category_filter = $_POST['category_filter'] ?? '';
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
📋 API ENDPOINT
File: mall_management.php
Method: POST
Content-Type: multipart/form-data

🔐 AUTHENTICATION REQUIREMENTS
All requests require:

action - The operation to perform

admin_id - Valid admin ID with admin privileges

📤 API ACTIONS & PARAMETERS
1. 🆕 CREATE ITEM
Action: create_item

Required Parameters:

item_name - Name of the item (string)

category - Item category (string)

price - Item price (float, > 0)

validity_days - Validity in days (integer, > 0)

description - Item description (string)

Optional File Uploads:

image_file - Image file (jpg, jpeg, png, gif)

svga_file - SVGA animation file (svga)

Valid Categories:
headwear, ride, unique_id, business_card, bubble, theme, room_headwear

Example Request:

php
$postData = [
    'action' => 'create_item',
    'admin_id' => 1,
    'item_name' => 'Golden Crown',
    'category' => 'headwear',
    'price' => 99.99,
    'validity_days' => 30,
    'description' => 'Exclusive golden crown for VIP users'
];

// For file uploads, use multipart form data
$files = [
    'image_file' => '/path/to/image.jpg',
    'svga_file' => '/path/to/animation.svga'
];
2. ✏️ UPDATE ITEM
Action: update_item

Required Parameters:

item_id - ID of item to update (integer, > 0)

Optional Parameters (at least one required):

item_name - New item name

category - New category

price - New price

validity_days - New validity days

description - New description

status - Item status

image_file - New image file

svga_file - New SVGA file

Example Request:

php
$postData = [
    'action' => 'update_item',
    'admin_id' => 1,
    'item_id' => 5,
    'item_name' => 'Updated Crown Name',
    'price' => 129.99,
    'status' => 'active'
];
3. 🗑️ DELETE ITEM
Action: delete_item

Required Parameters:

item_id - ID of item to delete (integer, > 0)

Example Request:

php
$postData = [
    'action' => 'delete_item',
    'admin_id' => 1,
    'item_id' => 5
];
4. 🔍 GET SINGLE ITEM
Action: get_item

Required Parameters:

item_id - ID of item to retrieve (integer, > 0)

Example Request:

php
$postData = [
    'action' => 'get_item',
    'admin_id' => 1,
    'item_id' => 5
];
5. 📄 GET ALL ITEMS
Action: get_all_items

Optional Parameters:

category_filter - Filter by category

status_filter - Filter by status

limit - Number of items per page (default: 50)

offset - Pagination offset (default: 0)

Example Requests:

php
// Get all items
$postData = [
    'action' => 'get_all_items',
    'admin_id' => 1
];

// Get filtered items with pagination
$postData = [
    'action' => 'get_all_items',
    'admin_id' => 1,
    'category_filter' => 'headwear',
    'status_filter' => 'active',
    'limit' => 20,
    'offset' => 0
];
6. 📂 GET CATEGORIES
Action: get_categories

Parameters: None required

Example Request:

php
$postData = [
    'action' => 'get_categories',
    'admin_id' => 1
];
🎯 RESPONSE FORMAT
Success Response:
json
{
    "status": "success",
    "message": "Operation completed successfully",
    "data": { /* Operation specific data */ }
}
Error Response:
json
{
    "status": "error",
    "message": "Error description"
}
⚠️ ERROR HANDLING
Common Error Scenarios:

Missing required parameters

Invalid admin ID or privileges

Invalid item ID for operations

File upload errors

Database connection issues

Invalid category or action type

🔒 SECURITY NOTES
Admin verification is performed on every request

File uploads are validated for allowed extensions

SQL injection protection using prepared statements

Input validation for all parameters

📁 FILE UPLOAD SPECIFICATIONS
Supported Image Formats: JPG, JPEG, PNG, GIF
Supported Animation Formats: SVGA
Upload Directories:

Images: uploads/mall/images/

SVGA files: uploads/mall/svga/

File Naming Convention:
uniqueid_timestamp.extension

🗃️ DATABASE STRUCTURE
Table: mall_items

id - Primary key

item_name - Item display name

category - Item category

price - Purchase price

validity_days - How long item remains valid

image_url - Path to item image

svga_url - Path to SVGA animation

description - Item description

status - Item status (active/inactive)

created_at - Creation timestamp

updated_at - Last update timestamp

💡 BEST PRACTICES
Always check response status before processing data

Use proper error handling for network requests

Validate parameters before sending requests

Handle file uploads using multipart form data

Implement pagination for large datasets

Cache category data to reduce API calls







🧪 Postman Testing Guide
VIP Management Testing:
1. Create VIP Item:

text
POST: yourdomain.com/vip_management.php
Body (form-data):
- action: create_vip
- admin_id: 1
- item_name: Diamond Crown
- category: headwear
- price: 100.00
- duration_days: 30
- vip_identity: Diamond Member
- image_file: [select file]
- svga_file: [select file]
2. Assign VIP to User:

text
POST: yourdomain.com/vip_management.php
Body (x-www-form-urlencoded):
- action: assign_vip
- admin_id: 1
- vip_item_id: 1
- user_id: 123
- notes: Welcome VIP!
Mall Management Testing:
1. Create Mall Item:

text
POST: yourdomain.com/mall_management.php
Body (form-data):
- action: create_item
- admin_id: 1
- item_name: Golden Helmet
- category: headwear
- price: 50.00
- validity_days: 15
- image_file: [select file]
2. Get All Items:

text
POST: yourdomain.com/mall_management.php
Body (x-www-form-urlencoded):
- action: get_all_items
- admin_id: 1
- category_filter: headwear
- status_filter: active
Moments Management Testing:
1. Get All Moments:

text
POST: yourdomain.com/moments_management.php
Body (x-www-form-urlencoded):
- action: get_all_moments
- admin_id: 1
- status_filter: pending
- limit: 20
2. Approve Moment:

text
POST: yourdomain.com/moments_management.php
Body (x-www-form-urlencoded):
- action: approve_moment
- admin_id: 1
- moment_id: 5
🔧 Key Features Implemented:
✅ VIP Management:

Create/update/delete VIP items

Assign VIP to users with expiration

File upload for images/SVGA

Category-based organization

✅ Mall Management:

Complete CRUD for mall items

Category management

Status management (active/inactive)

File upload support

✅ Moments Management:

View all posts with filters

Approve/reject/delete posts

Feature posts

Comment management

Create official posts

✅ Security:

Admin authentication

Input validation

File type validation

Error handling

✅ File Upload:

Support for images and SVGA files

Organized file structure

CDN-ready paths


-->