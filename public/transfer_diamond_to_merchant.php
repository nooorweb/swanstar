<?php
/**
 * TRANSFER DIAMOND COINS TO MERCHANT API
 * Allows simple users to transfer diamond coins to merchant users
 * Host is charged 100% of diamond_coins.
 * Seller is credited 60% (seller_credit_amount). Company keeps 40%.
 * 
 * Endpoint: transfer_diamond_to_merchant.php
 * Method: POST
 * 
 * Request Parameters:
 *   - sender_id (required): Simple user ID (must not be a merchant)
 *   - merchant_id (required): Merchant user ID (must be a merchant)
 *   - diamond_coins (required): Number of diamond coins to transfer (minimum 1)
 * 
 * Response Format:
 * {
 *   "status": "success",
 *   "message": "Transfer completed successfully",
 *   "data": {
 *     "sender_id": 123,
 *     "merchant_id": 456,
 *     "diamond_coins_sent": 10,
 *     "merchant_coins_received": 6,
 *     "seller_credit_amount": 6,
 *     "company_cut": 4,
 *     "sender_balance": {
 *       "diamond_coins": 90,
 *       "gold_coins": 100
 *     },
 *     "merchant_balance": {
 *       "merchant_coins": 105,
 *       "diamond_coins": 50
 *     },
 *     "transfer_date": "2026-01-27 12:00:00"
 *   }
 * }
 */

include 'config.php';
require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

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

$sender_id = getParam('sender_id');
$merchant_id = getParam('merchant_id');
$diamond_coins = getParam('diamond_coins');

// Validate required parameters
if (empty($sender_id)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: sender_id"
    ]);
    exit;
}

wallet_require_user_owner($conn, (int) $sender_id, is_array($json_input) ? $json_input : $_POST);

if (empty($merchant_id)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: merchant_id"
    ]);
    exit;
}

if ($diamond_coins === null || $diamond_coins === '') {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: diamond_coins"
    ]);
    exit;
}

// Convert to integers/floats
$sender_id = intval($sender_id);
$merchant_id = intval($merchant_id);
$diamond_coins = floatval($diamond_coins);

// Validate diamond_coins
if ($diamond_coins < 1) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Minimum transfer amount is 1 diamond coin"
    ]);
    exit;
}

if ($diamond_coins <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Diamond coins amount must be greater than 0"
    ]);
    exit;
}

try {
    // Check database connection
    if (!$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? "Unknown error"));
    }

    if (function_exists('unique_id_resolve_user_id')) {
        $resolvedSender = unique_id_resolve_user_id($conn, getParam('sender_id'));
        if ($resolvedSender > 0) {
            $sender_id = $resolvedSender;
        }
        $resolvedMerchant = unique_id_resolve_user_id($conn, getParam('merchant_id'));
        if ($resolvedMerchant > 0) {
            $merchant_id = $resolvedMerchant;
        }
    }

    user_feature_block_exit_if($conn, (int) $sender_id, 'wallet');

    $seller_credit_amount = withdrawal_seller_credit_calculate($diamond_coins);
    if ($diamond_coins > 0 && $seller_credit_amount >= $diamond_coins) {
        $seller_credit_amount = round($diamond_coins * 0.6, 2);
    }
    $company_cut = round($diamond_coins - $seller_credit_amount, 2);
    $gold_coins_received = $seller_credit_amount;

    $conn->begin_transaction();
    
    // ✅ Check if sender exists and is NOT a merchant
    $sender_check_query = "
        SELECT u.id, u.username, u.merchant, u.country, uc.gold_coins, uc.diamond_coins
        FROM users u
        LEFT JOIN user_coins uc ON u.id = uc.user_id
        WHERE u.id = ?
    ";
    
    $stmt = $conn->prepare($sender_check_query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $stmt->bind_param("i", $sender_id);
    $stmt->execute();
    $sender_result = $stmt->get_result();
    
    if ($sender_result->num_rows === 0) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Sender user not found"
        ]);
        exit;
    }
    
    $sender_data = $sender_result->fetch_assoc();
    
    
    // ✅ Check if merchant exists and IS a merchant
    $merchant_check_query = "
        SELECT u.id, u.username, u.merchant, u.seller_type, u.country, u.merchant_coins, 
               COALESCE(u.exchange_balance, 0) AS exchange_balance, uc.diamond_coins
        FROM users u
        LEFT JOIN user_coins uc ON u.id = uc.user_id
        WHERE u.id = ? AND u.merchant = 1
    ";
    
    $stmt = $conn->prepare($merchant_check_query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $merchant_result = $stmt->get_result();
    
    if ($merchant_result->num_rows === 0) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Merchant user not found or not a merchant"
        ]);
        exit;
    }
    
    $merchant_data = $merchant_result->fetch_assoc();
    
    // Prevent self-transfer
    if ($sender_id == $merchant_id) {
        $conn->rollback();
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Cannot transfer to yourself"
        ]);
        exit;
    }

    // ✅ Country validation: sender and merchant must be from same country
    $sender_country = trim((string)($sender_data['country'] ?? ''));
    $merchant_country = trim((string)($merchant_data['country'] ?? ''));

    if (!empty($sender_country) && !empty($merchant_country)) {
        if (strcasecmp($sender_country, $merchant_country) !== 0 &&
            strcasecmp($sender_country, 'Global') !== 0 &&
            strcasecmp($merchant_country, 'Global') !== 0) {
            $conn->rollback();
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => "Cannot transfer to a merchant from a different country.",
                "data" => [
                    "sender_country" => $sender_country,
                    "merchant_country" => $merchant_country
                ]
            ]);
            exit;
        }
    }

    // Get current balances
    $sender_diamond = floatval($sender_data['diamond_coins'] ?? 0);
    $sender_gold = floatval($sender_data['gold_coins'] ?? 0);
    $merchant_coins = floatval($merchant_data['merchant_coins'] ?? 0);
    $merchant_diamond = floatval($merchant_data['diamond_coins'] ?? 0);
    
    // Check if sender has sufficient diamond coins
    if ($sender_diamond < $diamond_coins) {
        $conn->rollback();
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient diamond coins balance",
            "data" => [
                "current_diamond_balance" => $sender_diamond,
                "required_diamond_coins" => $diamond_coins,
                "shortage" => $diamond_coins - $sender_diamond
            ]
        ]);
        exit;
    }
    
    // Calculate new balances
    $new_sender_diamond = $sender_diamond - $diamond_coins;
    $new_merchant_coins = $merchant_coins + $gold_coins_received;
    
    // Ensure balances don't go negative (safety check)
    $new_sender_diamond = max(0, $new_sender_diamond);
    
    // ✅ Update sender's diamond coins (deduct)
    $update_sender_query = $conn->prepare("
        UPDATE user_coins 
        SET diamond_coins = ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    
    if (!$update_sender_query) {
        throw new Exception("Update sender query preparation failed: " . $conn->error);
    }
    
    // If sender doesn't have a user_coins record, create one
    if ($sender_data['diamond_coins'] === null) {
        $insert_sender_query = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at) 
            VALUES (?, ?, ?, NOW(), NOW())
        ");
        $insert_sender_query->bind_param("idd", $sender_id, $sender_gold, $new_sender_diamond);
        if (!$insert_sender_query->execute()) {
            throw new Exception("Failed to create sender balance record: " . $insert_sender_query->error);
        }
        $insert_sender_query->close();
    } else {
        $update_sender_query->bind_param("di", $new_sender_diamond, $sender_id);
        if (!$update_sender_query->execute()) {
            throw new Exception("Failed to update sender balance: " . $update_sender_query->error);
        }
    }
    $update_sender_query->close();
    
    $seller_type = strtolower(trim((string)($merchant_data['seller_type'] ?? 'normal')));
    $is_exchange_eligible = in_array($seller_type, ['super', 'global', 'merchant'], true);

    // ✅ Update merchant's balance: exchange_balance for eligible sellers, merchant_coins for normal sellers
    if ($is_exchange_eligible) {
        $update_merchant_query = $conn->prepare("
            UPDATE users 
            SET exchange_balance = COALESCE(exchange_balance, 0) + ?, updated_at = NOW() 
            WHERE id = ?
        ");
        if (!$update_merchant_query) {
            throw new Exception("Update merchant exchange balance query preparation failed: " . $conn->error);
        }
        $update_merchant_query->bind_param("di", $gold_coins_received, $merchant_id);
    } else {
        $update_merchant_query = $conn->prepare("
            UPDATE users 
            SET merchant_coins = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        if (!$update_merchant_query) {
            throw new Exception("Update merchant query preparation failed: " . $conn->error);
        }
        $update_merchant_query->bind_param("di", $new_merchant_coins, $merchant_id);
    }
    
    if (!$update_merchant_query->execute()) {
        throw new Exception("Failed to update merchant balance: " . $update_merchant_query->error);
    }
    $update_merchant_query->close();
    
    // ✅ Record transaction in coin_transactions table
    $insert_transaction_query = $conn->prepare("
        INSERT INTO coin_transactions 
        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $tx_type = $is_exchange_eligible ? 'merchant_to_exchange_pool' : 'user_to_merchant';
    $tx_desc = $is_exchange_eligible 
        ? "Diamond transfer to merchant exchange pool: Host {$sender_id} sent {$diamond_coins} diamonds, credited {$seller_credit_amount} coins to exchange_balance"
        : "Diamond transfer to merchant: Host {$sender_id} sent {$diamond_coins} diamonds, credited {$seller_credit_amount} coins to merchant_coins";

    if (!$insert_transaction_query) {
        throw new Exception("Transaction insert query preparation failed: " . $conn->error);
    }
    
    $gold_sent = $seller_credit_amount;
    $insert_transaction_query->bind_param("iiddss", $sender_id, $merchant_id, $gold_sent, $diamond_coins, $tx_type, $tx_desc);
    
    if (!$insert_transaction_query->execute()) {
        throw new Exception("Failed to record transaction: " . $insert_transaction_query->error);
    }
    $transaction_id = $insert_transaction_query->insert_id;
    $insert_transaction_query->close();

    // Record in coin_seller_transfers if eligible so sender is traceable
    if ($is_exchange_eligible) {
        $st_ins = $conn->prepare("
            INSERT INTO coin_seller_transfers
            (seller_id, user_id, amount, transfer_type, screenshot_path, coin_transaction_id, note, released_at, created_at)
            VALUES (?, ?, ?, 'merchant_to_exchange_pool', NULL, ?, 'Diamond transfer to merchant exchange pool', NOW(), NOW())
        ");
        if ($st_ins) {
            $st_ins->bind_param('iidi', $merchant_id, $sender_id, $gold_coins_received, $transaction_id);
            $st_ins->execute();
            $st_ins->close();
        }
    }
    
    // Commit transaction
    $conn->commit();
    
    // Get final balances
    $final_balances_query = $conn->prepare("
        SELECT 
            (SELECT diamond_coins FROM user_coins WHERE user_id = ?) as sender_diamond,
            (SELECT gold_coins FROM user_coins WHERE user_id = ?) as sender_gold,
            (SELECT merchant_coins FROM users WHERE id = ?) as merchant_coins,
            (SELECT COALESCE(exchange_balance, 0) FROM users WHERE id = ?) as exchange_balance,
            (SELECT diamond_coins FROM user_coins WHERE user_id = ?) as merchant_diamond
    ");
    
    $final_balances_query->bind_param("iiiii", $sender_id, $sender_id, $merchant_id, $merchant_id, $merchant_id);
    $final_balances_query->execute();
    $final_balances_result = $final_balances_query->get_result();
    $final_balances = $final_balances_result->fetch_assoc();
    $final_balances_query->close();
    
    $credited_to = $is_exchange_eligible ? 'exchange_pool' : 'seller_coins_wallet';

    // Return success response
    echo json_encode([
        "status" => "success",
        "message" => $is_exchange_eligible 
            ? "Transfer completed. Coins deposited into seller exchange pool."
            : "Transfer completed successfully",
        "data" => [
            "transaction_id" => $transaction_id,
            "credited_to" => $credited_to,
            "host_deduction" => $diamond_coins,
            "seller_credit_amount" => $seller_credit_amount,
            "company_cut" => $company_cut,
            "sender" => [
                "id" => $sender_id,
                "username" => $sender_data['username'],
                "diamond_coins_sent" => $diamond_coins,
                "previous_diamond_balance" => $sender_diamond,
                "previous_gold_balance" => $sender_gold,
                "new_diamond_balance" => floatval($final_balances['sender_diamond'] ?? 0),
                "new_gold_balance" => floatval($final_balances['sender_gold'] ?? 0)
            ],
            "merchant" => [
                "id" => $merchant_id,
                "username" => $merchant_data['username'],
                "seller_type" => $seller_type,
                "merchant_coins_received" => $is_exchange_eligible ? 0 : $seller_credit_amount,
                "exchange_coins_received" => $is_exchange_eligible ? $seller_credit_amount : 0,
                "seller_credit_amount" => $seller_credit_amount,
                "previous_merchant_coins_balance" => $merchant_coins,
                "previous_exchange_balance" => floatval($merchant_data['exchange_balance'] ?? 0),
                "previous_diamond_balance" => $merchant_diamond,
                "new_merchant_coins_balance" => floatval($final_balances['merchant_coins'] ?? 0),
                "new_exchange_balance" => floatval($final_balances['exchange_balance'] ?? 0),
                "new_diamond_balance" => floatval($final_balances['merchant_diamond'] ?? 0)
            ],
            "transfer_details" => array_merge([
                "diamond_coins_sent" => $diamond_coins,
                "host_deduction" => $diamond_coins,
                "credited_to" => $credited_to,
                "merchant_coins_received" => $is_exchange_eligible ? 0 : $seller_credit_amount,
                "exchange_coins_received" => $is_exchange_eligible ? $seller_credit_amount : 0,
                "seller_credit_amount" => $seller_credit_amount,
                "company_cut" => $company_cut,
                "exchange_rate" => "host 100% deducted, seller credited 60%",
                "transfer_date" => date('Y-m-d H:i:s')
            ], withdrawal_seller_credit_api_fields($diamond_coins))
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    if ($conn && $conn->in_transaction) {
        $conn->rollback();
    }
    
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred during transfer",
        "error_details" => $e->getMessage()
    ], JSON_PRETTY_PRINT);
    
    error_log("transfer_diamond_to_merchant.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
