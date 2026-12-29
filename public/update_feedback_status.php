<?php
/**
 * UPDATE FEEDBACK STATUS API (Admin)
 * Updates the status of a feedback submission
 * Method: POST
 * Parameters: feedback_id, status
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

// Create feedback table if it doesn't exist and add admin_comment column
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
$conn->query($create_table_query);

// Add admin_comment column if it doesn't exist
$check_column = $conn->query("SHOW COLUMNS FROM feedback LIKE 'admin_comment'");
if ($check_column && $check_column->num_rows == 0) {
    $alter_table_query = "ALTER TABLE feedback ADD COLUMN admin_comment TEXT DEFAULT NULL";
    $conn->query($alter_table_query);
}

// Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (empty($input)) {
    $input = $_POST;
}

$feedback_id = isset($input['feedback_id']) ? intval($input['feedback_id']) : null;
$status = isset($input['status']) ? trim($input['status']) : '';
$admin_comment = isset($input['admin_comment']) ? trim($input['admin_comment']) : '';

// Validate required fields
if (empty($feedback_id) || !is_numeric($feedback_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid feedback_id is required"
    ]);
    exit;
}

if (empty($status)) {
    echo json_encode([
        "status" => "error",
        "message" => "Status is required"
    ]);
    exit;
}

// Validate status
$valid_statuses = ['pending', 'reviewed', 'resolved', 'rejected'];
if (!in_array($status, $valid_statuses)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid status. Must be one of: " . implode(', ', $valid_statuses)
    ]);
    exit;
}

try {
    // Check if feedback exists
    $check_feedback = $conn->prepare("SELECT id FROM feedback WHERE id = ?");
    $check_feedback->bind_param("i", $feedback_id);
    $check_feedback->execute();
    $feedback_result = $check_feedback->get_result();
    
    if ($feedback_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Feedback not found"
        ]);
        exit;
    }
    
    // Update feedback status and comment
    $update_stmt = $conn->prepare("UPDATE feedback SET status = ?, admin_comment = ?, updated_at = NOW() WHERE id = ?");
    $update_stmt->bind_param("ssi", $status, $admin_comment, $feedback_id);
    
    if ($update_stmt->execute()) {
        // Get updated feedback details
        $get_feedback = $conn->prepare("
            SELECT f.id, f.user_id, f.category, f.description, f.screenshot_path, f.status, 
                   f.admin_comment, f.created_at, f.updated_at,
                   u.username, u.email, u.country, u.profile_url
            FROM feedback f
            LEFT JOIN users u ON f.user_id = u.id
            WHERE f.id = ?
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
            "message" => "Feedback status updated successfully",
            "data" => $feedback_data
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to update feedback status: " . $update_stmt->error
        ]);
    }
    
    $update_stmt->close();
    $get_feedback->close();
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}

$conn->close();
?>
