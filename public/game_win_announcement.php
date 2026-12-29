<?php
include 'config.php';
require_once __DIR__ . '/wallet_auth_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method not allowed'
    ]);
    exit;
}

// Free mint disabled — was abuseable with only static API_TOKEN.
wallet_deny_mint('game_win_announcement coin credit is disabled');

$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$input = is_array($jsonInput) ? $jsonInput : $_POST;

function apiParam(array $input, string $key, $default = null) {
    return array_key_exists($key, $input) ? $input[$key] : $default;
}

$userId = (int) apiParam($input, 'user_id', 0);
$gameName = trim((string) apiParam($input, 'game_name', ''));
$amount = (float) apiParam($input, 'amount', 50000);
$announceGlobal = (int) apiParam($input, 'announce_global', 1);
$country = trim((string) apiParam($input, 'country', 'global'));
$orderId = trim((string) apiParam($input, 'order_id', ''));
$roundId = trim((string) apiParam($input, 'round_id', ''));

if ($userId <= 0 || $gameName === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id and game_name are required'
    ]);
    exit;
}

if ($amount <= 0) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'amount must be greater than 0'
    ]);
    exit;
}

$amount = round($amount, 2);
$amountInt = (int) round($amount);
$formattedAmount = number_format($amountInt);
$messageTitle = 'Game Winner';

try {
    $conn->begin_transaction();

    $userStmt = $conn->prepare("
        SELECT id, COALESCE(username, name, 'User') AS username, country, gold_coins
        FROM users
        WHERE id = ?
        FOR UPDATE
    ");
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();

    if (!$userResult || $userResult->num_rows === 0) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'User not found'
        ]);
        exit;
    }

    $user = $userResult->fetch_assoc();
    $username = $user['username'] ?: 'User';
    $resolvedCountry = $country !== '' && strtolower($country) !== 'global'
        ? $country
        : ($user['country'] ?: 'global');
    $announcementMessage = $username . ' win ' . $formattedAmount . ' coins from ' . $gameName;

    $updateUserStmt = $conn->prepare("
        UPDATE users
        SET gold_coins = gold_coins + ?
        WHERE id = ?
    ");
    $updateUserStmt->bind_param('di', $amount, $userId);
    $updateUserStmt->execute();

    $coinsLockStmt = $conn->prepare("
        SELECT id
        FROM user_coins
        WHERE user_id = ?
        FOR UPDATE
    ");
    $coinsLockStmt->bind_param('i', $userId);
    $coinsLockStmt->execute();
    $coinsResult = $coinsLockStmt->get_result();

    if ($coinsResult && $coinsResult->num_rows > 0) {
        $updateCoinsStmt = $conn->prepare("
            UPDATE user_coins
            SET gold_coins = gold_coins + ?, updated_at = NOW()
            WHERE user_id = ?
        ");
        $updateCoinsStmt->bind_param('di', $amount, $userId);
        $updateCoinsStmt->execute();
    } else {
        $insertCoinsStmt = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
            VALUES (?, ?, 0.00, NOW(), NOW())
        ");
        $insertCoinsStmt->bind_param('id', $userId, $amount);
        $insertCoinsStmt->execute();
    }

    $finalOrderId = $orderId !== '' ? $orderId : ('game_win_' . $userId . '_' . time());
    $finalRoundId = $roundId !== '' ? $roundId : ('win_round_' . time());
    $gameId = substr(preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower($gameName)), 0, 100);
    if ($gameId === '') {
        $gameId = 'game_win';
    }

    $txCheckStmt = $conn->prepare("SELECT id FROM game_transactions WHERE order_id = ? LIMIT 1");
    $txCheckStmt->bind_param('s', $finalOrderId);
    $txCheckStmt->execute();
    $txCheckResult = $txCheckStmt->get_result();
    if ($txCheckResult && $txCheckResult->num_rows > 0) {
        $conn->rollback();
        http_response_code(409);
        echo json_encode([
            'status' => 'error',
            'message' => 'Duplicate order_id'
        ]);
        exit;
    }

    $newBalanceStmt = $conn->prepare("SELECT gold_coins FROM users WHERE id = ? LIMIT 1");
    $newBalanceStmt->bind_param('i', $userId);
    $newBalanceStmt->execute();
    $newBalanceRow = $newBalanceStmt->get_result()->fetch_assoc();
    $newBalance = (int) ($newBalanceRow['gold_coins'] ?? 0);

    $insertGameTxStmt = $conn->prepare("
        INSERT INTO game_transactions (order_id, user_id, game_id, round_id, coins_change, new_balance, type, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'gain', NOW())
    ");
    $insertGameTxStmt->bind_param('sissii', $finalOrderId, $userId, $gameId, $finalRoundId, $amountInt, $newBalance);
    $insertGameTxStmt->execute();

    $scoreCheckStmt = $conn->prepare("SELECT id FROM game_scores WHERE user_id = ? AND game_id = ? LIMIT 1");
    $scoreCheckStmt->bind_param('is', $userId, $gameId);
    $scoreCheckStmt->execute();
    $scoreCheckResult = $scoreCheckStmt->get_result();
    if ($scoreCheckResult && $scoreRow = $scoreCheckResult->fetch_assoc()) {
        $updateScoreStmt = $conn->prepare("UPDATE game_scores SET score = ?, updated_at = NOW() WHERE id = ?");
        $scoreRowId = (int) $scoreRow['id'];
        $updateScoreStmt->bind_param('ii', $newBalance, $scoreRowId);
        $updateScoreStmt->execute();
    } else {
        $insertScoreStmt = $conn->prepare("
            INSERT INTO game_scores (user_id, game_id, score, created_at, updated_at)
            VALUES (?, ?, ?, NOW(), NOW())
        ");
        $insertScoreStmt->bind_param('isi', $userId, $gameId, $newBalance);
        $insertScoreStmt->execute();
    }

    $messageId = null;

    $conn->commit();

    if ($amountInt >= 50000) {
        require_once __DIR__ . '/game_win_helper.php';
        game_win_announce_gold_win(
            $conn,
            $userId,
            $gameId,
            $amountInt,
            $finalOrderId,
            $finalRoundId,
            $gameName
        );
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Winner coins credited successfully',
        'data' => [
            'user_id' => $userId,
            'username' => $username,
            'game_name' => $gameName,
            'coins_awarded' => $amountInt,
            'new_balance' => $newBalance,
            'announcement_message' => $announcementMessage,
            'order_id' => $finalOrderId,
            'round_id' => $finalRoundId,
            'announce_global' => $announceGlobal,
            'message_id' => $messageId
        ]
    ]);
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to process game winner',
        'error' => $e->getMessage()
    ]);
}
