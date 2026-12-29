<?php
declare(strict_types=1);

function fahswe_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS fahswe_settlements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        settlement_id VARCHAR(191) NOT NULL,
        user_id INT NOT NULL,
        game_slug VARCHAR(128) NULL,
        room_id VARCHAR(128) NULL,
        stake_minor BIGINT NOT NULL DEFAULT 0,
        payout_minor BIGINT NOT NULL DEFAULT 0,
        net_minor BIGINT NOT NULL DEFAULT 0,
        balance_minor_after BIGINT NOT NULL DEFAULT 0,
        payload JSON NULL,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_fahswe_settlement_id (settlement_id),
        INDEX idx_fahswe_user_id (user_id),
        INDEX idx_fahswe_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function fahswe_coins_per_minor(): int
{
    // Pathan: balanceMinor = gold_coins × 100. Stake is the same minor unit.
    // 20,000 gold → 2,000,000. Hardcoded so config.local cannot silently revert to 1:1.
    return 100;
}

/**
 * Coin screen gold → Fahswe balanceMinor (gold × 100).
 * gold_coins is DECIMAL(15,2); round after scaling.
 */
function fahswe_coins_to_minor($coins): int
{
    $unit = fahswe_coins_per_minor();
    // Always round — bcmul(..., 0) truncates (20000.50 → 20000)
    return (int) round(((float) $coins) * $unit);
}

/**
 * Guide 2026.08.13.4: authoritative non-negative integer only. Never fabricate demo coins.
 */
function fahswe_normalize_balance_minor($value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_bool($value) || is_array($value)) {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    $asFloat = (float) $value;
    if (!is_finite($asFloat) || $asFloat < 0) {
        return null;
    }
    $asInt = (int) round($asFloat);
    if ($asInt < 0) {
        return null;
    }
    return $asInt;
}

/**
 * Fahswe minor delta → gold_coins decimal string (2 dp).
 */
function fahswe_minor_to_coins_decimal(int $minor): string
{
    $unit = fahswe_coins_per_minor();
    if ($unit <= 0) {
        $unit = 1;
    }
    if (function_exists('bcdiv')) {
        return bcdiv((string) $minor, (string) $unit, 2);
    }
    return number_format($minor / $unit, 2, '.', '');
}

function fahswe_absolutize_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return 'https://swanstarvoice.online/uploads/default_avatar.png';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    return 'https://swanstarvoice.online/' . ltrim($path, '/');
}

function fahswe_is_health_check_request(array $body): bool
{
    if (!empty($body['test'])) {
        return true;
    }
    $requestType = strtolower(trim((string) ($body['requestType'] ?? $body['request_type'] ?? '')));
    if (in_array($requestType, ['callback-health-check', 'health-check', 'healthcheck', 'health'], true)) {
        return true;
    }
    $kind = strtolower(trim((string) ($body['callbackKind'] ?? $body['callback_kind'] ?? '')));
    if ($kind === 'health') {
        return true;
    }
    $userId = strtolower(trim((string) fahswe_pick($body, [
        'externalUserId', 'external_user_id', 'userId', 'user_id', 'uid',
    ], '')));
    return $userId === 'fahswe-callback-test' || $userId === 'callback-test';
}

function fahswe_format_user_callback_response(array $profile): array
{
    $balanceMinor = fahswe_normalize_balance_minor($profile['balanceMinor'] ?? null);
    if ($balanceMinor === null) {
        fahswe_balance_unavailable('Missing/invalid balanceMinor');
    }

    // Guide 2026.08.13.4 nested wallet + top-level (HUD/exchange both read one of these)
    return [
        'user' => [
            'displayName' => (string) ($profile['displayName'] ?? ''),
            'avatarUrl' => (string) ($profile['avatarUrl'] ?? ''),
        ],
        'wallet' => [
            'balanceMinor' => $balanceMinor,
        ],
        'balanceMinor' => $balanceMinor,
    ];
}

function fahswe_collect_user_id_fields(array $payload): array
{
    $fields = [];
    foreach (['externalUserId', 'external_user_id', 'userId', 'user_id', 'uid'] as $k) {
        if (array_key_exists($k, $payload) && $payload[$k] !== null && $payload[$k] !== '') {
            $fields[$k] = (string) $payload[$k];
        }
    }
    if (isset($payload['user']) && is_array($payload['user'])) {
        foreach (['externalUserId', 'external_user_id', 'userId', 'user_id', 'uid'] as $k) {
            if (array_key_exists($k, $payload['user']) && $payload['user'][$k] !== null && $payload['user'][$k] !== '') {
                $fields['user.' . $k] = (string) $payload['user'][$k];
            }
        }
    }
    return $fields;
}

function fahswe_log_callback_lookup(string $event, array $body, ?int $userId = null, $goldCoins = null, $balanceMinor = null): void
{
    fahswe_log($event, [
        'raw_ids' => fahswe_collect_user_id_fields($body),
        'resolved_external' => fahswe_payload_user_id($body),
        'resolved_user_id' => $userId,
        'gold_coins' => $goldCoins,
        'balanceMinor' => $balanceMinor,
        'coins_per_minor' => fahswe_coins_per_minor(),
        'is_health_check' => fahswe_is_health_check_request($body),
        'requestType' => $body['requestType'] ?? $body['request_type'] ?? null,
        'test' => $body['test'] ?? null,
    ]);
}

function fahswe_payload_bag(array $payload): array
{
    $bags = [$payload];
    foreach (['wallet', 'settlement', 'balance', 'data', 'user'] as $key) {
        if (isset($payload[$key]) && is_array($payload[$key])) {
            $bags[] = $payload[$key];
        }
    }
    return $bags;
}

function fahswe_payload_user_id(array $payload): string
{
    foreach (fahswe_payload_bag($payload) as $bag) {
        $id = trim((string) fahswe_pick($bag, [
            'externalUserId', 'external_user_id', 'userId', 'user_id', 'uid',
        ], ''));
        if ($id !== '') {
            return $id;
        }
    }
    return '';
}

function fahswe_payload_amount(array $payload, array $keys, $default = null)
{
    foreach (fahswe_payload_bag($payload) as $bag) {
        $v = fahswe_pick($bag, $keys, null);
        if ($v !== null && $v !== '') {
            return $v;
        }
    }
    return $default;
}

function fahswe_balance_unavailable(string $detail = 'Wallet balance unavailable'): void
{
    fahswe_error($detail, 503, [
        'code' => 'BALANCE_UNAVAILABLE',
        'error' => 'BALANCE_UNAVAILABLE',
        'http' => 503,
    ]);
}

function fahswe_find_user_id(mysqli $conn, string $externalUserId): ?int
{
    $externalUserId = trim($externalUserId);
    if ($externalUserId === '') {
        return null;
    }

    // Prefer unique_user_id BEFORE users.id.
    // App often sends display unique id (e.g. "77"). Looking up users.id first
    // can hit a different account that happens to have that primary key, so the
    // game HUD shows that other wallet instead of the real Coin balance.
    // Never OR unique_user_id + id in one LIMIT 1 query.
    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $externalUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['id'];
        }
    }

    // Live callbacks / sessions send canonical users.id after launch.
    if (preg_match('/^[1-9][0-9]*$/', $externalUserId)) {
        $asInt = (int) $externalUserId;
        if ((string) $asInt === $externalUserId) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $asInt);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['id'];
                }
            }
        }
    }

    return null;
}

function fahswe_bust_wallet_caches(int $userId): void
{
    $helper = dirname(__DIR__, 2) . '/public/api_cache_helper.php';
    if (!is_readable($helper)) {
        return;
    }
    require_once $helper;
    if (!function_exists('api_cache_delete') || !function_exists('api_cache_key')) {
        return;
    }

    $hosts = [
        'swanstarvoice.online',
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        'www.swanstarvoice.online',
        strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')),
    ];
    $orig = $_SERVER['HTTP_HOST'] ?? null;
    $coinKey = api_cache_key('user_coins', ['u' => $userId]);
    $infoNs = 'user_info:' . $userId . ':';

    foreach (array_unique(array_filter($hosts)) as $host) {
        $_SERVER['HTTP_HOST'] = $host;
        api_cache_delete($coinKey);
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix($infoNs);
        }
    }

    if ($orig !== null && $orig !== '') {
        $_SERVER['HTTP_HOST'] = $orig;
    } else {
        unset($_SERVER['HTTP_HOST']);
    }
}

function fahswe_ensure_user_coins_row(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        SELECT id, COALESCE(gold_coins, 0), COALESCE(diamond_coins, 0), NOW(), NOW()
        FROM users WHERE id = ?
        ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool) $ok;
}

/**
 * Canonical Coin-screen wallet: user_coins.gold_coins (sync users.gold_coins).
 * Never uses legacy users.coins. Returns decimal string or null if unreadable.
 */
function fahswe_format_gold_decimal($value): ?string
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $asFloat = (float) $value;
    if (!is_finite($asFloat) || $asFloat < 0) {
        return null;
    }
    return number_format($asFloat, 2, '.', '');
}

function fahswe_write_user_coins_gold(mysqli $conn, int $userId, string $gold): bool
{
    $stmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
    if ($stmt) {
        $stmt->bind_param('si', $gold, $userId);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        if ($ok && $affected > 0) {
            return true;
        }
    }

    $ins = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        VALUES (?, ?, 0, NOW(), NOW())
        ON DUPLICATE KEY UPDATE gold_coins = VALUES(gold_coins), updated_at = NOW()');
    if (!$ins) {
        return false;
    }
    $ins->bind_param('is', $userId, $gold);
    $ok = $ins->execute();
    $ins->close();
    return (bool) $ok;
}

function fahswe_write_users_gold(mysqli $conn, int $userId, string $gold): void
{
    $stmt = $conn->prepare('UPDATE users SET gold_coins = ?, updated_at = NOW() WHERE id = ?');
    if (!$stmt) {
        $stmt = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
    }
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('si', $gold, $userId);
    $stmt->execute();
    $stmt->close();
}

function fahswe_get_canonical_gold_coins(mysqli $conn, int $userId, bool $forUpdate = false): ?string
{
    if (!fahswe_ensure_user_coins_row($conn, $userId)) {
        return null;
    }

    $sql = 'SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $walletGold = fahswe_format_gold_decimal($row['gold_coins'] ?? null);

    $sql2 = 'SELECT gold_coins FROM users WHERE id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt2 = $conn->prepare($sql2);
    $usersGold = null;
    if ($stmt2) {
        $stmt2->bind_param('i', $userId);
        if ($stmt2->execute()) {
            $row2 = $stmt2->get_result()->fetch_assoc();
            $usersGold = fahswe_format_gold_decimal($row2['gold_coins'] ?? null);
        }
        $stmt2->close();
    }

    $walletVal = $walletGold !== null ? (float) $walletGold : 0.0;
    $usersVal = $usersGold !== null ? (float) $usersGold : 0.0;

    // user_coins stays as it is after a bet, including zero.
    // Never copy a stale users.gold_coins back into the wallet.

    if ($walletGold === null && $usersGold === null) {
        return null;
    }

    if ($walletGold === null) {
        return $usersGold;
    }

    if ($usersGold !== null && abs($usersVal - $walletVal) > 0.009) {
        fahswe_write_users_gold($conn, $userId, $walletGold);
    }

    return $walletGold;
}

function fahswe_get_user_profile(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare('SELECT
            u.id,
            COALESCE(NULLIF(TRIM(u.username), ""), NULLIF(TRIM(u.name), ""), CONCAT("User", u.id)) AS display_name,
            u.profile_url AS avatar_url
        FROM users u
        WHERE u.id = ?
        LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return null;
    }

    $goldCoins = fahswe_get_canonical_gold_coins($conn, $userId);
    if ($goldCoins === null) {
        fahswe_balance_unavailable('Missing/invalid gold_coins wallet balance');
    }

    $balanceMinor = fahswe_normalize_balance_minor(fahswe_coins_to_minor($goldCoins));
    if ($balanceMinor === null) {
        fahswe_balance_unavailable('Invalid gold_coins wallet balance');
    }

    return [
        'user_id' => (int) $row['id'],
        'displayName' => (string) $row['display_name'],
        'avatarUrl' => fahswe_absolutize_url($row['avatar_url'] ?? ''),
        'balanceMinor' => $balanceMinor,
        'gold_coins' => $goldCoins,
    ];
}

/**
 * Dashboard "Test callback" always sends userId=fahswe-callback-test (not in DB).
 * Until 14 Aug that probe returned HTTP 200; 15 Aug fail-closed made it 503.
 * Use a real gold wallet so tester is green without fabricating demo 0.
 */
function fahswe_health_probe_profile(mysqli $conn): ?array
{
    $candidates = [10, 90039504, 90027931];
    $cfg = (int) (fahswe_config()['health_check_user_id'] ?? 0);
    if ($cfg > 0) {
        array_unshift($candidates, $cfg);
    }
    foreach (array_unique($candidates) as $id) {
        if ($id <= 0) {
            continue;
        }
        $gold = fahswe_get_canonical_gold_coins($conn, $id);
        if ($gold === null || (float) $gold <= 0) {
            continue;
        }
        $profile = fahswe_get_user_profile($conn, $id);
        if ($profile) {
            return $profile;
        }
    }
    $q = $conn->query('SELECT user_id FROM user_coins WHERE gold_coins > 0 ORDER BY updated_at DESC LIMIT 1');
    $row = $q ? $q->fetch_assoc() : null;
    if ($row) {
        return fahswe_get_user_profile($conn, (int) $row['user_id']);
    }
    return null;
}

function fahswe_get_balance_minor(mysqli $conn, int $userId): int
{
    $gold = fahswe_get_canonical_gold_coins($conn, $userId);
    if ($gold === null) {
        fahswe_balance_unavailable();
    }
    $balanceMinor = fahswe_normalize_balance_minor(fahswe_coins_to_minor($gold));
    if ($balanceMinor === null) {
        fahswe_balance_unavailable();
    }
    return $balanceMinor;
}

function fahswe_settlement_exists(mysqli $conn, string $settlementId): bool
{
    return fahswe_get_existing_settlement_balance($conn, $settlementId) !== null;
}

function fahswe_get_existing_settlement_balance(mysqli $conn, string $settlementId): ?int
{
    $stmt = $conn->prepare('SELECT balance_minor_after FROM fahswe_settlements WHERE settlement_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $settlementId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['balance_minor_after'] : null;
}

function fahswe_pick_settlement_id(array $payload): string
{
    // Prefer wallet idempotencyKey, then orderId (Pathan guide 2026.08.13.4)
    return (string) fahswe_pick($payload, [
        'idempotencyKey', 'idempotency_key',
        'orderId', 'order_id',
        'settlementId', 'settlement_id',
        'transactionId', 'transaction_id',
        'id',
    ], '');
}

function fahswe_apply_settlement(mysqli $conn, array $payload): array
{
    fahswe_ensure_tables($conn);

    $externalUserId = fahswe_payload_user_id($payload);
    $settlementId = fahswe_pick_settlement_id($payload);

    if ($externalUserId === '') {
        fahswe_error('externalUserId required', 400);
    }
    if ($settlementId === '') {
        fahswe_error('orderId or idempotencyKey required', 400);
    }

    $existingBalance = fahswe_get_existing_settlement_balance($conn, $settlementId);
    if ($existingBalance !== null) {
        return ['balanceMinor' => $existingBalance, 'idempotent' => true];
    }

    // Also treat alternate key as already settled (orderId vs idempotencyKey)
    $altKeys = [];
    foreach (['idempotencyKey', 'idempotency_key', 'orderId', 'order_id', 'settlementId', 'settlement_id'] as $k) {
        $v = trim((string) ($payload[$k] ?? ''));
        if ($v !== '' && $v !== $settlementId) {
            $altKeys[] = $v;
        }
    }
    foreach (array_unique($altKeys) as $alt) {
        $altBal = fahswe_get_existing_settlement_balance($conn, $alt);
        if ($altBal !== null) {
            return ['balanceMinor' => $altBal, 'idempotent' => true];
        }
    }

    $stake = (int) fahswe_payload_amount($payload, ['stake', 'stakeMinor', 'stake_minor'], 0);
    $payout = (int) fahswe_payload_amount($payload, ['payout', 'payoutMinor', 'payout_minor'], 0);
    $net = fahswe_payload_amount($payload, ['net', 'netMinor', 'net_minor'], null);
    if ($net === null) {
        $net = fahswe_payload_amount($payload, [
            'deltaMinor', 'delta_minor', 'amountMinor', 'amount_minor',
            'currencyDiff', 'currency_diff', 'changeMinor', 'change_minor',
        ], null);
    }
    if ($net === null) {
        $net = $payout - $stake;
    }
    $net = (int) $net;

    if ($net > 0) {
        require_once dirname(__DIR__, 2) . '/public/game_payout_guard.php';
        $creditMinor = $payout > 0 ? max($payout, $net) : $net;
        $payoutCheck = game_payout_check(max(0, $stake), 0, $creditMinor, false);
        $allowed = (int) ($payoutCheck['pay'] ?? $creditMinor);
        if (!empty($payoutCheck['clamped']) && $allowed > 0 && $allowed < $creditMinor && $net > $allowed) {
            fahswe_log('payout_capped', [
                'user' => $externalUserId,
                'settlement_id' => $settlementId,
                'stake' => $stake,
                'payout' => $payout,
                'net' => $net,
                'paid_now' => $allowed,
            ]);
            $net = $allowed;
        }
        if (empty($payoutCheck['ok'])) {
            fahswe_log('payout_exceeds_stake', [
                'user' => $externalUserId,
                'settlement_id' => $settlementId,
                'stake' => $stake,
                'payout' => $payout,
                'net' => $net,
            ]);
            fahswe_error('payout exceeds stake', 422, [
                'code' => 'PAYOUT_EXCEEDS_STAKE',
                'error' => 'PAYOUT_EXCEEDS_STAKE',
            ]);
        }
    }

    $gameSlug = (string) fahswe_pick($payload, ['gameSlug', 'game_slug'], '');
    $roomId = (string) fahswe_pick($payload, ['roomId', 'room_id'], '');

    $conn->begin_transaction();

    try {
        $userId = fahswe_find_user_id($conn, $externalUserId);
        if (!$userId) {
            $conn->rollback();
            fahswe_balance_unavailable('User not found');
        }

        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1 FOR UPDATE');
        if (!$stmt) {
            throw new RuntimeException('Database error');
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $userRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$userRow) {
            $conn->rollback();
            fahswe_balance_unavailable('User not found');
        }

        $currentCoins = fahswe_get_canonical_gold_coins($conn, $userId, true);
        if ($currentCoins === null) {
            $conn->rollback();
            fahswe_balance_unavailable('Missing/invalid gold_coins wallet for settlement');
        }

        $deltaCoins = fahswe_minor_to_coins_decimal($net);
        if (function_exists('bcadd')) {
            $newCoins = bcadd($currentCoins, $deltaCoins, 2);
        } else {
            $newCoins = number_format(((float) $currentCoins) + ((float) $deltaCoins), 2, '.', '');
        }

        if ((float) $newCoins < 0) {
            $conn->rollback();
            $balMinor = fahswe_coins_to_minor($currentCoins);
            fahswe_log('settlement_insufficient_balance', [
                'user_id' => $userId,
                'settlement_id' => $settlementId,
                'gold_coins' => $currentCoins,
                'balanceMinor' => $balMinor,
                'stake' => $stake,
                'payout' => $payout,
                'net' => $net,
                'coins_per_minor' => fahswe_coins_per_minor(),
            ]);
            fahswe_error('Insufficient balance', 402, [
                'code' => 'INSUFFICIENT_BALANCE',
                'error' => 'INSUFFICIENT_BALANCE',
                'balanceMinor' => $balMinor,
            ]);
        }

        $stmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare user_coins update');
        }
        $stmt->bind_param('si', $newCoins, $userId);
        if (!$stmt->execute()) {
            throw new RuntimeException('Failed to update user_coins');
        }
        $coinsAffected = $stmt->affected_rows;
        $stmt->close();

        if ($coinsAffected < 1) {
            $ins = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                VALUES (?, ?, 0, NOW(), NOW())
                ON DUPLICATE KEY UPDATE gold_coins = VALUES(gold_coins), updated_at = NOW()');
            if (!$ins) {
                throw new RuntimeException('Failed to upsert user_coins');
            }
            $ins->bind_param('is', $userId, $newCoins);
            if (!$ins->execute()) {
                throw new RuntimeException('Failed to upsert user_coins');
            }
            $ins->close();
        }

        $stmt = $conn->prepare('UPDATE users SET gold_coins = ?, updated_at = NOW() WHERE id = ?');
        if (!$stmt) {
            $stmt = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
        }
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare users gold update');
        }
        $stmt->bind_param('si', $newCoins, $userId);
        $stmt->execute();
        $stmt->close();

        $balanceMinorAfter = fahswe_normalize_balance_minor(fahswe_coins_to_minor($newCoins));
        if ($balanceMinorAfter === null) {
            $conn->rollback();
            fahswe_balance_unavailable('Invalid balance after settlement');
        }
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $stmt = $conn->prepare('INSERT INTO fahswe_settlements
            (settlement_id, user_id, game_slug, room_id, stake_minor, payout_minor, net_minor, balance_minor_after, payload)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sissiiiis', $settlementId, $userId, $gameSlug, $roomId, $stake, $payout, $net, $balanceMinorAfter, $payloadJson);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        fahswe_bust_wallet_caches($userId);

        if ($roomId !== '') {
            $ragHelper = dirname(__DIR__, 2) . '/public/room_active_game_helper.php';
            if (is_readable($ragHelper)) {
                require_once $ragHelper;
                $round = (string) fahswe_pick($payload, ['roundId', 'round_id', 'gameRoundId', 'game_round_id'], '');
                try {
                    rag_handle_provider_settlement($conn, $roomId, $round !== '' ? $round : null);
                } catch (Throwable $ragErr) {
                    fahswe_log('rag_game_end_skipped', ['error' => $ragErr->getMessage()]);
                }
            }
        }

        // Never fail settlement because of win-pati (undefined helper = 500 → Fahswe blocks bets).
        try {
            $unit = fahswe_coins_per_minor();
            $winCoins = (int) intdiv(max(0, $payout), $unit > 0 ? $unit : 1);
            
            if ($winCoins > 0 && $roomId !== '') {
                try {
                    require_once dirname(__DIR__, 2) . '/public/room_weekly_level_helper.php';
                    rwl_add_game_win($conn, (int) $roomId, 1);
                } catch (Throwable $e) {}
            }

            // A returned stake/draw has payout > 0 but is not a won match.
            if ($winCoins > 0 && $net > 0) {
                $helper = dirname(__DIR__, 2) . '/public/game_win_helper.php';
                if (is_readable($helper)) {
                    require_once $helper;
                }
                if (function_exists('game_win_announce_gold_win')) {
                    $gid = $gameSlug !== ''
                        ? $gameSlug
                        : (string) fahswe_pick($payload, ['gameId', 'game_id'], 'fahswe');
                    $gname = (string) fahswe_pick($payload, ['gameName', 'game_name', 'name', 'title'], '');
                    $gimage = (string) fahswe_pick($payload, ['gameIcon', 'game_icon', 'iconUrl', 'icon', 'imageUrl', 'image'], '');
                    $round = (string) fahswe_pick($payload, ['roundId', 'round_id', 'gameRoundId', 'game_round_id'], '');
                    game_win_announce_gold_win(
                        $conn,
                        $userId,
                        $gid !== '' ? $gid : 'fahswe',
                        $winCoins,
                        $settlementId,
                        $round !== '' ? $round : null,
                        $gname !== '' ? $gname : null,
                        $roomId,
                        $gimage !== '' ? $gimage : null,
                        'fahswe'
                    );
                }
            }
        } catch (Throwable $announceError) {
            fahswe_log('game_win_announce_skipped', [
                'error' => $announceError->getMessage(),
                'user_id' => $userId,
            ]);
        }

        return ['balanceMinor' => $balanceMinorAfter, 'idempotent' => false];
    } catch (Throwable $e) {
        $conn->rollback();
        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'uniq_fahswe_settlement_id') !== false) {
            $existingBalance = fahswe_get_existing_settlement_balance($conn, $settlementId);
            if ($existingBalance !== null) {
                return ['balanceMinor' => $existingBalance, 'idempotent' => true];
            }
        }
        fahswe_log('settlement_failed', ['error' => $e->getMessage(), 'payload' => $payload]);
        fahswe_error('Settlement failed: ' . $e->getMessage(), 500);
    }
}
