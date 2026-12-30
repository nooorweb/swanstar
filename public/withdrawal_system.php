<?php
/**
 * COMPLETE WITHDRAWAL SYSTEM - NEW FLOW
 * User requests withdrawal → Admin approves/rejects with proof/reason
 * @author Saad Developer
 */


include 'config.php';
require_once __DIR__ . '/crypto_wallet_validator_helper.php';
require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/withdrawal_coin_seller_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/assistant_helper.php';
if (function_exists('withdrawal_cs_ensure_schema')) {
    withdrawal_cs_ensure_schema($conn);
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Enable error reporting for debugging
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// Create connection
// try {
//     $conn = new mysqli($host, $username, $password, $dbname);
    
//     if ($conn->connect_error) {
//         throw new Exception("Connection failed: " . $conn->connect_error);
//     }
// } catch (Exception $e) {
//     echo json_encode(["status" => "error", "message" => "Database connection failed"]);
//     exit();
// }

// Flutter may send JSON body (and also form POST). Merge JSON without touching sockets.
$rawInput = file_get_contents('php://input');
if ($rawInput !== false && trim($rawInput) !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        foreach ($decoded as $k => $v) {
            if (!isset($_POST[$k])) {
                $_POST[$k] = $v;
            }
            if (!isset($_GET[$k])) {
                $_GET[$k] = $v;
            }
        }
    }
}

function withdrawal_resolve_user_id($conn, $ref): int
{
    if ((empty($ref) || $ref === '0') && !empty($_POST['unique_user_id'])) {
        $ref = $_POST['unique_user_id'];
    }
    if ((empty($ref) || $ref === '0') && !empty($_GET['unique_user_id'])) {
        $ref = $_GET['unique_user_id'];
    }
    $raw = trim((string) $ref);
    if ($raw === '') {
        return 0;
    }

    // Prefer live unique_user_id or username so vanity ID maps to the owner
    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? OR username = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['id'];
        }
    }

    if (function_exists('unique_id_resolve_user_id')) {
        return unique_id_resolve_user_id($conn, $raw);
    }
    return ctype_digit($raw) ? (int) $raw : 0;
}

// Get request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Log all requests for debugging
file_put_contents('withdrawal_debug.log', date('Y-m-d H:i:s') . " - Method: $method, Action: $action, Data: " . json_encode($_POST) . "\n", FILE_APPEND);

/**
 * Flutter expects numeric JSON ints/nulls, not "123" strings from mysqli.
 */
function normalize_withdrawal_row(array $row): array
{
    // Flutter WithdrawHistory casts these as int? — never leave them as numeric strings.
    $intFields = [
        'id', 'user_id', 'payment_method_id', 'bank_id', 'admin_id', 'merchant_id',
        'processed_by', 'approved_by', 'rejected_by', 'unique_user_id', 'request_id',
        'processed_by_admin_id', 'reseller_id', 'notify_coin_seller', 'notify_company_admin',
        'proof_required', 'proof_remaining_seconds', 'diamonds_locked', 'coins_locked',
        'withdraw_suspended'
    ];
    foreach ($intFields as $field) {
        if (!array_key_exists($field, $row)) {
            continue;
        }
        if ($row[$field] === null || $row[$field] === '') {
            $row[$field] = null;
            continue;
        }
        if (is_numeric($row[$field])) {
            $row[$field] = (int) $row[$field];
        }
    }

    foreach ([
        'amount', 'diamond_coins', 'diamond_amount', 'coins',
        'gross_amount_usd', 'net_amount_usd', 'payout_to_user_usd',
        'company_fee_usd', 'fee_amount_usd', 'fee_percent',
        'payout_to_company_usd', 'min_amount_usd'
    ] as $field) {
        if (!array_key_exists($field, $row) || $row[$field] === null || $row[$field] === '') {
            continue;
        }
        if (is_numeric($row[$field])) {
            $num = (float) $row[$field];
            // Prefer int when whole number for coin counts
            if (in_array($field, ['amount', 'diamond_coins', 'diamond_amount', 'coins'], true)) {
                $row[$field] = (floor($num) == $num) ? (int) $num : $num;
            } else {
                $row[$field] = round($num, 2);
            }
        }
    }

    if (isset($row['amount']) && is_numeric($row['amount']) && (float) $row['amount'] > 0) {
        $amt = (float) $row['amount'];
        $row['expected_seller_credit'] = withdrawal_seller_credit_calculate($amt);
        $brand = withdrawal_detect_app_brand($GLOBALS['conn'] ?? null);
        $row['seller_credit_brand'] = $brand;
        $row['seller_credit_rate'] = ($brand === 'oniza')
            ? round(96000 / 180000, 6)
            : (withdrawal_configured_seller_percent() / 100.0);
        // Flutter: use seller_credit_amount (not amount) for seller wallet credit on approve
        $row['seller_credit_amount'] = $row['expected_seller_credit'];
    }

    // Keep account / text fields as strings so JSON_NUMERIC_CHECK does not turn
    // phone numbers like "03001234567" into ints (breaks Flutter String fields).
    foreach ([
        'user_account', 'account_number', 'account_holder_name', 'bank_name',
        'payment_method_name', 'payment_month', 'payment_method', 'payment_proof_path',
        'admin_notes', 'merchant_notes', 'merchant_txn_id', 'rejection_reason',
        'status', 'user_name', 'username', 'email', 'created_at', 'processed_at',
        'merchant_processed_at', 'bank_logo', 'bank_country', 'method_account',
        'expires_at', 'payout_method_name', 'payout_country', 'merchant_name',
        'reject_reason', 'bill_number', 'payee_name', 'request_type', 'status_label',
        'network', 'crypto_network', 'wallet_address', 'payment_method_detail',
        'tx_hash', 'currency', 'asset',
        'proof_status', 'payment_proof_url', 'proof_expires_at', 'proof_uploaded_at',
        'confirmed_at', 'seller_status'
    ] as $field) {
        if (!array_key_exists($field, $row) || $row[$field] === null) {
            continue;
        }
        $row[$field] = (string) $row[$field];
    }

    if (function_exists('withdrawal_cs_enrich_row')) {
        $row = withdrawal_cs_enrich_row($row);
        if (isset($row['remaining_seconds'])) {
            $row['remaining_seconds'] = (int) $row['remaining_seconds'];
        }
    }

    return $row;
}

/**
 * Encode withdrawal payloads for Flutter: ints stay ints, account strings stay strings.
 * Avoid bare JSON_NUMERIC_CHECK (it corrupts leading-zero account numbers).
 */
function encode_withdrawal_json(array $payload): string
{
    if (ob_get_length()) {
        ob_clean();
    }
    return json_encode($payload);
}

function normalize_withdrawal_rows(array $rows): array
{
    return array_map('normalize_withdrawal_row', $rows);
}

try {
    switch ($action) {
        // User APIs
        case 'request_withdrawal':
        case 'request_withdrawal_v2':
            requestWithdrawalV2($conn);
            break;
        case 'get_user_withdrawals':
            getUserWithdrawals($conn);
            break;
        case 'get_user_balance':
            getUserBalance($conn);
            break;
        case 'get_withdrawal_settings':
            getWithdrawalSettings($conn);
            break;
            
        // Admin APIs
        case 'get_pending_withdrawals':
            getPendingWithdrawals($conn);
            break;
        case 'get_all_withdrawals':
            getAllWithdrawals($conn);
            break;
        case 'accept_withdrawal':
            acceptWithdrawal($conn);
            break;
        case 'reject_withdrawal':
            rejectWithdrawal($conn);
            break;
            
        // Payment Methods APIs
        case 'get_payment_methods':
            getPaymentMethods($conn);
            break;
        case 'add_payment_method':
            addPaymentMethod($conn);
            break;
        case 'delete_payment_method':
            deletePaymentMethod($conn);
            break;
            
        // Statistics
        case 'get_withdrawal_stats':
            getWithdrawalStats($conn);
            break;

        // Bank Management APIs
        case 'get_banks':
            getBanks($conn);
            break;
        case 'add_bank':
            addBank($conn);
            break;
        case 'update_bank':
            updateBank($conn);
            break;
        case 'delete_bank':
            deleteBank($conn);
            break;
        case 'request_withdrawal_v2':
            requestWithdrawalV2($conn);
            break;
        case 'request_coin_seller_withdrawal':
            requestCoinSellerWithdrawal($conn);
            break;
        case 'get_withdrawal_detail':
            getWithdrawalDetail($conn);
            break;
        case 'get_all_withdrawal_requests':
            getAllWithdrawalRequests($conn);
            break;
        case 'update_withdrawal_status':
            updateWithdrawalStatus($conn);
            break;

        // Merchant APIs
        case 'merchant_get_withdrawals':
            merchantGetWithdrawals($conn);
            break;
        case 'merchant_update_withdrawal':
            merchantUpdateWithdrawal($conn);
            break;
        case 'upload_withdrawal_payment_proof':
            uploadWithdrawalPaymentProof($conn);
            break;

        default:
            echo json_encode(["status" => "error", "message" => "Invalid action"]);
    }
} catch (Exception $e) {
    error_log("Withdrawal System Error: " . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "System error: " . $e->getMessage()]);
}

/**
 * ✅ USER: Request withdrawal (user doesn't enter amount - uses full balance)
 */
// function requestWithdrawal($conn) {
//     consoleLog("Processing withdrawal request - NEW FLOW");
    
//     $user_id = intval($_POST['user_id'] ?? 0);
//     $payment_method_id = intval($_POST['payment_method_id'] ?? 0);
//     $user_account = trim($_POST['user_account'] ?? '');
    
//     // ✅ Validation
//     if ($user_id <= 0 || $payment_method_id <= 0 || empty($user_account)) {
//         consoleLog("Validation failed: user_id=$user_id, method_id=$payment_method_id, account=$user_account");
//         echo json_encode(["status" => "error", "message" => "All fields are required"]);
//         return;
//     }
    
//     // ✅ Get user balance (diamond coins)
//     $user_stmt = $conn->prepare("
//         SELECT u.id, u.name, u.username, uc.diamond_coins 
//         FROM users u 
//         LEFT JOIN user_coins uc ON u.id = uc.user_id 
//         WHERE u.id = ?
//     ");
//     $user_stmt->bind_param("i", $user_id);
//     $user_stmt->execute();
//     $user_result = $user_stmt->get_result();
    
//     if ($user_result->num_rows === 0) {
//         consoleLog("User not found: $user_id");
//         echo json_encode(["status" => "error", "message" => "User not found"]);
//         return;
//     }
    
//     $user_data = $user_result->fetch_assoc();
//     $available_coins = floatval($user_data['diamond_coins'] ?? 0);
    
//     // ✅ Check if user has balance
//     if ($available_coins <= 0) {
//         consoleLog("No balance available: Available=$available_coins");
//         echo json_encode(["status" => "error", "message" => "No diamond coins available for withdrawal"]);
//         return;
//     }
    
//     // ✅ Check payment method exists
//     $method_stmt = $conn->prepare("SELECT id, name FROM payment_methods WHERE id = ? AND is_active = 1");
//     $method_stmt->bind_param("i", $payment_method_id);
//     $method_stmt->execute();
//     $method_result = $method_stmt->get_result();
    
//     if ($method_result->num_rows === 0) {
//         consoleLog("Payment method not found: $payment_method_id");
//         echo json_encode(["status" => "error", "message" => "Invalid payment method"]);
//         return;
//     }
    
//     $payment_method = $method_result->fetch_assoc();
    
//     // ✅ Start transaction
//     $conn->begin_transaction();
    
//     try {
//         // ✅ Insert withdrawal request with FULL BALANCE
//         $insert_stmt = $conn->prepare("
//             INSERT INTO withdrawal_requests (user_id, amount, payment_method_id, user_account, status, created_at) 
//             VALUES (?, ?, ?, ?, 'pending', NOW())
//         ");
//         $insert_stmt->bind_param("idis", $user_id, $available_coins, $payment_method_id, $user_account);
        
//         if (!$insert_stmt->execute()) {
//             throw new Exception("Failed to create withdrawal request");
//         }
        
//         $withdrawal_id = $insert_stmt->insert_id;
        
//         // ✅ Reserve coins (deduct from available balance)
//         $update_stmt = $conn->prepare("
//             UPDATE user_coins 
//             SET diamond_coins = 0, updated_at = NOW() 
//             WHERE user_id = ?
//         ");
//         $update_stmt->bind_param("i", $user_id);
        
//         if (!$update_stmt->execute()) {
//             throw new Exception("Failed to reserve coins");
//         }
        
//         // ✅ Commit transaction
//         $conn->commit();
        
//         consoleLog("Withdrawal request created successfully: ID=$withdrawal_id, Amount=$available_coins");
        
//         echo json_encode([
//             "status" => "success",
//             "message" => "Withdrawal request submitted successfully",
//             "data" => [
//                 "withdrawal_id" => $withdrawal_id,
//                 "amount" => $available_coins,
//                 "payment_method" => $payment_method['name'],
//                 "user_account" => $user_account,
//                 "remaining_coins" => 0
//             ]
//         ]);
        
//     } catch (Exception $e) {
//         $conn->rollback();
//         consoleLog("Transaction failed: " . $e->getMessage());
//         echo json_encode(["status" => "error", "message" => "Withdrawal failed: " . $e->getMessage()]);
//     }
// }
function requestWithdrawal($conn) {
    consoleLog("Processing withdrawal request - NEW FLOW");
    
    $user_id = withdrawal_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    $payment_method_id = intval($_POST['payment_method_id'] ?? 0);
    $user_account = trim($_POST['user_account'] ?? '');
    $requested_amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0.0;
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
        return;
    }

    user_feature_block_exit_if($conn, $user_id, 'withdraw');
    withdrawal_exit_if_seller_locked($conn, $user_id);

    $channelDeny = withdrawal_channel_deny('official', $conn);
    if ($channelDeny !== null) {
        echo json_encode([
            "status" => "error",
            "message" => $channelDeny['message'],
            "code" => $channelDeny['code'] ?? 'official_withdraw_disabled',
            "data" => $channelDeny['data'] ?? null,
        ]);
        return;
    }
    
    // ✅ Get user balance
    $user_stmt = $conn->prepare("
        SELECT u.id, u.name, u.username, uc.diamond_coins 
        FROM users u 
        LEFT JOIN user_coins uc ON u.id = uc.user_id 
        WHERE u.id = ?
    ");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    
    if ($user_result->num_rows === 0) {
        consoleLog("User not found: $user_id");
        echo json_encode(["status" => "error", "message" => "User not found"]);
        return;
    }
    
    $user_data = $user_result->fetch_assoc();
    $available_coins = floatval($user_data['diamond_coins'] ?? 0);
    $withdraw_amount = ($requested_amount > 0) ? $requested_amount : $available_coins;

    // ✅ Check balance
    if ($available_coins <= 0) {
        consoleLog("No balance available: Available=$available_coins");
        echo json_encode(["status" => "error", "message" => "No diamond coins available for withdrawal"]);
        return;
    }

    if ($withdraw_amount > $available_coins) {
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient diamond coins. Available: $available_coins",
            "data" => ["available" => $available_coins, "requested" => $withdraw_amount],
        ]);
        return;
    }

    $minCheck = withdrawal_validate_minimum($withdraw_amount);
    if (!$minCheck['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $minCheck['message'],
            "code" => $minCheck['code'] ?? 'withdrawal_below_minimum',
            "data" => [
                "minimum_amount" => $minCheck['min'] ?? 0,
                "your_balance" => $available_coins,
                "requested_amount" => $withdraw_amount,
                "brand" => $minCheck['brand'] ?? withdrawal_detect_app_brand(),
            ],
        ]);
        return;
    }
    
    $payment_method = ['name' => ''];
    if ($payment_method_id > 0) {
        $method_stmt = $conn->prepare("SELECT id, name FROM payment_methods WHERE id = ? AND is_active = 1");
        $method_stmt->bind_param("i", $payment_method_id);
        $method_stmt->execute();
        $method_result = $method_stmt->get_result();
        if ($method_result->num_rows === 0) {
            $payment_method_id = 0;
        } else {
            $payment_method = $method_result->fetch_assoc();
        }
        $method_stmt->close();
    }
    
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Insert withdrawal request
        $insert_stmt = $conn->prepare("
            INSERT INTO withdrawal_requests (user_id, amount, payment_method_id, user_account, status, created_at) 
            VALUES (?, ?, NULLIF(?, 0), ?, 'pending', NOW())
        ");
        $insert_stmt->bind_param("idis", $user_id, $withdraw_amount, $payment_method_id, $user_account);
        
        if (!$insert_stmt->execute()) {
            throw new Exception("Failed to create withdrawal request");
        }
        
        $withdrawal_id = $insert_stmt->insert_id;
        
        // Reserve coins
        $update_stmt = $conn->prepare("
            UPDATE user_coins 
            SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
        $update_stmt->bind_param("di", $withdraw_amount, $user_id);
        
        if (!$update_stmt->execute()) {
            throw new Exception("Failed to reserve coins");
        }
        
        $conn->commit();
        
        consoleLog("Withdrawal request created successfully: ID=$withdrawal_id, Amount=$withdraw_amount");
        
        echo json_encode([
            "status" => "success",
            "message" => "Withdrawal request submitted successfully",
            "data" => array_merge([
                "withdrawal_id" => $withdrawal_id,
                "amount" => $withdraw_amount,
                "payment_method" => $payment_method['name'],
                "user_account" => $user_account,
                "remaining_coins" => max(0, $available_coins - $withdraw_amount),
                "minimum_amount" => withdrawal_minimum_amount(),
            ], withdrawal_seller_credit_api_fields($withdraw_amount)),
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        consoleLog("Transaction failed: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Withdrawal failed: " . $e->getMessage()]);
    }
}

/**
 * ✅ USER: Get user's withdrawal history
 */
function getUserWithdrawals($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_GET['user_id'] ?? ($_POST['user_id'] ?? ''));
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User ID required"]);
        return;
    }

    withdrawal_cs_expire_due($conn, 30);
    
    $stmt = $conn->prepare("
        SELECT wr.*, COALESCE(NULLIF(wr.payout_method_name, ''), b.name, pm.name) as payment_method_name, b.name as bank_name, b.logo as bank_logo,
               b.country as bank_country, m.name as merchant_name, m.username as merchant_username,
               m.id as merchant_user_id
        FROM withdrawal_requests wr
        LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
        LEFT JOIN banks b ON wr.bank_id = b.id
        LEFT JOIN users m ON wr.merchant_id = m.id
        WHERE wr.user_id = ?
        ORDER BY wr.created_at DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $withdrawals = [];
    while ($row = $result->fetch_assoc()) {
        $withdrawals[] = normalize_withdrawal_row($row);
    }
    
    echo encode_withdrawal_json([
        "status" => "success",
        "data" => $withdrawals
    ]);
    $stmt->close();
}

/**
 * ✅ USER: Get user balance
 */
function getUserBalance($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_GET['user_id'] ?? ($_POST['user_id'] ?? ''));
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User ID required"]);
        return;
    }

    withdrawal_cs_expire_due($conn, 20);

    $stmt = $conn->prepare("
        SELECT u.name, u.username, COALESCE(uc.diamond_coins, 0) AS diamond_coins
        FROM users u
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE u.id = ?
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        return;
    }
    
    $user_data = $result->fetch_assoc();
    $diamond = floatval($user_data['diamond_coins'] ?? 0);
    $balance = withdrawal_cs_balance_fields($conn, $user_id, $diamond);
    
    echo json_encode([
        "status" => "success",
        "data" => array_merge($balance, [
            "user_name" => $user_data['name'],
            "username" => $user_data['username'],
        ])
    ]);
}

function getWithdrawalSettings($conn) {
    $percent = withdrawal_configured_seller_percent($conn);
    $officialOn = withdrawal_official_enabled($conn);
    $sellerOn = withdrawal_coin_seller_enabled($conn);
    echo json_encode([
        "status" => "success",
        "data" => [
            "minimum_amount" => withdrawal_minimum_amount(),
            "agent_minimum_amount" => withdrawal_agent_minimum_amount(),
            "seller_percent" => $percent,
            "seller_credit_rate" => $percent / 100.0,
            "bank_details_required" => true,
            "official_enabled" => $officialOn,
            "coin_seller_enabled" => $sellerOn,
            "official_withdraw_enabled" => $officialOn,
            "coins_seller_withdraw_enabled" => $sellerOn,
            "examples" => [
                ["amount" => 100000, "seller_credit_amount" => withdrawal_seller_credit_calculate(100000)],
                ["amount" => 200000, "seller_credit_amount" => withdrawal_seller_credit_calculate(200000)],
                ["amount" => 1000000, "seller_credit_amount" => withdrawal_seller_credit_calculate(1000000)],
            ],
        ],
    ]);
}

/**
 * ✅ ADMIN: Get pending withdrawal requests
 */
function getPendingWithdrawals($conn) {
    $stmt = $conn->prepare("
        SELECT wr.*, 
               u.name as user_name, 
               u.username, 
               u.unique_user_id,
               COALESCE(NULLIF(wr.payout_method_name, ''), pm.name) as payment_method_name,
               pm.account_number as method_account
        FROM withdrawal_requests wr
        JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
        LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
        WHERE wr.status = 'pending'
        ORDER BY wr.created_at DESC
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    
    $withdrawals = [];
    while ($row = $result->fetch_assoc()) {
        $withdrawals[] = normalize_withdrawal_row($row);
    }
    
    echo encode_withdrawal_json(["status" => "success", "data" => $withdrawals]);
}

/**
 * ✅ ADMIN: Get all withdrawals
 */
function getAllWithdrawals($conn) {
    $status_filter = $_GET['status'] ?? '';
    
    $query = "
        SELECT wr.*, 
               u.name as user_name, 
               u.username, 
               u.unique_user_id,
               COALESCE(NULLIF(wr.payout_method_name, ''), pm.name) as payment_method_name,
               pm.account_number as method_account
        FROM withdrawal_requests wr
        JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
        LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
    ";
    
    $params = [];
    $types = "";
    
    if (!empty($status_filter)) {
        $query .= " WHERE wr.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }
    
    $query .= " ORDER BY wr.created_at DESC";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $withdrawals = [];
    while ($row = $result->fetch_assoc()) {
        $withdrawals[] = normalize_withdrawal_row($row);
    }
    
    echo encode_withdrawal_json(["status" => "success", "data" => $withdrawals]);
}

/**
 * ✅ ADMIN: Accept withdrawal with proof
 */
function acceptWithdrawal($conn) {
    consoleLog("Admin accepting withdrawal");
    include_once __DIR__ . '/coin_seller_helpers.php';
    
    $withdrawal_id = intval($_POST['withdrawal_id'] ?? 0);
    $admin_id = intval($_POST['admin_id'] ?? 1);
    $admin_notes = trim($_POST['admin_notes'] ?? '');
    $merchant_id = intval($_POST['merchant_id'] ?? 0);
    
    if ($withdrawal_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid withdrawal ID"]);
        return;
    }
    
    // ✅ Handle file upload for payment proof (REQUIRED for acceptance)
    $payment_proof_path = '';
    if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/payment_proofs/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_extension = pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION);
        $filename = 'proof_' . $withdrawal_id . '_' . time() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($_FILES['payment_proof']['tmp_name'], $target_path)) {
            $payment_proof_path = $target_path;
        } else {
            consoleLog("Failed to upload payment proof");
            echo json_encode(["status" => "error", "message" => "Failed to upload payment proof"]);
            return;
        }
    } else {
        echo json_encode(["status" => "error", "message" => "Payment proof is required for acceptance"]);
        return;
    }
    
    // ✅ Get withdrawal details
    $withdrawal_stmt = $conn->prepare("
        SELECT wr.*, u.name as user_name, u.id as user_id 
        FROM withdrawal_requests wr 
        JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id 
        WHERE wr.id = ?
    ");
    $withdrawal_stmt->bind_param("i", $withdrawal_id);
    $withdrawal_stmt->execute();
    $withdrawal_result = $withdrawal_stmt->get_result();
    
    if ($withdrawal_result->num_rows === 0) {
        consoleLog("Withdrawal not found: $withdrawal_id");
        echo json_encode(["status" => "error", "message" => "Withdrawal request not found"]);
        return;
    }
    
    $withdrawal_data = $withdrawal_result->fetch_assoc();

    if (($withdrawal_data['status'] ?? '') !== 'pending') {
        echo json_encode(["status" => "error", "message" => "Request already processed"]);
        return;
    }

    $withdrawal_amount = (float) ($withdrawal_data['amount'] ?? 0);
    $host_user_id = (int) ($withdrawal_data['user_id'] ?? 0);
    $seller_credit = null;

    $conn->begin_transaction();
    try {
        $update_stmt = $conn->prepare("
            UPDATE withdrawal_requests 
            SET status = 'approved', 
                admin_notes = ?, 
                payment_proof_path = ?, 
                processed_by = ?, 
                processed_at = NOW(),
                merchant_id = CASE WHEN ? > 0 THEN ? ELSE merchant_id END,
                merchant_processed_at = CASE WHEN ? > 0 THEN NOW() ELSE merchant_processed_at END
            WHERE id = ? AND status = 'pending'
        ");
        $update_stmt->bind_param(
            "ssiiiii",
            $admin_notes,
            $payment_proof_path,
            $admin_id,
            $merchant_id,
            $merchant_id,
            $merchant_id,
            $withdrawal_id
        );
        if (!$update_stmt->execute() || $update_stmt->affected_rows <= 0) {
            $update_stmt->close();
            throw new Exception('Failed to approve withdrawal');
        }
        $update_stmt->close();

        withdrawal_deduct_user_balance_on_approve($conn, $host_user_id, $withdrawal_amount);

        $withdrawal_data['resolved_user_id'] = $host_user_id;
        $resolvedSellerId = withdrawal_resolve_seller_id($conn, $withdrawal_data, $merchant_id);
        if ($resolvedSellerId > 0) {
            coin_seller_ensure_schema($conn);
            $seller = coin_seller_fetch($conn, $resolvedSellerId);
            if ($seller && coin_seller_is_active($seller)) {
                $seller_credit = withdrawal_credit_seller_on_approve(
                    $conn,
                    $withdrawal_id,
                    $resolvedSellerId,
                    $withdrawal_amount,
                    $host_user_id,
                    $seller
                );
            }
        }

        $conn->commit();
        consoleLog("Withdrawal approved: $withdrawal_id");

        if (function_exists('assistant_send_notice')) {
            $billMeta = function_exists('withdrawal_cs_bill_metadata') ? withdrawal_cs_bill_metadata(array_merge($withdrawal_data, [
                'notice_type' => 'withdrawal_completed',
                'request_id' => $withdrawal_id,
                'id' => $withdrawal_id,
                'amount' => $withdrawal_amount,
                'user_id' => $host_user_id,
                'status' => 'approved',
                'status_label' => 'Approved',
                'payment_proof' => $payment_proof_path,
                'admin_notes' => $admin_notes,
            ])) : [];
            assistant_send_notice(
                $conn,
                $host_user_id,
                'Withdrawal Approved',
                'Your withdrawal request of ' . number_format($withdrawal_amount, 0, '.', ',') . ' diamonds has been approved.',
                'withdrawal_completed',
                $billMeta
            );
        }

        $payload = [
            "status" => "success",
            "message" => "Withdrawal request approved successfully",
            "data" => array_merge([
                "withdrawal_id" => $withdrawal_id,
                "payment_proof" => $payment_proof_path,
                "withdrawal_amount" => $withdrawal_amount,
            ], withdrawal_seller_credit_api_fields($withdrawal_amount)),
        ];
        if (is_array($seller_credit)) {
            $payload["data"]["seller_credit"] = $seller_credit;
            if (!empty($seller_credit['credit'])) {
                $payload["message"] .= '. Seller credited ' . $seller_credit['credit'] . ' coins';
            }
        }
        echo json_encode($payload);
    } catch (Exception $e) {
        $conn->rollback();
        consoleLog("Failed to approve withdrawal: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

/**
 * ✅ ADMIN: Reject withdrawal with reason
 */
function rejectWithdrawal($conn) {
    consoleLog("Admin rejecting withdrawal");
    
    $withdrawal_id = intval($_POST['withdrawal_id'] ?? 0);
    $admin_id = intval($_POST['admin_id'] ?? 1);
    $rejection_reason = trim($_POST['rejection_reason'] ?? '');
    
    if ($withdrawal_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid withdrawal ID"]);
        return;
    }
    
    if (empty($rejection_reason)) {
        echo json_encode(["status" => "error", "message" => "Rejection reason is required"]);
        return;
    }
    
    // ✅ Get withdrawal details
    $withdrawal_stmt = $conn->prepare("
        SELECT wr.*, u.name as user_name, u.id as user_id 
        FROM withdrawal_requests wr 
        JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id 
        WHERE wr.id = ?
    ");
    $withdrawal_stmt->bind_param("i", $withdrawal_id);
    $withdrawal_stmt->execute();
    $withdrawal_result = $withdrawal_stmt->get_result();
    
    if ($withdrawal_result->num_rows === 0) {
        consoleLog("Withdrawal not found: $withdrawal_id");
        echo json_encode(["status" => "error", "message" => "Withdrawal request not found"]);
        return;
    }
    
    $withdrawal_data = $withdrawal_result->fetch_assoc();
    
    $conn->begin_transaction();
    
    try {
        // ✅ Update withdrawal status to rejected
        $update_stmt = $conn->prepare("
            UPDATE withdrawal_requests 
            SET status = 'rejected', 
                admin_notes = ?, 
                processed_by = ?, 
                processed_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sii", $rejection_reason, $admin_id, $withdrawal_id);
        
        if (!$update_stmt->execute()) {
            throw new Exception("Failed to reject withdrawal");
        }
        
        // ✅ Return coins to user
        $return_coins_stmt = $conn->prepare("
            UPDATE user_coins 
            SET diamond_coins = diamond_coins + ?, 
                updated_at = NOW() 
            WHERE user_id = ?
        ");
        $return_coins_stmt->bind_param("di", $withdrawal_data['amount'], $withdrawal_data['user_id']);
        
        if (!$return_coins_stmt->execute()) {
            throw new Exception("Failed to return coins to user");
        }
        
        $conn->commit();
        
        consoleLog("Withdrawal rejected: $withdrawal_id, Reason: $rejection_reason");

        if (function_exists('assistant_send_notice')) {
            $billMeta = function_exists('withdrawal_cs_bill_metadata') ? withdrawal_cs_bill_metadata(array_merge($withdrawal_data, [
                'notice_type' => 'withdrawal_rejected',
                'request_id' => $withdrawal_id,
                'id' => $withdrawal_id,
                'amount' => $withdrawal_data['amount'],
                'user_id' => $withdrawal_data['user_id'],
                'status' => 'rejected',
                'status_label' => 'Rejected',
                'reject_reason' => $rejection_reason,
            ])) : [];
            assistant_send_notice(
                $conn,
                (int) $withdrawal_data['user_id'],
                'Withdrawal Rejected',
                'Your withdrawal request of ' . number_format((float) $withdrawal_data['amount'], 0, '.', ',') . ' diamonds was rejected. Diamonds have been refunded. Reason: ' . $rejection_reason,
                'withdrawal_rejected',
                $billMeta
            );
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "Withdrawal request rejected successfully",
            "data" => [
                "withdrawal_id" => $withdrawal_id,
                "coins_returned" => $withdrawal_data['amount']
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        consoleLog("Rejection failed: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Rejection failed: " . $e->getMessage()]);
    }
}

/**
 * ✅ Get available payment methods
 */
function getPaymentMethods($conn) {
    consoleLog("Fetching payment methods");
    $country = trim((string) ($_GET['country'] ?? $_POST['country'] ?? ''));
    $user_id = withdrawal_resolve_user_id($conn, $_GET['user_id'] ?? ($_POST['user_id'] ?? ''));

    $payload = withdrawal_cs_get_banks_payload($conn, $country, $user_id);
    echo encode_withdrawal_json([
        "status" => "success",
        "data" => $payload['methods'],
        "methods" => $payload['methods'],
        "banks" => $payload['banks'],
        "saved_accounts" => $payload['saved_accounts'],
        "user_accounts" => $payload['saved_accounts'],
        "country" => $country,
    ]);
}

/**
 * ✅ ADMIN: Add new payment method
 */
function addPaymentMethod($conn) {
    consoleLog("Adding new payment method");
    
    $name = trim($_POST['name'] ?? '');
    $account_number = trim($_POST['account_number'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $is_active = intval($_POST['is_active'] ?? 1);
    
    if (empty($name) || empty($account_number)) {
        echo json_encode(["status" => "error", "message" => "Name and account number are required"]);
        return;
    }
    
    // Check if payment method already exists
    $check_stmt = $conn->prepare("SELECT id FROM payment_methods WHERE name = ? OR account_number = ?");
    $check_stmt->bind_param("ss", $name, $account_number);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        echo json_encode(["status" => "error", "message" => "Payment method already exists"]);
        return;
    }
    
    $insert_stmt = $conn->prepare("
        INSERT INTO payment_methods (name, account_number, description, is_active, created_at) 
        VALUES (?, ?, ?, ?, NOW())
    ");
    $insert_stmt->bind_param("sssi", $name, $account_number, $description, $is_active);
    
    if ($insert_stmt->execute()) {
        $method_id = $insert_stmt->insert_id;
        consoleLog("Payment method added: $name (ID: $method_id)");
        
        echo json_encode([
            "status" => "success",
            "message" => "Payment method added successfully",
            "data" => [
                "id" => $method_id,
                "name" => $name,
                "account_number" => $account_number
            ]
        ]);
    } else {
        consoleLog("Failed to add payment method: " . $insert_stmt->error);
        echo json_encode(["status" => "error", "message" => "Failed to add payment method"]);
    }
}

/**
 * ✅ ADMIN: Delete payment method
 */
function deletePaymentMethod($conn) {
    $method_id = intval($_POST['method_id'] ?? 0);
    
    if ($method_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid payment method ID"]);
        return;
    }
    
    // Check if payment method is being used
    $check_stmt = $conn->prepare("SELECT id FROM withdrawal_requests WHERE payment_method_id = ? LIMIT 1");
    $check_stmt->bind_param("i", $method_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        echo json_encode(["status" => "error", "message" => "Cannot delete payment method that is in use"]);
        return;
    }
    
    $delete_stmt = $conn->prepare("DELETE FROM payment_methods WHERE id = ?");
    $delete_stmt->bind_param("i", $method_id);
    
    if ($delete_stmt->execute()) {
        consoleLog("Payment method deleted: ID $method_id");
        echo json_encode(["status" => "success", "message" => "Payment method deleted successfully"]);
    } else {
        consoleLog("Failed to delete payment method: " . $delete_stmt->error);
        echo json_encode(["status" => "error", "message" => "Failed to delete payment method"]);
    }
}

/**
 * ✅ Get withdrawal statistics
 */
function getWithdrawalStats($conn) {
    // Total pending withdrawals
    $pending_stmt = $conn->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM withdrawal_requests WHERE status = 'pending'");
    $pending_stmt->execute();
    $pending_result = $pending_stmt->get_result();
    $pending_data = $pending_result->fetch_assoc();
    
    // Total approved withdrawals
    $approved_stmt = $conn->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM withdrawal_requests WHERE status = 'approved'");
    $approved_stmt->execute();
    $approved_result = $approved_stmt->get_result();
    $approved_data = $approved_result->fetch_assoc();
    
    // Total rejected withdrawals
    $rejected_stmt = $conn->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM withdrawal_requests WHERE status = 'rejected'");
    $rejected_stmt->execute();
    $rejected_result = $rejected_stmt->get_result();
    $rejected_data = $rejected_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "pending" => $pending_data,
            "approved" => $approved_data,
            "rejected" => $rejected_data,
            "total_requests" => $pending_data['count'] + $approved_data['count'] + $rejected_data['count'],
            "total_amount" => $pending_data['total'] + $approved_data['total'] + $rejected_data['total']
        ]
    ]);
}

/**
 * ✅ Console log for debugging
 */
function consoleLog($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents('withdrawal_system.log', "[$timestamp] $message\n", FILE_APPEND);
    error_log("Withdrawal System: $message");
}

// ==================== BANK MANAGEMENT APIs ====================

function getBanks($conn) {
    $country = trim((string) ($_GET['country'] ?? $_POST['country'] ?? ''));
    $user_id = withdrawal_resolve_user_id($conn, $_GET['user_id'] ?? ($_POST['user_id'] ?? ''));
    $payload = withdrawal_cs_get_banks_payload($conn, $country, $user_id);
    echo encode_withdrawal_json([
        "status" => "success",
        "message" => "Banks and saved payout accounts",
        "data" => $payload,
    ]);
}

function addBank($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    $result = withdrawal_cs_add_saved_account($conn, $user_id, $_POST + $_GET);
    if (!$result['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $result['message'],
            "code" => $result['code'] ?? null,
        ]);
        return;
    }
    echo encode_withdrawal_json([
        "status" => "success",
        "message" => $result['message'],
        "data" => $result['data'] ?? [],
    ]);
}

function updateBank($conn) {
    echo json_encode(["status" => "error", "message" => "Use delete_bank then add_bank to change a saved payout account"]);
}

function deleteBank($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    $account_id = intval($_POST['saved_account_id'] ?? $_POST['id'] ?? $_POST['account_id'] ?? $_POST['bank_id'] ?? $_GET['saved_account_id'] ?? $_GET['id'] ?? $_GET['account_id'] ?? 0);
    $result = withdrawal_cs_delete_saved_account($conn, $user_id, $account_id);
    echo json_encode([
        "status" => $result['ok'] ? "success" : "error",
        "message" => $result['message'],
    ]);
}

function uploadBankLogo($file) {
    $upload_dir = 'uploads/bank_logos/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed)) {
        return 'Error: Invalid file type. Allowed: ' . implode(', ', $allowed);
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        return 'Error: File too large. Max 2MB';
    }

    $filename = 'bank_' . time() . '_' . uniqid() . '.' . $ext;
    $dest = $upload_dir . $filename;

    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return $dest;
    }
    return 'Error: Upload failed';
}

// ==================== WITHDRAWAL REQUEST APIs ====================

function withdrawal_exit_if_seller_locked(mysqli $conn, int $user_id): void {
    if ($user_id <= 0) {
        return;
    }
    include_once __DIR__ . '/coin_seller_helpers.php';
    coin_seller_ensure_schema($conn);
    $st = $conn->prepare("SELECT diamonds_locked, coins_locked, withdraw_suspended, seller_status FROM users WHERE id = ? LIMIT 1");
    if (!$st) {
        return;
    }
    $st->bind_param("i", $user_id);
    $st->execute();
    $uRow = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$uRow) {
        return;
    }
    if (intval($uRow['withdraw_suspended'] ?? 0) === 1 || intval($uRow['diamonds_locked'] ?? 0) === 1) {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => "Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.",
            "code" => "withdraw_suspended",
            "diamonds_locked" => intval($uRow['diamonds_locked'] ?? 0),
            "withdraw_suspended" => intval($uRow['withdraw_suspended'] ?? 0),
            "seller_status" => strtolower(trim((string) ($uRow['seller_status'] ?? 'active'))),
        ]);
        exit;
    }
}

function requestCoinSellerWithdrawal($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    if ($user_id > 0) {
        user_feature_block_exit_if($conn, $user_id, 'withdraw');
        withdrawal_exit_if_seller_locked($conn, $user_id);
    }
    $channelDeny = withdrawal_channel_deny('coin_seller', $conn);
    if ($channelDeny !== null) {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => $channelDeny['message'],
            "code" => $channelDeny['code'] ?? 'coin_seller_withdraw_disabled',
            "data" => $channelDeny['data'] ?? null,
        ]);
        return;
    }
    $merchant_ref = $_POST['merchant_id'] ?? $_POST['seller_id'] ?? $_GET['merchant_id'] ?? $_GET['seller_id'] ?? '';
    require_once __DIR__ . '/coin_seller_helpers.php';
    $merchant_id = coin_seller_resolve_user_id($conn, $merchant_ref);
    $amount = floatval(str_replace(',', '', (string) ($_POST['amount'] ?? ($_GET['amount'] ?? 0))));

    $result = withdrawal_cs_create_pending($conn, array_merge($_POST, $_GET, [
        'user_id' => $user_id,
        'merchant_id' => $merchant_id,
        'seller_id' => $merchant_id,
        'amount' => $amount,
    ]));
    if (!$result['ok']) {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => $result['message'],
            "code" => $result['code'] ?? null,
            "data" => $result['data'] ?? null,
        ]);
        return;
    }
    echo encode_withdrawal_json([
        "status" => "success",
        "message" => $result['message'],
        "data" => $result['data'],
    ]);
}

function getWithdrawalDetail($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_GET['user_id'] ?? ($_POST['user_id'] ?? ''));
    $merchant_id = withdrawal_resolve_user_id($conn, $_POST['merchant_id'] ?? $_GET['merchant_id'] ?? '');
    if ($merchant_id <= 0) {
        $merchant_id = intval($_POST['merchant_id'] ?? $_GET['merchant_id'] ?? 0);
    }
    $request_id = intval($_POST['request_id'] ?? $_POST['id'] ?? $_GET['request_id'] ?? $_GET['id'] ?? 0);
    if ($request_id <= 0) {
        echo json_encode(["status" => "error", "message" => "request_id is required"]);
        return;
    }
    withdrawal_cs_expire_due($conn, 10);
    withdrawal_cs_expire_due_proofs($conn, 10);

    $stmt = $conn->prepare("
        SELECT wr.*,
               COALESCE(
                   IF(wr.expires_at IS NULL OR wr.expires_at < '1980-01-01', NULL, wr.expires_at),
                   DATE_ADD(wr.created_at, INTERVAL 24 HOUR)
               ) AS resolved_expires_at,
               GREATEST(0, TIMESTAMPDIFF(
                   SECOND,
                   NOW(),
                   COALESCE(
                       IF(wr.expires_at IS NULL OR wr.expires_at < '1980-01-01', NULL, wr.expires_at),
                       DATE_ADD(wr.created_at, INTERVAL 24 HOUR)
                   )
               )) AS db_remaining_seconds,
               COALESCE(NULLIF(wr.payout_method_name, ''), b.name, pm.name) as payment_method_name, b.name as bank_name, b.logo as bank_logo,
               b.country as bank_country, u.id as owner_user_id, u.name as user_name, u.username,
               u.country as user_country,
               m.name as merchant_name, m.username as merchant_username,
               m.seller_status as seller_status, m.diamonds_locked as diamonds_locked,
               m.coins_locked as coins_locked, m.withdraw_suspended as withdraw_suspended
        FROM withdrawal_requests wr
        LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
        LEFT JOIN banks b ON wr.bank_id = b.id
        LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
        LEFT JOIN users m ON wr.merchant_id = m.id
        WHERE wr.id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        echo json_encode(["status" => "error", "message" => "Request not found"]);
        return;
    }
    $ownerId = (int) ($row['user_id'] ?? 0);
    $ownerResolved = (int) ($row['owner_user_id'] ?? 0);
    $assigned = (int) ($row['merchant_id'] ?? 0);
    $allowed = array_filter([$ownerId, $ownerResolved, $assigned]);
    if ($user_id > 0 && !in_array($user_id, $allowed, true) && ($merchant_id <= 0 || $merchant_id !== $assigned)) {
        echo json_encode(["status" => "error", "message" => "Not allowed to view this request"]);
        return;
    }

    $status = strtolower(trim((string) ($row['status'] ?? '')));
    $expiresEmpty = empty($row['expires_at']) || $row['expires_at'] === '0000-00-00 00:00:00';
    if ($status === 'pending' && $expiresEmpty) {
        @$conn->query(
            "UPDATE withdrawal_requests
             SET expires_at = DATE_ADD(created_at, INTERVAL 24 HOUR)
             WHERE id = " . (int) $request_id . " AND status = 'pending'
               AND (expires_at IS NULL OR expires_at < '1980-01-01')"
        );
        $row['expires_at'] = $row['resolved_expires_at'] ?? date('Y-m-d H:i:s', strtotime((string) $row['created_at'] . ' +24 hours'));
    } elseif (!empty($row['resolved_expires_at'])) {
        $row['expires_at'] = $row['resolved_expires_at'];
    }

    $data = normalize_withdrawal_row($row);
    if ($status === 'pending') {
        $dbRemain = (int) ($row['db_remaining_seconds'] ?? 0);
        if ($dbRemain > 0) {
            $data['remaining_seconds'] = $dbRemain;
        } elseif ((int) ($data['remaining_seconds'] ?? 0) <= 0) {
            $data['remaining_seconds'] = withdrawal_cs_remaining_seconds(
                (string) ($data['expires_at'] ?? ''),
                'pending',
                (string) ($data['created_at'] ?? '')
            );
        }
    }

    $bill = [
        'request_id' => (int) ($data['request_id'] ?? $request_id),
        'bill_number' => (string) ($data['bill_number'] ?? ('WD-' . $request_id)),
        'amount' => $data['amount'] ?? 0,
        'status' => (string) ($data['status'] ?? $status),
        'status_label' => (string) ($data['status_label'] ?? ''),
        'payment_method_name' => (string) ($data['payment_method_name'] ?? $data['payout_method_name'] ?? $data['bank_name'] ?? ''),
        'account_holder_name' => (string) ($data['account_holder_name'] ?? ''),
        'user_account' => (string) ($data['user_account'] ?? ''),
        'merchant_id' => (int) ($data['merchant_id'] ?? 0),
        'merchant_name' => (string) ($data['merchant_name'] ?? ''),
        'user_id' => $ownerResolved > 0 ? $ownerResolved : (int) ($data['user_id'] ?? $ownerId),
        'user_name' => (string) ($data['user_name'] ?? ''),
        'created_at' => (string) ($data['created_at'] ?? ''),
        'expires_at' => (string) ($data['expires_at'] ?? ''),
        'remaining_seconds' => (int) ($data['remaining_seconds'] ?? 0),
        'confirmed_at' => $data['confirmed_at'] ?? null,
        'proof_status' => (string) ($data['proof_status'] ?? 'none'),
        'proof_required' => intval($data['proof_required'] ?? 0),
        'payment_proof_url' => $data['payment_proof_url'] ?? null,
        'proof_expires_at' => $data['proof_expires_at'] ?? null,
        'proof_remaining_seconds' => intval($data['proof_remaining_seconds'] ?? 0),
        'proof_uploaded_at' => $data['proof_uploaded_at'] ?? null,
        'diamonds_locked' => intval($data['diamonds_locked'] ?? 0),
        'withdraw_suspended' => intval($data['withdraw_suspended'] ?? 0),
        'seller_status' => (string) ($data['seller_status'] ?? 'active'),
    ];
    echo encode_withdrawal_json([
        "status" => "success",
        "data" => array_merge($data, $bill),
    ]);
}

function requestWithdrawalV2($conn) {
    $user_id = withdrawal_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    if ($user_id > 0) {
        user_feature_block_exit_if($conn, $user_id, 'withdraw');
        withdrawal_exit_if_seller_locked($conn, $user_id);
    }
    $amount = floatval(str_replace(',', '', (string) ($_POST['amount'] ?? ($_GET['amount'] ?? 0))));
    $merchant_ref = $_POST['merchant_id'] ?? $_POST['seller_id'] ?? $_GET['merchant_id'] ?? $_GET['seller_id'] ?? '';
    $merchant_id = 0;
    if ($merchant_ref !== '' && $merchant_ref !== null) {
        require_once __DIR__ . '/coin_seller_helpers.php';
        $merchant_id = coin_seller_resolve_user_id($conn, $merchant_ref);
        if ($merchant_id <= 0) {
            echo encode_withdrawal_json([
                "status" => "error",
                "message" => "Selected coin seller was not found ($merchant_ref). Please choose an active seller.",
                "code" => "seller_not_found",
            ]);
            return;
        }
    }

    if ($merchant_id > 0) {
        $channelDeny = withdrawal_channel_deny('coin_seller', $conn);
        if ($channelDeny !== null) {
            echo encode_withdrawal_json([
                "status" => "error",
                "message" => $channelDeny['message'],
                "code" => $channelDeny['code'] ?? 'coin_seller_withdraw_disabled',
                "data" => $channelDeny['data'] ?? null,
            ]);
            return;
        }
        $result = withdrawal_cs_create_pending($conn, array_merge($_POST, $_GET, [
            'user_id' => $user_id,
            'merchant_id' => $merchant_id,
            'seller_id' => $merchant_id,
            'amount' => $amount,
        ]));
        if (!$result['ok']) {
            echo encode_withdrawal_json([
                "status" => "error",
                "message" => $result['message'],
                "code" => $result['code'] ?? null,
                "data" => $result['data'] ?? null,
            ]);
            return;
        }
        echo encode_withdrawal_json([
            "status" => "success",
            "message" => $result['message'],
            "data" => $result['data'],
        ]);
        return;
    }

    $channelDeny = withdrawal_channel_deny('official', $conn);
    if ($channelDeny !== null) {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => $channelDeny['message'],
            "code" => $channelDeny['code'] ?? 'official_withdraw_disabled',
            "data" => $channelDeny['data'] ?? null,
        ]);
        return;
    }

    if ($user_id <= 0 || $amount <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id and amount are required"]);
        return;
    }

    $minCheck = withdrawal_validate_minimum($amount);
    if (!$minCheck['ok']) {
        echo json_encode([
            "status" => "error",
            "message" => $minCheck['message'],
            "code" => $minCheck['code'] ?? 'withdrawal_below_minimum',
            "data" => [
                "minimum_amount" => $minCheck['min'] ?? 0,
                "requested_amount" => $amount,
                "brand" => $minCheck['brand'] ?? withdrawal_detect_app_brand(),
            ],
        ]);
        return;
    }

    $bankId = intval($_POST['bank_id'] ?? $_POST['payment_method_id'] ?? 0);
    $pmId = intval($_POST['payment_method_id'] ?? $bankId);
    $userAccount = trim((string) ($_POST['user_account'] ?? $_POST['wallet_address'] ?? ''));
    $holder = trim((string) ($_POST['account_holder_name'] ?? $_POST['payee_name'] ?? ''));
    $network = strtoupper(trim((string) ($_POST['network'] ?? $_POST['crypto_network'] ?? '')));
    $asset = strtoupper(trim((string) ($_POST['asset'] ?? $_POST['currency'] ?? '')));

    $savedAccountId = intval($_POST['saved_account_id'] ?? $_POST['account_id'] ?? 0);
    if ($userAccount === '' && $savedAccountId > 0) {
        $accStmt = $conn->prepare("SELECT * FROM user_withdrawal_accounts WHERE id = ? AND user_id = ? LIMIT 1");
        if ($accStmt) {
            $accStmt->bind_param("ii", $savedAccountId, $user_id);
            $accStmt->execute();
            if ($accRow = $accStmt->get_result()->fetch_assoc()) {
                $userAccount = (string)($accRow['user_account'] ?? '');
                if ($holder === '') $holder = (string)($accRow['account_holder_name'] ?? '');
                if ($network === '') $network = (string)($accRow['network'] ?? '');
                if ($bankId <= 0) $bankId = (int)($accRow['bank_id'] ?? $accRow['payment_method_id'] ?? 0);
                if ($pmId <= 0) $pmId = (int)($accRow['payment_method_id'] ?? $accRow['bank_id'] ?? $bankId);
            }
            $accStmt->close();
        }
    }

    $isCrypto = ($bankId === 12 || $pmId === 12 || $network !== '' || $asset === 'USDT' || !empty($_POST['gross_amount_usd']));
    if ($isCrypto && $pmId <= 0) {
        $pmId = 12;
    }
    $cryptoSplit = null;
    if ($isCrypto) {
        if ($network === '') {
            $network = str_starts_with($userAccount, '0x') ? 'BEP20' : 'TRC20';
        }
        if ($holder === '') {
            $holder = $network;
        }
        $catalogMethod = function_exists('withdrawal_cs_load_catalog_method')
            ? withdrawal_cs_load_catalog_method($conn, $bankId, 12)
            : [];
        $minUsd = isset($catalogMethod['min_amount_usd']) && is_numeric($catalogMethod['min_amount_usd'])
            ? (float) $catalogMethod['min_amount_usd']
            : floatval($_POST['min_amount_usd'] ?? 100.0);
        $storedFeePercent = isset($catalogMethod['fee_percent']) && is_numeric($catalogMethod['fee_percent'])
            ? (float) $catalogMethod['fee_percent']
            : (function_exists('crypto_extract_fee_percent') ? crypto_extract_fee_percent($_POST, 3.0) : 3.0);

        $cryptoSplit = crypto_calculate_withdrawal_split(0.0, $amount, $storedFeePercent, $minUsd, $network, $userAccount);
        $usdMismatch = crypto_client_usd_mismatch(array_merge($_GET, $_POST), $cryptoSplit);
        if ($usdMismatch !== null) {
            echo json_encode([
                "status" => "error",
                "message" => "USDT amount does not match the current diamond rate",
                "code" => "usdt_rate_mismatch",
                "data" => [
                    "field" => $usdMismatch,
                    "gross_amount_usd" => $cryptoSplit['gross_amount_usd'],
                    "requested_amount" => $amount,
                ],
            ]);
            return;
        }
        if (!$cryptoSplit['is_valid_min']) {
            echo json_encode([
                "status" => "error",
                "message" => "Minimum withdrawal amount is " . number_format($minUsd, 2) . " USD (" . number_format($cryptoSplit['min_diamonds'], 2) . " diamonds)",
                "code" => "withdrawal_below_minimum",
                "data" => [
                    "minimum_amount" => $minUsd,
                    "min_diamonds" => $cryptoSplit['min_diamonds'],
                    "requested_amount" => $amount,
                ]
            ]);
            return;
        }

        $val = crypto_validate_wallet_address($network, $userAccount);
        if (!$val['ok']) {
            echo json_encode([
                "status" => "error",
                "message" => $val['message'],
                "code" => "invalid_wallet_address",
            ]);
            return;
        }

        if (!empty($_POST['payment_method_detail'])) {
            $cryptoSplit['payment_method_detail'] = trim((string)$_POST['payment_method_detail']);
        }
        $amount = (float)$cryptoSplit['amount_diamonds'];
    }

    $conn->begin_transaction();
    try {
        $coin_check = $conn->prepare("SELECT diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
        $coin_check->bind_param("i", $user_id);
        $coin_check->execute();
        $coin_result = $coin_check->get_result();
        $coin_data = $coin_result->fetch_assoc();
        $coin_check->close();

        $available_coins = floatval($coin_data['diamond_coins'] ?? 0);
        if ($available_coins < $amount) {
            $conn->rollback();
            echo json_encode([
                "status" => "error",
                "message" => "Insufficient diamond coins. Available: $available_coins",
                "data" => ["available" => $available_coins, "available_balance" => $available_coins, "requested" => $amount],
            ]);
            return;
        }

        if ($cryptoSplit) {
            $stmt = $conn->prepare(
                "INSERT INTO withdrawal_requests
                    (user_id, bank_id, payment_method_id, amount, diamond_amount, user_account, account_holder_name, request_type, status, message, created_at,
                     network, currency, wallet_address, gross_amount_usd, net_amount_usd, payout_to_user_usd,
                     fee_percent, fee_amount_usd, company_fee_usd, payout_to_company_usd, min_amount_usd, payment_method_detail, payout_method_name)
                 VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, 'official', 'pending', '', NOW(),
                         ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $cNet = $cryptoSplit['network'];
                $cCur = 'USDT';
                $cWallet = $cryptoSplit['wallet_address'];
                $cGross = $cryptoSplit['gross_amount_usd'];
                $cNetUsd = $cryptoSplit['net_amount_usd'];
                $cPayoutUser = $cryptoSplit['payout_to_user_usd'];
                $cFeePct = $cryptoSplit['fee_percent'];
                $cFeeAmt = $cryptoSplit['fee_amount_usd'];
                $cCompFee = $cryptoSplit['company_fee_usd'];
                $cPayoutComp = $cryptoSplit['payout_to_company_usd'];
                $cMinUsd = $cryptoSplit['min_amount_usd'];
                $cDetail = $cryptoSplit['payment_method_detail'];
                $cPayoutName = 'USDT ' . $cNet;
                $stmt->bind_param(
                    "iiiddsssssddddddddss",
                    $user_id, $bankId, $pmId, $amount, $amount, $userAccount, $holder,
                    $cNet, $cCur, $cWallet, $cGross, $cNetUsd, $cPayoutUser,
                    $cFeePct, $cFeeAmt, $cCompFee, $cPayoutComp, $cMinUsd, $cDetail, $cPayoutName
                );
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO withdrawal_requests (user_id, bank_id, payment_method_id, amount, diamond_amount, user_account, account_holder_name, request_type, status, message, created_at)
                     VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, 'official', 'pending', '', NOW())"
                );
                $stmt->bind_param("iiiddss", $user_id, $bankId, $pmId, $amount, $amount, $userAccount, $holder);
            }
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO withdrawal_requests (user_id, bank_id, payment_method_id, amount, diamond_amount, user_account, account_holder_name, request_type, status, message, created_at)
                 VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, 'official', 'pending', '', NOW())"
            );
            $stmt->bind_param("iiiddss", $user_id, $bankId, $pmId, $amount, $amount, $userAccount, $holder);
        }

        if (!$stmt->execute()) {
            throw new Exception('Failed to submit withdrawal request: ' . $stmt->error);
        }
        $request_id = (int) $stmt->insert_id;
        $stmt->close();

        $deduct = $conn->prepare(
            "UPDATE user_coins SET diamond_coins = diamond_coins - ?, updated_at = NOW() WHERE user_id = ?"
        );
        $deduct->bind_param("di", $amount, $user_id);
        if (!$deduct->execute()) {
            throw new Exception('Failed to reserve diamond coins');
        }
        $deduct->close();

        $conn->commit();

        $returnFields = array_merge([
            "request_id" => $request_id,
            "id" => $request_id,
            "bill_number" => withdrawal_cs_bill_number($request_id),
            "status" => "pending",
            "amount" => $amount,
            "reserved_amount" => $amount,
            "expires_at" => null,
            "remaining_seconds" => null,
            "minimum_amount" => withdrawal_minimum_amount(),
        ], withdrawal_seller_credit_api_fields($amount));

        if ($cryptoSplit) {
            $returnFields = array_merge($returnFields, $cryptoSplit);
        }

        echo encode_withdrawal_json([
            "status" => "success",
            "message" => "Withdrawal request submitted successfully",
            "data" => $returnFields,
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

function getAllWithdrawalRequests($conn) {
    $status = $_GET['status'] ?? $_POST['status'] ?? 'all';
    if (function_exists('withdrawal_cs_expire_due_proofs')) {
        withdrawal_cs_expire_due_proofs($conn, 30);
    }

    $sql = "SELECT wr.*, b.name as bank_name, b.logo as bank_logo, b.country as bank_country,
                   u.name as user_name, u.username, u.email, u.country as user_country,
                   m.id as reseller_id, m.name as merchant_name, m.username as merchant_username,
                   m.seller_status as seller_status, m.diamonds_locked as diamonds_locked,
                   m.coins_locked as coins_locked, m.withdraw_suspended as withdraw_suspended,
                   COALESCE(NULLIF(wr.payout_method_name, ''), b.name, pm.name) as payment_method_name
            FROM withdrawal_requests wr
            LEFT JOIN banks b ON wr.bank_id = b.id
            LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
            LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
            LEFT JOIN users m ON wr.merchant_id = m.id";

    if ($status !== 'all') {
        $sql .= " WHERE wr.status = '" . $conn->real_escape_string($status) . "'";
    }

    $sql .= " ORDER BY wr.created_at DESC";

    $result = $conn->query($sql);
    $requests = [];
    while ($row = $result->fetch_assoc()) {
        $requests[] = normalize_withdrawal_row($row);
    }

    echo encode_withdrawal_json(["status" => "success", "data" => ["total" => count($requests), "requests" => $requests]]);
}

function updateWithdrawalStatus($conn) {
    include_once __DIR__ . '/coin_seller_helpers.php';

    $request_id = intval($_POST['request_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $admin_id = intval($_POST['admin_id'] ?? 0);
    $admin_notes = trim($_POST['admin_notes'] ?? '');
    $payment_proof_path = trim($_POST['payment_proof_path'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? '');
    $merchant_id = intval($_POST['merchant_id'] ?? 0);
    $tx_hash = trim((string) ($_POST['tx_hash'] ?? $_POST['merchant_txn_id'] ?? ''));

    if ($request_id <= 0 || !in_array($status, ['approved', 'rejected'])) {
        echo json_encode(["status" => "error", "message" => "Valid request_id and status (approved/rejected) are required"]);
        return;
    }

    $req_stmt = $conn->prepare("
        SELECT wr.*, u.id AS resolved_user_id
        FROM withdrawal_requests wr
        LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
        WHERE wr.id = ?
        LIMIT 1
    ");
    $req_stmt->bind_param("i", $request_id);
    $req_stmt->execute();
    $req = $req_stmt->get_result()->fetch_assoc();
    $req_stmt->close();

    if (!$req) {
        echo json_encode(["status" => "error", "message" => "Request not found"]);
        return;
    }
    if (($req['status'] ?? '') !== 'pending') {
        echo json_encode(["status" => "error", "message" => "Request already processed"]);
        return;
    }

    $withdrawal_amount = (float) ($req['amount'] ?? 0);
    $host_user_id = (int) ($req['resolved_user_id'] ?? $req['user_id'] ?? 0);
    $seller_credit = null;

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            "UPDATE withdrawal_requests
             SET status = ?, processed_by = ?, admin_notes = ?, payment_proof_path = ?, payment_method = ?, processed_at = NOW(),
                 merchant_id = CASE WHEN ? > 0 THEN ? ELSE merchant_id END,
                 merchant_processed_at = CASE WHEN ? > 0 AND ? = 'approved' THEN NOW() ELSE merchant_processed_at END,
                 tx_hash = CASE WHEN ? != '' THEN ? ELSE tx_hash END
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->bind_param(
            "sisssiiisssi",
            $status,
            $admin_id,
            $admin_notes,
            $payment_proof_path,
            $payment_method,
            $merchant_id,
            $merchant_id,
            $merchant_id,
            $status,
            $tx_hash,
            $tx_hash,
            $request_id
        );
        if (!$stmt->execute() || $stmt->affected_rows <= 0) {
            $stmt->close();
            throw new Exception('Failed to update withdrawal status');
        }
        $stmt->close();

        if ($status === 'approved') {
            withdrawal_deduct_user_balance_on_approve($conn, $host_user_id, $withdrawal_amount);
            $resolvedSellerId = withdrawal_resolve_seller_id($conn, $req, $merchant_id);
            if ($resolvedSellerId > 0) {
                coin_seller_ensure_schema($conn);
                $seller = coin_seller_fetch($conn, $resolvedSellerId);
                if ($seller && coin_seller_is_active($seller)) {
                    $seller_credit = withdrawal_credit_seller_on_approve(
                        $conn,
                        $request_id,
                        $resolvedSellerId,
                        $withdrawal_amount,
                        $host_user_id,
                        $seller
                    );
                }
            }
            withdrawal_insert_history_record($conn, $request_id, $admin_id);
        } elseif ($status === 'rejected') {
            withdrawal_refund_user_balance_on_reject($conn, $host_user_id, $withdrawal_amount);
        }

        $conn->commit();

        if (function_exists('assistant_send_notice')) {
            $billMeta = function_exists('withdrawal_cs_bill_metadata') ? withdrawal_cs_bill_metadata(array_merge($req, [
                'notice_type' => $status === 'approved' ? 'withdrawal_completed' : 'withdrawal_rejected',
                'request_id' => $request_id,
                'id' => $request_id,
                'amount' => $withdrawal_amount,
                'user_id' => $host_user_id,
                'status' => $status,
                'status_label' => $status === 'approved' ? 'Approved' : 'Rejected',
                'payment_proof' => $payment_proof_path,
                'admin_notes' => $admin_notes,
                'reject_reason' => $status === 'rejected' ? ($admin_notes !== '' ? $admin_notes : 'Rejected by administrator') : '',
            ])) : [];

            if ($status === 'approved') {
                assistant_send_notice(
                    $conn,
                    $host_user_id,
                    'Withdrawal Approved',
                    'Your withdrawal request of ' . number_format($withdrawal_amount, 0, '.', ',') . ' diamonds has been approved.',
                    'withdrawal_completed',
                    $billMeta
                );
            } elseif ($status === 'rejected') {
                $reasonText = $admin_notes !== '' ? ' Reason: ' . $admin_notes : '';
                assistant_send_notice(
                    $conn,
                    $host_user_id,
                    'Withdrawal Rejected',
                    'Your withdrawal request of ' . number_format($withdrawal_amount, 0, '.', ',') . ' diamonds was rejected. Diamonds have been refunded.' . $reasonText,
                    'withdrawal_rejected',
                    $billMeta
                );
            }
        }
        $payload = [
            "status" => "success",
            "message" => "Withdrawal request " . $status . " successfully",
            "data" => array_merge([
                "request_id" => $request_id,
                "withdrawal_amount" => $withdrawal_amount,
            ], withdrawal_seller_credit_api_fields($withdrawal_amount)),
        ];
        if (is_array($seller_credit)) {
            $payload["data"]["seller_credit"] = $seller_credit;
            if (!empty($seller_credit['credit'])) {
                $payload["message"] .= '. Seller credited ' . $seller_credit['credit'] . ' coins';
            }
        }
        echo json_encode($payload);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

// ==================== MERCHANT WITHDRAWAL APIs ====================

function merchantGetWithdrawals($conn) {
    include_once __DIR__ . '/coin_seller_helpers.php';
    coin_seller_ensure_schema($conn);
    if (function_exists('withdrawal_cs_ensure_schema')) {
        withdrawal_cs_ensure_schema($conn);
    }

    $merchant_ref = $_POST['merchant_id'] ?? $_GET['merchant_id'] ?? $_POST['seller_id'] ?? $_GET['seller_id'] ?? '';
    $merchant_id = coin_seller_resolve_user_id($conn, $merchant_ref);
    if ($merchant_id <= 0 && function_exists('withdrawal_resolve_user_id')) {
        $merchant_id = withdrawal_resolve_user_id($conn, $merchant_ref);
    }
    if ($merchant_id <= 0) {
        $merchant_id = intval($merchant_ref);
    }

    $statusRaw = $_POST['status'] ?? $_GET['status'] ?? 'pending';
    $statusFilter = merchant_withdrawal_normalize_status_filter($statusRaw);

    if ($merchant_id <= 0) {
        echo json_encode(["status" => "error", "message" => "merchant_id is required"]);
        return;
    }

    withdrawal_cs_expire_due($conn, 30);
    withdrawal_cs_expire_due_proofs($conn, 30);

    // Verify user is an active coin seller (re-fetch after overdue proof sweep)
    $seller = coin_seller_fetch($conn, $merchant_id);
    if (!$seller || !coin_seller_is_active($seller)) {
        $locked = is_array($seller) && coin_seller_is_locked($seller);
        $msg = $locked
            ? "Your diamonds are locked and withdrawals are suspended. Contact admin to unlock."
            : "Invalid or suspended coin seller. Contact admin to unlock.";
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => $msg,
            "code" => "seller_suspended",
            "diamonds_locked" => intval($seller['diamonds_locked'] ?? 0),
            "coins_locked" => intval($seller['coins_locked'] ?? 0),
            "withdraw_suspended" => intval($seller['withdraw_suspended'] ?? 0),
            "seller_status" => is_array($seller) ? coin_seller_normalize_status($seller['seller_status'] ?? 'suspended') : 'suspended',
        ]);
        return;
    }

    $seller_type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
    $seller_country = trim((string)($seller['country'] ?? ''));

    // Normal sellers cannot view/process withdrawals. Merchant sellers can, same as Super and Global.
    if ($seller_type === 'normal') {
        $msg = "Normal coin seller cannot process withdrawals. Only Super, Global, or Merchant sellers can.";
        $errCode = "normal_seller_withdrawal_denied";
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => $msg,
            "code" => $errCode,
            "data" => [
                "merchant_id" => $merchant_id,
                "total" => 0,
                "requests" => [],
                "seller_type" => $seller_type,
                "seller_country" => $seller_country,
                "can_process_withdrawals" => false,
                "diamonds_locked" => intval($seller['diamonds_locked'] ?? 0),
                "withdraw_suspended" => intval($seller['withdraw_suspended'] ?? 0),
                "seller_status" => coin_seller_normalize_status($seller['seller_status'] ?? 'active'),
            ],
        ]);
        return;
    }

    // Hard scope: only rows assigned to THIS merchant. Never return other sellers' requests.
    $statusSql = merchant_withdrawal_status_sql($statusFilter);
    $sql = "SELECT wr.*, b.name as bank_name, b.logo as bank_logo, b.country as bank_country,
                   u.name as user_name, u.username, u.email, u.country as user_country,
                   m.name as merchant_name, m.seller_status as seller_status,
                   m.diamonds_locked as diamonds_locked, m.coins_locked as coins_locked,
                   m.withdraw_suspended as withdraw_suspended
            FROM withdrawal_requests wr
            LEFT JOIN banks b ON wr.bank_id = b.id
            LEFT JOIN users u ON wr.user_id = u.id
            LEFT JOIN users m ON wr.merchant_id = m.id
            WHERE wr.merchant_id = ?
              AND wr.user_id <> ?
              AND " . $statusSql['clause'] . "
            ORDER BY wr.created_at DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(["status" => "error", "message" => "Database error"]);
        return;
    }

    $types = 'ii' . $statusSql['types'];
    $params = [$merchant_id, $merchant_id];
    $params = array_merge($params, $statusSql['params']);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $requests = [];
    while ($row = $result->fetch_assoc()) {
        $normalized = normalize_withdrawal_row($row);
        $normalized['merchant_id'] = (int) ($normalized['merchant_id'] ?? $merchant_id);
        $requests[] = $normalized;
    }
    $stmt->close();

    echo encode_withdrawal_json([
        "status" => "success",
        "message" => count($requests) > 0 ? "Withdrawals loaded" : "No withdrawals found",
        "data" => [
            "merchant_id" => $merchant_id,
            "status_filter" => $statusFilter,
            "total" => count($requests),
            "requests" => $requests,
            "seller_type" => $seller_type,
            "seller_country" => $seller_country,
            "can_process_withdrawals" => true,
            "diamonds_locked" => intval($seller['diamonds_locked'] ?? 0),
            "withdraw_suspended" => intval($seller['withdraw_suspended'] ?? 0),
            "seller_status" => coin_seller_normalize_status($seller['seller_status'] ?? 'active'),
        ]
    ]);
}

function merchantUpdateWithdrawal($conn) {
    include_once __DIR__ . '/coin_seller_helpers.php';
    include_once __DIR__ . '/withdrawal_seller_credit_helper.php';
    coin_seller_ensure_schema($conn);

    $merchant_id = intval($_POST['merchant_id'] ?? 0);
    $request_id = intval($_POST['request_id'] ?? 0);
    $status = strtolower(trim((string) ($_POST['status'] ?? '')));
    if ($status === 'completed') {
        $status = 'approved';
    }
    $notes = trim($_POST['notes'] ?? $_POST['reject_reason'] ?? $_POST['rejection_reason'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? '');
    $merchant_txn_id = trim((string) ($_POST['merchant_txn_id'] ?? ''));
    $tx_hash = trim((string) ($_POST['tx_hash'] ?? $merchant_txn_id));
    if ($merchant_txn_id === '' && $tx_hash !== '') {
        $merchant_txn_id = $tx_hash;
    }

    if (function_exists('unique_id_resolve_user_id')) {
        $resolvedMerchant = unique_id_resolve_user_id($conn, $_POST['merchant_id'] ?? '');
        if ($resolvedMerchant > 0) {
            $merchant_id = $resolvedMerchant;
        }
    }

    if ($merchant_id <= 0 || $request_id <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
        echo json_encode(["status" => "error", "message" => "merchant_id, request_id, and valid status (approved/rejected) are required"]);
        return;
    }

    withdrawal_cs_expire_due_proofs($conn, 20);
    $seller = coin_seller_fetch($conn, $merchant_id);
    if (!$seller || !coin_seller_is_active($seller)) {
        $locked = is_array($seller) && coin_seller_is_locked($seller);
        $msg = $locked
            ? "Your diamonds are locked and withdrawals are suspended. Contact admin to unlock."
            : "Invalid or suspended coin seller. Contact admin to unlock.";
        echo json_encode([
            "status" => "error",
            "message" => $msg,
            "code" => "seller_suspended",
            "diamonds_locked" => intval($seller['diamonds_locked'] ?? 0),
            "withdraw_suspended" => intval($seller['withdraw_suspended'] ?? 0),
            "seller_status" => is_array($seller) ? coin_seller_normalize_status($seller['seller_status'] ?? 'suspended') : 'suspended',
        ]);
        return;
    }

    $req_stmt = $conn->prepare("
        SELECT wr.*, b.country AS bank_country, u.country AS user_country, u.id AS resolved_user_id,
               u.name AS user_name
        FROM withdrawal_requests wr
        LEFT JOIN banks b ON wr.bank_id = b.id
        LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
        WHERE wr.id = ?
        LIMIT 1
    ");
    $req_stmt->bind_param("i", $request_id);
    $req_stmt->execute();
    $req = $req_stmt->get_result()->fetch_assoc();
    $req_stmt->close();

    if (!$req) {
        echo json_encode(["status" => "error", "message" => "Request not found"]);
        return;
    }

    $act = withdrawal_cs_can_act($conn, $req, $seller, $merchant_id);
    if (!$act['ok']) {
        echo json_encode(["status" => "error", "message" => $act['message'], "code" => $act['code'] ?? null]);
        return;
    }

    $withdrawal_amount = (float) ($req['amount'] ?? 0);
    $host_user_id = (int) ($req['resolved_user_id'] ?? $req['user_id'] ?? 0);
    $request_type = strtolower(trim((string) ($req['request_type'] ?? 'official')));
    $isCoinSellerApprove = ($status === 'approved' && $request_type === 'coin_seller');
    $seller_credit = null;

    $conn->begin_transaction();
    try {
        if ($isCoinSellerApprove) {
            $stmt = $conn->prepare(
                "UPDATE withdrawal_requests
                 SET status = ?, merchant_id = ?, merchant_notes = ?, payment_method = ?, merchant_txn_id = ?,
                     tx_hash = CASE WHEN ? != '' THEN ? ELSE tx_hash END,
                     merchant_processed_at = NOW(),
                     confirmed_at = NOW(),
                     proof_status = 'required',
                     proof_required = 1,
                     proof_expires_at = DATE_ADD(NOW(), INTERVAL 48 HOUR)
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->bind_param("sisssssi", $status, $merchant_id, $notes, $payment_method, $merchant_txn_id, $tx_hash, $tx_hash, $request_id);
        } else {
            $stmt = $conn->prepare(
                "UPDATE withdrawal_requests
                 SET status = ?, merchant_id = ?, merchant_notes = ?, payment_method = ?, merchant_txn_id = ?,
                     tx_hash = CASE WHEN ? != '' THEN ? ELSE tx_hash END,
                     rejection_reason = CASE WHEN ? = 'rejected' THEN ? ELSE rejection_reason END,
                     merchant_processed_at = NOW()
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->bind_param("sisssssssi", $status, $merchant_id, $notes, $payment_method, $merchant_txn_id, $tx_hash, $tx_hash, $status, $notes, $request_id);
        }
        $stmt->execute();

        if ($stmt->affected_rows <= 0) {
            $stmt->close();
            throw new Exception('Request not found or already processed');
        }
        $stmt->close();

        if ($status === 'approved') {
            withdrawal_deduct_user_balance_on_approve($conn, $host_user_id, $withdrawal_amount);
            $seller_credit = withdrawal_credit_seller_on_approve(
                $conn,
                $request_id,
                $merchant_id,
                $withdrawal_amount,
                $host_user_id,
                $seller
            );
        } elseif ($status === 'rejected') {
            withdrawal_refund_user_balance_on_reject($conn, $host_user_id, $withdrawal_amount);
        }

        $conn->commit();

        $merchantName = trim((string) ($seller['name'] ?? $seller['username'] ?? 'Coin Seller'));
        $billMeta = withdrawal_cs_bill_metadata(array_merge($req, [
            'notice_type' => $status === 'approved' ? 'withdrawal_completed' : 'withdrawal_rejected',
            'request_id' => $request_id,
            'id' => $request_id,
            'amount' => $withdrawal_amount,
            'user_id' => $host_user_id,
            'user_name' => (string) ($req['user_name'] ?? ''),
            'merchant_id' => $merchant_id,
            'merchant_name' => $merchantName,
            'payment_method_name' => (string) ($req['payout_method_name'] ?? $req['payment_method_name'] ?? ''),
            'account_holder_name' => (string) ($req['account_holder_name'] ?? ''),
            'user_account' => (string) ($req['user_account'] ?? ''),
            'status' => $status,
            'status_label' => $status === 'approved' ? 'Completed' : 'Rejected',
            'reject_reason' => $notes !== '' ? $notes : ($status === 'rejected' ? 'Rejected by seller' : ''),
        ]));
        if ($merchant_txn_id !== '') {
            $billMeta['merchant_txn_id'] = $merchant_txn_id;
        }

        if ($status === 'approved') {
            withdrawal_cs_notify(
                $conn,
                $host_user_id,
                'withdrawal_completed',
                'Withdrawal Completed',
                'Your withdrawal of ' . number_format($withdrawal_amount, 0, '.', ',') . ' diamonds has been completed.',
                $billMeta
            );
            withdrawal_cs_update_seller_notices($conn, $merchant_id, $request_id, 'approved', $billMeta);
        } elseif ($status === 'rejected') {
            $reason = $notes !== '' ? $notes : 'Rejected by seller';
            $billMeta['reject_reason'] = $reason;
            withdrawal_cs_notify(
                $conn,
                $host_user_id,
                'withdrawal_rejected',
                'Withdrawal Rejected',
                'Your withdrawal request was rejected. Diamonds have been refunded.' . ($notes !== '' ? ' Reason: ' . $notes : ''),
                $billMeta
            );
            withdrawal_cs_update_seller_notices($conn, $merchant_id, $request_id, 'rejected', $billMeta);
        }

        $proofPayload = [];
        if ($isCoinSellerApprove) {
            $pf = $conn->prepare("SELECT confirmed_at, proof_expires_at FROM withdrawal_requests WHERE id = ? LIMIT 1");
            $confirmedAtStr = date('Y-m-d H:i:s');
            $proofExpiresAtStr = date('Y-m-d H:i:s', time() + withdrawal_cs_proof_ttl_seconds());
            if ($pf) {
                $pf->bind_param("i", $request_id);
                $pf->execute();
                $pfRow = $pf->get_result()->fetch_assoc();
                $pf->close();
                if (!empty($pfRow['confirmed_at'])) {
                    $confirmedAtStr = (string) $pfRow['confirmed_at'];
                }
                if (!empty($pfRow['proof_expires_at'])) {
                    $proofExpiresAtStr = (string) $pfRow['proof_expires_at'];
                }
            }
            $proofRemaining = withdrawal_cs_proof_remaining_seconds($proofExpiresAtStr, 'required');
            $proofMeta = array_merge($billMeta, [
                'type' => 'withdrawal_proof_required',
                'notice_type' => 'withdrawal_proof_required',
                'request_id' => $request_id,
                'bill_number' => (string) ($billMeta['bill_number'] ?? withdrawal_cs_bill_number($request_id)),
                'amount' => $withdrawal_amount,
                'proof_status' => 'required',
                'proof_required' => 1,
                'confirmed_at' => $confirmedAtStr,
                'proof_expires_at' => $proofExpiresAtStr,
                'proof_remaining_seconds' => $proofRemaining,
            ]);
            withdrawal_cs_notify(
                $conn,
                $merchant_id,
                'withdrawal_proof_required',
                'Upload payment proof',
                'Withdrawal confirmed. Upload payment proof within 48 hours. If you do not upload it, your diamonds will be locked and withdrawals will be suspended.',
                $proofMeta
            );
            $proofPayload = [
                'confirmed_at' => $confirmedAtStr,
                'proof_status' => 'required',
                'proof_required' => 1,
                'proof_expires_at' => $proofExpiresAtStr,
                'proof_remaining_seconds' => $proofRemaining,
                'payment_proof_url' => null,
            ];
        }

        $sType = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $isEligibleExchange = in_array($sType, ['super', 'global', 'merchant'], true);

        if ($status === 'approved' && $isEligibleExchange) {
            $creditAmount = (int) round($seller_credit['seller_credit_amount'] ?? $seller_credit['credit'] ?? 0);
            $exchangeBal = (int) round($seller_credit['exchange_balance'] ?? 0);
            $coinsWalletBal = (int) round($seller_credit['coins_wallet_balance'] ?? $seller_credit['seller_new_balance'] ?? 0);

            $payload = [
                "status" => "success",
                "message" => "Withdrawal approved. Seller credit is waiting in the exchange pool.",
                "data" => array_merge([
                    "request_id" => (int) $request_id,
                    "credited_to" => "exchange_pool",
                    "seller_credit_amount" => $creditAmount,
                    "exchange_balance" => $exchangeBal,
                    "coins_wallet_balance" => $coinsWalletBal,
                ], $proofPayload),
            ];
            echo json_encode($payload);
            return;
        }

        $payload = [
            "status" => "success",
            "message" => "Withdrawal " . $status . " by merchant",
            "data" => array_merge([
                "request_id" => $request_id,
                "merchant_id" => $merchant_id,
                "withdrawal_amount" => $withdrawal_amount,
                "status" => $status,
                "status_label" => $status === 'approved' ? 'Completed' : 'Rejected',
            ], withdrawal_seller_credit_api_fields($withdrawal_amount), $proofPayload),
        ];
        if (is_array($seller_credit)) {
            $payload["data"]["seller_credit"] = $seller_credit;
            if (!empty($seller_credit['credit'])) {
                $payload["message"] .= '. Seller credited ' . $seller_credit['credit'] . ' coins';
            }
        }
        echo json_encode($payload);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

function uploadWithdrawalPaymentProof($conn) {
    include_once __DIR__ . '/coin_seller_helpers.php';
    coin_seller_ensure_schema($conn);
    withdrawal_cs_ensure_schema($conn);

    $merchantRef = $_POST['merchant_id'] ?? '';
    $sellerRef = $_POST['seller_id'] ?? '';
    $requestId = intval($_POST['request_id'] ?? 0);

    $merchantId = $merchantRef !== '' ? coin_seller_resolve_user_id($conn, $merchantRef) : 0;
    if ($merchantId <= 0 && $merchantRef !== '') {
        $merchantId = intval($merchantRef);
    }
    $sellerId = $sellerRef !== '' ? coin_seller_resolve_user_id($conn, $sellerRef) : 0;
    if ($sellerId <= 0 && $sellerRef !== '') {
        $sellerId = intval($sellerRef);
    }
    if ($merchantId > 0 && $sellerId > 0 && $merchantId !== $sellerId) {
        echo json_encode(["status" => "error", "message" => "merchant_id and seller_id must match"]);
        return;
    }
    $actorId = $sellerId > 0 ? $sellerId : $merchantId;

    if ($actorId <= 0 || $requestId <= 0) {
        echo json_encode(["status" => "error", "message" => "merchant_id/seller_id and request_id are required"]);
        return;
    }

    // Expire any overdue proofs before validating so late uploads cannot bypass lock
    withdrawal_cs_expire_due_proofs($conn, 20);

    $seller = coin_seller_fetch($conn, $actorId);
    if (!$seller || intval($seller['merchant'] ?? 0) !== 1) {
        echo json_encode(["status" => "error", "message" => "Coin seller not found"]);
        return;
    }
    if (!coin_seller_is_active($seller)) {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => "Your coin seller account is suspended or locked. Contact admin to unlock.",
            "code" => "seller_suspended",
            "diamonds_locked" => intval($seller['diamonds_locked'] ?? 0),
            "coins_locked" => intval($seller['coins_locked'] ?? 0),
            "withdraw_suspended" => intval($seller['withdraw_suspended'] ?? 0),
            "seller_status" => coin_seller_normalize_status($seller['seller_status'] ?? 'suspended'),
        ]);
        return;
    }

    $stmt = $conn->prepare("SELECT * FROM withdrawal_requests WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$req) {
        echo json_encode(["status" => "error", "message" => "Withdrawal request not found"]);
        return;
    }
    if (strtolower(trim((string) ($req['request_type'] ?? 'official'))) !== 'coin_seller') {
        echo json_encode(["status" => "error", "message" => "Payment proof is only required for coin-seller withdrawals"]);
        return;
    }
    if (intval($req['merchant_id'] ?? 0) !== $actorId) {
        echo json_encode(["status" => "error", "message" => "Only the assigned seller can upload payment proof for this withdrawal"]);
        return;
    }
    $reqStatus = strtolower(trim((string) ($req['status'] ?? '')));
    if (!in_array($reqStatus, ['approved', 'completed'], true)) {
        echo json_encode(["status" => "error", "message" => "Payment proof can only be uploaded after the withdrawal is confirmed"]);
        return;
    }
    $proofStatus = strtolower(trim((string) ($req['proof_status'] ?? 'none')));
    if ($proofStatus === 'uploaded') {
        echo encode_withdrawal_json([
            "status" => "error",
            "message" => "Payment proof has already been uploaded",
            "proof_status" => "uploaded",
            "payment_proof_url" => withdrawal_cs_proof_url($req['payment_proof_path'] ?? null),
        ]);
        return;
    }
    if ($proofStatus !== 'required') {
        echo json_encode([
            "status" => "error",
            "message" => $proofStatus === 'overdue'
                ? "Payment proof window expired. Contact admin to unlock."
                : "Payment proof is not required for this withdrawal",
            "proof_status" => $proofStatus,
        ]);
        return;
    }
    $requesterId = coin_seller_resolve_user_id($conn, $req['user_id'] ?? 0);
    if ($requesterId <= 0) {
        error_log('uploadWithdrawalPaymentProof: requester not found for withdrawal #' . $requestId);
        echo json_encode(["status" => "error", "message" => "Withdrawal requester account could not be resolved"]);
        return;
    }
    $expiresAt = (string) ($req['proof_expires_at'] ?? '');
    if ($expiresAt !== '' && strtotime($expiresAt) !== false && strtotime($expiresAt) < time()) {
        withdrawal_cs_expire_due_proofs($conn, 20);
        echo json_encode([
            "status" => "error",
            "message" => "Payment proof deadline has expired. Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.",
            "proof_status" => "overdue",
        ]);
        return;
    }

    $saved = withdrawal_cs_save_payment_proof('payment_proof');
    if (empty($saved['ok'])) {
        echo json_encode(["status" => "error", "message" => $saved['error'] ?? 'Failed to save payment proof']);
        return;
    }

    $relPath = (string) $saved['path'];
    $proofUrl = (string) $saved['url'];
    $uploadedAt = date('Y-m-d H:i:s');

    $upd = $conn->prepare(
        "UPDATE withdrawal_requests
         SET payment_proof_path = ?,
             payment_proof_url = ?,
             proof_status = 'uploaded',
             proof_required = 0,
             proof_uploaded_at = NOW()
         WHERE id = ?
           AND request_type = 'coin_seller'
           AND status IN ('approved', 'completed')
           AND proof_status = 'required'"
    );
    if (!$upd) {
        echo json_encode(["status" => "error", "message" => "Database error"]);
        return;
    }
    $upd->bind_param("ssi", $relPath, $proofUrl, $requestId);
    $upd->execute();
    $changed = $upd->affected_rows > 0;
    $upd->close();

    if (!$changed) {
        echo json_encode(["status" => "error", "message" => "Could not update payment proof status"]);
        return;
    }

    $billNumber = withdrawal_cs_bill_number($requestId);
    $requesterMessage = 'The coin seller uploaded payment proof for your withdrawal ' . $billNumber . '.';
    $requesterProofMeta = [
        'type' => 'withdrawal_proof_received',
        'request_id' => $requestId,
        'bill_number' => $billNumber,
        'amount' => (float) ($req['amount'] ?? 0),
        'status' => 'approved',
        'proof_status' => 'uploaded',
        'payment_proof_url' => $proofUrl,
        'image_path' => $proofUrl,
    ];
    $requesterNotice = withdrawal_cs_notify(
        $conn,
        $requesterId,
        'withdrawal_proof_received',
        'Payment proof received',
        $requesterMessage,
        $requesterProofMeta
    );
    if (empty($requesterNotice['ok'])) {
        error_log('uploadWithdrawalPaymentProof: requester notification failed for withdrawal #' . $requestId . ': ' . ($requesterNotice['error'] ?? 'unknown error'));
    }

    withdrawal_cs_mark_proof_required_uploaded($conn, $actorId, $requestId, $proofUrl, $uploadedAt);

    withdrawal_cs_notify(
        $conn,
        $actorId,
        'withdrawal_proof_uploaded',
        'Payment proof uploaded',
        'Payment proof uploaded for withdrawal ' . $billNumber . '. Thank you!',
        [
            'type' => 'withdrawal_proof_uploaded',
            'notice_type' => 'withdrawal_proof_uploaded',
            'request_id' => $requestId,
            'bill_number' => $billNumber,
            'proof_status' => 'uploaded',
            'payment_proof_url' => $proofUrl,
            'image_path' => $proofUrl,
            'proof_uploaded_at' => $uploadedAt,
        ]
    );

    echo encode_withdrawal_json([
        "status" => "success",
        "message" => "Payment proof uploaded successfully",
        "proof_status" => "uploaded",
        "payment_proof_url" => $proofUrl,
        "proof_uploaded_at" => $uploadedAt,
        "data" => [
            "request_id" => $requestId,
            "bill_number" => $billNumber,
            "proof_status" => "uploaded",
            "proof_required" => 0,
            "payment_proof_url" => $proofUrl,
            "proof_uploaded_at" => $uploadedAt,
        ],
    ]);
}

// Close connection
$conn->close();
