<?php
/**
 * EDIT GIFT API
 * Allows admin to edit existing gifts
 * Endpoint: edit_gift.php
 * Method: POST
 * Parameters: gift_id, gift_name, gift_price, coin_type, category, description, [image, animation_file]
 * 
 * @author Saad Developer
 */

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');

// ✅ Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "status" => "error", 
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// ✅ Input validation
$gift_id = isset($_POST['gift_id']) ? intval($_POST['gift_id']) : 0;
$gift_name = $_POST['gift_name'] ?? '';
$gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
$coin_type = $_POST['coin_type'] ?? 'gold';
$category = normalize_gift_category($_POST['category'] ?? 'normal');
if ($category === '') {
    $category = 'normal';
}
$description = $_POST['description'] ?? '';
$remove_image = isset($_POST['remove_image']) ? true : false;
$remove_animation = isset($_POST['remove_animation']) ? true : false;

// ✅ Validate required fields
if ($gift_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid gift ID is required"
    ]);
    exit;
}

if (empty($gift_name) || $gift_price <= 0 || empty($category)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: gift_name, gift_price, category"
    ]);
    exit;
}

// ✅ Validate coin type
if (!in_array($coin_type, ['gold', 'diamond'])) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid coin_type. Use: gold or diamond"
    ]);
    exit;
}

// ✅ Validate category
if (!in_array($category, gift_valid_categories(), true)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid category. Use: " . implode(', ', gift_valid_categories())
    ]);
    exit;
}

try {
    // ✅ Check if gift exists
    $check_stmt = $conn->prepare("SELECT id, gift_image, gift_file, is_global FROM gifts WHERE id = ?");
    $check_stmt->bind_param("i", $gift_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        exit;
    }
    
    $existing_gift = $result->fetch_assoc();
    $is_global = array_key_exists('is_global', $_POST)
        ? (int) filter_var($_POST['is_global'], FILTER_VALIDATE_BOOLEAN)
        : (int) $existing_gift['is_global'];
    
    // ✅ Check if gift name already exists (excluding current gift)
    $name_check_stmt = $conn->prepare("SELECT id FROM gifts WHERE gift_name = ? AND id != ?");
    $name_check_stmt->bind_param("si", $gift_name, $gift_id);
    $name_check_stmt->execute();
    
    if ($name_check_stmt->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "A gift with this name already exists"
        ]);
        exit;
    }

    // ✅ Handle gift image upload/removal
    $gift_image = $existing_gift['gift_image'];
    
    if ($remove_image) {
        // Remove existing image
        if (!empty($gift_image) && file_exists($gift_image)) {
            unlink($gift_image);
        }
        $gift_image = '';
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        // Upload new image
        $upload_dir = 'uploads/gifts/images/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (!in_array(strtolower($file_extension), $allowed_image_extensions)) {
            echo json_encode([
                "status" => "error", 
                "message" => "Invalid image format. Allowed: JPG, JPEG, PNG, GIF, WEBP"
            ]);
            exit;
        }
        
        // Remove old image if exists
        if (!empty($gift_image) && file_exists($gift_image)) {
            unlink($gift_image);
        }
        
        $filename = 'gift_image_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            $gift_image = $target_path;
        } else {
            echo json_encode([
                "status" => "error", 
                "message" => "Failed to upload gift image"
            ]);
            exit;
        }
    }

    // ✅ Handle animation file upload/removal
    $gift_file = $existing_gift['gift_file'];
    $file_type = '';
    
    if ($remove_animation) {
        // Remove existing animation
        if (!empty($gift_file) && file_exists($gift_file)) {
            unlink($gift_file);
        }
        $gift_file = '';
        $file_type = '';
    } elseif (isset($_FILES['animation_file']) && $_FILES['animation_file']['error'] === UPLOAD_ERR_OK) {
        // Upload new animation
        $upload_dir = 'uploads/gifts/animations/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = pathinfo($_FILES['animation_file']['name'], PATHINFO_EXTENSION);
        $allowed_animation_extensions = ['mp4', 'svga', 'mov', 'avi'];
        
        if (!in_array(strtolower($file_extension), $allowed_animation_extensions)) {
            echo json_encode([
                "status" => "error", 
                "message" => "Invalid animation format. Allowed: MP4, SVGA, MOV, AVI"
            ]);
            exit;
        }
        
        // Determine file type
        if (in_array(strtolower($file_extension), ['mp4', 'mov', 'avi'])) {
            $file_type = 'video';
        } else {
            $file_type = 'svga';
        }
        
        // Remove old animation if exists
        if (!empty($gift_file) && file_exists($gift_file)) {
            unlink($gift_file);
        }
        
        $filename = 'gift_animation_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['animation_file']['tmp_name'], $target_path)) {
            $gift_file = $target_path;
        } else {
            echo json_encode([
                "status" => "error", 
                "message" => "Failed to upload animation file"
            ]);
            exit;
        }
    }

    // ✅ Update gift in database
    if (!empty($file_type)) {
        // Update with file type
        $update_stmt = $conn->prepare("
            UPDATE gifts 
            SET gift_name = ?, gift_price = ?, coin_type = ?, category = ?, description = ?, 
                gift_image = ?, gift_file = ?, file_type = ?, is_global = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sdssssssii", $gift_name, $gift_price, $coin_type, $category, 
                               $description, $gift_image, $gift_file, $file_type, $is_global, $gift_id);
    } else {
        // Update without changing file type
        $update_stmt = $conn->prepare("
            UPDATE gifts 
            SET gift_name = ?, gift_price = ?, coin_type = ?, category = ?, description = ?, 
                gift_image = ?, gift_file = ?, is_global = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sdsssssii", $gift_name, $gift_price, $coin_type, $category, 
                               $description, $gift_image, $gift_file, $is_global, $gift_id);
    }
    
    if ($update_stmt->execute()) {
        // ✅ Get updated gift details
        $get_gift = $conn->prepare("SELECT * FROM gifts WHERE id = ?");
        $get_gift->bind_param("i", $gift_id);
        $get_gift->execute();
        $gift_result = $get_gift->get_result();
        $gift_data = $gift_result->fetch_assoc();

        gift_ensure_category_catalog($conn);
        api_cache_gifts_bust();
        
        echo json_encode([
            "status" => "success",
            "message" => "Gift updated successfully",
            "data" => $gift_data
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to update gift in database"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>















































































































