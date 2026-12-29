<?php
/**
 * VIP MANAGEMENT API
 * Admin panel for managing VIP items and assigning them to users
 * Endpoint: vip_management.php
 * Method: POST
 * Parameters: action, [vip_item_id, user_id, ...other fields]
 * 
 */

include 'config.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? '';
$admin_id = admin_staff_resolve_id(isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0);

// ✅ Validate required action and admin_id
if (empty($action) || $admin_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: action and admin_id"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['create_vip', 'update_vip', 'delete_vip', 'get_vip', 'get_all_vip', 'assign_vip', 'get_user_vips'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: create_vip, update_vip, delete_vip, get_vip, get_all_vip, assign_vip, get_user_vips"
    ]);
    exit;
}

// ✅ Verify admin privileges (god / staff with vip access — not role=admin only)
$admin = admin_staff_fetch($conn, $admin_id);
if (!$admin || (isset($admin['is_active']) && (int) $admin['is_active'] === 0)) {
    echo json_encode([
        "status" => "error",
        "message" => "Admin not found or insufficient privileges"
    ]);
    exit;
}
$vipOk = admin_staff_has_key($conn, $admin, 'vip')
    || in_array(admin_staff_role($admin), ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
if (!$vipOk) {
    echo json_encode([
        "status" => "error",
        "message" => "Admin not found or insufficient privileges"
    ]);
    exit;
}

/**
 * Handle file upload for images and SVGA files
 */
function handleFileUpload($file_key, $upload_dir) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    
    $file = $_FILES[$file_key];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Validate file type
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

function vip_mgmt_parse_price($raw)
{
    $s = trim(str_replace([' ', ','], '', (string) $raw));
    if ($s === '') {
        return 0.0;
    }
    if (substr_count($s, '.') > 1) {
        $s = str_replace('.', '', $s);
    }
    return is_numeric($s) ? (float) $s : 0.0;
}

try {
    switch ($action) {
        case 'create_vip':
            // ✅ Create new VIP item
            $item_name = $_POST['item_name'] ?? '';
            $category = $_POST['category'] ?? '';
            $price = isset($_POST['price']) ? vip_mgmt_parse_price($_POST['price']) : 0;
            $duration_days = isset($_POST['duration_days']) ? intval($_POST['duration_days']) : 0;
            $vip_identity = $_POST['vip_identity'] ?? '';
            $exclusive_headwear = $_POST['exclusive_headwear'] ?? '';
            $exclusive_ride = $_POST['exclusive_ride'] ?? '';
            $mic_sound = $_POST['mic_sound'] ?? '';
            $bubble_effect = $_POST['bubble_effect'] ?? '';
            $description = $_POST['description'] ?? '';
            
            // Validate required fields
            if (empty($item_name) || empty($category) || $price <= 0 || $duration_days <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Missing required fields: item_name, category, price, duration_days"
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
            $image_url = handleFileUpload('image_file', 'uploads/vip/images/');
            $svga_url = handleFileUpload('svga_file', 'uploads/vip/svga/');
            
            // Insert VIP item
            $insert_stmt = $conn->prepare("
                INSERT INTO vip_items 
                (item_name, category, price, duration_days, vip_identity, exclusive_headwear, exclusive_ride, mic_sound, bubble_effect, image_url, svga_url, description) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param(
                "ssdissssssss", 
                $item_name, $category, $price, $duration_days, $vip_identity, 
                $exclusive_headwear, $exclusive_ride, $mic_sound, $bubble_effect, 
                $image_url, $svga_url, $description
            );
            
            if ($insert_stmt->execute()) {
                $vip_id = $insert_stmt->insert_id;
                
                // Get created VIP item
                $get_vip = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
                $get_vip->bind_param("i", $vip_id);
                $get_vip->execute();
                $vip_data = $get_vip->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "VIP item created successfully",
                    "data" => $vip_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to create VIP item"
                ]);
            }
            break;

        case 'update_vip':
            // ✅ Update existing VIP item
            $vip_item_id = isset($_POST['vip_item_id']) ? intval($_POST['vip_item_id']) : 0;
            
            if ($vip_item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid vip_item_id is required"
                ]);
                exit;
            }
            
            // Check if VIP item exists
            $check_vip = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
            $check_vip->bind_param("i", $vip_item_id);
            $check_vip->execute();
            
            if ($check_vip->get_result()->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "VIP item not found"
                ]);
                exit;
            }
            
            // Build dynamic update query
            $update_fields = [];
            $params = [];
            $types = "";
            
            $fields = [
                'item_name' => 's', 'category' => 's', 'price' => 'd', 'duration_days' => 'i',
                'vip_identity' => 's', 'exclusive_headwear' => 's', 'exclusive_ride' => 's',
                'mic_sound' => 's', 'bubble_effect' => 's', 'description' => 's'
            ];
            
            foreach ($fields as $field => $type) {
                if (!array_key_exists($field, $_POST)) {
                    continue;
                }
                $update_fields[] = "$field = ?";
                if ($type === 'd') {
                    $params[] = vip_mgmt_parse_price($_POST[$field]);
                } elseif ($type === 'i') {
                    $params[] = (int) $_POST[$field];
                } else {
                    $params[] = (string) $_POST[$field];
                }
                $types .= $type;
            }
            
            // Handle file uploads
            $image_url = handleFileUpload('image_file', 'uploads/vip/images/');
            $svga_url = handleFileUpload('svga_file', 'uploads/vip/svga/');
            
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
            $params[] = $vip_item_id;
            $types .= "i";
            
            $update_sql = "UPDATE vip_items SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            if (!$update_stmt) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Failed to update VIP item: " . $conn->error
                ]);
                exit;
            }
            $update_stmt->bind_param($types, ...$params);
            
            if ($update_stmt->execute()) {
                // Get updated VIP item
                $get_vip = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
                $get_vip->bind_param("i", $vip_item_id);
                $get_vip->execute();
                $vip_data = $get_vip->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "VIP item updated successfully",
                    "data" => $vip_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to update VIP item: " . $update_stmt->error
                ]);
            }
            break;

        case 'delete_vip':
            // ✅ Delete VIP item
            $vip_item_id = isset($_POST['vip_item_id']) ? intval($_POST['vip_item_id']) : 0;
            
            if ($vip_item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid vip_item_id is required"
                ]);
                exit;
            }
            
            $delete_stmt = $conn->prepare("DELETE FROM vip_items WHERE id = ?");
            $delete_stmt->bind_param("i", $vip_item_id);
            
            if ($delete_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "VIP item deleted successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete VIP item"
                ]);
            }
            break;

        case 'get_vip':
            // ✅ Get specific VIP item
            $vip_item_id = isset($_POST['vip_item_id']) ? intval($_POST['vip_item_id']) : 0;
            
            if ($vip_item_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid vip_item_id is required"
                ]);
                exit;
            }
            
            $get_stmt = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
            $get_stmt->bind_param("i", $vip_item_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $vip_data = $result->fetch_assoc();
                echo json_encode([
                    "status" => "success",
                    "message" => "VIP item retrieved successfully",
                    "data" => $vip_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "VIP item not found"
                ]);
            }
            break;

        case 'get_all_vip':
            // ✅ Get all VIP items with filters
            $category_filter = $_POST['category_filter'] ?? '';
            $status_filter = $_POST['status_filter'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            
            $query = "SELECT * FROM vip_items WHERE 1=1";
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
            
            $vip_items = [];
            while ($row = $result->fetch_assoc()) {
                $vip_items[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "VIP items retrieved successfully",
                "data" => [
                    "total_items" => count($vip_items),
                    "vip_items" => $vip_items
                ]
            ]);
            break;

        case 'assign_vip':
            // ✅ Assign VIP to user
            $vip_item_id = isset($_POST['vip_item_id']) ? intval($_POST['vip_item_id']) : 0;
            $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
            $username = $_POST['username'] ?? '';
            $notes = $_POST['notes'] ?? '';
            
            if ($vip_item_id <= 0 || $user_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid vip_item_id and user_id are required"
                ]);
                exit;
            }
            
            // Check if VIP item exists
            $check_vip = $conn->prepare("SELECT * FROM vip_items WHERE id = ?");
            $check_vip->bind_param("i", $vip_item_id);
            $check_vip->execute();
            $vip_result = $check_vip->get_result();
            
            if ($vip_result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "VIP item not found"
                ]);
                exit;
            }
            
            $vip_data = $vip_result->fetch_assoc();
            $duration_days = $vip_data['duration_days'];
            
            // Calculate expiration date
            $expires_at = date('Y-m-d H:i:s', strtotime("+$duration_days days"));
            
            // Assign VIP to user
            $assign_stmt = $conn->prepare("
                INSERT INTO user_vip_assignments 
                (user_id, vip_item_id, assigned_by_admin, expires_at, notes) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $assign_stmt->bind_param("iiiss", $user_id, $vip_item_id, $admin_id, $expires_at, $notes);
            
            if ($assign_stmt->execute()) {
                $assignment_id = $assign_stmt->insert_id;

                try {
                    require_once __DIR__ . '/admin_notification_helper.php';
                    if (function_exists('admin_notify_vip_granted')) {
                        admin_notify_vip_granted($conn, $user_id, (int)$vip_item_id, (int)$duration_days, $expires_at, (int)($admin_id ?? 0), $notes ?? '');
                    }
                } catch (Throwable $notifErr) {
                    error_log('vip_management assign_vip notification error: ' . $notifErr->getMessage());
                }
                
                echo json_encode([
                    "status" => "success",
                    "message" => "VIP assigned to user successfully",
                    "data" => [
                        "assignment_id" => $assignment_id,
                        "user_id" => $user_id,
                        "vip_item_id" => $vip_item_id,
                        "vip_name" => $vip_data['item_name'],
                        "assigned_by" => $admin_id,
                        "assigned_at" => date('Y-m-d H:i:s'),
                        "expires_at" => $expires_at,
                        "duration_days" => $duration_days
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to assign VIP to user"
                ]);
            }
            break;

        case 'get_user_vips':
            // ✅ Get VIP assignments for a user
            $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
            
            if ($user_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid user_id is required"
                ]);
                exit;
            }
            
            $user_vips_stmt = $conn->prepare("
                SELECT 
                    uva.*,
                    vi.item_name,
                    vi.category,
                    vi.image_url,
                    vi.duration_days,
                    CASE 
                        WHEN uva.expires_at < NOW() THEN 'expired'
                        WHEN uva.is_active = 1 THEN 'active'
                        ELSE 'inactive'
                    END as assignment_status
                FROM user_vip_assignments uva
                JOIN vip_items vi ON uva.vip_item_id = vi.id
                WHERE uva.user_id = ?
                ORDER BY uva.assigned_at DESC
            ");
            $user_vips_stmt->bind_param("i", $user_id);
            $user_vips_stmt->execute();
            $result = $user_vips_stmt->get_result();
            
            $user_vips = [];
            while ($row = $result->fetch_assoc()) {
                $user_vips[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "User VIPs retrieved successfully",
                "data" => [
                    "user_id" => $user_id,
                    "total_vips" => count($user_vips),
                    "vip_assignments" => $user_vips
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
exit;
?>



<!-- 


VIP MANAGEMENT API DOCUMENTATION
File: vip_management.php
Method: POST

📋 REQUIRED PARAMETERS FOR ALL REQUESTS
All requests MUST include:

action - The operation to perform

admin_id - Valid admin ID with privileges

🔧 AVAILABLE ACTIONS
1. CREATE VIP ITEM
Action: create_vip
Description: Create a new VIP item

Required Parameters:

item_name - Name of the VIP item

category - Category (headwear, ride, unique_id, business_card, bubble, theme, room_headwear)

price - Price (float)

duration_days - Duration in days (integer)

Optional Parameters:

vip_identity - VIP identity feature

exclusive_headwear - Exclusive headwear

exclusive_ride - Exclusive ride

mic_sound - Microphone sound

bubble_effect - Bubble effect

description - Item description

image_file - Image file upload

svga_file - SVGA file upload

Example Call:

text
POST to vip_management.php
Parameters:
action=create_vip
admin_id=1
item_name=Golden Crown
category=headwear
price=99.99
duration_days=30
description=Exclusive golden crown for VIP members
2. UPDATE VIP ITEM
Action: update_vip
Description: Update existing VIP item

Required Parameters:

vip_item_id - ID of VIP item to update

Optional Parameters (at least one required):

item_name - New name

category - New category

price - New price

duration_days - New duration

vip_identity - Updated VIP identity

exclusive_headwear - Updated headwear

exclusive_ride - Updated ride

mic_sound - Updated mic sound

bubble_effect - Updated bubble effect

description - Updated description

image_file - New image file

svga_file - New SVGA file

Example Call:

text
POST to vip_management.php
Parameters:
action=update_vip
admin_id=1
vip_item_id=5
price=149.99
duration_days=60
3. DELETE VIP ITEM
Action: delete_vip
Description: Delete a VIP item

Required Parameters:

vip_item_id - ID of VIP item to delete

Example Call:

text
POST to vip_management.php
Parameters:
action=delete_vip
admin_id=1
vip_item_id=5
4. GET SINGLE VIP ITEM
Action: get_vip
Description: Retrieve details of a specific VIP item

Required Parameters:

vip_item_id - ID of VIP item to retrieve

Example Call:

text
POST to vip_management.php
Parameters:
action=get_vip
admin_id=1
vip_item_id=5
5. GET ALL VIP ITEMS
Action: get_all_vip
Description: Retrieve all VIP items with optional filters

Optional Parameters:

category_filter - Filter by category

status_filter - Filter by status

limit - Number of items (default: 50)

offset - Pagination offset (default: 0)

Example Calls:

text
# Get all VIP items
action=get_all_vip
admin_id=1

# Get filtered VIP items
action=get_all_vip
admin_id=1
category_filter=headwear
limit=20
offset=0
6. ASSIGN VIP TO USER
Action: assign_vip
Description: Assign a VIP item to a user

Required Parameters:

vip_item_id - ID of VIP item to assign

user_id - ID of user to assign to

Optional Parameters:

username - Username (for reference)

notes - Assignment notes

Example Call:

text
POST to vip_management.php
Parameters:
action=assign_vip
admin_id=1
vip_item_id=5
user_id=1001
notes=Assigned for special event participation
7. GET USER VIP ASSIGNMENTS
Action: get_user_vips
Description: Get all VIP assignments for a specific user

Required Parameters:

user_id - ID of user to check

Example Call:

text
POST to vip_management.php
Parameters:
action=get_user_vips
admin_id=1
user_id=1001
📁 FILE UPLOADS
Supported File Types:

Images: jpg, jpeg, png, gif

SVGA Files: svga

File Parameters:

image_file - For uploading item images

svga_file - For uploading SVGA animation files

🛡️ ERROR HANDLING
Common Error Responses:

Missing required fields - Required parameters not provided

Invalid action - Action parameter not recognized

Admin not found - Invalid admin_id or insufficient privileges

VIP item not found - Specified VIP item doesn't exist

Database error - Server-side database issue

✅ SUCCESS RESPONSES
All successful responses include:

status: "success"

message: "Operation completed successfully"

data: { ... } - Relevant data for the operation

📝 NOTES
Authentication: All requests require valid admin_id with admin privileges

File Uploads: Files are automatically saved to appropriate directories

Validation: Input validation is performed for all parameters

Security: SQL injection protection using prepared statements

Error Handling: Comprehensive error handling with descriptive messages


-->










