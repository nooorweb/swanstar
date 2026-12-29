<?php
/**
 * BLOCK/UNBLOCK USER API
 * Single API to block or unblock a user in the chat system
 * 
 * Parameters:
 *   - user_id: User ID who wants to block/unblock (required)
 *   - blocked_user_id: User ID to be blocked/unblocked (required)
 *   - action: 'block' or 'unblock' (optional, defaults to toggle - if already blocked, unblocks; if not blocked, blocks)
 * 
 * Response:
 *   - status: 'success' or 'error'
 *   - message: Descriptive message
 *   - data: Contains action taken, current block status
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Read and parse input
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

$user_id = getParam('user_id');
$blocked_user_id = getParam('blocked_user_id');
$action = getParam('action'); // 'block', 'unblock', or null (toggle)

// Validate required parameters
if (empty($user_id) || empty($blocked_user_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: user_id and blocked_user_id"
    ]);
    exit;
}

$user_id = intval($user_id);
$blocked_user_id = intval($blocked_user_id);

// Cannot block yourself
if ($user_id === $blocked_user_id) {
    echo json_encode([
        "status" => "error",
        "message" => "Cannot block yourself"
    ]);
    exit;
}

try {
    // Check if chat_blocked_users table exists
    $table_check = $conn->query("SHOW TABLES LIKE 'chat_blocked_users'");
    if ($table_check->num_rows === 0) {
        throw new Exception("chat_blocked_users table does not exist. Please run chat_database_setup.php first.");
    }
    
    // Check if users exist
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    if ($user_check->get_result()->num_rows === 0) {
        throw new Exception("User not found");
    }
    $user_check->close();
    
    $blocked_user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $blocked_user_check->bind_param("i", $blocked_user_id);
    $blocked_user_check->execute();
    if ($blocked_user_check->get_result()->num_rows === 0) {
        throw new Exception("User to block/unblock not found");
    }
    $blocked_user_check->close();
    
    // Directional block status for current user vs other user
    // blocked_by_me: I blocked them | blocked_me: they blocked me
    $check_block = $conn->prepare(
        "SELECT
            EXISTS(
                SELECT 1 FROM chat_blocked_users
                WHERE user_id = ? AND blocked_user_id = ?
            ) AS blocked_by_me,
            EXISTS(
                SELECT 1 FROM chat_blocked_users
                WHERE user_id = ? AND blocked_user_id = ?
            ) AS blocked_me"
    );
    $check_block->bind_param("iiii", $user_id, $blocked_user_id, $blocked_user_id, $user_id);
    $check_block->execute();
    $block_row = $check_block->get_result()->fetch_assoc();
    $check_block->close();

    $blocked_by_me = ((int) ($block_row['blocked_by_me'] ?? 0)) === 1;
    $blocked_me = ((int) ($block_row['blocked_me'] ?? 0)) === 1;
    $is_blocked = $blocked_by_me; // "I have blocked them" (this API only mutates that direction)
    
    // Determine action if not specified (toggle mode)
    if (empty($action)) {
        $action = $is_blocked ? 'unblock' : 'block';
    } else {
        $action = strtolower(trim($action));
        if (!in_array($action, ['block', 'unblock'])) {
            throw new Exception("Invalid action. Use 'block' or 'unblock'");
        }
    }
    
    $conn->begin_transaction();
    
    if ($action === 'block') {
        require_once __DIR__ . '/room_moderation_guard.php';
        if (isUserActiveSvip8($conn, $blocked_user_id)) {
            $conn->rollback();
            respondSvip8Protected();
        }

        // Block user (directional: only current user → other user)
        if ($is_blocked) {
            // Already blocked
            $conn->rollback();
            echo json_encode([
                "status" => "success",
                "message" => "User is already blocked",
                "data" => [
                    "user_id" => $user_id,
                    "blocked_user_id" => $blocked_user_id,
                    "action" => "already_blocked",
                    "is_blocked" => true,
                    "blocked_by_me" => true,
                    "blocked_me" => $blocked_me
                ]
            ]);
            exit;
        }
        
        // Insert block record (viewer blocks other; does not create reverse row)
        $insert_block = $conn->prepare("INSERT INTO chat_blocked_users (user_id, blocked_user_id, blocked_at) VALUES (?, ?, NOW())");
        $insert_block->bind_param("ii", $user_id, $blocked_user_id);
        
        if (!$insert_block->execute()) {
            throw new Exception("Failed to block user: " . $insert_block->error);
        }
        
        $insert_block->close();
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "User blocked successfully",
            "data" => [
                "user_id" => $user_id,
                "blocked_user_id" => $blocked_user_id,
                "action" => "blocked",
                "is_blocked" => true,
                "blocked_by_me" => true,
                "blocked_me" => $blocked_me,
                "blocked_at" => date('Y-m-d H:i:s')
            ]
        ], JSON_PRETTY_PRINT);
        
    } else { // unblock
        // Unblock user (removes only current user → other user direction)
        if (!$is_blocked) {
            // Not blocked
            $conn->rollback();
            echo json_encode([
                "status" => "success",
                "message" => "User is not blocked",
                "data" => [
                    "user_id" => $user_id,
                    "blocked_user_id" => $blocked_user_id,
                    "action" => "already_unblocked",
                    "is_blocked" => false,
                    "blocked_by_me" => false,
                    "blocked_me" => $blocked_me
                ]
            ]);
            exit;
        }
        
        // Delete block record
        $delete_block = $conn->prepare("DELETE FROM chat_blocked_users WHERE user_id = ? AND blocked_user_id = ?");
        $delete_block->bind_param("ii", $user_id, $blocked_user_id);
        
        if (!$delete_block->execute()) {
            throw new Exception("Failed to unblock user: " . $delete_block->error);
        }
        
        $delete_block->close();
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "User unblocked successfully",
            "data" => [
                "user_id" => $user_id,
                "blocked_user_id" => $blocked_user_id,
                "action" => "unblocked",
                "is_blocked" => false,
                "blocked_by_me" => false,
                "blocked_me" => $blocked_me
            ]
        ], JSON_PRETTY_PRINT);
    }
    
} catch (Exception $e) {
    if (isset($conn) && $conn->in_transaction) {
        $conn->rollback();
    }
    
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
