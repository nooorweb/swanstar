<?php
/**
 * GET FEEDBACK API
 * Retrieves user's feedback submissions
 * Method: GET
 * Parameters: user_id (required), category (optional), status (optional), limit (optional), offset (optional)
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow GET method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use GET."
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

// Get query parameters
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

// Validate required fields
if (empty($user_id) || !is_numeric($user_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

// Validate limit and offset
if ($limit < 1 || $limit > 100) {
    $limit = 50; // Default to 50 if invalid
}

if ($offset < 0) {
    $offset = 0;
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

try {
    // Build query with filters
    $query = "SELECT id, user_id, category, description, screenshot_path, status, admin_comment, created_at, updated_at 
              FROM feedback 
              WHERE user_id = ?";
    
    $params = [];
    $types = "i";
    $params[] = &$user_id;
    
    // Add category filter if provided
    if (!empty($category)) {
        $valid_categories = ['App problems', 'Suggestion', 'Hashtag', 'Recharge', 'Room', 'Others'];
        if (in_array($category, $valid_categories)) {
            $query .= " AND category = ?";
            $params[] = &$category;
            $types .= "s";
        }
    }
    
    // Add status filter if provided
    if (!empty($status)) {
        $valid_statuses = ['pending', 'reviewed', 'resolved', 'rejected'];
        if (in_array($status, $valid_statuses)) {
            $query .= " AND status = ?";
            $params[] = &$status;
            $types .= "s";
        }
    }
    
    // Order by created_at descending (newest first)
    $query .= " ORDER BY created_at DESC";
    
    // Add limit and offset
    $query .= " LIMIT ? OFFSET ?";
    $params[] = &$limit;
    $params[] = &$offset;
    $types .= "ii";
    
    // Prepare and execute query
    $stmt = $conn->prepare($query);
    
    if ($stmt) {
        // Bind parameters dynamically
        call_user_func_array([$stmt, 'bind_param'], array_merge([$types], $params));
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $feedback_list = [];
        $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
        
        while ($row = $result->fetch_assoc()) {
            // Add full URL for screenshot if exists
            if (!empty($row['screenshot_path'])) {
                $row['screenshot_url'] = $base_url . '/' . $row['screenshot_path'];
            }
            $feedback_list[] = $row;
        }
        
        // Get total count for pagination
        $count_query = "SELECT COUNT(*) as total FROM feedback WHERE user_id = ?";
        if (!empty($category) && in_array($category, ['App problems', 'Suggestion', 'Hashtag', 'Recharge', 'Room', 'Others'])) {
            $count_query .= " AND category = ?";
        }
        if (!empty($status) && in_array($status, ['pending', 'reviewed', 'resolved', 'rejected'])) {
            $count_query .= " AND status = ?";
        }
        
        $count_params = [];
        $count_types = "i";
        $count_params[] = &$user_id;
        
        if (!empty($category) && in_array($category, ['App problems', 'Suggestion', 'Hashtag', 'Recharge', 'Room', 'Others'])) {
            $count_params[] = &$category;
            $count_types .= "s";
        }
        if (!empty($status) && in_array($status, ['pending', 'reviewed', 'resolved', 'rejected'])) {
            $count_params[] = &$status;
            $count_types .= "s";
        }
        
        $count_stmt = $conn->prepare($count_query);
        if ($count_stmt) {
            call_user_func_array([$count_stmt, 'bind_param'], array_merge([$count_types], $count_params));
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $total_count = $count_result->fetch_assoc()['total'];
            $count_stmt->close();
        } else {
            $total_count = count($feedback_list);
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "Feedback retrieved successfully",
            "data" => [
                "total" => intval($total_count),
                "limit" => $limit,
                "offset" => $offset,
                "feedback" => $feedback_list
            ]
        ]);
        
        $stmt->close();
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Database query error: " . $conn->error
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}

$conn->close();
?>
