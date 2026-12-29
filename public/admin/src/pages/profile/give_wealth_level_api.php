<?php
/**
 * GIVE WEALTH LEVEL API
 * Admin API to give wealth level to user and distribute remaining coins
 * Endpoint: give_wealth_level_api.php
 * Method: POST
 * Parameters: sender_id, receiver_id, target_level
 */

// Start output buffering to prevent any output before JSON
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, but log them
ini_set('log_errors', 1);

// Set error handler to catch all errors
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

try {
    include_once __DIR__ . '/../../../config.php';
    require_once __DIR__ . '/../../../../wealth_level_helper.php';
} catch (Exception $e) {
    ob_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Failed to load required files: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Error $e) {
    ob_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Failed to load required files: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

// Restore error handler
restore_error_handler();

// Clean any output that might have been generated
ob_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Check if admin is logged in
// Session should already be started by config.php, but check just in case
// if (session_status() === PHP_SESSION_NONE) {
//     session_start();
// }
if (!isset($_SESSION['user_id'])) {
    ob_clean();
    http_response_code(401);
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized. Admin login required."
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

// Input validation
$sender_id = isset($_POST['sender_id']) ? intval($_POST['sender_id']) : 0;
$receiver_id = isset($_POST['receiver_id']) ? intval($_POST['receiver_id']) : 0;
$target_level = isset($_POST['target_level']) ? intval($_POST['target_level']) : 0;

if ($sender_id <= 0) {
    ob_clean();
    echo json_encode([
        "status" => "error",
        "message" => "Valid sender_id is required"
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

if ($receiver_id <= 0) {
    ob_clean();
    echo json_encode([
        "status" => "error",
        "message" => "Valid receiver_id is required"
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

if ($target_level < 1 || $target_level > 100) {
    ob_clean();
    echo json_encode([
        "status" => "error",
        "message" => "Target level must be between 1 and 100"
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

try {
    // Start transaction
    $conn->begin_transaction();

    // Check if sender exists
    $sender_check = $conn->prepare("SELECT id, username, name, email, wealth_level FROM users WHERE id = ?");
    $sender_check->bind_param("i", $sender_id);
    $sender_check->execute();
    $sender_result = $sender_check->get_result();

    if ($sender_result->num_rows === 0) {
        $conn->rollback();
        ob_clean();
        echo json_encode([
            "status" => "error",
            "message" => "Sender user not found"
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ob_end_flush();
        exit;
    }
    $sender = $sender_result->fetch_assoc();
    $current_level = intval($sender['wealth_level'] ?? 1);

    // Check if receiver exists
    $receiver_check = $conn->prepare("SELECT id, username, name, email FROM users WHERE id = ?");
    $receiver_check->bind_param("i", $receiver_id);
    $receiver_check->execute();
    $receiver_result = $receiver_check->get_result();

    if ($receiver_result->num_rows === 0) {
        $conn->rollback();
        ob_clean();
        echo json_encode([
            "status" => "error",
            "message" => "Receiver user not found"
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ob_end_flush();
        exit;
    }
    $receiver = $receiver_result->fetch_assoc();

    // Get level table
    $levels = getWealthLevelTable();
    $targetLevelData = null;
    foreach ($levels as $level) {
        if ($level['level'] == $target_level) {
            $targetLevelData = $level;
            break;
        }
    }

    if (!$targetLevelData) {
        $conn->rollback();
        ob_clean();
        echo json_encode([
            "status" => "error",
            "message" => "Invalid target level"
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ob_end_flush();
        exit;
    }

    // Wealth level only — do not mint free gold (was abused for billions of coins).
    $remainingCoins = 0;

    // Update sender's wealth level in database
    // Schema check removed for performance (wealth_level already exists)
    
    // Check user exists level (admin-given level). When user sends coins later, level is never downgraded:
    // it stays at this value until their sending qualifies for a higher level (see wealth_level_helper.php).
    $update_level = $conn->prepare("UPDATE users SET wealth_level = ? WHERE id = ?");
    $update_level->bind_param("ii", $target_level, $sender_id);
    $update_level->execute();

    // Get updated receiver balance (unchanged — no auto coin mint)
    $receiver_balance_stmt = $conn->prepare("SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?");
    $receiver_balance_stmt->bind_param("i", $receiver_id);
    $receiver_balance_stmt->execute();
    $receiver_balance_result = $receiver_balance_stmt->get_result();
    $receiver_balance = $receiver_balance_result->num_rows > 0 
        ? $receiver_balance_result->fetch_assoc() 
        : ['gold_coins' => 0, 'diamond_coins' => 0];

    // Commit transaction
    $conn->commit();

    try {
        $helperPath = dirname(__DIR__, 4) . '/admin_notification_helper.php';
        if (is_file($helperPath)) {
            require_once $helperPath;
            if (function_exists('admin_notify_wealth_level_granted')) {
                admin_notify_wealth_level_granted($conn, (int)$sender_id, (int)$current_level, (int)$target_level, (int)($_SESSION['user_id'] ?? 0));
            }
        }
    } catch (Throwable $notifErr) {
        error_log('give_wealth_level_api notification error: ' . $notifErr->getMessage());
    }

    // Clean output buffer before sending JSON
    ob_clean();
    
    echo json_encode([
        "status" => "success",
        "message" => "Wealth level assigned successfully",
        "sender_id" => $sender_id,
        "old_level" => $current_level,
        "new_level" => $target_level,
        "receiver_id" => $receiver_id,
        "remaining_coins" => $remainingCoins,
        "receiver_balance" => [
            "gold_coins" => floatval($receiver_balance['gold_coins']),
            "diamond_coins" => floatval($receiver_balance['diamond_coins'])
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    if (isset($conn)) {
        try {
            $conn->rollback();
        } catch (Exception $rollback_error) {
            // Ignore rollback errors
        }
    }
    
    // Clean output buffer before sending error JSON
    ob_clean();
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Failed to assign level: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine(),
        "trace" => $e->getTraceAsString()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Error $e) {
    if (isset($conn)) {
        try {
            $conn->rollback();
        } catch (Exception $rollback_error) {
            // Ignore rollback errors
        }
    }
    
    // Clean output buffer before sending error JSON
    ob_clean();
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Failed to assign level: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine(),
        "trace" => $e->getTraceAsString()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Throwable $e) {
    if (isset($conn)) {
        try {
            $conn->rollback();
        } catch (Exception $rollback_error) {
            // Ignore rollback errors
        }
    }
    
    // Clean output buffer before sending error JSON
    ob_clean();
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Unexpected error: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

// End output buffering
ob_end_flush();
exit;
?>
