<?php
/**
 * ADMIN SEND ITEM API
 * Allows admin to send mall items to users without charging them
 * No admin authentication required for simplicity
 */

// Database connection
$host = 'localhost';
$dbname = 'swanstar_api';
$username = getenv('DB_USER') ?: 'swanstar'; // Change as needed
$password = ''; // Change as needed

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "Connection failed: " . $conn->connect_error
    ]));
}

// Set charset
$conn->set_charset("utf8mb4");

// Capture input
$input = json_decode(file_get_contents('php://input'), true);

// Get parameters
$user_id = $input['user_id'] ?? $_POST['user_id'] ?? 0;
$item_id = $input['item_id'] ?? $_POST['item_id'] ?? 0;
$days = $input['days'] ?? $_POST['days'] ?? 7;

// For testing without POST data
if ($user_id == 0 && $item_id == 0 && isset($_GET['test'])) {
    $user_id = $_GET['user_id'] ?? 0;
    $item_id = $_GET['item_id'] ?? 0;
    $days = $_GET['days'] ?? 7;
}

// Validate input
if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid User ID"]);
    exit;
}

if ($item_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid Item ID"]);
    exit;
}

// Validate duration
if ($days != 7 && $days != 30 && $days != 90 && $days != 365) {
    $days = 7; // Default to 7 days
}

// Start transaction
$conn->begin_transaction();

try {
    // 1. Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        throw new Exception("User not found");
    }
    
    // 2. Get item details
    $item_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
    $item_stmt->bind_param("i", $item_id);
    $item_stmt->execute();
    $item_res = $item_stmt->get_result();
    
    if ($item_res->num_rows === 0) {
        throw new Exception("Mall item not found");
    }
    
    $item_data = $item_res->fetch_assoc();
    
    // 3. Calculate expiry date
    $expires_at = date('Y-m-d H:i:s', strtotime("+$days days"));
    
    // 4. Add item to backpack
    $insert_backpack = $conn->prepare("
        INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) 
        VALUES (?, ?, ?, ?, ?)
    ");
    
    $category = $item_data['category'] ?? 'general';
    
    $insert_backpack->bind_param("iisss", 
        $user_id, 
        $item_id, 
        $category, 
        $days, 
        $expires_at
    );
    
    if (!$insert_backpack->execute()) {
        throw new Exception("Failed to add item to user's backpack: " . $conn->error);
    }
    
    $backpack_id = $conn->insert_id;
    
    // 5. Optional: Log the admin action (if you have an admin_logs table)
    // You can log this action if you want to track admin activities
    
    // 6. Commit transaction
    $conn->commit();

    try {
        $helperPath = dirname(__DIR__, 4) . '/admin_notification_helper.php';
        if (is_file($helperPath)) {
            require_once $helperPath;
            if (function_exists('admin_notify_mall_item_granted')) {
                $img = (string)($item_data['image_url'] ?? $item_data['thumbnail'] ?? $item_data['image'] ?? $item_data['icon'] ?? '');
                admin_notify_mall_item_granted($conn, (int)$user_id, (int)$item_id, (string)$item_data['item_name'], (string)$category, (int)$days, (string)$expires_at, 0, $img);
            }
        }
    } catch (Throwable $notifErr) {
        error_log('admin_send_item notification error: ' . $notifErr->getMessage());
    }
    
    // 7. Return success response
    echo json_encode([
        "status" => "success",
        "message" => "Item sent successfully to user!",
        "data" => [
            "user_id" => $user_id,
            "item_id" => $item_id,
            "item_name" => $item_data['item_name'],
            "category" => $category,
            "days" => $days,
            "expires_at" => $expires_at,
            "backpack_id" => $backpack_id,
            "sent_at" => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Exception $e) {
    // Rollback on error
    $conn->rollback();
    
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

// Close connection
$conn->close();
?>





