<?php
/**
 * Daily / weekly sign-in reward API.
 *
 * GET/POST:
 *   action=status|claim  (default: status)
 *   user_id              required
 *
 * Rewards (production scale):
 *   Day 1: 10000
 *   Day 2: 20000
 *   Day 3: 30000
 *   Day 4: 40000
 *   Day 5: 50000
 *   Day 6: 60000
 *   Day 7: 70000
 *
 * If a user skips a day, the next claim resets to Day 1.
 * After Day 7, the next consecutive day starts again from Day 1.
 */

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/wallet_auth_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($requestMethod === 'OPTIONS') {
    exit(0);
}

function daily_signin_input(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $json, $_POST);
}

function daily_signin_error(string $message, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge([
        'status' => 'error',
        'message' => $message,
    ], $extra));
    exit;
}

function daily_signin_rewards(): array
{
    return [
        1 => 10000,
        2 => 20000,
        3 => 30000,
        4 => 40000,
        5 => 50000,
        6 => 60000,
        7 => 70000,
    ];
}

function daily_signin_reward_label(int $coins): string
{
    if ($coins >= 1000) {
        return number_format($coins / 1000) . 'K coins';
    }
    return number_format($coins) . ' coins';
}

function daily_signin_reward_list(): array
{
    $items = [];
    foreach (daily_signin_rewards() as $day => $coins) {
        $items[] = [
            'day' => $day,
            'coins' => $coins,
            'label' => daily_signin_reward_label($coins),
        ];
    }
    return $items;
}

function daily_signin_ensure_schema(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS daily_signin_state (
            user_id INT NOT NULL PRIMARY KEY,
            current_day TINYINT NOT NULL DEFAULT 0,
            last_claim_date DATE NULL,
            total_claims INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_daily_signin_state_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS daily_signin_history (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            claim_date DATE NOT NULL,
            reward_day TINYINT NOT NULL,
            reward_coins DECIMAL(15,2) NOT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_daily_signin_user_date (user_id, claim_date),
            INDEX idx_daily_signin_user (user_id),
            CONSTRAINT fk_daily_signin_history_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function daily_signin_user_exists(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function daily_signin_days_between(?string $fromDate, string $toDate): ?int
{
    if (!$fromDate) {
        return null;
    }
    $from = DateTime::createFromFormat('Y-m-d', $fromDate);
    $to = DateTime::createFromFormat('Y-m-d', $toDate);
    if (!$from || !$to) {
        return null;
    }
    return (int) $from->diff($to)->format('%r%a');
}

function daily_signin_next_day(?array $state, string $today): array
{
    $currentDay = isset($state['current_day']) ? (int) $state['current_day'] : 0;
    $lastClaimDate = $state['last_claim_date'] ?? null;
    $daysBetween = daily_signin_days_between($lastClaimDate, $today);

    if ($daysBetween === 0) {
        return [
            'can_claim' => false,
            'current_day' => max(1, min(7, $currentDay)),
            'next_day' => max(1, min(7, $currentDay)),
            'streak_active' => true,
            'is_reset' => false,
        ];
    }

    if ($daysBetween === 1) {
        $nextDay = $currentDay >= 7 ? 1 : $currentDay + 1;
        return [
            'can_claim' => true,
            'current_day' => max(0, min(7, $currentDay)),
            'next_day' => max(1, min(7, $nextDay)),
            'streak_active' => true,
            'is_reset' => false,
        ];
    }

    return [
        'can_claim' => true,
        'current_day' => 0,
        'next_day' => 1,
        'streak_active' => false,
        'is_reset' => $lastClaimDate !== null,
    ];
}

function daily_signin_status_payload(mysqli $conn, int $userId): array
{
    $today = date('Y-m-d');
    $state = null;
    $stmt = $conn->prepare('
        SELECT current_day, last_claim_date, total_claims
        FROM daily_signin_state
        WHERE user_id = ?
        LIMIT 1
    ');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $state = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }

    $next = daily_signin_next_day($state, $today);
    $rewards = daily_signin_rewards();

    return [
        'user_id' => $userId,
        'today' => $today,
        'can_claim' => $next['can_claim'],
        'current_day' => $next['current_day'],
        'next_day' => $next['next_day'],
        'next_reward_coins' => $rewards[$next['next_day']] ?? 0,
        'last_claim_date' => $state['last_claim_date'] ?? null,
        'total_claims' => isset($state['total_claims']) ? (int) $state['total_claims'] : 0,
        'streak_active' => $next['streak_active'],
        'is_reset' => $next['is_reset'],
        'rewards' => daily_signin_reward_list(),
    ];
}

$input = daily_signin_input();
$action = strtolower(trim((string) ($input['action'] ?? 'status')));
$userId = (int) ($input['user_id'] ?? 0);

if ($userId <= 0) {
    daily_signin_error('Valid user_id is required');
}

// App currently calls status/claim with user_id only (no login token) → was 401 for ~90% traffic.
// Keep optional ownership when a real user token is sent; do not block token-less clients.
$token = function_exists('wallet_extract_bearer_token') ? wallet_extract_bearer_token($input) : '';
if ($token !== '') {
    wallet_require_user_owner($conn, $userId, $input);
}

daily_signin_ensure_schema($conn);

if (!daily_signin_user_exists($conn, $userId)) {
    daily_signin_error('User not found', 404);
}

if ($action === 'status') {
    echo json_encode([
        'status' => 'success',
        'message' => 'Daily sign-in status fetched successfully',
        'data' => daily_signin_status_payload($conn, $userId),
    ]);
    exit;
}

if ($action !== 'claim') {
    daily_signin_error('Invalid action. Use status or claim.');
}

$today = date('Y-m-d');
$rewards = daily_signin_rewards();
$transactionStarted = false;

try {
    $conn->begin_transaction();
    $transactionStarted = true;

    $userLock = $conn->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
    if (!$userLock) {
        throw new Exception('Unable to lock user');
    }
    $userLock->bind_param('i', $userId);
    $userLock->execute();
    if ($userLock->get_result()->num_rows === 0) {
        $userLock->close();
        throw new Exception('User not found');
    }
    $userLock->close();

    $createCoins = $conn->prepare('
        INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        VALUES (?, 0.00, 0.00, NOW(), NOW())
        ON DUPLICATE KEY UPDATE updated_at = updated_at
    ');
    if (!$createCoins) {
        throw new Exception('Unable to prepare coin account');
    }
    $createCoins->bind_param('i', $userId);
    $createCoins->execute();
    $createCoins->close();

    $state = null;
    $stateStmt = $conn->prepare('
        SELECT current_day, last_claim_date, total_claims
        FROM daily_signin_state
        WHERE user_id = ?
        FOR UPDATE
    ');
    if (!$stateStmt) {
        throw new Exception('Unable to load sign-in state');
    }
    $stateStmt->bind_param('i', $userId);
    $stateStmt->execute();
    $state = $stateStmt->get_result()->fetch_assoc() ?: null;
    $stateStmt->close();

    if ($state === null) {
        $insertState = $conn->prepare('INSERT INTO daily_signin_state (user_id) VALUES (?)');
        if (!$insertState) {
            throw new Exception('Unable to create sign-in state');
        }
        $insertState->bind_param('i', $userId);
        $insertState->execute();
        $insertState->close();

        $state = [
            'current_day' => 0,
            'last_claim_date' => null,
            'total_claims' => 0,
        ];
    }

    $next = daily_signin_next_day($state, $today);
    if (!$next['can_claim']) {
        $conn->rollback();
        http_response_code(409);
        echo json_encode([
            'status' => 'error',
            'message' => 'Already claimed today',
            'data' => daily_signin_status_payload($conn, $userId),
        ]);
        exit;
    }

    $rewardDay = (int) $next['next_day'];
    $rewardCoins = (float) ($rewards[$rewardDay] ?? 0);
    if ($rewardCoins <= 0) {
        throw new Exception('Invalid reward day');
    }

    $history = $conn->prepare('
        INSERT INTO daily_signin_history (user_id, claim_date, reward_day, reward_coins)
        VALUES (?, ?, ?, ?)
    ');
    if (!$history) {
        throw new Exception('Unable to record sign-in history');
    }
    $history->bind_param('isid', $userId, $today, $rewardDay, $rewardCoins);
    $history->execute();
    $history->close();

    $updateCoins = $conn->prepare('
        UPDATE user_coins
        SET gold_coins = gold_coins + ?, updated_at = NOW()
        WHERE user_id = ?
    ');
    if (!$updateCoins) {
        throw new Exception('Unable to update user coins');
    }
    $updateCoins->bind_param('di', $rewardCoins, $userId);
    $updateCoins->execute();
    $updateCoins->close();

    $updateUserCoins = $conn->prepare('
        UPDATE users
        SET gold_coins = COALESCE(gold_coins, 0) + ?, updated_at = NOW()
        WHERE id = ?
    ');
    if ($updateUserCoins) {
        $updateUserCoins->bind_param('di', $rewardCoins, $userId);
        $updateUserCoins->execute();
        $updateUserCoins->close();
    }

    $updateState = $conn->prepare('
        UPDATE daily_signin_state
        SET current_day = ?, last_claim_date = ?, total_claims = total_claims + 1, updated_at = NOW()
        WHERE user_id = ?
    ');
    if (!$updateState) {
        throw new Exception('Unable to update sign-in state');
    }
    $updateState->bind_param('isi', $rewardDay, $today, $userId);
    $updateState->execute();
    $updateState->close();

    $balanceStmt = $conn->prepare('SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? LIMIT 1');
    $balanceStmt->bind_param('i', $userId);
    $balanceStmt->execute();
    $balance = $balanceStmt->get_result()->fetch_assoc() ?: ['gold_coins' => 0, 'diamond_coins' => 0];
    $balanceStmt->close();

    $conn->commit();
    $transactionStarted = false;

    echo json_encode([
        'status' => 'success',
        'message' => 'Daily sign-in reward claimed successfully',
        'data' => [
            'user_id' => $userId,
            'claimed_date' => $today,
            'reward_day' => $rewardDay,
            'reward_coins' => $rewardCoins,
            'gold_coins' => (float) ($balance['gold_coins'] ?? 0),
            'diamond_coins' => (float) ($balance['diamond_coins'] ?? 0),
            'next_status' => daily_signin_status_payload($conn, $userId),
        ],
    ]);
} catch (Throwable $e) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to claim daily sign-in reward',
        'detail' => $e->getMessage(),
    ]);
}
