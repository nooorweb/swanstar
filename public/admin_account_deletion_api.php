<?php
/**
 * ADMIN ACCOUNT DELETION API
 *
 * - List / get / approve / reject account deletion requests
 * - Web panel: admin session
 * - Flutter Manager / Assistant Manager: Bearer + actor_user_id
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
include 'config.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$raw = file_get_contents('php://input');
$json = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($req['action'] ?? '')));

$actorAdmin = null;
$flutterActor = null;
$processorId = 0;

$sessionAdminId = (int) ($_SESSION['user_id'] ?? 0);
if ($sessionAdminId > 0) {
    $actorAdmin = admin_staff_fetch($conn, $sessionAdminId);
    if ($actorAdmin) {
        $processorId = $sessionAdminId;
    }
}

if ($actorAdmin === null && flutter_staff_bearer_ok()) {
    $actorApp = (int) ($req['actor_user_id'] ?? $req['admin_id'] ?? $req['sent_by_admin_id'] ?? 0);
    if ($actorApp <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'actor_user_id (or admin_id) is required']);
        exit;
    }
    $flutterActor = flutter_staff_require_actor(
        $conn,
        ['actor_user_id' => $actorApp, 'admin_id' => $actorApp],
        ['manager', 'assistant_manager'],
        'account_deletion_requests'
    );
    $processorId = (int) $flutterActor['user']['id'];
    $actorAdmin = [
        'id' => $processorId,
        'role' => $flutterActor['staff_key'],
        'country' => $flutterActor['country'],
        'is_active' => 1,
    ];
}

if ($actorAdmin === null) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unauthorized. Admin login or Bearer token required.',
    ]);
    exit;
}

$canDelete = $flutterActor !== null
    ? in_array((string) $flutterActor['staff_key'], ['manager', 'assistant_manager'], true)
    : admin_staff_can_delete_user($actorAdmin);

if (in_array($action, ['approve', 'delete'], true) && !$canDelete) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'Access denied. Your role cannot delete users.',
    ]);
    exit;
}

// Create account_deletion_requests table if it doesn't exist
$create_table = "
    CREATE TABLE IF NOT EXISTS account_deletion_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        user_name VARCHAR(255),
        user_email VARCHAR(255),
        deletion_reason TEXT,
        status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        processed_at TIMESTAMP NULL,
        processed_by INT NULL,
        ip_address VARCHAR(45),
        INDEX idx_user_id (user_id),
        INDEX idx_status (status),
        INDEX idx_requested_at (requested_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";
$conn->query($create_table);

// Create account_deletions table for logging completed deletions
$create_deletions_table = "
    CREATE TABLE IF NOT EXISTS account_deletions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        user_name VARCHAR(255),
        user_email VARCHAR(255),
        deletion_reason TEXT,
        deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        deleted_by INT NULL,
        ip_address VARCHAR(45),
        INDEX idx_user_id (user_id),
        INDEX idx_deleted_at (deleted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";
$conn->query($create_deletions_table);

switch ($action) {
    case 'list':
        // List all deletion requests
        $status_filter = (string) ($req['status'] ?? 'pending');
        $stmt = $conn->prepare("
            SELECT * FROM account_deletion_requests 
            WHERE status = ? 
            ORDER BY requested_at DESC
        ");
        $stmt->bind_param("s", $status_filter);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $requests = [];
        while ($row = $result->fetch_assoc()) {
            $requests[] = $row;
        }
        
        echo json_encode([
            "status" => "success",
            "data" => $requests
        ]);
        $stmt->close();
        break;
        
    case 'get':
        // Get specific request details
        $request_id = (int) ($req['request_id'] ?? 0);
        if ($request_id <= 0) {
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => "Invalid request ID"
            ]);
            exit;
        }
        
        $stmt = $conn->prepare("SELECT * FROM account_deletion_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            http_response_code(404);
            echo json_encode([
                "status" => "error",
                "message" => "Request not found"
            ]);
            exit;
        }
        
        $request = $result->fetch_assoc();
        echo json_encode([
            "status" => "success",
            "data" => $request
        ]);
        $stmt->close();
        break;
        
    case 'approve':
        // Approve deletion request and delete account
        $request_id = (int) ($req['request_id'] ?? 0);
        $admin_id = $processorId;
        
        if ($request_id <= 0) {
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => "Invalid request ID"
            ]);
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Get request details
            $stmt = $conn->prepare("SELECT * FROM account_deletion_requests WHERE id = ? AND status = 'pending'");
            $stmt->bind_param("i", $request_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Request not found or already processed");
            }
            
            $request = $result->fetch_assoc();
            $user_id = $request['user_id'];
            $stmt->close();
            
            // Log deletion before deleting
            $ip_address = $request['ip_address'] ?? 'unknown';
            $log_stmt = $conn->prepare("
                INSERT INTO account_deletions (user_id, user_name, user_email, deletion_reason, deleted_by, ip_address) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $log_stmt->bind_param("isssis", 
                $user_id, 
                $request['user_name'], 
                $request['user_email'], 
                $request['deletion_reason'],
                $admin_id,
                $ip_address
            );
            $log_stmt->execute();
            $log_stmt->close();
            
            // Delete user data from all related tables
            deleteUserData($conn, $user_id);
            
            // Update request status
            $update_stmt = $conn->prepare("
                UPDATE account_deletion_requests 
                SET status = 'approved', processed_at = NOW(), processed_by = ? 
                WHERE id = ?
            ");
            $update_stmt->bind_param("ii", $admin_id, $request_id);
            $update_stmt->execute();
            $update_stmt->close();
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode([
                "status" => "success",
                "message" => "Account deleted successfully"
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => $e->getMessage()
            ]);
        }
        break;
        
    case 'reject':
        // Reject deletion request
        $request_id = (int) ($req['request_id'] ?? 0);
        $admin_id = $processorId;
        
        if ($request_id <= 0) {
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => "Invalid request ID"
            ]);
            exit;
        }
        
        $stmt = $conn->prepare("
            UPDATE account_deletion_requests 
            SET status = 'rejected', processed_at = NOW(), processed_by = ? 
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->bind_param("ii", $admin_id, $request_id);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Request rejected successfully"
                ]);
            } else {
                http_response_code(400);
                echo json_encode([
                    "status" => "error",
                    "message" => "Request not found or already processed"
                ]);
            }
        } else {
            http_response_code(500);
            echo json_encode([
                "status" => "error",
                "message" => "Failed to reject request"
            ]);
        }
        $stmt->close();
        break;
        
    default:
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Invalid action. Use: list, get, approve, reject"
        ]);
}

} catch (Throwable $e) {
    error_log('admin_account_deletion_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed']);
}

/**
 * Delete user data from all related tables
 */
function deleteUserData($conn, $user_id) {
    // List of tables and deletion queries
    $deletions = [
        "DELETE FROM user_coins WHERE user_id = ?",
        "DELETE FROM user_messages WHERE user_id = ?",
        "DELETE FROM room_participants WHERE user_id = ?",
        "DELETE FROM room_messages WHERE user_id = ?",
        "DELETE FROM chat_messages WHERE sender_id = ?",
        "DELETE FROM chatrooms WHERE user1_id = ? OR user2_id = ?",
        "DELETE FROM agencies WHERE user_id = ?",
        "DELETE FROM agency_members WHERE user_id = ?",
        "DELETE FROM family_members WHERE user_id = ?",
        "DELETE FROM families WHERE leader_id = ?",
        "DELETE FROM admin_coin_transactions WHERE user_id = ?",
        "DELETE FROM coin_transactions WHERE sender_id = ? OR receiver_id = ?",
        "DELETE FROM user_bans WHERE user_id = ? OR banned_by = ?",
        "DELETE FROM device_accounts WHERE user_id = ?",
        "DELETE FROM user_posts WHERE user_id = ?",
        "DELETE FROM chat_blocked_users WHERE user_id = ? OR blocked_user_id = ?"
    ];
    
    foreach ($deletions as $query) {
        $stmt = $conn->prepare($query);
        if ($stmt) {
            // Handle queries with multiple user_id parameters
            if (strpos($query, 'user1_id = ? OR user2_id = ?') !== false || 
                strpos($query, 'sender_id = ? OR receiver_id = ?') !== false ||
                strpos($query, 'user_id = ? OR banned_by = ?') !== false ||
                strpos($query, 'user_id = ? OR blocked_user_id = ?') !== false) {
                $stmt->bind_param("ii", $user_id, $user_id);
            } else {
                $stmt->bind_param("i", $user_id);
            }
            $stmt->execute();
            $stmt->close();
        }
    }
    
    // Finally delete the user
    $delete_user = $conn->prepare("DELETE FROM users WHERE id = ?");
    $delete_user->bind_param("i", $user_id);
    $delete_user->execute();
    $delete_user->close();
}
?>
