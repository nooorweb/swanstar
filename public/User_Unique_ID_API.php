<?php
/**
 * USER UNIQUE ID API
 * Generates and assigns unique 6-7 digit IDs to users during registration
 * Endpoint: user_unique_id.php
 * Method: POST
 * Parameters: action, [user_id]
 * 
 */

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? ''; // 'generate', 'get', 'validate'
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : null;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['generate', 'get', 'validate'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: generate, get, validate"
    ]);
    exit;
}

/**
 * Generate unique 6-7 digit random ID
 */
function generateUniqueUserId($conn) {
    do {
        // Generate random number between 100000 and 9999999 (6-7 digits)
        $random_id = rand(100000, 9999999);
        
        // Check if ID already exists
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE unique_user_id = ?");
        $check_stmt->bind_param("i", $random_id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
    } while ($result->num_rows > 0);
    
    return $random_id;
}

/**
 * Check if user ID is unique
 */
function isUserIdUnique($conn, $user_id) {
    if (function_exists('unique_id_find_owner')) {
        return unique_id_find_owner($conn, (string) $user_id) === null;
    }
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE unique_user_id = ?");
    $check_stmt->bind_param("s", $user_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    return $result->num_rows === 0;
}

try {
    switch ($action) {
        case 'generate':
            // ✅ Generate and assign unique ID to user
            if (empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User ID is required for generating unique ID"
                ]);
                exit;
            }

            // ✅ Check if user exists
            $user_check = $conn->prepare("SELECT id, unique_user_id FROM users WHERE id = ?");
            $user_check->bind_param("i", $user_id);
            $user_check->execute();
            $user_result = $user_check->get_result();
            
            if ($user_result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User not found"
                ]);
                exit;
            }
            
            $user_data = $user_result->fetch_assoc();
            
            // ✅ Check if user already has unique ID
            if (!empty($user_data['unique_user_id'])) {
                echo json_encode([
                    "status" => "success",
                    "message" => "User already has unique ID",
                    "data" => [
                        "user_id" => $user_id,
                        "unique_user_id" => $user_data['unique_user_id'],
                        "action" => "existing"
                    ]
                ]);
                exit;
            }
            
            // ✅ Generate unique ID
            $unique_id = generateUniqueUserId($conn);
            
            // ✅ Assign to user
            $update_stmt = $conn->prepare("UPDATE users SET unique_user_id = ? WHERE id = ?");
            $update_stmt->bind_param("ii", $unique_id, $user_id);
            
            if ($update_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Unique user ID generated successfully",
                    "data" => [
                        "user_id" => $user_id,
                        "unique_user_id" => $unique_id,
                        "action" => "generated"
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to assign unique ID to user"
                ]);
            }
            break;

        case 'get':
            // ✅ Get user's unique ID
            if (empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User ID is required"
                ]);
                exit;
            }

            $get_stmt = $conn->prepare("SELECT id, unique_user_id FROM users WHERE id = ?");
            $get_stmt->bind_param("i", $user_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "User unique ID retrieved successfully",
                    "data" => [
                        "user_id" => $user_data['id'],
                        "unique_user_id" => $user_data['unique_user_id']
                    ]
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User not found"
                ]);
            }
            break;

        case 'validate':
            // ✅ Validate if a user ID is unique
            $unique_id_to_check = isset($_POST['unique_id']) ? intval($_POST['unique_id']) : null;
            
            if (empty($unique_id_to_check)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Unique ID to validate is required"
                ]);
                exit;
            }

            $is_unique = isUserIdUnique($conn, $unique_id_to_check);
            
            echo json_encode([
                "status" => "success",
                "message" => $is_unique ? "User ID is unique" : "User ID already exists",
                "data" => [
                    "unique_id" => $unique_id_to_check,
                    "is_unique" => $is_unique,
                    "is_valid" => ($unique_id_to_check >= 100000 && $unique_id_to_check <= 9999999)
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

1. Generate Unique ID:
POST http://yourserver.com/user_unique_id.php
Content-Type: application/x-www-form-urlencoded

action=generate&user_id=123

2. Get User's Unique ID:
POST http://yourserver.com/user_unique_id.php
Content-Type: application/x-www-form-urlencoded

action=get&user_id=123

3. Validate Unique ID:
POST http://yourserver.com/user_unique_id.php
Content-Type: application/x-www-form-urlencoded

action=validate&unique_id=5739214

RESPONSE (Generate):
{
    "status": "success",
    "message": "Unique user ID generated successfully",
    "data": {
        "user_id": 123,
        "unique_user_id": 5739214,
        "action": "generated"
    }
}

RESPONSE (Validate):
{
    "status": "success",
    "message": "User ID is unique",
    "data": {
        "unique_id": 5739214,
        "is_unique": true,
        "is_valid": true
    }
}
-->