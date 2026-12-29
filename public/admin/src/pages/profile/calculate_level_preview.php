<?php
/**
 * CALCULATE LEVEL PREVIEW API
 * Calculates preview of level assignment without actually updating
 */

// Start output buffering and error handling
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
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
        "message" => "Failed to load required files: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Error $e) {
    ob_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "status" => "error",
        "message" => "Failed to load required files: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

// Restore error handler
restore_error_handler();

ob_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$sender_id = isset($_POST['sender_id']) ? intval($_POST['sender_id']) : 0;
$target_level = isset($_POST['target_level']) ? intval($_POST['target_level']) : 0;

if ($sender_id <= 0 || $target_level < 1 || $target_level > 100) {
    ob_clean();
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Invalid parameters"
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

try {
    // Get current level from database first (actual stored level)
    $level_stmt = $conn->prepare("SELECT wealth_level FROM users WHERE id = ?");
    $level_stmt->bind_param("i", $sender_id);
    $level_stmt->execute();
    $level_result = $level_stmt->get_result();
    $current_level = 1;
    if ($level_result->num_rows > 0) {
        $level_row = $level_result->fetch_assoc();
        $current_level = intval($level_row['wealth_level'] ?? 1);
    }
    
    // Get current total gold coins sent
    $currentTotalGoldSent = getTotalGoldCoinsSent($conn, $sender_id);
    
    // Also calculate what level they should be based on coins sent (for reference)
    $calculatedLevelInfo = calculateWealthLevel($currentTotalGoldSent);
    $calculated_level = $calculatedLevelInfo['level'];
    
    // Get target level data
    $levels = getWealthLevelTable();
    $targetLevelData = null;
    foreach ($levels as $level) {
        if ($level['level'] == $target_level) {
            $targetLevelData = $level;
            break;
        }
    }

    if (!$targetLevelData) {
        ob_clean();
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Invalid target level"
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ob_end_flush();
        exit;
    }

    $requiredWealth = $targetLevelData['total_wealth'];
    $remainingCoins = max(0, $requiredWealth - $currentTotalGoldSent);

    ob_clean();
    echo json_encode([
        "status" => "success",
        "current_level" => $current_level,
        "current_wealth" => $currentTotalGoldSent,
        "target_level" => $target_level,
        "required_wealth" => $requiredWealth,
        "remaining_coins" => $remainingCoins
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Calculation failed: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Error $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Calculation failed: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
} catch (Throwable $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Unexpected error: " . $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ob_end_flush();
    exit;
}

ob_end_flush();
exit;
?>
