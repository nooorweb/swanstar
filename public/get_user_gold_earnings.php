<?php
/**
 * GET USER GOLD COINS EARNINGS API
 * Endpoint: get_user_gold_earnings.php
 * Method: GET/POST
 * 
 * Parameters:
 *   - user_id (required): User ID to get earnings for
 * 
 * Returns:
 *   - daily_earnings: Total gold coins earned today (from midnight to now)
 *   - weekly_earnings: Total gold coins earned this week (from Monday to now)
 *   - monthly_earnings: Total gold coins earned this month (from first day of month to now)
 * 
 * Gold coins are tracked from:
 *   - coin_transactions table: gold_coins_sent where receiver_id = user_id AND transaction_type = 'merchant_to_user'
 *   - Only merchant_to_user transactions are counted (excludes lucky gift wins and other types)
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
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

// Get user_id parameter
$user_id = getParam('user_id');

if (empty($user_id) || !is_numeric($user_id)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

$user_id = intval($user_id);

try {
    // Calculate date ranges
    // Use server timezone or UTC - adjust if needed
    $timezone = new DateTimeZone('UTC');
    $now = new DateTime('now', $timezone);
    
    // Daily: from today's midnight (00:00:00) to now
    $today_start = clone $now;
    $today_start->setTime(0, 0, 0);
    $today_start_str = $today_start->format('Y-m-d H:i:s');
    
    // Weekly: from Monday 00:00:00 of current week to now
    $week_start = clone $now;
    $day_of_week = (int)$week_start->format('w'); // 0 = Sunday, 1 = Monday, etc.
    // If today is Sunday (0), go back 6 days to get Monday
    // If today is Monday (1), no change needed
    // Otherwise, go back (day_of_week - 1) days
    if ($day_of_week == 0) {
        $week_start->modify('-6 days');
    } else {
        $week_start->modify('-' . ($day_of_week - 1) . ' days');
    }
    $week_start->setTime(0, 0, 0);
    $week_start_str = $week_start->format('Y-m-d H:i:s');
    
    // Monthly: from first day of current month 00:00:00 to now
    $month_start = clone $now;
    $month_start->modify('first day of this month');
    $month_start->setTime(0, 0, 0);
    $month_start_str = $month_start->format('Y-m-d H:i:s');
    
    $now_str = $now->format('Y-m-d H:i:s');
    
    // 1. Calculate daily earnings from coin_transactions (merchant_to_user only)
    $daily_transactions_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gold_coins_sent), 0) as total_earned
        FROM coin_transactions
        WHERE receiver_id = ?
          AND gold_coins_sent > 0
          AND transaction_type = 'merchant_to_user'
          AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00')
          AND created_at < DATE_FORMAT(DATE_ADD(NOW(), INTERVAL 1 DAY), '%Y-%m-%d 00:00:00')
    ");
    $daily_transactions_stmt->bind_param("i", $user_id);
    $daily_transactions_stmt->execute();
    $daily_transactions_result = $daily_transactions_stmt->get_result();
    $daily_earnings = floatval($daily_transactions_result->fetch_assoc()['total_earned'] ?? 0);
    
    // 3. Calculate weekly earnings from coin_transactions (merchant_to_user only)
    $weekly_transactions_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gold_coins_sent), 0) as total_earned
        FROM coin_transactions
        WHERE receiver_id = ?
          AND gold_coins_sent > 0
          AND transaction_type = 'merchant_to_user'
          AND created_at >= DATE_SUB(DATE(NOW()), INTERVAL WEEKDAY(NOW()) DAY)
          AND created_at < DATE_ADD(DATE_SUB(DATE(NOW()), INTERVAL WEEKDAY(NOW()) DAY), INTERVAL 7 DAY)
    ");
    $weekly_transactions_stmt->bind_param("i", $user_id);
    $weekly_transactions_stmt->execute();
    $weekly_transactions_result = $weekly_transactions_stmt->get_result();
    $weekly_earnings = floatval($weekly_transactions_result->fetch_assoc()['total_earned'] ?? 0);
    
    // 5. Calculate monthly earnings from coin_transactions (merchant_to_user only)
    $monthly_transactions_stmt = $conn->prepare("
        SELECT COALESCE(SUM(gold_coins_sent), 0) as total_earned
        FROM coin_transactions
        WHERE receiver_id = ?
          AND gold_coins_sent > 0
          AND transaction_type = 'merchant_to_user'
          AND YEAR(created_at) = YEAR(CURDATE())
          AND MONTH(created_at) = MONTH(CURDATE())
    ");
    $monthly_transactions_stmt->bind_param("i", $user_id);
    $monthly_transactions_stmt->execute();
    $monthly_transactions_result = $monthly_transactions_stmt->get_result();
    $monthly_earnings = floatval($monthly_transactions_result->fetch_assoc()['total_earned'] ?? 0);
    
    // Debug: Check if there are any merchant_to_user transactions for this user
    $debug_check = $conn->prepare("
        SELECT COUNT(*) as total_count, 
               SUM(CASE WHEN receiver_id = ? AND gold_coins_sent > 0 AND transaction_type = 'merchant_to_user' THEN 1 ELSE 0 END) as received_count,
               MIN(created_at) as earliest_transaction,
               MAX(created_at) as latest_transaction,
               SUM(CASE WHEN receiver_id = ? AND gold_coins_sent > 0 AND transaction_type = 'merchant_to_user'
                         AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00')
                         AND created_at < DATE_FORMAT(DATE_ADD(NOW(), INTERVAL 1 DAY), '%Y-%m-%d 00:00:00')
                    THEN 1 ELSE 0 END) as today_count
        FROM coin_transactions
        WHERE receiver_id = ?
    ");
    $debug_check->bind_param("iii", $user_id, $user_id, $user_id);
    $debug_check->execute();
    $debug_result = $debug_check->get_result();
    $debug_data = $debug_result->fetch_assoc();
    
    // Return results
    echo json_encode([
        "status" => "success",
        "user_id" => $user_id,
        "data" => [
            "daily_earnings" => round($daily_earnings, 2),
            "weekly_earnings" => round($weekly_earnings, 2),
            "monthly_earnings" => round($monthly_earnings, 2),
            // "period_info" => [
            //     "daily_start" => $today_start_str,
            //     "weekly_start" => $week_start_str,
            //     "monthly_start" => $month_start_str,
            //     "current_time" => $now_str
            // ],
            // "breakdown" => [
            //     "daily" => [
            //         "from_transactions" => round($daily_from_transactions, 2),
            //         "from_lucky_gifts" => round($daily_from_spins, 2)
            //     ],
            //     "weekly" => [
            //         "from_transactions" => round($weekly_from_transactions, 2),
            //         "from_lucky_gifts" => round($weekly_from_spins, 2)
            //     ],
            //     "monthly" => [
            //         "from_transactions" => round($monthly_from_transactions, 2),
            //         "from_lucky_gifts" => round($monthly_from_spins, 2)
            //     ]
            // ],
            // "debug" => [
            //     "total_transactions_for_user" => $debug_data['total_count'] ?? 0,
            //     "transactions_with_gold_received" => $debug_data['received_count'] ?? 0,
            //     "lucky_gift_spins_table_exists" => ($table_check && $table_check->num_rows > 0) ? true : false
            // ]
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while calculating earnings",
        "error_details" => $e->getMessage()
    ]);
}
