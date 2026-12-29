<?php
/**
 * UPDATE GIFT API
 * Allows admin to update existing gifts
 * Endpoint: update_gift.php
 * Method: POST
 * Parameters: gift_id, gift_name, gift_price, coin_type, category, description, [image, video_file, svg_file]
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$gift_id = isset($_POST['gift_id']) ? intval($_POST['gift_id']) : 0;
$gift_name = $_POST['gift_name'] ?? '';
$gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
$coin_type = $_POST['coin_type'] ?? 'gold';
$category = $_POST['category'] ?? 'normal';
$description = $_POST['description'] ?? '';

// ✅ Validate required fields
if ($gift_id <= 0 || empty($gift_name) || $gift_price <= 0 || empty($category)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: gift_id, gift_name, gift_price, category"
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
$valid_categories = ['normal', 'lucky', 'luckyspian', 'tiktok', 'special', 'vip', 'country', 'unique', 'agency', 'event'];
if (!in_array($category, $valid_categories)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid category. Use: normal, lucky, tiktok, special, vip, country, unique, agency, event"
    ]);
    exit;
}

try {
    // ✅ Check if gift exists
    $check_stmt = $conn->prepare("SELECT id, gift_image, gift_video, gift_svg FROM gifts WHERE id = ?");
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

    // ✅ Handle gift image upload
    $gift_image = $existing_gift['gift_image'];
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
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
        
        // Delete old image if exists
        if (!empty($existing_gift['gift_image']) && file_exists($existing_gift['gift_image'])) {
            unlink($existing_gift['gift_image']);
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

    // ✅ Handle video file upload
    $gift_video = $existing_gift['gift_video'];
    if (isset($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/gifts/videos/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION);
        $allowed_video_extensions = ['mp4', 'mov', 'avi', 'webm'];
        
        if (!in_array(strtolower($file_extension), $allowed_video_extensions)) {
            echo json_encode([
                "status" => "error", 
                "message" => "Invalid video format. Allowed: MP4, MOV, AVI, WEBM"
            ]);
            exit;
        }
        
        // Delete old video if exists
        if (!empty($existing_gift['gift_video']) && file_exists($existing_gift['gift_video'])) {
            unlink($existing_gift['gift_video']);
        }
        
        $filename = 'gift_video_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['video_file']['tmp_name'], $target_path)) {
            $gift_video = $target_path;
        } else {
            echo json_encode([
                "status" => "error", 
                "message" => "Failed to upload video file"
            ]);
            exit;
        }
    }

    // ✅ Handle SVG file upload
    $gift_svg = $existing_gift['gift_svg'];
    if (isset($_FILES['svg_file']) && $_FILES['svg_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/gifts/svgs/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = pathinfo($_FILES['svg_file']['name'], PATHINFO_EXTENSION);
        
        if (strtolower($file_extension) !== 'svg') {
            echo json_encode([
                "status" => "error", 
                "message" => "Invalid SVG format. Only SVG files are allowed"
            ]);
            exit;
        }
        
        // Delete old SVG if exists
        if (!empty($existing_gift['gift_svg']) && file_exists($existing_gift['gift_svg'])) {
            unlink($existing_gift['gift_svg']);
        }
        
        $filename = 'gift_svg_' . time() . '_' . uniqid() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['svg_file']['tmp_name'], $target_path)) {
            $gift_svg = $target_path;
        } else {
            echo json_encode([
                "status" => "error", 
                "message" => "Failed to upload SVG file"
            ]);
            exit;
        }
    }

    // ✅ Update gift in database
    $update_stmt = $conn->prepare("
        UPDATE gifts 
        SET gift_name = ?, gift_price = ?, coin_type = ?, category = ?, 
            description = ?, gift_image = ?, gift_video = ?, gift_svg = ?, 
            updated_at = NOW()
        WHERE id = ?
    ");
    
    $update_stmt->bind_param("sdssssssi", $gift_name, $gift_price, $coin_type, $category, 
                           $description, $gift_image, $gift_video, $gift_svg, $gift_id);
    
    if ($update_stmt->execute()) {
        // ✅ Get updated gift details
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