<?php
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';

// Validate token
$headers = getallheaders();
$token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
if ($token === '' && isset($_GET['token'])) {
    $token = 'Bearer ' . trim($_GET['token']);
}
if ($token !== "Bearer $API_TOKEN") {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// Parse request
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(["status" => "error", "message" => "Invalid JSON payload"]);
    exit;
}

$action = $input['action'] ?? '';
$user_id = intval($input['user_id'] ?? 0);

if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid user ID"]);
    exit;
}

// Ensure column exists
$check = $conn->query("SHOW COLUMNS FROM users LIKE 'is_global_id'");
if ($check && $check->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_global_id TINYINT(1) DEFAULT 0");
}

if ($action === 'set_global') {
    $stmt = $conn->prepare("UPDATE users SET is_global_id = 1 WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    if ($stmt->affected_rows >= 0) {
        echo json_encode(["status" => "success", "message" => "User set as global successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Database error: " . $stmt->error]);
    }
} elseif ($action === 'remove_global') {
    $stmt = $conn->prepare("UPDATE users SET is_global_id = 0 WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    if ($stmt->affected_rows >= 0) {
        echo json_encode(["status" => "success", "message" => "User global status removed successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Database error: " . $stmt->error]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Invalid action"]);
}
