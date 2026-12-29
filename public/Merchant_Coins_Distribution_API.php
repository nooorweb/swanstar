<?php
/**
 * MERCHANT COINS DISTRIBUTION API - MODIFIED
 * Uses merchant_coins column from users table
 * Endpoint: merchant_coins.php
 * Method: POST
 * Parameters: admin_id, merchant_id, user_id, amount, action_type
 */

include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';
header('Content-Type: application/json');
coin_seller_ensure_schema($conn);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

/**
 * Real admin panel session only — never trust client-supplied admin_id alone.
 */
function merchant_coins_is_admin_session(): bool
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
    if (in_array($role, ['admin', 'subadmin', 'super_admin'], true)) {
        return true;
    }
    return !empty($_SESSION['permissions']) || !empty($_SESSION['admin_id']);
}

// ✅ Input validation
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
$merchant_id = coin_seller_resolve_user_id($conn, $_POST['merchant_id'] ?? 0);
$user_id = coin_seller_resolve_user_id($conn, $_POST['user_id'] ?? 0);
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
$action_type = $_POST['action_type'] ?? ''; // 'admin_to_merchant' or 'merchant_to_user'

function formatCreditAmount($amount) {
    $amount = (float) $amount;
    return fmod($amount, 1.0) === 0.0
        ? number_format($amount, 0, '.', ',')
        : number_format($amount, 2, '.', ',');
}

function sendMerchantCreditMessage($conn, $user_id, $amount, $merchant_id, $merchant_data) {
    $merchant_name = trim((string)($merchant_data['name'] ?? ''));
    if ($merchant_name === '') {
        $merchant_name = trim((string)($merchant_data['username'] ?? ''));
    }
    if ($merchant_name === '') {
        $merchant_name = 'Merchant';
    }

    $result = coin_seller_notify_receiver_credit(
        $conn,
        (int) $user_id,
        (float) $amount,
        $merchant_name,
        (int) $merchant_id,
        date('Y-m-d H:i:s'),
        '',
        0,
        0
    );
    if (empty($result['ok'])) {
        throw new Exception('Message insert failed: ' . ($result['error'] ?? 'unknown'));
    }

    return [
        'message_id' => (int) ($result['message_id'] ?? 0),
        'title' => (string) ($result['title'] ?? 'Account Credited'),
        'content' => (string) ($result['content'] ?? ''),
        'message_type' => (string) ($result['message_type'] ?? 'coin_seller_credit'),
        'fcm' => $result['fcm'] ?? null,
    ];
}

// Validate required fields
if ($admin_id <= 0 || $merchant_id <= 0 || $amount <= 0 || empty($action_type)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: admin_id, merchant_id, amount, action_type"
    ]);
    exit;
}

// Validate action type
if (!in_array($action_type, ['admin_to_merchant', 'admin_refund_merchant', 'merchant_to_user', 'merchant_to_merchant'])) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action_type. Use: admin_to_merchant, admin_refund_merchant, merchant_to_user or merchant_to_merchant"
    ]);
    exit;
}

// For merchant_to_user / merchant_to_merchant, user_id is required
if (in_array($action_type, ['merchant_to_user', 'merchant_to_merchant'], true) && $user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "user_id is required for merchant_to_user / merchant_to_merchant action"
    ]);
    exit;
}

if (in_array($action_type, ['admin_to_merchant', 'admin_refund_merchant'], true) && !merchant_coins_is_admin_session()) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Unauthorized. Admin login required.',
    ]);
    exit;
}

if (in_array($action_type, ['admin_to_merchant', 'admin_refund_merchant'], true)) {
    $admin_id = (int) $_SESSION['user_id'];
}

// TEMP (Aug 2026): Flutter login api_token later — pehle jaisa allow.
// if (in_array($action_type, ['merchant_to_user', 'merchant_to_merchant'], true)) {
//     require_once __DIR__ . '/wallet_auth_helper.php';
//     if (!merchant_coins_is_admin_session()) {
//         wallet_require_user_owner($conn, $merchant_id, $_POST);
//     }
// }

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // Check if merchant exists and is marked as merchant
    $merchant_check = $conn->prepare("SELECT id, username, name, country, merchant, merchant_coins, seller_type, seller_status, seller_whatsapp FROM users WHERE id = ? AND merchant = 1");
    $merchant_check->bind_param("i", $merchant_id);
    $merchant_check->execute();
    $merchant_result = $merchant_check->get_result();
    
    if ($merchant_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Merchant user not found or not authorized as merchant"
        ]);
        exit;
    }
    
    $merchant_data = $merchant_result->fetch_assoc();

    if (!in_array($action_type, ['admin_to_merchant', 'admin_refund_merchant'], true) && !coin_seller_is_active($merchant_data)) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Coin seller is suspended or inactive"
        ]);
        exit;
    }
    
    if ($action_type === 'admin_to_merchant') {
        // ✅ Admin to Merchant transfer
        // Add coins to merchant's merchant_coins column
        
        $update_merchant = $conn->prepare("
            UPDATE users 
            SET merchant_coins = merchant_coins + ?, 
                updated_at = NOW() 
            WHERE id = ?
        ");
        $update_merchant->bind_param("di", $amount, $merchant_id);
        $update_merchant->execute();
        
        // ✅ Record transaction (admin_id as sender, merchant_id as receiver)
        $transaction_stmt = $conn->prepare("
            INSERT INTO coin_transactions 
            (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type) 
            VALUES (?, ?, ?, ?, 'admin_to_merchant')
        ");
        $transaction_stmt->bind_param("iidd", $admin_id, $merchant_id, $amount, $amount);
        $transaction_stmt->execute();
        
        $message = "Coins transferred from admin to merchant successfully";
        
    } elseif ($action_type === 'admin_refund_merchant') {
        // ✅ Admin Refund (Deduct from Merchant)
        if ($merchant_data['merchant_coins'] < $amount) {
            $conn->rollback();
            echo json_encode([
                "status" => "error", 
                "message" => "Merchant has insufficient merchant coins for refund. Available: " . $merchant_data['merchant_coins']
            ]);
            exit;
        }

        $update_merchant = $conn->prepare("
            UPDATE users 
            SET merchant_coins = merchant_coins - ?, 
                updated_at = NOW() 
            WHERE id = ? AND merchant_coins >= ?
        ");
        $update_merchant->bind_param("did", $amount, $merchant_id, $amount);
        $update_merchant->execute();
        
        if ($update_merchant->affected_rows === 0) {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => "Merchant has insufficient merchant coins. Available: " . $merchant_data['merchant_coins']
            ]);
            exit;
        }

        // ✅ Record transaction (merchant_id as sender, admin_id as receiver conceptually, or just label it)
        $transaction_stmt = $conn->prepare("
            INSERT INTO coin_transactions 
            (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type) 
            VALUES (?, ?, ?, ?, 'admin_refund_merchant')
        ");
        // Using admin_id as receiver and merchant_id as sender for refund logically
        $transaction_stmt->bind_param("iidd", $merchant_id, $admin_id, $amount, $amount);
        $transaction_stmt->execute();
        
        $message = "Coins refunded from merchant successfully";

    } else {
        // ✅ Merchant to User transfer
        // Check if merchant has sufficient merchant_coins
        
        if ($merchant_data['merchant_coins'] < $amount) {
            $conn->rollback();
            echo json_encode([
                "status" => "error", 
                "message" => "Merchant has insufficient merchant coins. Available: " . $merchant_data['merchant_coins']
            ]);
            exit;
        }
        
        // Check if user exists
        $user_check = $conn->prepare("SELECT id, country, merchant, seller_type, seller_status FROM users WHERE id = ?");
        $user_check->bind_param("i", $user_id);
        $user_check->execute();
        $user_result = $user_check->get_result();

        if ($user_result->num_rows === 0) {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => "Target user not found"
            ]);
            exit;
        }

        $user_data = $user_result->fetch_assoc();

        // Coin Seller access matrix (normal / super / global)
        $gate = coin_seller_can_give($merchant_data, $user_data);
        if (!$gate['ok']) {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => $gate['message'],
                "data" => [
                    "seller_type" => coin_seller_normalize_type($merchant_data['seller_type'] ?? 'normal'),
                    "merchant_country" => $merchant_data['country'] ?? '',
                    "user_country" => $user_data['country'] ?? '',
                ]
            ]);
            exit;
        }

        // Self-send (any category): always credit own User Wallet.
        // Other sellers: merchant_to_merchant; plain users: merchant_to_user.
        if ($merchant_id === $user_id) {
            $action_type = 'merchant_to_user';
        } elseif ($gate['mode'] === 'seller') {
            $action_type = 'merchant_to_merchant';
        } elseif ($action_type === 'merchant_to_merchant') {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => "Target is not a coin seller"
            ]);
            exit;
        }
        
        // Deduct from merchant's merchant_coins
        $update_merchant = $conn->prepare("
            UPDATE users 
            SET merchant_coins = merchant_coins - ?, 
                updated_at = NOW() 
            WHERE id = ? AND merchant_coins >= ?
        ");
        $update_merchant->bind_param("did", $amount, $merchant_id, $amount);
        $update_merchant->execute();
        if ($update_merchant->affected_rows === 0) {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => "Merchant has insufficient merchant coins. Available: " . $merchant_data['merchant_coins']
            ]);
            exit;
        }

        if ($action_type === 'merchant_to_merchant') {
            $credit_seller = $conn->prepare("
                UPDATE users SET merchant_coins = merchant_coins + ?, updated_at = NOW() WHERE id = ?
            ");
            $credit_seller->bind_param("di", $amount, $user_id);
            $credit_seller->execute();

            $transaction_stmt = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type) 
                VALUES (?, ?, ?, ?, 'merchant_to_merchant')
            ");
            $transaction_stmt->bind_param("iidd", $merchant_id, $user_id, $amount, $amount);
            $transaction_stmt->execute();
            $message = "Coins transferred from seller to seller successfully";
        } else {
            // Add to user's GOLD coins in user_coins table
            $user_coins_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
            $user_coins_stmt->bind_param("i", $user_id);
            $user_coins_stmt->execute();
            $user_coins_result = $user_coins_stmt->get_result();
            
            if ($user_coins_result->num_rows === 0) {
                $create_user = $conn->prepare("
                    INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                    VALUES (?, ?, 0.00)
                ");
                $create_user->bind_param("id", $user_id, $amount);
                $create_user->execute();
            } else {
                $update_user = $conn->prepare("
                    UPDATE user_coins 
                    SET gold_coins = gold_coins + ?, 
                        updated_at = NOW() 
                    WHERE user_id = ?
                ");
                $update_user->bind_param("di", $amount, $user_id);
                $update_user->execute();
            }
            
            $transaction_stmt = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type) 
                VALUES (?, ?, ?, ?, 'merchant_to_user')
            ");
            $transaction_stmt->bind_param("iidd", $merchant_id, $user_id, $amount, $amount);
            $transaction_stmt->execute();
            $message = "Coins transferred from merchant to user successfully (user received GOLD coins)";
        }
    }
    
    $transaction_id = $transaction_stmt->insert_id;
    
    // ✅ Commit transaction
    $conn->commit();

    if ($action_type === 'merchant_to_user') {
        try {
            require_once __DIR__ . '/recharge_legend_helper.php';
            recharge_legend_sync_user($conn, (int) $user_id);
        } catch (Throwable $ignoreLegend) {
            error_log('recharge_legend: ' . $ignoreLegend->getMessage());
        }
    }
    
    $notification_sent = false;
    $notification_message = null;

    // Send notification message only to the credited user.
    if ($action_type === 'merchant_to_user') {
        try {
            $notification_message = sendMerchantCreditMessage($conn, $user_id, $amount, $merchant_id, $merchant_data);
            $notification_sent = true;
        } catch (Exception $msg_error) {
            error_log("Error sending merchant credit message to user: " . $msg_error->getMessage());
        }
    }
    
    // Get updated merchant coin balance
    $updated_merchant = $conn->prepare("SELECT merchant_coins FROM users WHERE id = ?");
    $updated_merchant->bind_param("i", $merchant_id);
    $updated_merchant->execute();
    $updated_result = $updated_merchant->get_result()->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => $message,
        "data" => [
            "transaction_id" => $transaction_id,
            "action_type" => $action_type,
            "admin_id" => $admin_id,
            "merchant_id" => $merchant_id,
            "user_id" => $user_id,
            "amount" => $amount,
            "merchant_new_balance" => $updated_result['merchant_coins'] ?? 0,
            "notification_sent" => $notification_sent,
            "notification" => $notification_message,
            "timestamp" => date("Y-m-d H:i:s")
        ]
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error", 
        "message" => "Transaction failed: " . $e->getMessage()
    ]);
}
?>










