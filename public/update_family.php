<?php
/**
 * UPDATE FAMILY API
 * Update family information
 * Parameters: family_id, leader_id, name, logo, level (1-20), description
 */

include 'config.php';
require_once __DIR__ . '/family_helper.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$family_id = getParam('family_id'); // This is the string family_id (e.g., "ABC12")
$leader_id = getParam('leader_id');
$name = getParam('name');
$description = getParam('description');

if (empty($family_id) || empty($leader_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: family_id and leader_id"
    ]);
    exit;
}

$leader_id = intval($leader_id);
$family_id = trim($family_id); // Clean the family_id string

family_ensure_schema($conn);

try {
    // Verify family exists and leader first (using family_id string)
    $family_check = $conn->prepare("SELECT family_id, leader_id, logo FROM families WHERE family_id = ?");
    $family_check->bind_param("s", $family_id);
    $family_check->execute();
    $family_result = $family_check->get_result();
    
    if ($family_result->num_rows === 0) {
        throw new Exception("Family not found");
    }
    
    $family_data = $family_result->fetch_assoc();
    $family_check->close();
    
    if ($family_data['leader_id'] != $leader_id) {
        throw new Exception("Only the family leader can update the family");
    }
    
    // Get old logo path for cleanup later
    $old_logo_path = $family_data['logo'] ?? null;
    
    // Handle logo file upload
    $logo = null;
    $new_logo_uploaded = false;
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        try {
            $upload_dir = 'uploads/family/';
            
            // Maximum file size check (5MB)
            $max_file_size = 5 * 1024 * 1024;
            if ($_FILES['logo']['size'] > $max_file_size) {
                throw new Exception("File too large. Maximum size is 5MB");
            }
            
            // Create directory if it doesn't exist
            if (!is_dir($upload_dir)) {
                if (!mkdir($upload_dir, 0755, true)) {
                    throw new Exception("Failed to create upload directory");
                }
            }
            
            $file_extension = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            if (!in_array($file_extension, $allowed_extensions)) {
                throw new Exception("Invalid file type. Allowed: " . implode(', ', $allowed_extensions));
            }
            
            // Verify it's actually an image
            $check_image = getimagesize($_FILES['logo']['tmp_name']);
            if ($check_image === false) {
                throw new Exception("File is not a valid image");
            }
            
            $file_name = 'family_logo_' . time() . '_' . uniqid() . '.' . $file_extension;
            $file_path = $upload_dir . $file_name;
            
            if (!move_uploaded_file($_FILES['logo']['tmp_name'], $file_path)) {
                throw new Exception("Failed to upload file");
            }
            
            $logo = $file_path;
            $new_logo_uploaded = true;
        } catch (Exception $e) {
            // Clean up uploaded file if any error occurred
            if (isset($file_path) && file_exists($file_path)) {
                @unlink($file_path);
            }
            throw $e;
        }
    } elseif (isset($_POST['logo']) && !empty(trim($_POST['logo']))) {
        // Allow text/URL as fallback for backward compatibility
        $logo = trim($_POST['logo']);
    }
    
    // Build update query dynamically
    $updates = [];
    $params = [];
    $types = '';
    
    if ($name !== null && $name !== '') {
        $updates[] = "name = ?";
        $params[] = $name;
        $types .= 's';
    }
    
    // Only update logo if provided (file upload or text/URL)
    if ($logo !== null) {
        $updates[] = "logo = ?";
        $params[] = $logo;
        $types .= 's';
    }
    
    if ($description !== null) {
        $updates[] = "description = ?";
        $params[] = $description;
        $types .= 's';
    }
    
    if (empty($updates)) {
        throw new Exception("No fields to update");
    }
    
    $updates[] = "updated_at = NOW()";
    $params[] = $family_id;
    $types .= 's';
    
    $sql = "UPDATE families SET " . implode(', ', $updates) . " WHERE family_id = ?";
    $update_stmt = $conn->prepare($sql);
    $update_stmt->bind_param($types, ...$params);
    $update_stmt->execute();
    
    if ($update_stmt->error) {
        throw new Exception("Failed to update family: " . $update_stmt->error);
    }
    $update_stmt->close();
    
    // Delete old logo file if a new one was uploaded and old one exists
    if ($new_logo_uploaded && $old_logo_path !== null && !empty($old_logo_path) && file_exists($old_logo_path)) {
        @unlink($old_logo_path);
    }
    
    // Get updated family (using family_id string)
    $get_family = $conn->prepare("SELECT * FROM families WHERE family_id = ?");
    $get_family->bind_param("s", $family_id);
    $get_family->execute();
    $updated_family = $get_family->get_result()->fetch_assoc();
    $get_family->close();
    
    echo json_encode([
        "status" => "success",
        "message" => "Family updated successfully",
        "data" => [
            "family" => $updated_family
        ]
    ]);
    
} catch (Exception $e) {
    // Clean up uploaded logo file if update failed
    if (isset($new_logo_uploaded) && $new_logo_uploaded && isset($logo) && !empty($logo) && file_exists($logo)) {
        @unlink($logo);
    }
    
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
