<?php
/**
 * Newcomer Special Offer — one-time reward for new users.
 * Rewards: coins + avatar frame (timed) + gift (timed).
 * Frame/gift assets are handled in Flutter; backend stores keys + expiry.
 */

function newcomer_json(int $code, array $payload): void
{
    http_response_code($code);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function newcomer_success(string $message, array $data = []): void
{
    newcomer_json(200, ['status' => 'success', 'message' => $message, 'data' => $data]);
}

function newcomer_error(string $message, int $code = 400, array $extra = []): void
{
    newcomer_json($code, array_merge(['status' => 'error', 'message' => $message], $extra));
}

function newcomer_request_data(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $_POST, $json);
}

function newcomer_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS newcomer_reward_claims (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY,
            coins_granted DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            frame_key VARCHAR(120) NOT NULL DEFAULT 'newcomer_frame',
            frame_expires_at DATETIME NOT NULL,
            gift_key VARCHAR(120) NOT NULL DEFAULT 'newcomer_gift',
            gift_expires_at DATETIME NOT NULL,
            claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_newcomer_frame_exp (frame_expires_at),
            INDEX idx_newcomer_gift_exp (gift_expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $defaults = [
        'newcomer_reward_enabled' => '1',
        'newcomer_reward_coins' => '1000',
        'newcomer_reward_frame_days' => '2',
        'newcomer_reward_gift_days' => '2',
        'newcomer_reward_frame_key' => 'newcomer_frame',
        'newcomer_reward_gift_key' => 'newcomer_gift',
        'newcomer_reward_max_account_age_days' => '30',
    ];

    $stmt = $conn->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_key = setting_key
    ');
    foreach ($defaults as $key => $value) {
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
    }
    $stmt->close();

    $done = true;
}

function newcomer_get_setting(mysqli $conn, string $key, string $default = ''): string
{
    newcomer_ensure_schema($conn);
    $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (string) ($row['setting_value'] ?? $default) : $default;
}

function newcomer_get_settings(mysqli $conn): array
{
    $coins = (float) newcomer_get_setting($conn, 'newcomer_reward_coins', '1000');
    $frameDays = max(1, (int) newcomer_get_setting($conn, 'newcomer_reward_frame_days', '2'));
    $giftDays = max(1, (int) newcomer_get_setting($conn, 'newcomer_reward_gift_days', '2'));

    return [
        'is_enabled' => (int) newcomer_get_setting($conn, 'newcomer_reward_enabled', '1') === 1,
        'coins' => $coins,
        'frame_days' => $frameDays,
        'gift_days' => $giftDays,
        'frame_key' => newcomer_get_setting($conn, 'newcomer_reward_frame_key', 'newcomer_frame'),
        'gift_key' => newcomer_get_setting($conn, 'newcomer_reward_gift_key', 'newcomer_gift'),
        'max_account_age_days' => max(1, (int) newcomer_get_setting($conn, 'newcomer_reward_max_account_age_days', '30')),
        'rewards' => [
            [
                'type' => 'coins',
                'label' => 'Coin',
                'amount' => $coins,
            ],
            [
                'type' => 'avatar_frame',
                'label' => 'Avatar Frame',
                'key' => newcomer_get_setting($conn, 'newcomer_reward_frame_key', 'newcomer_frame'),
                'days' => $frameDays,
            ],
            [
                'type' => 'gift',
                'label' => 'Gift',
                'key' => newcomer_get_setting($conn, 'newcomer_reward_gift_key', 'newcomer_gift'),
                'days' => $giftDays,
            ],
        ],
        'note' => 'Avatar frame and gift images/animations are bundled in the Flutter app. Backend only returns keys and expiry.',
    ];
}

function newcomer_resolve_user_id(mysqli $conn, $userRef): int
{
    if (function_exists('unique_id_resolve_user_id')) {
        return unique_id_resolve_user_id($conn, $userRef);
    }
    if ($userRef === null || $userRef === '' || $userRef === false) {
        return 0;
    }
    if (is_numeric($userRef)) {
        $id = (int) $userRef;
        if ($id <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $key = (string) $id;
        $stmt->bind_param('is', $id, $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }
    $unique = trim((string) $userRef);
    if ($unique === '') {
        return 0;
    }
    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $unique);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

function newcomer_get_user_row(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare('SELECT id, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function newcomer_get_claim(mysqli $conn, int $userId): ?array
{
    newcomer_ensure_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM newcomer_reward_claims WHERE user_id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function newcomer_is_account_new_enough(?array $userRow, int $maxAgeDays): bool
{
    if (!$userRow || empty($userRow['created_at'])) {
        return true;
    }
    $created = strtotime((string) $userRow['created_at']);
    if ($created === false) {
        return true;
    }
    $cutoff = strtotime('-' . $maxAgeDays . ' days');
    return $created >= $cutoff;
}

function newcomer_format_claim(array $claim, array $settings): array
{
    $now = time();
    $frameExpires = strtotime((string) $claim['frame_expires_at']);
    $giftExpires = strtotime((string) $claim['gift_expires_at']);

    return [
        'claimed' => true,
        'claimed_at' => $claim['claimed_at'],
        'coins_granted' => (float) $claim['coins_granted'],
        'avatar_frame' => [
            'key' => $claim['frame_key'],
            'expires_at' => $claim['frame_expires_at'],
            'is_active' => $frameExpires > $now,
            'days' => (int) $settings['frame_days'],
        ],
        'gift' => [
            'key' => $claim['gift_key'],
            'expires_at' => $claim['gift_expires_at'],
            'is_active' => $giftExpires > $now,
            'days' => (int) $settings['gift_days'],
        ],
    ];
}

function newcomer_build_status(mysqli $conn, int $userId): array
{
    $settings = newcomer_get_settings($conn);
    $user = newcomer_get_user_row($conn, $userId);
    $claim = newcomer_get_claim($conn, $userId);

    $claimed = $claim !== null;
    $accountNewEnough = newcomer_is_account_new_enough($user, (int) $settings['max_account_age_days']);
    $eligible = $settings['is_enabled'] && !$claimed && $accountNewEnough;

    $payload = [
        'user_id' => $userId,
        'feature_enabled' => $settings['is_enabled'],
        'claimed' => $claimed,
        'eligible' => $eligible,
        'can_claim' => $eligible,
        'account_new_enough' => $accountNewEnough,
        'max_account_age_days' => (int) $settings['max_account_age_days'],
        'rewards' => $settings['rewards'],
        'coins' => (float) $settings['coins'],
        'frame_key' => $settings['frame_key'],
        'gift_key' => $settings['gift_key'],
        'frame_days' => (int) $settings['frame_days'],
        'gift_days' => (int) $settings['gift_days'],
    ];

    if ($claimed && $claim) {
        $payload['claim'] = newcomer_format_claim($claim, $settings);
    }

    if (!$settings['is_enabled']) {
        $payload['reason'] = 'feature_disabled';
    } elseif ($claimed) {
        $payload['reason'] = 'already_claimed';
    } elseif (!$accountNewEnough) {
        $payload['reason'] = 'account_too_old';
    }

    return $payload;
}

function newcomer_claim_reward(mysqli $conn, int $userId): array
{
    newcomer_ensure_schema($conn);
    $settings = newcomer_get_settings($conn);

    if (!$settings['is_enabled']) {
        newcomer_error('Newcomer reward is currently disabled', 403);
    }

    $user = newcomer_get_user_row($conn, $userId);
    if (!$user) {
        newcomer_error('User not found', 404);
    }

    if (newcomer_get_claim($conn, $userId)) {
        newcomer_error('Newcomer reward already claimed', 409, [
            'data' => newcomer_build_status($conn, $userId),
        ]);
    }

    if (!newcomer_is_account_new_enough($user, (int) $settings['max_account_age_days'])) {
        newcomer_error('This offer is only for new users', 403, [
            'data' => newcomer_build_status($conn, $userId),
        ]);
    }

    $coins = (float) $settings['coins'];
    $frameDays = (int) $settings['frame_days'];
    $giftDays = (int) $settings['gift_days'];
    $frameKey = (string) $settings['frame_key'];
    $giftKey = (string) $settings['gift_key'];
    $frameExpires = date('Y-m-d H:i:s', strtotime('+' . $frameDays . ' days'));
    $giftExpires = date('Y-m-d H:i:s', strtotime('+' . $giftDays . ' days'));

    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lock->bind_param('i', $userId);
        $lock->execute();
        if ($lock->get_result()->num_rows === 0) {
            $lock->close();
            throw new Exception('User not found');
        }
        $lock->close();

        $dup = $conn->prepare('SELECT user_id FROM newcomer_reward_claims WHERE user_id = ? LIMIT 1');
        $dup->bind_param('i', $userId);
        $dup->execute();
        if ($dup->get_result()->num_rows > 0) {
            $dup->close();
            throw new Exception('Already claimed');
        }
        $dup->close();

        $createCoins = $conn->prepare('
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
            VALUES (?, 0.00, 0.00, NOW(), NOW())
            ON DUPLICATE KEY UPDATE updated_at = updated_at
        ');
        $createCoins->bind_param('i', $userId);
        $createCoins->execute();
        $createCoins->close();

        $updCoins = $conn->prepare('
            UPDATE user_coins
            SET gold_coins = gold_coins + ?, updated_at = NOW()
            WHERE user_id = ?
        ');
        $updCoins->bind_param('di', $coins, $userId);
        $updCoins->execute();
        $updCoins->close();

        $updUserCoins = $conn->prepare('
            UPDATE users
            SET gold_coins = COALESCE(gold_coins, 0) + ?, updated_at = NOW()
            WHERE id = ?
        ');
        if ($updUserCoins) {
            $updUserCoins->bind_param('di', $coins, $userId);
            $updUserCoins->execute();
            $updUserCoins->close();
        }

        $ins = $conn->prepare('
            INSERT INTO newcomer_reward_claims
                (user_id, coins_granted, frame_key, frame_expires_at, gift_key, gift_expires_at)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $ins->bind_param('idssss', $userId, $coins, $frameKey, $frameExpires, $giftKey, $giftExpires);
        $ins->execute();
        $ins->close();

        $balStmt = $conn->prepare('SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? LIMIT 1');
        $balStmt->bind_param('i', $userId);
        $balStmt->execute();
        $balance = $balStmt->get_result()->fetch_assoc() ?: ['gold_coins' => 0, 'diamond_coins' => 0];
        $balStmt->close();

        $conn->commit();

        return [
            'user_id' => $userId,
            'coins_granted' => $coins,
            'gold_coins' => (float) ($balance['gold_coins'] ?? 0),
            'diamond_coins' => (float) ($balance['diamond_coins'] ?? 0),
            'avatar_frame' => [
                'key' => $frameKey,
                'expires_at' => $frameExpires,
                'is_active' => true,
                'days' => $frameDays,
            ],
            'gift' => [
                'key' => $giftKey,
                'expires_at' => $giftExpires,
                'is_active' => true,
                'days' => $giftDays,
            ],
            'claimed_at' => date('Y-m-d H:i:s'),
            'status' => newcomer_build_status($conn, $userId),
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        newcomer_error('Failed to claim newcomer reward: ' . $e->getMessage(), 500);
    }
}
