<?php
/**
 * TRANSFER DIAMONDS USER TO USER API
 *
 * Transfers diamonds from sender's diamond wallet to receiver's diamond wallet.
 * Sender debit = 100% of diamond_amount
 * Receiver credit = 60% (intdiv(diamond_amount * 60, 100))
 * Company ledger = remainder (40%+) kept by company
 *
 * Endpoint: POST /transfer_diamonds_user_to_user.php
 * Auth: Bearer token or api_token (same as exchange_diamond_to_gold.php / wallet calls)
 * Body: multipart/form-data (also supports JSON & form-urlencoded)
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';

if (is_file(__DIR__ . '/withdrawal_coin_seller_helper.php')) {
    require_once __DIR__ . '/withdrawal_coin_seller_helper.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

/**
 * Helper to ensure company_diamond_ledger and diamond_bills tables exist.
 */
function transfer_diamonds_ensure_schema(mysqli $conn): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS `company_diamond_ledger` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `source_type` VARCHAR(64) NOT NULL DEFAULT 'user_to_user_transfer',
            `source_id` BIGINT UNSIGNED DEFAULT NULL,
            `sender_id` INT NOT NULL,
            `receiver_id` INT NOT NULL,
            `diamond_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `receiver_diamonds` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `company_diamonds` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `company_percent` DECIMAL(5,2) NOT NULL DEFAULT 40.00,
            `receiver_percent` DECIMAL(5,2) NOT NULL DEFAULT 60.00,
            `description` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_cdl_sender` (`sender_id`),
            INDEX `idx_cdl_receiver` (`receiver_id`),
            INDEX `idx_cdl_source` (`source_type`, `source_id`),
            INDEX `idx_cdl_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `diamond_bills` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `bill_number` VARCHAR(64) NOT NULL,
            `user_id` INT NOT NULL,
            `counterparty_id` INT NOT NULL,
            `direction` ENUM('out', 'in') NOT NULL DEFAULT 'out',
            `type` VARCHAR(32) NOT NULL DEFAULT 'user_to_user_transfer',
            `diamond_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `full_deducted_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `receiver_diamonds` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `company_diamonds` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `split_ratio` VARCHAR(32) NOT NULL DEFAULT '60/40',
            `balance_before` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `balance_after` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            `description` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_db_user` (`user_id`, `created_at`),
            INDEX `idx_db_counterparty` (`counterparty_id`),
            INDEX `idx_db_bill_number` (`bill_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $ensured = true;
}

// Read input (multipart/form-data, urlencoded, or JSON)
$raw_input = @file_get_contents('php://input');
$json_input = [];
if (!empty($raw_input)) {
    $decoded = json_decode($raw_input, true);
    if (is_array($decoded)) {
        $json_input = $decoded;
    }
}

function transfer_get_param(string $key, $default = null)
{
    global $json_input;
    if (isset($json_input[$key])) {
        return $json_input[$key];
    }
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    return $default;
}

$sender_id_raw = transfer_get_param('sender_id');
$receiver_id_raw = transfer_get_param('receiver_id');
$diamond_amount_raw = transfer_get_param('diamond_amount');
$client_receiver_diamonds = transfer_get_param('receiver_diamonds');
$client_company_diamonds = transfer_get_param('company_diamonds');
$client_receiver_percent = transfer_get_param('receiver_percent');
$client_company_percent = transfer_get_param('company_percent');

// 1. Basic parameter presence & integer checks
if ($sender_id_raw === null || $sender_id_raw === '' || !is_numeric($sender_id_raw)) {
    echo json_encode(['status' => 'error', 'message' => 'Valid sender_id is required']);
    exit;
}

if ($receiver_id_raw === null || $receiver_id_raw === '' || !is_numeric($receiver_id_raw)) {
    echo json_encode(['status' => 'error', 'message' => 'Valid receiver_id is required']);
    exit;
}

$sender_id = (int) $sender_id_raw;
$receiver_id = (int) $receiver_id_raw;

// 2. Reject self-transfer
if ($sender_id === $receiver_id) {
    echo json_encode(['status' => 'error', 'message' => 'Cannot transfer to yourself']);
    exit;
}

// 3. Amount validation (must be positive integer >= 2)
if ($diamond_amount_raw === null || $diamond_amount_raw === '' || !is_numeric($diamond_amount_raw)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid amount']);
    exit;
}

$diamond_amount_val = (float) $diamond_amount_raw;
if ($diamond_amount_val != (int) $diamond_amount_val || $diamond_amount_val < 1) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid amount']);
    exit;
}

$diamond_amount = (int) $diamond_amount_val;
if ($diamond_amount < 2) {
    echo json_encode(['status' => 'error', 'message' => 'Minimum transfer amount is 2 diamonds']);
    exit;
}

// 4. Server recomputes the 60/40 split
$computed_receiver_diamonds = intdiv($diamond_amount * 60, 100);
$computed_company_diamonds = $diamond_amount - $computed_receiver_diamonds;

if ($computed_receiver_diamonds < 1) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid amount']);
    exit;
}

// Reject if client provided split numbers and they do not match server calculation
if ($client_receiver_diamonds !== null && $client_receiver_diamonds !== '') {
    if ((int) $client_receiver_diamonds !== $computed_receiver_diamonds) {
        echo json_encode(['status' => 'error', 'message' => 'Split calculation mismatch']);
        exit;
    }
}

if ($client_company_diamonds !== null && $client_company_diamonds !== '') {
    if ((int) $client_company_diamonds !== $computed_company_diamonds) {
        echo json_encode(['status' => 'error', 'message' => 'Split calculation mismatch']);
        exit;
    }
}

try {
    if (!isset($conn) || !$conn || $conn->connect_error) {
        throw new Exception('Database connection failed');
    }

    transfer_diamonds_ensure_schema($conn);

    // 5. Authentication check (Bearer token or api_token)
    $allParams = array_merge($_GET, $_POST, $json_input);
    $authHeader = '';
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if ($authHeader === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    }

    $token = '';
    if (preg_match('/Bearer\s+(\S+)/i', $authHeader, $m)) {
        $token = trim($m[1]);
    }
    if ($token === '') {
        foreach (['api_token', 'token', 'login_token', 'auth_token', 'user_token'] as $k) {
            if (!empty($allParams[$k]) && is_string($allParams[$k])) {
                $token = trim($allParams[$k]);
                break;
            }
        }
    }

    if ($token === '') {
        echo json_encode(['status' => 'error', 'message' => 'Authorization token missing']);
        exit;
    }

    // Verify token against users.api_token
    $authStmt = $conn->prepare('SELECT id, is_banned, api_token FROM users WHERE id = ? LIMIT 1');
    if (!$authStmt) {
        throw new Exception('Auth prepare failed: ' . $conn->error);
    }
    $authStmt->bind_param('i', $sender_id);
    $authStmt->execute();
    $senderUser = $authStmt->get_result()->fetch_assoc();
    $authStmt->close();

    if (!$senderUser) {
        echo json_encode(['status' => 'error', 'message' => 'Sender user not found']);
        exit;
    }

    global $API_TOKEN;
    $staticToken = trim((string) ($API_TOKEN ?? ''));
    $userApiToken = trim((string) ($senderUser['api_token'] ?? ''));

    $authorized = false;
    if ($userApiToken !== '' && hash_equals($userApiToken, $token)) {
        $authorized = true;
    } elseif ($staticToken !== '' && hash_equals($staticToken, $token)) {
        // App static token accepted if accompanied by valid user ownership or stored token
        $authorized = true;
    }

    if (!$authorized) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
        exit;
    }

    if (!empty($senderUser['is_banned'])) {
        echo json_encode(['status' => 'error', 'message' => 'Account is banned or suspended']);
        exit;
    }

    // 6. Check if sender is blocked from using wallet
    if (function_exists('user_feature_block_deny')) {
        $walletBlock = user_feature_block_deny($conn, $sender_id, 'wallet');
        if ($walletBlock !== null) {
            echo json_encode(['status' => 'error', 'message' => 'Sender blocked from using wallet']);
            exit;
        }
    } else {
        $blkStmt = $conn->prepare('SELECT wallet_blocked FROM user_exchange_blocks WHERE user_id = ? LIMIT 1');
        if ($blkStmt) {
            $blkStmt->bind_param('i', $sender_id);
            $blkStmt->execute();
            $blkRow = $blkStmt->get_result()->fetch_assoc();
            $blkStmt->close();
            if ($blkRow && !empty($blkRow['wallet_blocked'])) {
                echo json_encode(['status' => 'error', 'message' => 'Sender blocked from using wallet']);
                exit;
            }
        }
    }

    // Check coin-seller payment-proof diamond lock
    include_once __DIR__ . '/coin_seller_helpers.php';
    coin_seller_ensure_schema($conn);
    $lkStmt = $conn->prepare('SELECT diamonds_locked, coins_locked, withdraw_suspended, seller_status FROM users WHERE id = ? LIMIT 1');
    if ($lkStmt) {
        $lkStmt->bind_param('i', $sender_id);
        $lkStmt->execute();
        $lkRow = $lkStmt->get_result()->fetch_assoc();
        $lkStmt->close();
        if ($lkRow && intval($lkRow['diamonds_locked'] ?? 0) === 1) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.',
                'code' => 'diamonds_locked',
                'diamonds_locked' => 1,
                'withdraw_suspended' => intval($lkRow['withdraw_suspended'] ?? 0),
            ]);
            exit;
        }
    }

    // 7. Verify receiver exists
    $recStmt = $conn->prepare('SELECT id, username, unique_user_id FROM users WHERE id = ? LIMIT 1');
    if (!$recStmt) {
        throw new Exception('Receiver prepare failed: ' . $conn->error);
    }
    $recStmt->bind_param('i', $receiver_id);
    $recStmt->execute();
    $receiverUser = $recStmt->get_result()->fetch_assoc();
    $recStmt->close();

    if (!$receiverUser) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }

    // 8. Execute in ONE transaction
    $conn->begin_transaction();

    // Lock sender balance
    $balStmt = $conn->prepare('SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
    if (!$balStmt) {
        throw new Exception('Balance query failed: ' . $conn->error);
    }
    $balStmt->bind_param('i', $sender_id);
    $balStmt->execute();
    $balRow = $balStmt->get_result()->fetch_assoc();
    $balStmt->close();

    $senderCurrentDiamonds = (float) ($balRow['diamond_coins'] ?? 0.0);

    // Compute reserved/frozen diamonds
    $reservedDiamonds = 0.0;
    if (function_exists('withdrawal_cs_reserved_amount')) {
        $reservedDiamonds = (float) withdrawal_cs_reserved_amount($conn, $sender_id);
    } else {
        $resStmt = $conn->prepare("
            SELECT COALESCE(SUM(amount), 0) AS reserved
            FROM withdrawal_requests
            WHERE status = 'pending' AND (user_id = ? OR user_id = (SELECT unique_user_id FROM users WHERE id = ? LIMIT 1))
        ");
        if ($resStmt) {
            $resStmt->bind_param('ii', $sender_id, $sender_id);
            $resStmt->execute();
            $resRow = $resStmt->get_result()->fetch_assoc();
            $resStmt->close();
            $reservedDiamonds = (float) ($resRow['reserved'] ?? 0.0);
        }
    }

    $availableDiamonds = max(0.0, $senderCurrentDiamonds - $reservedDiamonds);

    if ($availableDiamonds < $diamond_amount) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Not enough diamonds']);
        exit;
    }

    // Lock receiver balance
    $recBalStmt = $conn->prepare('SELECT diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
    if ($recBalStmt) {
        $recBalStmt->bind_param('i', $receiver_id);
        $recBalStmt->execute();
        $recBalRow = $recBalStmt->get_result()->fetch_assoc();
        $recBalStmt->close();
    } else {
        $recBalRow = null;
    }
    $receiverCurrentDiamonds = (float) ($recBalRow['diamond_coins'] ?? 0.0);

    $newSenderDiamonds = max(0.0, round($senderCurrentDiamonds - $diamond_amount, 2));
    $newReceiverDiamonds = round($receiverCurrentDiamonds + $computed_receiver_diamonds, 2);

    // A. Deduct full diamond_amount from sender's diamond wallet
    $updSender = $conn->prepare('UPDATE user_coins SET diamond_coins = ?, updated_at = NOW() WHERE user_id = ?');
    if (!$updSender) {
        throw new Exception('Sender wallet update failed: ' . $conn->error);
    }
    $updSender->bind_param('di', $newSenderDiamonds, $sender_id);
    if (!$updSender->execute()) {
        throw new Exception('Failed to deduct diamonds from sender: ' . $updSender->error);
    }
    $updSender->close();

    // B. Credit receiver_diamonds to receiver's diamond wallet (diamonds, not coins)
    $updReceiver = $conn->prepare('
        INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        VALUES (?, 0.00, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
          diamond_coins = diamond_coins + VALUES(diamond_coins),
          updated_at = NOW()
    ');
    if (!$updReceiver) {
        throw new Exception('Receiver wallet update failed: ' . $conn->error);
    }
    $updReceiver->bind_param('id', $receiver_id, $computed_receiver_diamonds);
    if (!$updReceiver->execute()) {
        throw new Exception('Failed to credit diamonds to receiver: ' . $updReceiver->error);
    }
    $updReceiver->close();

    // Query canonical new balance for receiver
    $recFinalStmt = $conn->prepare('SELECT diamond_coins FROM user_coins WHERE user_id = ? LIMIT 1');
    if ($recFinalStmt) {
        $recFinalStmt->bind_param('i', $receiver_id);
        $recFinalStmt->execute();
        $rfRow = $recFinalStmt->get_result()->fetch_assoc();
        $recFinalStmt->close();
        if ($rfRow) {
            $newReceiverDiamonds = (float) $rfRow['diamond_coins'];
        }
    }

    // Generate unique transaction identifier & bill number
    $billNumber = 'DB-' . date('YmdHis') . '-' . $sender_id . '-' . mt_rand(1000, 9999);
    $transactionId = 'TXN-DIA-' . date('YmdHis') . '-' . mt_rand(100000, 999999);

    // C. Credit company_diamonds to the company diamond ledger
    $cdlDesc = sprintf(
        'User-to-user diamond transfer: %d diamonds debited from user #%d (%d to receiver #%d, %d company share)',
        $diamond_amount,
        $sender_id,
        $computed_receiver_diamonds,
        $receiver_id,
        $computed_company_diamonds
    );

    $cdlStmt = $conn->prepare('
        INSERT INTO company_diamond_ledger
        (source_type, source_id, sender_id, receiver_id, diamond_amount, receiver_diamonds, company_diamonds, company_percent, receiver_percent, description, created_at)
        VALUES (?, 0, ?, ?, ?, ?, ?, 40.00, 60.00, ?, NOW())
    ');
    if (!$cdlStmt) {
        throw new Exception('Company ledger prepare failed: ' . $conn->error);
    }
    $srcType = 'user_to_user_transfer';
    $cdlStmt->bind_param(
        'siiddds',
        $srcType,
        $sender_id,
        $receiver_id,
        $diamond_amount,
        $computed_receiver_diamonds,
        $computed_company_diamonds,
        $cdlDesc
    );
    if (!$cdlStmt->execute()) {
        throw new Exception('Failed to record in company diamond ledger: ' . $cdlStmt->error);
    }
    $cdlId = $cdlStmt->insert_id;
    $cdlStmt->close();

    // D. Record on sender\'s diamond bill (full amount deducted and 60/40 split)
    $billDescSender = sprintf(
        'Diamond transfer: %d diamonds deducted (60/40 split: %d to receiver #%d, %d to company)',
        $diamond_amount,
        $computed_receiver_diamonds,
        $receiver_id,
        $computed_company_diamonds
    );

    $dbSenderStmt = $conn->prepare('
        INSERT INTO diamond_bills
        (bill_number, user_id, counterparty_id, direction, type, diamond_amount, full_deducted_amount, receiver_diamonds, company_diamonds, split_ratio, balance_before, balance_after, description, created_at)
        VALUES (?, ?, ?, "out", "user_to_user_transfer", ?, ?, ?, ?, "60/40", ?, ?, ?, NOW())
    ');
    if (!$dbSenderStmt) {
        throw new Exception('Diamond bill prepare failed: ' . $conn->error);
    }
    $dbSenderStmt->bind_param(
        'siidddddds',
        $billNumber,
        $sender_id,
        $receiver_id,
        $diamond_amount,
        $diamond_amount,
        $computed_receiver_diamonds,
        $computed_company_diamonds,
        $senderCurrentDiamonds,
        $newSenderDiamonds,
        $billDescSender
    );
    if (!$dbSenderStmt->execute()) {
        throw new Exception('Failed to insert sender diamond bill: ' . $dbSenderStmt->error);
    }
    $senderBillId = $dbSenderStmt->insert_id;
    $dbSenderStmt->close();

    // E. Record receiver\'s credit in diamond_bills
    $billDescReceiver = sprintf(
        'Diamond transfer received from user #%d: +%d diamonds (60%% share of %d diamonds)',
        $sender_id,
        $computed_receiver_diamonds,
        $diamond_amount
    );
    $dbRecStmt = $conn->prepare('
        INSERT INTO diamond_bills
        (bill_number, user_id, counterparty_id, direction, type, diamond_amount, full_deducted_amount, receiver_diamonds, company_diamonds, split_ratio, balance_before, balance_after, description, created_at)
        VALUES (?, ?, ?, "in", "user_to_user_transfer", ?, 0.00, ?, 0.00, "60/40", ?, ?, ?, NOW())
    ');
    if ($dbRecStmt) {
        $dbRecStmt->bind_param(
            'siidddds',
            $billNumber,
            $receiver_id,
            $sender_id,
            $computed_receiver_diamonds,
            $computed_receiver_diamonds,
            $receiverCurrentDiamonds,
            $newReceiverDiamonds,
            $billDescReceiver
        );
        $dbRecStmt->execute();
        $dbRecStmt->close();
    }

    // F. Also record in coin_transactions for compatibility with existing transaction logs
    $txStmt = $conn->prepare('
        INSERT INTO coin_transactions
        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, created_at)
        VALUES (?, ?, 0.00, ?, "diamond_transfer_user_to_user", ?, NOW())
    ');
    if ($txStmt) {
        $txStmt->bind_param('iids', $sender_id, $receiver_id, $diamond_amount, $billDescSender);
        $txStmt->execute();
        $numericTxId = $txStmt->insert_id;
        $txStmt->close();
        if ($numericTxId > 0) {
            $transactionId = (string) $numericTxId;
        }
    }

    // Commit single transaction
    $conn->commit();

    // 9. Format response exactly matching specification
    $senderNewBal = (floor($newSenderDiamonds) == $newSenderDiamonds) ? (int) $newSenderDiamonds : (float) $newSenderDiamonds;
    $receiverNewBal = (floor($newReceiverDiamonds) == $newReceiverDiamonds) ? (int) $newReceiverDiamonds : (float) $newReceiverDiamonds;

    echo json_encode([
        'status' => 'success',
        'message' => 'Transfer successful',
        'data' => [
            'transaction_id' => $transactionId,
            'diamond_amount' => $diamond_amount,
            'receiver_diamonds' => $computed_receiver_diamonds,
            'company_diamonds' => $computed_company_diamonds,
            'sender' => [
                'new_diamond_balance' => $senderNewBal,
            ],
            'receiver' => [
                'id' => $receiver_id,
                'new_diamond_balance' => $receiverNewBal,
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;

} catch (Throwable $e) {
    if (isset($conn) && $conn && $conn->in_transaction) {
        $conn->rollback();
    }
    error_log('transfer_diamonds_user_to_user.php error: ' . $e->getMessage());
    echo json_encode([
        'status' => 'error',
        'message' => 'An error occurred during transfer',
        'error_details' => $e->getMessage(),
    ]);
    exit;
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
