<?php
/**
 * SEND FAMILY COINS API
 * Send gold coins from one family member to another
 * Receiver gets the coins, leader gets rewards based on VIP level
 * Updates family total sending and level
 * 
 * Parameters:
 *   - sender_id: User ID of sender
 *   - receiver_id: User ID of receiver
 *   - amount: Gold coins amount to send
 */

include 'config.php';
require_once __DIR__ . '/wallet_auth_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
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

// VIP Rewards Configuration (from the image)
$vip_levels = [
    1 => ['target' => 200000, 'reward' => 20000],
    2 => ['target' => 300000, 'reward' => 30000],
    3 => ['target' => 500000, 'reward' => 50000],
    4 => ['target' => 1000000, 'reward' => 80000],
    5 => ['target' => 2000000, 'reward' => 120000],
    6 => ['target' => 3500000, 'reward' => 180000],
    7 => ['target' => 5000000, 'reward' => 250000],
    8 => ['target' => 7500000, 'reward' => 350000],
    9 => ['target' => 10000000, 'reward' => 500000],
    10 => ['target' => 15000000, 'reward' => 700000],
    11 => ['target' => 22000000, 'reward' => 900000],
    12 => ['target' => 30000000, 'reward' => 1200000],
    13 => ['target' => 40000000, 'reward' => 1600000],
    14 => ['target' => 55000000, 'reward' => 2100000],
    15 => ['target' => 75000000, 'reward' => 2800000],
    16 => ['target' => 100000000, 'reward' => 3600000],
    17 => ['target' => 130000000, 'reward' => 4500000],
    18 => ['target' => 170000000, 'reward' => 5500000],
    19 => ['target' => 220000000, 'reward' => 7000000],
    20 => ['target' => 300000000, 'reward' => 10000000]
];

// Create necessary tables
$create_family_coin_transactions = "
    CREATE TABLE IF NOT EXISTS family_coin_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        family_id VARCHAR(5) NOT NULL,
        amount DECIMAL(15,2) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_family_id (family_id),
        INDEX idx_sender_id (sender_id),
        INDEX idx_receiver_id (receiver_id),
        INDEX idx_created_at (created_at),
        FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (family_id) REFERENCES families(family_id) ON DELETE CASCADE
    )
";
$conn->query($create_family_coin_transactions);

$create_family_sending_stats = "
    CREATE TABLE IF NOT EXISTS family_sending_stats (
        id INT AUTO_INCREMENT PRIMARY KEY,
        family_id VARCHAR(5) UNIQUE NOT NULL,
        total_sending DECIMAL(15,2) DEFAULT 0.00,
        monthly_sending DECIMAL(15,2) DEFAULT 0.00,
        current_month VARCHAR(7) NOT NULL,
        last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_family_id (family_id),
        INDEX idx_current_month (current_month),
        FOREIGN KEY (family_id) REFERENCES families(family_id) ON DELETE CASCADE
    )
";
$conn->query($create_family_sending_stats);

$create_family_vip_rewards = "
    CREATE TABLE IF NOT EXISTS family_vip_rewards (
        id INT AUTO_INCREMENT PRIMARY KEY,
        family_id VARCHAR(5) NOT NULL,
        vip_level INT NOT NULL,
        reward_amount DECIMAL(15,2) NOT NULL,
        target_reached DECIMAL(15,2) NOT NULL,
        rewarded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at TIMESTAMP NULL,
        INDEX idx_family_id (family_id),
        INDEX idx_vip_level (vip_level),
        FOREIGN KEY (family_id) REFERENCES families(family_id) ON DELETE CASCADE
    )
";
$conn->query($create_family_vip_rewards);

$sender_id = getParam('sender_id');
$receiver_id = getParam('receiver_id');
$amount = getParam('amount');

// Validate parameters
if (empty($sender_id) || empty($receiver_id) || empty($amount)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: sender_id, receiver_id, and amount"
    ]);
    exit;
}

$sender_id = intval($sender_id);
$receiver_id = intval($receiver_id);
$amount = floatval($amount);

if ($amount <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Amount must be greater than 0"
    ]);
    exit;
}

if ($sender_id === $receiver_id) {
    echo json_encode([
        "status" => "error",
        "message" => "Cannot send coins to yourself"
    ]);
    exit;
}

user_feature_block_exit_if($conn, $sender_id, 'wallet');

try {
    $conn->begin_transaction();
    
    // Check if sender is a family member (required)
    $sender_family = $conn->prepare("SELECT family_id FROM family_members WHERE user_id = ?");
    $sender_family->bind_param("i", $sender_id);
    $sender_family->execute();
    $sender_result = $sender_family->get_result();
    
    if ($sender_result->num_rows === 0) {
        throw new Exception("Sender must be a member of a family to send coins");
    }
    $sender_family_data = $sender_result->fetch_assoc();
    $family_id = $sender_family_data['family_id'];
    $sender_family->close();
    
    // Receiver does NOT need to be a family member - can be anyone
    
    // Check sender balance
    $sender_coins = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
    $sender_coins->bind_param("i", $sender_id);
    $sender_coins->execute();
    $sender_coins_result = $sender_coins->get_result();
    
    if ($sender_coins_result->num_rows === 0) {
        // Create coins account
        $create_sender = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)");
        $create_sender->bind_param("i", $sender_id);
        $create_sender->execute();
        $sender_balance = 0.00;
    } else {
        $sender_balance_data = $sender_coins_result->fetch_assoc();
        $sender_balance = floatval($sender_balance_data['gold_coins']);
    }
    $sender_coins->close();
    
    if ($sender_balance < $amount) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient balance. Required: {$amount}, Available: {$sender_balance}"
        ]);
        exit;
    }
    
    // Deduct from sender
    $deduct_sender = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins - ?, updated_at = NOW() WHERE user_id = ?");
    $deduct_sender->bind_param("di", $amount, $sender_id);
    $deduct_sender->execute();
    $deduct_sender->close();
    
    // Add to receiver
    $receiver_coins = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
    $receiver_coins->bind_param("i", $receiver_id);
    $receiver_coins->execute();
    $receiver_coins_result = $receiver_coins->get_result();
    
    if ($receiver_coins_result->num_rows === 0) {
        $create_receiver = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)");
        $create_receiver->bind_param("i", $receiver_id);
        $create_receiver->execute();
    }
    $receiver_coins->close();
    
    $add_receiver = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?");
    $add_receiver->bind_param("di", $amount, $receiver_id);
    $add_receiver->execute();
    $add_receiver->close();
    
    // Record transaction
    $record_transaction = $conn->prepare("INSERT INTO family_coin_transactions (sender_id, receiver_id, family_id, amount) VALUES (?, ?, ?, ?)");
    $record_transaction->bind_param("iisd", $sender_id, $receiver_id, $family_id, $amount);
    $record_transaction->execute();
    $transaction_id = $record_transaction->insert_id;
    $record_transaction->close();
    
    // Update family sending stats
    $current_month = date('Y-m');
    
    // Check if stats exist and if month changed
    $check_stats = $conn->prepare("SELECT current_month, monthly_sending FROM family_sending_stats WHERE family_id = ?");
    $check_stats->bind_param("s", $family_id);
    $check_stats->execute();
    $stats_check_result = $check_stats->get_result();
    
    if ($stats_check_result->num_rows > 0) {
        $existing_stats = $stats_check_result->fetch_assoc();
        $existing_month = $existing_stats['current_month'];
        
        if ($existing_month !== $current_month) {
            // Month changed, reset monthly_sending
            $update_stats = $conn->prepare("
                UPDATE family_sending_stats 
                SET total_sending = total_sending + ?,
                    monthly_sending = ?,
                    current_month = ?,
                    last_updated = NOW()
                WHERE family_id = ?
            ");
            $update_stats->bind_param("ddss", $amount, $amount, $current_month, $family_id);
        } else {
            // Same month, add to existing
            $update_stats = $conn->prepare("
                UPDATE family_sending_stats 
                SET total_sending = total_sending + ?,
                    monthly_sending = monthly_sending + ?,
                    last_updated = NOW()
                WHERE family_id = ?
            ");
            $update_stats->bind_param("dds", $amount, $amount, $family_id);
        }
    } else {
        // New entry
        $update_stats = $conn->prepare("
            INSERT INTO family_sending_stats (family_id, total_sending, monthly_sending, current_month)
            VALUES (?, ?, ?, ?)
        ");
        $update_stats->bind_param("sdds", $family_id, $amount, $amount, $current_month);
    }
    
    $check_stats->close();
    $update_stats->execute();
    $update_stats->close();
    
    // Get updated family stats
    $get_stats = $conn->prepare("SELECT total_sending, monthly_sending FROM family_sending_stats WHERE family_id = ?");
    $get_stats->bind_param("s", $family_id);
    $get_stats->execute();
    $stats_result = $get_stats->get_result();
    $stats = $stats_result->fetch_assoc();
    $new_total_sending = floatval($stats['total_sending']);
    $new_monthly_sending = floatval($stats['monthly_sending']);
    $get_stats->close();
    
    // Get current family level
    $get_family = $conn->prepare("SELECT level FROM families WHERE family_id = ?");
    $get_family->bind_param("s", $family_id);
    $get_family->execute();
    $family_result = $get_family->get_result();
    $family_data = $family_result->fetch_assoc();
    $current_level = intval($family_data['level']);
    $get_family->close();
    
    // Check for VIP level upgrades and give rewards
    $level_up_rewards = [];
    $new_level = $current_level;
    
    for ($level = $current_level + 1; $level <= 20; $level++) {
        if (isset($vip_levels[$level]) && $new_total_sending >= $vip_levels[$level]['target']) {
            $new_level = $level;
            $reward_amount = $vip_levels[$level]['reward'];
            
            // Check if reward already given for this level
            $check_reward = $conn->prepare("SELECT id FROM family_vip_rewards WHERE family_id = ? AND vip_level = ?");
            $check_reward->bind_param("si", $family_id, $level);
            $check_reward->execute();
            $reward_exists = $check_reward->get_result()->num_rows > 0;
            $check_reward->close();
            
            if (!$reward_exists) {
                // Give reward to leader
                $get_leader = $conn->prepare("SELECT leader_id FROM families WHERE family_id = ?");
                $get_leader->bind_param("s", $family_id);
                $get_leader->execute();
                $leader_result = $get_leader->get_result();
                $leader_data = $leader_result->fetch_assoc();
                $leader_id = $leader_data['leader_id'];
                $get_leader->close();
                
                // Add reward to leader
                $leader_coins = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
                $leader_coins->bind_param("i", $leader_id);
                $leader_coins->execute();
                $leader_coins_result = $leader_coins->get_result();
                
                if ($leader_coins_result->num_rows === 0) {
                    $create_leader = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)");
                    $create_leader->bind_param("i", $leader_id);
                    $create_leader->execute();
                }
                $leader_coins->close();
                
                $add_leader_reward = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?");
                $add_leader_reward->bind_param("di", $reward_amount, $leader_id);
                $add_leader_reward->execute();
                $add_leader_reward->close();
                
                // Record VIP reward
                $expires_at = date('Y-m-d H:i:s', strtotime('+7 days'));
                $record_reward = $conn->prepare("INSERT INTO family_vip_rewards (family_id, vip_level, reward_amount, target_reached, expires_at) VALUES (?, ?, ?, ?, ?)");
                $record_reward->bind_param("sidds", $family_id, $level, $reward_amount, $new_total_sending, $expires_at);
                $record_reward->execute();
                $record_reward->close();
                
                $level_up_rewards[] = [
                    "level" => $level,
                    "reward" => $reward_amount,
                    "target" => $vip_levels[$level]['target']
                ];
            }
        } else {
            break; // No more levels to check
        }
    }
    
    // Update family level if it increased
    if ($new_level > $current_level) {
        $update_level = $conn->prepare("UPDATE families SET level = ? WHERE family_id = ?");
        $update_level->bind_param("is", $new_level, $family_id);
        $update_level->execute();
        $update_level->close();
    }
    
    $conn->commit();
    
    // Get updated balances
    $sender_balance_new = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ?");
    $sender_balance_new->bind_param("i", $sender_id);
    $sender_balance_new->execute();
    $sender_balance_result = $sender_balance_new->get_result()->fetch_assoc();
    $sender_balance_new->close();
    
    $receiver_balance_new = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ?");
    $receiver_balance_new->bind_param("i", $receiver_id);
    $receiver_balance_new->execute();
    $receiver_balance_result = $receiver_balance_new->get_result()->fetch_assoc();
    $receiver_balance_new->close();
    
    echo json_encode([
        "status" => "success",
        "message" => "Coins sent successfully",
        "data" => [
            "transaction_id" => $transaction_id,
            "sender_id" => $sender_id,
            "receiver_id" => $receiver_id,
            "amount" => $amount,
            "family_id" => $family_id,
            "sender_balance" => floatval($sender_balance_result['gold_coins']),
            "receiver_balance" => floatval($receiver_balance_result['gold_coins']),
            "family_stats" => [
                "total_sending" => $new_total_sending,
                "monthly_sending" => $new_monthly_sending,
                "current_level" => $new_level,
                "previous_level" => $current_level
            ],
            "level_up_rewards" => $level_up_rewards
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
