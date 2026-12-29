<?php
/**
 * USER COINS BALANCE API
 * Endpoint: get_user_coins.php
 *
 * App may send unique_user_id (agha) or users.id (123).
 * Wallet always keyed by users.id → user_coins.user_id (JOIN match).
 */

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
header('Content-Type: application/json; charset=utf-8');

$rawRef = isset($_REQUEST['user_id']) ? $_REQUEST['user_id'] : '';
if ($rawRef === '' || $rawRef === null) {
    $jsonCoins = json_decode((string) @file_get_contents('php://input'), true);
    $rawRef = is_array($jsonCoins) ? ($jsonCoins['user_id'] ?? '') : '';
}
$rawRef = unique_id_normalize($rawRef);

if ($rawRef === '' || !unique_id_is_valid($rawRef)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Valid user_id is required',
    ]);
    exit;
}

try {
    // 1) Resolve display id (agha) / old unique / numeric → users.id
    $internalId = unique_id_resolve_user_id($conn, $rawRef);
    if ($internalId <= 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'User not found',
        ]);
        exit;
    }

    // 2) JOIN: users row ↔ user_coins.user_id must be same id
    $stmt = $conn->prepare(
        'SELECT u.id AS internal_user_id,
                u.unique_user_id,
                COALESCE(u.gold_coins, 0) AS users_gold_coins,
                uc.user_id AS wallet_user_id,
                COALESCE(uc.gold_coins, 0) AS gold_coins,
                COALESCE(uc.diamond_coins, 0) AS diamond_coins,
                uc.created_at,
                uc.updated_at
         FROM users u
         LEFT JOIN user_coins uc ON uc.user_id = u.id
         WHERE u.id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        throw new Exception($conn->error);
    }
    $stmt->bind_param('i', $internalId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        echo json_encode([
            'status' => 'error',
            'message' => 'User not found',
        ]);
        exit;
    }

    $walletUserId = (int) ($row['wallet_user_id'] ?? 0);
    $uniqueDisplay = trim((string) ($row['unique_user_id'] ?? ''));
    $usersGold = (float) ($row['users_gold_coins'] ?? 0);

    $live = user_wallet_live_balances($conn, $internalId, $usersGold);
    $row['gold_coins'] = $live['gold_coins'];
    $row['diamond_coins'] = $live['diamond_coins'];
    $exBlock = user_exchange_block_info($conn, $internalId);
    if ($walletUserId <= 0) {
        $walletUserId = $internalId;
        $row['wallet_user_id'] = $internalId;
    }

    // user_id in JSON: numeric only (Flutter int-safe). Alphabetic unique in unique_user_id.
    $appUserId = ($uniqueDisplay !== '' && ctype_digit($uniqueDisplay))
        ? $uniqueDisplay
        : (string) $internalId;

    echo json_encode([
        'status' => 'success',
        'message' => 'Coins balance retrieved successfully',
        'data' => [
            'user_id' => $appUserId,
            'unique_user_id' => $uniqueDisplay !== '' ? $uniqueDisplay : null,
            'display_user_id' => $uniqueDisplay !== '' ? $uniqueDisplay : $appUserId,
            'internal_user_id' => $internalId,
            'wallet_user_id' => $walletUserId,
            'id_match' => ($walletUserId === $internalId),
            'gold_coins' => (float) $row['gold_coins'],
            'diamond_coins' => (float) $row['diamond_coins'],
            'exchange_blocked' => !empty($exBlock['is_blocked']) ? 1 : 0,
            'wallet_blocked' => !empty($exBlock['wallet_blocked']) ? 1 : 0,
            'withdraw_blocked' => !empty($exBlock['withdraw_blocked']) ? 1 : 0,
            'can_exchange' => empty($exBlock['is_blocked']) && empty($exBlock['wallet_blocked']),
            'can_use_wallet' => empty($exBlock['wallet_blocked']),
            'can_withdraw' => empty($exBlock['withdraw_blocked']),
            'exchange_rate' => user_exchange_rate()['label'],
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
