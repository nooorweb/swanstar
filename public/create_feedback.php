<?php
/**
 * CREATE FEEDBACK API
 * Allows users to submit feedback with category, description, and optional screenshot
 * Method: POST
 * Parameters: user_id, category, description, screenshot (optional)
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use POST."
    ]);
    exit;
}

// Create feedback table if it doesn't exist
$create_table_query = "
CREATE TABLE IF NOT EXISTS feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    screenshot_path VARCHAR(255) DEFAULT NULL,
    status VARCHAR(20) DEFAULT 'pending',
    admin_comment TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_category (category),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";

// Add admin_comment column if it doesn't exist
$check_column = $conn->query("SHOW COLUMNS FROM feedback LIKE 'admin_comment'");
if ($check_column && $check_column->num_rows == 0) {
    $alter_table_query = "ALTER TABLE feedback ADD COLUMN admin_comment TEXT DEFAULT NULL";
    $conn->query($alter_table_query);
}

if (!$conn->query($create_table_query)) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $conn->error
    ]);
    exit;
}

// Get input data
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : null;
$category = isset($_POST['category']) ? trim($_POST['category']) : '';
$description = isset($_POST['description']) ? trim($_POST['description']) : '';

// Validate required fields
if (empty($user_id) || !is_numeric($user_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

if (empty($category)) {
    echo json_encode([
        "status" => "error",
        "message" => "Category is required"
    ]);
    exit;
}

if (empty($description)) {
    echo json_encode([
        "status" => "error",
        "message" => "Description is required"
    ]);
    exit;
}

// Validate category
$valid_categories = ['App problems', 'Suggestion', 'Hashtag', 'Recharge', 'Room', 'Others'];
if (!in_array($category, $valid_categories)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid category. Must be one of: " . implode(', ', $valid_categories)
    ]);
    exit;
}

// Validate description length (max 200 characters)
if (strlen($description) > 200) {
    echo json_encode([
        "status" => "error",
        "message" => "Description must not exceed 200 characters"
    ]);
    exit;
}

// Check if user exists
$check_user = $conn->prepare("SELECT id FROM users WHERE id = ?");
$check_user->bind_param("i", $user_id);
$check_user->execute();
$user_result = $check_user->get_result();

if ($user_result->num_rows === 0) {
    echo json_encode([
        "status" => "error",
        "message" => "User not found"
    ]);
    exit;
}

// Handle screenshot upload (optional)
$screenshot_path = null;
if (isset($_FILES['screenshot']) && $_FILES['screenshot']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = 'uploads/feedback/';
    
    // Create directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Validate file type
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $file_type = $_FILES['screenshot']['type'];
    
    if (!in_array($file_type, $allowed_types)) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid file type. Only JPEG, PNG, GIF, and WebP images are allowed"
        ]);
        exit;
    }
    
    // Validate file size (max 5MB)
    $max_size = 5 * 1024 * 1024; // 5MB in bytes
    if ($_FILES['screenshot']['size'] > $max_size) {
        echo json_encode([
            "status" => "error",
            "message" => "File size exceeds 5MB limit"
        ]);
        exit;
    }
    
    // Generate unique filename
    $file_extension = pathinfo($_FILES['screenshot']['name'], PATHINFO_EXTENSION);
    $filename = 'feedback_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
    $target_path = $upload_dir . $filename;
    
    // Move uploaded file
    if (move_uploaded_file($_FILES['screenshot']['tmp_name'], $target_path)) {
        $screenshot_path = $target_path;
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to upload screenshot"
        ]);
        exit;
    }
}

try {
    // Insert feedback into database
    $insert_stmt = $conn->prepare("
        INSERT INTO feedback (user_id, category, description, screenshot_path, status, created_at) 
        VALUES (?, ?, ?, ?, 'pending', NOW())
    ");
    
    $insert_stmt->bind_param("isss", $user_id, $category, $description, $screenshot_path);
    
    if ($insert_stmt->execute()) {
        $feedback_id = $insert_stmt->insert_id;
        
        // Get created feedback details
        $get_feedback = $conn->prepare("
            SELECT id, user_id, category, description, screenshot_path, status, created_at 
            FROM feedback 
            WHERE id = ?
        ");
        $get_feedback->bind_param("i", $feedback_id);
        $get_feedback->execute();
        $feedback_result = $get_feedback->get_result();
        $feedback_data = $feedback_result->fetch_assoc();
        
        // Add full URL for screenshot if exists
        if (!empty($feedback_data['screenshot_path'])) {
            $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
            $feedback_data['screenshot_url'] = $base_url . '/' . $feedback_data['screenshot_path'];
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "Feedback submitted successfully",
            "data" => $feedback_data
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to submit feedback: " . $insert_stmt->error
        ]);
    }
    
    $insert_stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}

$conn->close();
?>
