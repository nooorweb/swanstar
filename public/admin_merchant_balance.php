<?php
/**
 * ADMIN MERCHANT BALANCE API
 * Allows admin to manage merchant coin balances (add/deduct/set)
 * Endpoint: admin_merchant_balance.php
 * Method: POST
 * Parameters: admin_id, merchant_id, action, gold_coins, diamond_coins, [reason]
 * 
 */

include 'config.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

wallet_require_admin_session();

// ✅ Input validation
$admin_id = (int) ($_SESSION['user_id'] ?? 0);
$merchant_id = isset($_POST['merchant_id']) ? intval($_POST['merchant_id']) : 0;
$action = $_POST['action'] ?? ''; // 'add', 'deduct', 'update'
$gold_coins = isset($_POST['gold_coins']) ? floatval($_POST['gold_coins']) : 0;
$diamond_coins = isset($_POST['diamond_coins']) ? floatval($_POST['diamond_coins']) : 0;
$reason = $_POST['reason'] ?? '';

// Validate required fields
if ($admin_id <= 0 || $merchant_id <= 0 || empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: merchant_id, action (admin session required)"
    ]);
    exit;
}

// Validate action
if (!in_array($action, ['add', 'deduct', 'update'])) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: add, deduct, update"
    ]);
    exit;
}

// Validate amounts
if ($gold_coins < 0 || $diamond_coins < 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Coin amounts cannot be negative"
    ]);
    exit;
}

if ($gold_coins == 0 && $diamond_coins == 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "At least one coin amount must be greater than 0"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $merchant_id)) {
    deny_admin_country_access();
}

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Check if merchant exists and is active
    $merchant_check = $conn->prepare("SELECT id, merchant FROM users WHERE id = ?");
    $merchant_check->bind_param("i", $merchant_id);
    $merchant_check->execute();
    $merchant_result = $merchant_check->get_result();
    
    if ($merchant_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Merchant not found"
        ]);
        exit;
    }
    
    $merchant_data = $merchant_result->fetch_assoc();
    if (!$merchant_data['merchant']) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "User is not an active merchant"
        ]);
        exit;
    }
    
    // ✅ Get current balance
    $balance_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
    $balance_stmt->bind_param("i", $merchant_id);
    $balance_stmt->execute();
    $balance_result = $balance_stmt->get_result();
    
    $current_gold = 0;
    $current_diamond = 0;
    
    if ($balance_result->num_rows > 0) {
        $balance_data = $balance_result->fetch_assoc();
        $current_gold = floatval($balance_data['gold_coins']);
        $current_diamond = floatval($balance_data['diamond_coins']);
    }
    
    // ✅ Calculate new balances based on action
    $new_gold = $current_gold;
    $new_diamond = $current_diamond;
    
    switch ($action) {
        case 'add':
            $new_gold += $gold_coins;
            $new_diamond += $diamond_coins;
            break;
            
        case 'deduct':
            // Check if sufficient balance exists
            if ($current_gold < $gold_coins || $current_diamond < $diamond_coins) {
                $conn->rollback();
                echo json_encode([
                    "status" => "error", 
                    "message" => "Insufficient balance for deduction"
                ]);
                exit;
            }
            $new_gold -= $gold_coins;
            $new_diamond -= $diamond_coins;
            break;
            
        case 'update':
            $new_gold = $gold_coins;
            $new_diamond = $diamond_coins;
            break;
    }
    
    // Ensure balances don't go negative
    $new_gold = max(0, $new_gold);
    $new_diamond = max(0, $new_diamond);
    
    // ✅ Update or insert balance
    if ($balance_result->num_rows > 0) {
        $update_stmt = $conn->prepare("
            UPDATE user_coins 
            SET gold_coins = ?, diamond_coins = ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
        $update_stmt->bind_param("ddi", $new_gold, $new_diamond, $merchant_id);
    } else {
        $update_stmt = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
            VALUES (?, ?, ?)
        ");
        $update_stmt->bind_param("idd", $merchant_id, $new_gold, $new_diamond);
    }
    
    if ($update_stmt->execute()) {
        // ✅ Record transaction (live schema requires amount + action)
        $amount = abs($gold_coins) + abs($diamond_coins);
        $coin_type = (abs($diamond_coins) > 0 && abs($gold_coins) <= 0) ? 'diamond' : ((abs($gold_coins) > 0 && abs($diamond_coins) > 0) ? 'both' : 'gold');
        @$conn->query("ALTER TABLE admin_coin_transactions MODIFY amount DECIMAL(15,2) NOT NULL DEFAULT 0.00");
        @$conn->query("ALTER TABLE admin_coin_transactions MODIFY action VARCHAR(50) NOT NULL DEFAULT 'adjust'");
        $cols = [];
        $cr = $conn->query('SHOW COLUMNS FROM admin_coin_transactions');
        if ($cr) {
            while ($row = $cr->fetch_assoc()) {
                $cols[$row['Field']] = true;
            }
        }
        if (!isset($cols['operation'])) {
            @$conn->query("ALTER TABLE admin_coin_transactions ADD COLUMN operation VARCHAR(50) NULL");
        }
        if (!isset($cols['gold_coins'])) {
            @$conn->query("ALTER TABLE admin_coin_transactions ADD COLUMN gold_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00");
        }
        if (!isset($cols['diamond_coins'])) {
            @$conn->query("ALTER TABLE admin_coin_transactions ADD COLUMN diamond_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00");
        }
        if (!isset($cols['reason'])) {
            @$conn->query("ALTER TABLE admin_coin_transactions ADD COLUMN reason TEXT NULL");
        }

        $transaction_stmt = $conn->prepare("
            INSERT INTO admin_coin_transactions
                (admin_id, user_id, operation, gold_coins, diamond_coins, reason, coin_type, amount, action, note, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $note = $reason;
        $transaction_stmt->bind_param(
            "iisddssdss",
            $admin_id,
            $merchant_id,
            $action,
            $gold_coins,
            $diamond_coins,
            $reason,
            $coin_type,
            $amount,
            $action,
            $note
        );
        $transaction_stmt->execute();
        
        // ✅ Commit transaction
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Merchant balance updated successfully",
            "data" => [
                "merchant_id" => $merchant_id,
                "action" => $action,
                "changes" => [
                    "gold_coins" => $new_gold - $current_gold,
                    "diamond_coins" => $new_diamond - $current_diamond
                ],
                "old_balance" => [
                    "gold_coins" => $current_gold,
                    "diamond_coins" => $current_diamond
                ],
                "new_balance" => [
                    "gold_coins" => $new_gold,
                    "diamond_coins" => $new_diamond
                ],
                "timestamp" => date("Y-m-d H:i:s")
            ]
        ]);
    } else {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to update merchant balance"
        ]);
    }
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>




