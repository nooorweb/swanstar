<?php
/**
 * Mine / profile wallet: user_coins is canonical, users.gold_coins is a mirror.
 * Seed missing user_coins from users only; never restore an existing zero wallet
 * from stale users.gold_coins (that reverts concurrent gift deducts).
 */

if (!function_exists('user_wallet_live_balances')) {
    /**
     * @return array{gold_coins:float,diamond_coins:float}
     */
    function user_wallet_live_balances(mysqli $conn, int $userId, float $usersGold = -1.0): array
    {
        if ($userId <= 0) {
            return ['gold_coins' => 0.0, 'diamond_coins' => 0.0];
        }

        if ($usersGold < 0) {
            $usersGold = 0.0;
            $us = $conn->prepare('SELECT COALESCE(gold_coins, 0) AS gold_coins FROM users WHERE id = ? LIMIT 1');
            if ($us) {
                $us->bind_param('i', $userId);
                if ($us->execute()) {
                    $ur = $us->get_result()->fetch_assoc();
                    if ($ur) {
                        $usersGold = (float) $ur['gold_coins'];
                    }
                }
                $us->close();
            }
        }

        $gold = $usersGold;
        $dia = 0.0;
        $hasRow = false;
        $st = $conn->prepare(
            'SELECT COALESCE(gold_coins, 0) AS gold_coins, COALESCE(diamond_coins, 0) AS diamond_coins
             FROM user_coins WHERE user_id = ? LIMIT 1'
        );
        if ($st) {
            $st->bind_param('i', $userId);
            if ($st->execute()) {
                $row = $st->get_result()->fetch_assoc();
                if ($row) {
                    $hasRow = true;
                    $gold = (float) $row['gold_coins'];
                    $dia = (float) $row['diamond_coins'];
                }
            }
            $st->close();
        }

        // Only seed a missing user_coins row from users.gold_coins.
        // Never restore an existing zero/low wallet from stale users.gold_coins —
        // that reverts concurrent lucky/simple gift deducts (combo race).
        if (!$hasRow) {
            $insGold = max(0.0, $usersGold);
            $heal = $conn->prepare(
                'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                 VALUES (?, ?, 0, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE updated_at = NOW()'
            );
            if ($heal) {
                $heal->bind_param('id', $userId, $insGold);
                $heal->execute();
                $heal->close();
            }
            $gold = $insGold;
        } elseif ($usersGold > $gold + 0.009) {
            // users is stale-high (lucky gift used to skip sync) — never leave it
            // above canonical user_coins or a later heal/read can look like a refund.
            user_wallet_sync_users_gold($conn, $userId, $gold);
        }

        return ['gold_coins' => (float) $gold, 'diamond_coins' => (float) $dia];
    }
}

if (!function_exists('user_wallet_credit_diamonds')) {
    /** Credit gift diamonds onto users.id wallet. Never no-op if the row is missing. */
    function user_wallet_credit_diamonds(mysqli $conn, int $userId, float $diamonds): bool
    {
        if ($userId <= 0 || $diamonds <= 0) {
            return false;
        }
        $st = $conn->prepare(
            'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
             VALUES (?, 0.00, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
               diamond_coins = diamond_coins + VALUES(diamond_coins),
               updated_at = NOW()'
        );
        if (!$st) {
            return false;
        }
        $st->bind_param('id', $userId, $diamonds);
        $ok = $st->execute();
        $st->close();
        return $ok;
    }
}

if (!function_exists('user_wallet_sync_users_gold')) {
    /** Keep legacy users.gold_coins aligned with canonical user_coins.gold_coins. */
    function user_wallet_sync_users_gold(mysqli $conn, int $userId, float $goldCoins): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $goldStr = number_format($goldCoins, 2, '.', '');
        $st = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
        if (!$st) {
            return false;
        }
        $st->bind_param('si', $goldStr, $userId);
        $ok = $st->execute();
        $st->close();
        return $ok;
    }
}

if (!function_exists('user_wallet_sync_users_gold_from_coins')) {
    /**
     * Re-read canonical user_coins.gold_coins and mirror onto users.gold_coins.
     * Prefer this after wallet mutations so concurrent gifts cannot leave users stale.
     */
    function user_wallet_sync_users_gold_from_coins(mysqli $conn, int $userId): float
    {
        if ($userId <= 0) {
            return 0.0;
        }
        $gold = 0.0;
        $st = $conn->prepare(
            'SELECT COALESCE(gold_coins, 0) AS gold_coins FROM user_coins WHERE user_id = ? LIMIT 1'
        );
        if ($st) {
            $st->bind_param('i', $userId);
            if ($st->execute()) {
                $row = $st->get_result()->fetch_assoc();
                if ($row) {
                    $gold = (float) $row['gold_coins'];
                }
            }
            $st->close();
        }
        user_wallet_sync_users_gold($conn, $userId, $gold);
        return $gold;
    }
}

if (!function_exists('user_wallet_attach_to_user')) {
    function user_wallet_attach_to_user(mysqli $conn, array &$user): void
    {
        $uid = (int) ($user['id'] ?? 0);
        $bal = user_wallet_live_balances($conn, $uid);
        $user['gold_coins'] = $bal['gold_coins'];
        $user['diamond_coins'] = $bal['diamond_coins'];
    }
}
