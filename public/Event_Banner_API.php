<?php
/**
 * EVENT BANNER API
 * Allows admin to create, update, delete and manage event banners
 * Endpoint: event_banner.php
 * Method: POST
 * Parameters: action, [banner_id, title, description, image, redirect_url, country, is_active]
 * 
 */

include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? ''; // 'create', 'update', 'delete', 'get', 'get_all'
$banner_id = isset($_POST['banner_id']) ? intval($_POST['banner_id']) : null;
$title = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$redirect_url = normalize_banner_redirect_url($_POST['redirect_url'] ?? '');
$country = $_POST['country'] ?? 'global';
$is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : 1;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['create', 'update', 'delete', 'get', 'get_all'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: create, update, delete, get, get_all"
    ]);
    exit;
}

try {
    switch ($action) {
        case 'create':
            // ✅ Create new banner
            if (empty($title)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Title is required for creating banner"
                ]);
                exit;
            }

            // ✅ Handle image upload
            $image_path = '';
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/banners/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'banner_' . time() . '_' . uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
                    $image_path = $target_path;
                } else {
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Failed to upload image"
                    ]);
                    exit;
                }
            }

            // ✅ Insert banner into database
            $insert_stmt = $conn->prepare("
                INSERT INTO event_banners (title, description, image_path, redirect_url, country, is_active, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $insert_stmt->bind_param("sssssi", $title, $description, $image_path, $redirect_url, $country, $is_active);
            
            if ($insert_stmt->execute()) {
                $new_banner_id = $insert_stmt->insert_id;
                
                // ✅ Get created banner details
                $get_banner = $conn->prepare("SELECT * FROM event_banners WHERE id = ?");
                $get_banner->bind_param("i", $new_banner_id);
                $get_banner->execute();
                $banner_result = $get_banner->get_result();
                $banner_data = normalize_banner_row($banner_result->fetch_assoc());
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Banner created successfully",
                    "data" => $banner_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to create banner"
                ]);
            }
            break;

        case 'update':
            // ✅ Update existing banner
            if (empty($banner_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Banner ID is required for update"
                ]);
                exit;
            }

            // ✅ Check if banner exists
            $check_banner = $conn->prepare("SELECT * FROM event_banners WHERE id = ?");
            $check_banner->bind_param("i", $banner_id);
            $check_banner->execute();
            $banner_result = $check_banner->get_result();
            
            if ($banner_result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Banner not found"
                ]);
                exit;
            }

            // ✅ Handle image upload if provided
            $image_path = null;
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/banners/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'banner_' . time() . '_' . uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
                    $image_path = $target_path;
                }
            }

            // ✅ Build dynamic update query
            $update_fields = [];
            $params = [];
            $types = "";
            
            if (!empty($title)) {
                $update_fields[] = "title = ?";
                $params[] = $title;
                $types .= "s";
            }
            
            if (!empty($description)) {
                $update_fields[] = "description = ?";
                $params[] = $description;
                $types .= "s";
            }
            
            if (!empty($image_path)) {
                $update_fields[] = "image_path = ?";
                $params[] = $image_path;
                $types .= "s";
            }
            
            if (!empty($redirect_url)) {
                $update_fields[] = "redirect_url = ?";
                $params[] = $redirect_url;
                $types .= "s";
            }
            
            if (!empty($country)) {
                $update_fields[] = "country = ?";
                $params[] = $country;
                $types .= "s";
            }
            
            $update_fields[] = "is_active = ?";
            $params[] = $is_active;
            $types .= "i";
            
            $update_fields[] = "updated_at = NOW()";
            
            if (empty($update_fields)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "No fields to update"
                ]);
                exit;
            }
            
            $params[] = $banner_id;
            $types .= "i";
            
            $update_sql = "UPDATE event_banners SET " . implode(", ", $update_fields) . " WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param($types, ...$params);
            
            if ($update_stmt->execute()) {
                // ✅ Get updated banner
                $get_banner = $conn->prepare("SELECT * FROM event_banners WHERE id = ?");
                $get_banner->bind_param("i", $banner_id);
                $get_banner->execute();
                $banner_result = $get_banner->get_result();
                $banner_data = normalize_banner_row($banner_result->fetch_assoc());
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Banner updated successfully",
                    "data" => $banner_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to update banner"
                ]);
            }
            break;

        case 'delete':
            // ✅ Delete banner
            if (empty($banner_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Banner ID is required for deletion"
                ]);
                exit;
            }

            $delete_stmt = $conn->prepare("DELETE FROM event_banners WHERE id = ?");
            $delete_stmt->bind_param("i", $banner_id);
            
            if ($delete_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Banner deleted successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete banner"
                ]);
            }
            break;

        case 'get':
            // ✅ Get specific banner
            if (empty($banner_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Banner ID is required"
                ]);
                exit;
            }

            $get_stmt = $conn->prepare("SELECT * FROM event_banners WHERE id = ?");
            $get_stmt->bind_param("i", $banner_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $banner_data = normalize_banner_row($result->fetch_assoc());
                echo json_encode([
                    "status" => "success",
                    "message" => "Banner retrieved successfully",
                    "data" => $banner_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Banner not found"
                ]);
            }
            break;

        case 'get_all':
            // ✅ Get all banners with optional filters
            $country_filter = $_POST['country_filter'] ?? '';
            $is_active_filter = $_POST['is_active_filter'] ?? '';
            
            $query = "SELECT * FROM event_banners WHERE 1=1";
            $params = [];
            $types = "";
            
            if (!empty($country_filter)) {
                $query .= " AND country = ?";
                $params[] = $country_filter;
                $types .= "s";
            }
            
            if ($is_active_filter !== '') {
                $query .= " AND is_active = ?";
                $params[] = intval($is_active_filter);
                $types .= "i";
            }
            
            $query .= " ORDER BY created_at DESC";
            
            $get_all_stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $get_all_stmt->bind_param($types, ...$params);
            }
            
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $banners = [];
            while ($row = $result->fetch_assoc()) {
                $banners[] = normalize_banner_row($row);
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Banners retrieved successfully",
                "data" => [
                    "total_banners" => count($banners),
                    "banners" => $banners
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
HOW TO CALL THIS API:
<<<<

















