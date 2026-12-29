<?php
/**
 * User level helpers — sending/receiving level from total gold coins (gift) sent/received.
 * 1M coins = 1 USD; level thresholds in wealth_level_helper.php (Lv.1 = 0.2M sent).
 */

if (!function_exists('user_level_wealth_helper')) {
    function user_level_wealth_helper(): void
    {
        static $loaded = false;
        if (!$loaded && !function_exists('calculateWealthLevel')) {
            require_once __DIR__ . '/wealth_level_helper.php';
            $loaded = true;
        }
    }
}

if (!function_exists('user_level_get_total_gold_received')) {
    function user_level_get_total_gold_received(mysqli $conn, int $userId): float
    {
        user_level_wealth_helper();
        $since = wealthLevelCountSince();
        $total = 0.0;
        try {
            $qtyExpr = 'COALESCE(quantity, 1)';
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(gift_price * {$qtyExpr}), 0) AS total_gold_received
                FROM gift_transactions
                WHERE receiver_id = ? AND coin_type = 'gold' AND created_at >= ?
            ");
            if ($stmt) {
                $stmt->bind_param('is', $userId, $since);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $total += (float) ($row['total_gold_received'] ?? 0);
            }
        } catch (Throwable $e) {
            error_log('user_level_get_total_gold_received: ' . $e->getMessage());
        }
        return $total;
    }
}

if (!function_exists('user_level_progress_from_coins')) {
    function user_level_progress_from_coins(float $totalCoins): array
    {
        user_level_wealth_helper();
        $info = calculateWealthLevel($totalCoins);
        $level = (int) ($info['level'] ?? 0);
        $minExp = (int) ($info['total_wealth'] ?? 0);
        $nextRequired = isset($info['next_level_required']) ? (float) $info['next_level_required'] : null;
        $maxExp = $nextRequired !== null ? (int) ($nextRequired - 1) : (int) round($totalCoins);
        if ($level >= 100) {
            $maxExp = (int) round($totalCoins);
        }
        $levelRange = $nextRequired !== null ? (int) ($nextRequired - $minExp) : 0;

        return [
            'current_level' => $level,
            'current_exp' => (int) round($totalCoins),
            'min_exp' => $minExp,
            'max_exp' => $maxExp,
            'exp_to_next_level' => $nextRequired !== null ? (int) max(0, round($nextRequired - $totalCoins)) : 0,
            'progress_percentage' => (float) ($info['progress_percent'] ?? 0),
            'level_range' => $levelRange,
        ];
    }
}

if (!function_exists('user_level_sync_row')) {
    function user_level_sync_row(
        mysqli $conn,
        int $userId,
        float $sendingCoins,
        float $receivingCoins,
        int $sendingLevel,
        int $receivingLevel
    ): void {
        user_level_initialize($conn, $userId);
        $sExp = (int) round($sendingCoins);
        $rExp = (int) round($receivingCoins);
        $stmt = $conn->prepare(
            'UPDATE user_levels
             SET sending_exp = ?, sending_level = ?, receiving_exp = ?, receiving_level = ?, updated_at = NOW()
             WHERE user_id = ?'
        );
        if ($stmt) {
            $stmt->bind_param('iiiii', $sExp, $sendingLevel, $rExp, $receivingLevel, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('user_level_build_from_coins')) {
    function user_level_build_from_coins(mysqli $conn, int $userId, bool $syncDb = true): array
    {
        user_level_wealth_helper();
        $sendingCoins = (float) getTotalGoldCoinsSent($conn, $userId);
        $receivingCoins = user_level_get_total_gold_received($conn, $userId);
        $sendingInfo = calculateWealthLevel($sendingCoins);
        $receivingInfo = calculateWealthLevel($receivingCoins);
        $sendingLevel = (int) ($sendingInfo['level'] ?? 0);
        $receivingLevel = (int) ($receivingInfo['level'] ?? 0);
        $sendingProgress = user_level_progress_from_coins($sendingCoins);
        $receivingProgress = user_level_progress_from_coins($receivingCoins);

        if ($syncDb) {
            user_level_sync_row($conn, $userId, $sendingCoins, $receivingCoins, $sendingLevel, $receivingLevel);
        }

        return [
            'user_id' => $userId,
            'sending_level' => $sendingLevel,
            'receiving_level' => $receivingLevel,
            'sending_exp' => (int) round($sendingCoins),
            'receiving_exp' => (int) round($receivingCoins),
            'total_sending_exp' => (int) round($sendingCoins),
            'total_receiving_exp' => (int) round($receivingCoins),
            'total_gold_sent' => $sendingCoins,
            'total_gold_received' => $receivingCoins,
            'sending' => $sendingProgress,
            'receiving' => $receivingProgress,
        ];
    }
}
if (!function_exists('user_level_exp_range')) {
    function user_level_exp_range(int $level): array
    {
        $level = max(1, min(100, $level));
        $min = (int) (($level - 1) * ($level - 1) * 1000);
        $max = $level === 100 ? 999999999 : (int) (($level * $level * 1000) - 1);
        return ['level' => $level, 'min_exp' => $min, 'max_exp' => $max];
    }
}

if (!function_exists('user_level_from_exp')) {
    function user_level_from_exp(int $exp): int
    {
        if ($exp <= 0) {
            return 1;
        }
        for ($level = 1; $level <= 100; $level++) {
            $range = user_level_exp_range($level);
            if ($exp >= $range['min_exp'] && $exp <= $range['max_exp']) {
                return $level;
            }
        }
        return 100;
    }
}

if (!function_exists('user_level_progress_from_exp')) {
    function user_level_progress_from_exp(int $exp): ?array
    {
        $level = user_level_from_exp($exp);
        $range = user_level_exp_range($level);
        $levelRange = $range['max_exp'] - $range['min_exp'];
        $currentLevelExp = $exp - $range['min_exp'];
        $progressPercentage = $levelRange > 0
            ? round(($currentLevelExp / $levelRange) * 100, 2)
            : 100.0;

        return [
            'current_level' => $level,
            'current_exp' => $exp,
            'min_exp' => $range['min_exp'],
            'max_exp' => $range['max_exp'],
            'exp_to_next_level' => max(0, $range['max_exp'] - $exp),
            'progress_percentage' => $progressPercentage,
            'level_range' => $levelRange,
        ];
    }
}

if (!function_exists('user_level_min_exp_for_level')) {
    function user_level_min_exp_for_level(int $level): int
    {
        return user_level_exp_range($level)['min_exp'];
    }
}

if (!function_exists('user_level_ensure_tables')) {
    function user_level_ensure_tables(mysqli $conn): void
{
    return;
}
}

if (!function_exists('user_level_initialize')) {
    function user_level_initialize(mysqli $conn, int $userId): void
    {
        user_level_ensure_tables($conn);
        $stmt = $conn->prepare('INSERT IGNORE INTO user_levels (user_id) VALUES (?)');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('user_level_resolve_user_id')) {
    function user_level_resolve_user_id(mysqli $conn, $ref): ?int
    {
        if (function_exists('user_follow_resolve_id')) {
            return user_follow_resolve_id($conn, $ref);
        }
        $raw = trim((string) $ref);
        if ($raw === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $raw)) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE CAST(id AS CHAR) = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : null;
    }
}

if (!function_exists('user_level_get_for_user')) {
    function user_level_get_for_user(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        user_level_ensure_tables($conn);
        return user_level_build_from_coins($conn, $userId, true);
    }
}

if (!function_exists('user_level_apply_gift_exp')) {
    /**
     * Recalculate sending/receiving level from total gold gifts (after gift is saved).
     */
    function user_level_apply_gift_exp(mysqli $conn, int $senderId, int $receiverId, float $giftPrice, bool $isLuckyGift = false): array
    {
        if ($senderId <= 0 || $receiverId <= 0) {
            return ['ok' => false, 'message' => 'Invalid gift level params'];
        }

        user_level_ensure_tables($conn);

        try {
            $sender = user_level_build_from_coins($conn, $senderId, true);
            $receiver = user_level_build_from_coins($conn, $receiverId, true);

            if (function_exists('updateUserWealthLevel')) {
                updateUserWealthLevel($conn, $senderId);
            }

            return [
                'ok' => true,
                'gift_price' => $giftPrice,
                'is_lucky_gift' => $isLuckyGift,
                'sender' => [
                    'user_id' => $senderId,
                    'sending_exp' => $sender['sending_exp'],
                    'sending_level' => $sender['sending_level'],
                    'total_gold_sent' => $sender['total_gold_sent'],
                    'progress' => $sender['sending'],
                ],
                'receiver' => [
                    'user_id' => $receiverId,
                    'receiving_exp' => $receiver['receiving_exp'],
                    'receiving_level' => $receiver['receiving_level'],
                    'total_gold_received' => $receiver['total_gold_received'],
                    'progress' => $receiver['receiving'],
                ],
            ];
        } catch (Throwable $e) {
            error_log('user_level_apply_gift_exp: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('user_level_primary_display')) {
    function user_level_primary_display(mysqli $conn, int $userId): int
    {
        $levels = user_level_get_for_user($conn, $userId);
        return $levels ? (int) $levels['sending_level'] : 0;
    }
}

if (!function_exists('user_level_attach_login_fields')) {
    function user_level_attach_login_fields(mysqli $conn, int $userId): array
    {
        // Login must not SUM gift_transactions. That scan is what made sign-in
        // take long enough that the app sometimes never opened. Gift send already
        // writes user_levels.
        $sending = 0;
        $receiving = 0;
        if ($userId > 0) {
            $stmt = $conn->prepare(
                'SELECT sending_level, receiving_level FROM user_levels WHERE user_id = ? LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $sending = (int) ($row['sending_level'] ?? 0);
                    $receiving = (int) ($row['receiving_level'] ?? 0);
                }
            }
        }

        return [
            'sending_level' => $sending,
            'receiving_level' => $receiving,
            'level' => $sending,
            'wealth_level' => $sending,
        ];
    }
}

if (!function_exists('user_level_attach_to_profile')) {
    function user_level_attach_to_profile(mysqli $conn, array &$userRow, bool $syncWealth = true): void
    {
        $userId = (int) ($userRow['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $levels = user_level_get_for_user($conn, $userId);
        if ($levels) {
            $userRow['sending_level'] = $levels['sending_level'];
            $userRow['receiving_level'] = $levels['receiving_level'];
            $userRow['sending_exp'] = $levels['sending_exp'];
            $userRow['receiving_exp'] = $levels['receiving_exp'];
            $userRow['total_sending_exp'] = $levels['total_sending_exp'];
            $userRow['total_receiving_exp'] = $levels['total_receiving_exp'];
            $userRow['total_gold_sent'] = $levels['total_gold_sent'];
            $userRow['total_gold_received'] = $levels['total_gold_received'];
            $userRow['sending_level_progress'] = $levels['sending'];
            $userRow['receiving_level_progress'] = $levels['receiving'];
            $userRow['levels'] = $levels;
            $userRow['level'] = $levels['sending_level'];
            $userRow['wealth_level'] = (int) $levels['sending_level'];
        }

        if ($syncWealth && function_exists('updateUserWealthLevel')) {
            updateUserWealthLevel($conn, $userId);
        }
    }
}