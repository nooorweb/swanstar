<?php
/**
 * LUCKY GIFT API
 * Lucky Gift System - Probability-based gift winning system
 * Endpoint: lucky_gift_api.php
 * Method: POST
 * Parameters: sender_id, receiver_id, gift_price, [mode]
 * 
 * Features:
 * - Boost Mode (high win probability) vs Normal Mode (balanced)
 * - Random multiplier selection based on probability table
 * - Coins deduction and winnings calculation
 * - Daily big win limit and per-user limit
 * - Complete database logging
 */

// Set exception handler for uncaught exceptions
set_exception_handler(function($exception) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "status" => "error",
        "message" => "An unexpected error occurred",
        "error_details" => $exception->getMessage(),
        "error_type" => get_class($exception)
    ]);
    exit;
});

// Set error handler for fatal errors only
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    // Only handle fatal errors, let try-catch handle exceptions
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    // Convert errors to exceptions for try-catch to handle
    if ($errno === E_ERROR || $errno === E_PARSE || $errno === E_CORE_ERROR || $errno === E_COMPILE_ERROR) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            "status" => "error",
            "message" => "Fatal error occurred",
            "error_code" => $errno,
            "error_details" => $errstr
        ]);
        exit;
    }
    
    return false; // Let other errors be handled normally
}, E_ALL & ~E_NOTICE & ~E_WARNING);

include 'config.php';
header('Content-Type: application/json');

// Check database connection
if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Database connection failed",
        "error_details" => isset($conn) ? $conn->connect_error : "Connection object not initialized"
    ]);
    exit;
}

// Enable mysqli exceptions
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ✅ Input validation
$sender_id = isset($_POST['sender_id']) ? intval($_POST['sender_id']) : 0; // Required: sender_id = user who spins (spends coins, can win)
$receiver_id = isset($_POST['receiver_id']) ? intval($_POST['receiver_id']) : 0; // Required: receiver_id = user who receives diamond_coins when sender wins
$gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
$mode = isset($_POST['mode']) ? trim($_POST['mode']) : 'boost'; // 'boost' or 'normal'

// Validate required fields
if ($sender_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid sender_id is required (user who spins)"
    ]);
    exit;
}

if ($receiver_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid receiver_id is required (user who receives diamond_coins)"
    ]);
    exit;
}

if ($gift_price <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid gift_price (greater than 0) is required"
    ]);
    exit;
}

// Validate mode
if (!in_array(strtolower($mode), ['boost', 'normal'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid mode. Use 'boost' or 'normal'"
    ]);
    exit;
}

$mode = strtolower($mode);

// ✅ Probability Tables
function getProbabilityTable($mode) {
    if ($mode === 'boost') {
        // Boost Mode - Higher win chances for promotion (loss: 0x = 0% chance, always win)
        return [
            ['multiplier' => 0, 'chance' => 0], // Loss - 0% in boost mode (always win)
            ['multiplier' => 5, 'chance' => 30],
            ['multiplier' => 20, 'chance' => 25],
            ['multiplier' => 50, 'chance' => 20],
            ['multiplier' => 100, 'chance' => 15],
            ['multiplier' => 500, 'chance' => 7],
            ['multiplier' => 1000, 'chance' => 2],
            ['multiplier' => 5000, 'chance' => 1]
        ];
    } else {
        // Normal Mode - Balanced for long-term stability (loss: 0x = 30% chance)
        return [
            ['multiplier' => 0, 'chance' => 30], // Loss - 30% chance (no win)
            ['multiplier' => 5, 'chance' => 40],
            ['multiplier' => 20, 'chance' => 20],
            ['multiplier' => 50, 'chance' => 6],
            ['multiplier' => 100, 'chance' => 3],
            ['multiplier' => 500, 'chance' => 0.6],
            ['multiplier' => 1000, 'chance' => 0.3],
            ['multiplier' => 5000, 'chance' => 0.1]
        ];
    }
}

// ✅ Select random multiplier based on probability
function selectMultiplier($probabilityTable) {
    // Generate random number between 0-100
    $random = mt_rand(1, 10000) / 100; // More precision with 0.01%
    
    $cumulativeChance = 0;
    
    foreach ($probabilityTable as $item) {
        $cumulativeChance += $item['chance'];
        if ($random <= $cumulativeChance) {
            return $item['multiplier'];
        }
    }
    
    // Fallback to lowest multiplier (shouldn't happen if table is correct)
    return $probabilityTable[0]['multiplier'];
}

// ✅ Configuration - Safety Limits (Can be moved to database for admin control)
define('DAILY_BIG_WIN_LIMIT', 1000000); // 1 million coins per day
define('PER_USER_DAILY_LIMIT', 100000); // 100k coins per user per day
define('BIG_WIN_THRESHOLD', 10000); // Wins above this are considered "big wins"

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Check if sender exists (sender = user who spins)
    $sender_check = $conn->prepare("SELECT id, api_token FROM users WHERE id = ?");
    $sender_check->bind_param("i", $sender_id);
    $sender_check->execute();
    $sender_result = $sender_check->get_result();
    
    if ($sender_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Sender not found"
        ]);
        exit;
    }
    
    // ✅ Check if receiver exists (receiver = user who gets diamond_coins)
    $receiver_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $receiver_check->bind_param("i", $receiver_id);
    $receiver_check->execute();
    $receiver_result = $receiver_check->get_result();
    
    if ($receiver_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Receiver not found"
        ]);
        exit;
    }
    
    // ✅ Check if sender has sufficient gold coins
    $coins_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
    ");
    $coins_stmt->bind_param("i", $sender_id);
    $coins_stmt->execute();
    $coins_result = $coins_stmt->get_result();
    
    if ($coins_result->num_rows === 0) {
        // Create coins account if doesn't exist
        $create_coins = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
            VALUES (?, 0.00, 0.00)
        ");
        $create_coins->bind_param("i", $sender_id);
        $create_coins->execute();
        $sender_coins = ['gold_coins' => 0, 'diamond_coins' => 0];
    } else {
        $sender_coins = $coins_result->fetch_assoc();
    }
    
    // Check if sender has enough gold coins to spend
    if ($sender_coins['gold_coins'] < $gift_price) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient gold coins. Required: {$gift_price}, Available: {$sender_coins['gold_coins']}"
        ]);
        exit;
    }
    
    // ✅ Check daily big win limit (system-wide)
    // Check if lucky_gift_spins table exists first
    $table_check = $conn->query("SHOW TABLES LIKE 'lucky_gift_spins'");
    $table_exists = ($table_check && $table_check->num_rows > 0);
    
    $today = date('Y-m-d');
    $big_win_threshold = BIG_WIN_THRESHOLD;
    $total_big_wins_today = 0;
    $total_sender_wins_today = 0;
    
    if ($table_exists) {
        try {
            $big_wins_today_stmt = $conn->prepare("
                SELECT COALESCE(SUM(win_coins), 0) as total_big_wins 
                FROM lucky_gift_spins 
                WHERE DATE(spin_date) = ? AND win_coins >= ?
            ");
            if ($big_wins_today_stmt) {
                $big_wins_today_stmt->bind_param("sd", $today, $big_win_threshold);
                $big_wins_today_stmt->execute();
                $big_wins_result = $big_wins_today_stmt->get_result();
                $big_wins_data = $big_wins_result->fetch_assoc();
                $total_big_wins_today = floatval($big_wins_data['total_big_wins'] ?? 0);
            }
        } catch (Exception $e) {
            // Table might not exist or have issues, set to 0
            $total_big_wins_today = 0;
        }
        
        // ✅ Check per-user daily limit (sender's wins)
        try {
            $sender_wins_today_stmt = $conn->prepare("
                SELECT COALESCE(SUM(win_coins), 0) as total_sender_wins 
                FROM lucky_gift_spins 
                WHERE sender_id = ? AND DATE(spin_date) = ?
            ");
            if ($sender_wins_today_stmt) {
                $sender_wins_today_stmt->bind_param("is", $sender_id, $today);
                $sender_wins_today_stmt->execute();
                $sender_wins_result = $sender_wins_today_stmt->get_result();
                $sender_wins_data = $sender_wins_result->fetch_assoc();
                $total_sender_wins_today = floatval($sender_wins_data['total_sender_wins'] ?? 0);
            }
        } catch (Exception $e) {
            // Table might not exist or have issues, set to 0
            $total_sender_wins_today = 0;
        }
    }
    
    // ✅ Select multiplier based on probability (can be 0 for loss)
    $probabilityTable = getProbabilityTable($mode);
    $multiplier = selectMultiplier($probabilityTable);
    $win_coins = $multiplier > 0 ? ($gift_price * $multiplier) : 0; // If multiplier is 0, user loses
    $is_win = ($multiplier > 0); // Flag to check if user won
    
    // ✅ Apply safety limits (if limit exceeded, cap the win) - only for wins
    $original_win = $win_coins;
    $limit_exceeded = false;
    $limit_message = "";
    
    // Check if this win would exceed daily big win limit (only if user won)
    if ($is_win && $win_coins >= BIG_WIN_THRESHOLD) {
        $projected_total = $total_big_wins_today + $win_coins;
        if ($projected_total > DAILY_BIG_WIN_LIMIT) {
            $win_coins = max(0, DAILY_BIG_WIN_LIMIT - $total_big_wins_today);
            $limit_exceeded = true;
            $limit_message = "Daily big win limit reached. Win capped.";
        }
    }
    
    // Check if this win would exceed per-user daily limit (only if sender won)
    if ($is_win) {
        $projected_sender_total = $total_sender_wins_today + $win_coins;
            if ($projected_sender_total > PER_USER_DAILY_LIMIT) {
                $win_coins = max(0, PER_USER_DAILY_LIMIT - $total_sender_wins_today);
                $limit_exceeded = true;
                $limit_message = "Per-user daily limit reached. Win capped.";
            }
        }
    
    // ✅ Deduct gift price from sender's gold coins (always happens, even on loss)
    // Example: If sender spins with gift_price = 100 and multiplier = 0, sender loses 100 gold_coins
    $update_coins = $conn->prepare("
        UPDATE user_coins 
        SET gold_coins = gold_coins - ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $update_coins->bind_param("di", $gift_price, $sender_id);
    $update_coins->execute();
    
    // ✅ Add win coins to sender's gold coins (only if sender won, multiplier > 0)
    // Example: If sender spins with gift_price = 100 and multiplier = 10, sender wins 1000 gold_coins
    if ($is_win && $win_coins > 0) {
        $add_win = $conn->prepare("
            UPDATE user_coins 
            SET gold_coins = gold_coins + ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
        $add_win->bind_param("di", $win_coins, $sender_id);
        $add_win->execute();
    }
    
    // ✅ Calculate and add diamond_coins to receiver (always, even on loss)
    // If sender wins: receiver gets diamond_coins = win_coins / 10 (e.g., 1000 win_coins = 100 diamond_coins)
    // If sender loses: receiver gets diamond_coins = gift_price / 10 (e.g., 100 gift_price = 10 diamond_coins)
    $receiver_diamond_coins = 0;
    if ($is_win && $win_coins > 0) {
        // Sender won: receiver gets win_coins / 10
        $receiver_diamond_coins = $win_coins / 10; // 1 diamond_coin per 10 win_coins
    } else {
        // Sender lost: receiver gets gift_price / 10
        $receiver_diamond_coins = $gift_price / 10; // 1 diamond_coin per 10 gift_price
    }
    
    // Ensure receiver has a coins account
    $receiver_coins_check = $conn->prepare("SELECT user_id FROM user_coins WHERE user_id = ?");
    $receiver_coins_check->bind_param("i", $receiver_id);
    $receiver_coins_check->execute();
    $receiver_coins_result = $receiver_coins_check->get_result();
    
    if ($receiver_coins_result->num_rows === 0) {
        // Create receiver coins account if doesn't exist
        $create_receiver = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
            VALUES (?, 0.00, 0.00)
        ");
        $create_receiver->bind_param("i", $receiver_id);
        $create_receiver->execute();
    }
    
    // Add diamond_coins to receiver (always happens, win or loss)
    $add_diamond = $conn->prepare("
        UPDATE user_coins 
        SET diamond_coins = diamond_coins + ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $add_diamond->bind_param("di", $receiver_diamond_coins, $receiver_id);
    $add_diamond->execute();
    
    // ✅ Log spin to database
    $spin_id = null;
    if ($table_exists) {
        try {
            // Ensure all variables are properly set for bind_param (must be variables, not literals)
            $log_sender_id = $sender_id;
            $log_receiver_id = $receiver_id;
            $log_gift_price = $gift_price;
            $log_multiplier = $multiplier;
            $log_win_coins = $win_coins;
            $log_mode = $mode; // Make sure this is a separate variable
            $limit_capped = $limit_exceeded ? 1 : 0;
            
            $log_spin = $conn->prepare("
                INSERT INTO lucky_gift_spins 
                (sender_id, receiver_id, gift_price, multiplier, win_coins, mode, limit_capped, spin_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            if ($log_spin) {
                $log_spin->bind_param("iidddsi", $log_sender_id, $log_receiver_id, $log_gift_price, $log_multiplier, $log_win_coins, $log_mode, $limit_capped);
                $log_spin->execute();
                $spin_id = $log_spin->insert_id;
            }
        } catch (Exception $e) {
            // If logging fails, continue but log the error
            error_log("Failed to log lucky gift spin: " . $e->getMessage());
            // Set spin_id to 0 to indicate it wasn't logged
            $spin_id = 0;
        }
    } else {
        // Table doesn't exist - this should be created but we'll continue
        error_log("lucky_gift_spins table does not exist. Please create it using the SQL in the comments.");
        $spin_id = 0;
    }
    
    // ✅ Log coin transactions for audit trail (always logged)
    // Transaction: Sender spins, receiver gets diamond_coins (win or loss)
    // Using 'merchant_to_user' transaction type
    if (true) { // Always log transaction (win or loss)
        $transaction_sender_id = $sender_id; // Sender who spun (won gold_coins)
        $transaction_receiver_id = $receiver_id; // Receiver who gets diamond_coins
        $gold_coins_zero_win = 0.0; // Must be a variable for bind_param
        $transaction_type = 'merchant_to_user'; // Using allowed transaction type
        if ($is_win) {
            $description = "Lucky Gift: Sender {$sender_id} won {$win_coins} gold coins (Multiplier: {$multiplier}x, Gift Price: {$gift_price}), Receiver {$receiver_id} got {$receiver_diamond_coins} diamond_coins";
        } else {
            $description = "Lucky Gift: Sender {$sender_id} lost (Multiplier: 0x, Gift Price: {$gift_price}), Receiver {$receiver_id} got {$receiver_diamond_coins} diamond_coins";
        }
        
        try {
            // Proceed with transaction logging
            $transaction_stmt = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            // Note: diamond_coins_received is the diamond_coins the receiver gets
            // If win: receiver gets win_coins / 10 (e.g., 1000 win_coins = 100 diamond_coins)
            // If loss: receiver gets gift_price / 10 (e.g., 100 gift_price = 10 diamond_coins)
            $receiver_diamond_coins_value = $receiver_diamond_coins; // Use calculated diamond_coins
            $transaction_stmt->bind_param("iiddss", $transaction_sender_id, $transaction_receiver_id, $gold_coins_zero_win, $receiver_diamond_coins_value, $transaction_type, $description);
            $transaction_stmt->execute();
        } catch (Exception $e) {
            // If transaction logging fails, continue but log the error
            error_log("Failed to log lucky gift win transaction: " . $e->getMessage());
        }
    }
    
    // ✅ Get updated balance (sender's balance)
    $updated_balance_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?
    ");
    $updated_balance_stmt->bind_param("i", $sender_id);
    $updated_balance_stmt->execute();
    $sender_balance = $updated_balance_stmt->get_result()->fetch_assoc();
    
    // ✅ Get receiver's balance (diamond_coins)
    $receiver_balance_stmt = $conn->prepare("
        SELECT diamond_coins FROM user_coins WHERE user_id = ?
    ");
    $receiver_balance_stmt->bind_param("i", $receiver_id);
    $receiver_balance_stmt->execute();
    $receiver_balance_result = $receiver_balance_stmt->get_result();
    $receiver_balance = $receiver_balance_result->num_rows > 0 ? $receiver_balance_result->fetch_assoc() : ['diamond_coins' => 0];
    
    // ✅ Commit transaction
    $conn->commit();
    
    // ✅ Prepare response
    $response = [
        "status" => "success",
        "message" => $is_win ? "Lucky Gift spin completed successfully - Sender Won!" : "Lucky Gift spin completed - Better luck next time!",
        "data" => [
            "spin_id" => $spin_id,
            "sender_id" => $sender_id, // User who spun
            "receiver_id" => $receiver_id, // User who receives diamond_coins
            "gift_price" => $gift_price,
            "multiplier" => $multiplier,
            "is_win" => $is_win,
            "win_coins" => $win_coins,
            "original_win" => $is_win ? $original_win : 0,
            "receiver_diamond_coins" => $receiver_diamond_coins, // Diamond coins receiver got (win_coins / 10)
            "mode" => $mode,
            "limit_capped" => $limit_exceeded,
            "limit_message" => $limit_exceeded ? $limit_message : null,
            "sender_balance" => [
                "gold_coins" => $sender_balance['gold_coins'],
                "diamond_coins" => $sender_balance['diamond_coins']
            ],
            "receiver_balance" => [
                "diamond_coins" => $receiver_balance['diamond_coins']
            ],
            "spin_date" => date("Y-m-d H:i:s"),
            "daily_stats" => [
                "sender_wins_today" => $total_sender_wins_today + $win_coins,
                "system_big_wins_today" => $total_big_wins_today + ($is_win && $win_coins >= $BIG_WIN_THRESHOLD ? $win_coins : 0)
            ]
        ]
    ];
    
    echo json_encode($response, JSON_PRETTY_PRINT);
    
} catch (Throwable $e) {
    // Rollback transaction if it was started
    if (isset($conn) && $conn->in_transaction) {
        try {
            $conn->rollback();
        } catch (Exception $rollback_error) {
            error_log("Rollback failed: " . $rollback_error->getMessage());
        }
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    
    // Determine error message
    $error_message = "Lucky Gift spin failed";
    $error_details = $e->getMessage();
    
    // Check if it's a database/table error
    if (strpos($error_details, "doesn't exist") !== false || 
        strpos($error_details, "Unknown table") !== false ||
        strpos($error_details, "Table") !== false) {
        $error_message = "Database table error. Please ensure 'lucky_gift_spins' table exists.";
    } elseif (strpos($error_details, "Access denied") !== false) {
        $error_message = "Database access error. Please check database permissions.";
    } elseif (strpos($error_details, "Connection") !== false) {
        $error_message = "Database connection error. Please check database configuration.";
    }
    
    echo json_encode([
        "status" => "error",
        "message" => $error_message,
        "error_details" => $error_details,
        "error_type" => get_class($e)
    ]);
    exit;
}
exit;
?>

<!-- 
HOW TO USE THIS API:

POST Request:
POST https://swanstarvoice.online/lucky_gift_api.php
Content-Type: application/x-www-form-urlencoded

sender_id=123&receiver_id=456&gift_price=100&mode=boost

Parameters:
- sender_id (required): User ID who spins (spends gold_coins, can win gold_coins)
- receiver_id (required): User ID who receives diamond_coins (always, win or loss)
- gift_price (required): Price of the gift in gold coins (must be > 0)
- mode (optional): 'boost' (default) or 'normal'

Examples:
- If sender spins with gift_price=100 and multiplier=10: sender wins 1000 gold_coins, receiver gets 100 diamond_coins
- If sender spins with gift_price=100 and multiplier=0: sender loses 100 gold_coins, receiver gets 10 diamond_coins (gift_price/10)

RESPONSE (Success - Win):
{
    "status": "success",
    "message": "Lucky Gift spin completed successfully - Sender Won!",
    "data": {
        "spin_id": 1,
        "sender_id": 123,
        "receiver_id": 456,
        "gift_price": 100,
        "multiplier": 10,
        "is_win": true,
        "win_coins": 1000,
        "original_win": 1000,
        "receiver_diamond_coins": 100,
        "mode": "boost",
        "limit_capped": false,
        "limit_message": null,
        "sender_balance": {
            "gold_coins": "900.00",
            "diamond_coins": "0.00"
        },
        "receiver_balance": {
            "diamond_coins": "100.00"
        },
        "spin_date": "2025-01-20 15:30:45",
        "daily_stats": {
            "sender_wins_today": 1000,
            "system_big_wins_today": 0
        }
    }
}

RESPONSE (Success - Loss):
{
    "status": "success",
    "message": "Lucky Gift spin completed - Better luck next time!",
    "data": {
        "spin_id": 2,
        "sender_id": 123,
        "receiver_id": 456,
        "gift_price": 100,
        "multiplier": 0,
        "is_win": false,
        "win_coins": 0,
        "original_win": 0,
        "receiver_diamond_coins": 10,
        "mode": "normal",
        "limit_capped": false,
        "limit_message": null,
        "sender_balance": {
            "gold_coins": "800.00",
            "diamond_coins": "0.00"
        },
        "receiver_balance": {
            "diamond_coins": "110.00"
        },
        "spin_date": "2025-01-20 15:31:00",
        "daily_stats": {
            "sender_wins_today": 1000,
            "system_big_wins_today": 0
        }
    }
}

RESPONSE (Error):
{
    "status": "error",
    "message": "Insufficient gold coins. Required: 10, Available: 5"
}

IMPORTANT NOTES:
- sender_id = user who spins (spends gold_coins, can win gold_coins)
- receiver_id = user who receives diamond_coins (ALWAYS, win or loss)
- Win calculation: win_coins = gift_price × multiplier
- Receiver diamond_coins calculation:
  * If sender wins: receiver gets win_coins / 10 (e.g., 1000 win_coins = 100 diamond_coins)
  * If sender loses: receiver gets gift_price / 10 (e.g., 100 gift_price = 10 diamond_coins)
- On loss (multiplier = 0): sender loses gift_price gold_coins, receiver gets gift_price/10 diamond_coins
- Transaction type used in coin_transactions: 'merchant_to_user' (logged for all spins, win or loss)
- All spin details (spend + win/loss) are always logged in lucky_gift_spins table with sender_id and receiver_id

DATABASE TABLE REQUIRED:
CREATE TABLE IF NOT EXISTS lucky_gift_spins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    gift_price DECIMAL(10,2) NOT NULL,
    multiplier INT NOT NULL,
    win_coins DECIMAL(10,2) NOT NULL,
    mode ENUM('boost', 'normal') DEFAULT 'boost',
    limit_capped TINYINT(1) DEFAULT 0,
    spin_date DATETIME NOT NULL,
    INDEX idx_sender_id (sender_id),
    INDEX idx_receiver_id (receiver_id),
    INDEX idx_spin_date (spin_date),
    INDEX idx_sender_date (sender_id, spin_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SAFETY LIMITS (Configurable):
- DAILY_BIG_WIN_LIMIT: 1,000,000 coins per day (system-wide)
- PER_USER_DAILY_LIMIT: 100,000 coins per user per day
- BIG_WIN_THRESHOLD: 10,000 coins (considered "big win")

PROBABILITY TABLES:
Boost Mode:
- 5x: 30%
- 20x: 25%
- 50x: 20%
- 100x: 15%
- 500x: 7%
- 1000x: 2%
- 5000x: 1%

Normal Mode:
- 5x: 40%
- 20x: 30%
- 50x: 15%
- 100x: 10%
- 500x: 3%
- 1000x: 1.5%
- 5000x: 0.5%

NOTE: This system is designed for entertainment purposes only.
Guaranteed earning claims should not be made (Play Store policy compliance).
-->
