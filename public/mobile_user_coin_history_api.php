<?php
/**
 * Mobile API: User Coin History
 * Endpoint: /mobile_user_coin_history_api.php
 * Params:
 *  - user_id (required): The unique_user_id or db id of the user
 *  - limit (optional): Number of recent transactions to return (default 50)
 *  - type (optional): 'coin' or 'game' (filters history)
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$rawUserRef = trim($_GET['user_id'] ?? $_POST['user_id'] ?? '');

$user_id = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $user_id = unique_id_resolve_user_id($conn, $rawUserRef);
} else {
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ss", $rawUserRef, $rawUserRef);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) $user_id = (int)$row['id'];
    }
}

if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'User not found or invalid user_id']);
    exit;
}

$limit = intval($_GET['limit'] ?? $_POST['limit'] ?? 50);
$type_filter = strtolower(trim($_GET['type'] ?? $_POST['type'] ?? ''));
if ($type_filter === 'coins') $type_filter = 'coin';

try {
    $history = [];

    // Gifts sent (spent coins)
    $qtyExpr = '1';
    $qcol = $conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
    if ($qcol && $qcol->num_rows > 0) {
        $qtyExpr = 'GREATEST(COALESCE(quantity, 1), 1)';
    }
    
    $res = $conn->prepare("SELECT id, gift_price * $qtyExpr as amount, created_at, 'GIFT SENT' as descr FROM gift_transactions WHERE sender_id = ? ORDER BY created_at DESC LIMIT ?");
    if ($res) {
        $res->bind_param("ii", $user_id, $limit);
        $res->execute();
        $result = $res->get_result();
        if ($result) {
            while ($r = $result->fetch_assoc()) {
                $history[] = ['id' => intval($r['id']), 'description' => strtoupper($r['descr']), 'amount' => -floatval($r['amount']), 'type' => 'coin', 'created_at' => $r['created_at']];
            }
        }
        $res->close();
    }

    // Games played
    if ($conn->query("SHOW TABLES LIKE 'game_transactions'")->num_rows > 0) {
        $res = $conn->prepare("SELECT id, coins_change, type, created_at, 'GAME' as descr FROM game_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        if ($res) {
            $res->bind_param("ii", $user_id, $limit);
            $res->execute();
            $result = $res->get_result();
            if ($result) {
                while ($r = $result->fetch_assoc()) {
                    $change = floatval($r['coins_change']);
                    $desc = 'GAME ' . strtoupper($r['type']);
                    if ($change == 0 && strtoupper($r['type']) === 'WIN') continue; // skip 0 win
                    $history[] = ['id' => intval($r['id']), 'description' => $desc, 'amount' => $change, 'type' => 'game', 'created_at' => $r['created_at']];
                }
            }
            $res->close();
        }
    }

    // Coin transactions (user to user transfers)
    $res = $conn->prepare("SELECT id, sender_id, receiver_id, gold_coins_sent, transaction_type, created_at FROM coin_transactions WHERE (receiver_id = ? OR sender_id = ?) AND transaction_type = 'user_to_user' ORDER BY created_at DESC LIMIT ?");
    if ($res) {
        $res->bind_param("iii", $user_id, $user_id, $limit);
        $res->execute();
        $result = $res->get_result();
        if ($result) {
            while ($r = $result->fetch_assoc()) {
                $amt = floatval($r['gold_coins_sent']);
                if ($amt > 0) {
                    $isSender = (intval($r['sender_id']) === $user_id);
                    $desc = 'USER TRANSFER';
                    $history[] = ['id' => intval($r['id']), 'description' => $desc, 'amount' => $isSender ? -$amt : $amt, 'type' => 'coin', 'created_at' => $r['created_at']];
                }
            }
        }
        $res->close();
    }

    // Diamond bills (user to user diamond transfers with 60/40 split)
    $chkDb = @$conn->query("SHOW TABLES LIKE 'diamond_bills'");
    if ($chkDb && $chkDb->num_rows > 0) {
        $res = $conn->prepare("SELECT id, bill_number, user_id, counterparty_id, direction, diamond_amount, full_deducted_amount, receiver_diamonds, company_diamonds, split_ratio, description, created_at FROM diamond_bills WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        if ($res) {
            $res->bind_param("ii", $user_id, $limit);
            $res->execute();
            $result = $res->get_result();
            if ($result) {
                while ($r = $result->fetch_assoc()) {
                    $isSender = ($r['direction'] === 'out');
                    $amt = $isSender ? -floatval($r['full_deducted_amount'] ?: $r['diamond_amount']) : floatval($r['diamond_amount']);
                    $desc = $r['description'] ?: ($isSender ? 'DIAMOND TRANSFER (60/40 SPLIT)' : 'DIAMOND RECEIVED');
                    $history[] = [
                        'id' => intval($r['id']),
                        'bill_number' => $r['bill_number'],
                        'description' => $desc,
                        'amount' => $amt,
                        'diamond_amount' => floatval($r['diamond_amount']),
                        'full_deducted_amount' => floatval($r['full_deducted_amount']),
                        'receiver_diamonds' => floatval($r['receiver_diamonds']),
                        'company_diamonds' => floatval($r['company_diamonds']),
                        'split_ratio' => $r['split_ratio'],
                        'type' => 'diamond',
                        'created_at' => $r['created_at']
                    ];
                }
            }
            $res->close();
        }
    }
    
    // Lucky Gift Spins (spent gold)
    if ($conn->query("SHOW TABLES LIKE 'lucky_gift_spins'")->num_rows > 0) {
        $res = $conn->prepare("SELECT id, gift_price as amount, spin_date as created_at FROM lucky_gift_spins WHERE sender_id = ? ORDER BY spin_date DESC LIMIT ?");
        if ($res) {
            $res->bind_param("ii", $user_id, $limit);
            $res->execute();
            $result = $res->get_result();
            if ($result) {
                while ($r = $result->fetch_assoc()) {
                    $amt = floatval($r['amount']);
                    if ($amt > 0) {
                        $history[] = ['id' => intval($r['id']), 'description' => 'LUCKY SPIN', 'amount' => -$amt, 'type' => 'game', 'created_at' => $r['created_at']];
                    }
                }
            }
            $res->close();
        }
    }

    // Filter by type if requested
    if ($type_filter !== '') {
        $history = array_filter($history, function($item) use ($type_filter) {
            return $item['type'] === $type_filter;
        });
    }

    // Sort by date descending
    usort($history, function($a, $b) {
        return strtotime($b['created_at']) < strtotime($a['created_at']) ? 1 : -1;
    });
    
    // Slice top $limit
    $history = array_slice($history, 0, $limit);

    echo json_encode([
        'status' => 'success',
        'message' => 'ok',
        'data' => [
            'history' => array_values($history)
        ]
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to retrieve transaction history',
        'detail' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
}
