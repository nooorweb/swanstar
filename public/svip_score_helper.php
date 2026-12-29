<?php
/**
 * SVIP Score Helper
 *
 * Dedicated score ledger system for SVIP progression.
 * Rules:
 *  1. Independent score on users (1 eligible recharge coin = 1 score point).
 *  2. Spending gold (gifts, games, transfers) does NOT reduce the score.
 *  3. Lucky Gift winnings, Game winnings, and daily rewards do NOT add score.
 *  4. Only true recharge sources add score:
 *     - Admin manual coin additions
 *     - Google Play IAP purchases
 *     - Coin Seller / Merchant transfers
 *     - Diamond to Gold coin exchanges
 *  5. SVIP exchange deducts only the level's points_required and leaves the remainder.
 *     Does NOT touch gold_coins.
 */

if (!function_exists('svip_score_ensure_schema')) {
    function svip_score_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('svip_score_table_exists')) {
    function svip_score_table_exists(mysqli $conn, string $table): bool
    {
        static $mem = [];
        if (array_key_exists($table, $mem)) {
            return $mem[$table];
        }
        require_once __DIR__ . '/schema_runtime_gate.php';
        $cached = schema_runtime_flag('table:' . $table, 600);
        if ($cached !== null) {
            $mem[$table] = $cached;
            return $cached;
        }
        $safe = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        $mem[$table] = $res && $res->num_rows > 0;
        schema_runtime_flag_set('table:' . $table, $mem[$table]);
        return $mem[$table];
    }
}

if (!function_exists('svip_score_calculate_historical_recharges')) {
    /**
     * Calculate lifetime eligible recharge coins for an existing user.
     */
    function svip_score_calculate_historical_recharges(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $totalRecharge = 0;

        // 1. Admin manual coin additions
        if (svip_score_table_exists($conn, 'admin_coin_transactions')) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(gold_coins), 0) AS total_gold
                FROM admin_coin_transactions
                WHERE user_id = ? 
                  AND (operation IN ('add', 'credit') OR action IN ('add', 'credit'))
                  AND gold_coins > 0
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res && isset($res['total_gold'])) {
                    $totalRecharge += (int) floor((float)$res['total_gold']);
                }
            }
        }

        // 2. Coin Seller / Merchant transfers to user
        if (svip_score_table_exists($conn, 'coin_seller_transfers')) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(amount), 0) AS total_amount
                FROM coin_seller_transfers
                WHERE user_id = ? 
                  AND transfer_type = 'merchant_to_user'
                  AND amount > 0
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res && isset($res['total_amount'])) {
                    $totalRecharge += (int) floor((float)$res['total_amount']);
                }
            }
        }

        // 3. Google Play In-App Purchases
        if (svip_score_table_exists($conn, 'play_iap_orders')) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(coins_credited), 0) AS total_iap
                FROM play_iap_orders
                WHERE user_id = ? 
                  AND status IN ('credited', 'completed', 'success')
                  AND coins_credited > 0
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res && isset($res['total_iap'])) {
                    $totalRecharge += (int)$res['total_iap'];
                }
            }
        }

        // 4. Diamond to Gold coin exchanges
        if (svip_score_table_exists($conn, 'diamond_gold_exchanges')) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(gold_received), 0) AS total_exch
                FROM diamond_gold_exchanges
                WHERE user_id = ? 
                  AND gold_received > 0
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res && isset($res['total_exch'])) {
                    $totalRecharge += (int) floor((float)$res['total_exch']);
                }
            }
        }

        return max(0, $totalRecharge);
    }
}

if (!function_exists('svip_score_backfill_user')) {
    /**
     * Initializes the user's starting score from historical recharge sources.
     */
    function svip_score_backfill_user(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        svip_score_ensure_schema($conn);

        // Check if user already has ledger entries
        $chk = $conn->prepare("SELECT COUNT(*) AS c FROM svip_score_ledger WHERE user_id = ?");
        if ($chk) {
            $chk->bind_param('i', $userId);
            $chk->execute();
            $cnt = (int)($chk->get_result()->fetch_assoc()['c'] ?? 0);
            $chk->close();
            if ($cnt > 0) {
                // Already initialized or has activity
                $u = $conn->prepare("SELECT COALESCE(svip_score, 0) AS score FROM users WHERE id = ? LIMIT 1");
                if ($u) {
                    $u->bind_param('i', $userId);
                    $u->execute();
                    $score = (int)($u->get_result()->fetch_assoc()['score'] ?? 0);
                    $u->close();
                    return $score;
                }
                return 0;
            }
        }

        $calculatedScore = svip_score_calculate_historical_recharges($conn, $userId);

        // Deduct any previous SVIP exchanges if logged in coin_transactions
        if (svip_score_table_exists($conn, 'coin_transactions')) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(gold_coins_sent), 0) AS total_spent
                FROM coin_transactions
                WHERE sender_id = ? AND transaction_type = 'svip_exchange'
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $spent = (int)floor((float)($stmt->get_result()->fetch_assoc()['total_spent'] ?? 0));
                $stmt->close();
                if ($spent > 0) {
                    $calculatedScore = max(0, $calculatedScore - $spent);
                }
            }
        }

        // Update users.svip_score and record initial backfill entry
        $upd = $conn->prepare("UPDATE users SET svip_score = ? WHERE id = ?");
        if ($upd) {
            $upd->bind_param('ii', $calculatedScore, $userId);
            $upd->execute();
            $upd->close();
        }

        $log = $conn->prepare("
            INSERT INTO svip_score_ledger 
                (user_id, amount, balance_after, source_type, source_id, description)
            VALUES (?, ?, ?, 'initial_backfill', 'migration', 'Historical eligible recharge backfill')
        ");
        if ($log) {
            $log->bind_param('iii', $userId, $calculatedScore, $calculatedScore);
            $log->execute();
            $log->close();
        }

        return $calculatedScore;
    }
}

if (!function_exists('get_user_svip_score')) {
    /**
     * Returns the user's canonical SVIP score from the ledger.
     */
    function get_user_svip_score(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        svip_score_ensure_schema($conn);

        $st = $conn->prepare("SELECT COALESCE(svip_score, 0) AS score FROM users WHERE id = ? LIMIT 1");
        if (!$st) {
            return 0;
        }
        $st->bind_param('i', $userId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$row) {
            return 0;
        }

        $score = (int)$row['score'];

        // If score is 0, check if this user has historical recharges that haven't been backfilled yet
        if ($score === 0) {
            $chk = $conn->prepare("SELECT id FROM svip_score_ledger WHERE user_id = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param('i', $userId);
                $chk->execute();
                $hasLedger = ($chk->get_result()->num_rows > 0);
                $chk->close();

                if (!$hasLedger) {
                    $score = svip_score_backfill_user($conn, $userId);
                }
            }
        }

        return $score;
    }
}

if (!function_exists('svip_score_add')) {
    /**
     * Add score to a user from a legitimate recharge source.
     * Spending gold NEVER calls this or reduces score.
     */
    function svip_score_add(
        mysqli $conn,
        int $userId,
        int $amount,
        string $sourceType,
        ?string $sourceId = null,
        ?string $description = null
    ): int {
        if ($userId <= 0 || $amount <= 0) {
            return get_user_svip_score($conn, $userId);
        }
        svip_score_ensure_schema($conn);

        $current = get_user_svip_score($conn, $userId);
        $newScore = $current + $amount;

        $upd = $conn->prepare("UPDATE users SET svip_score = svip_score + ? WHERE id = ?");
        if ($upd) {
            $upd->bind_param('ii', $amount, $userId);
            $upd->execute();
            $upd->close();
        }

        // Fetch actual updated balance from DB to ensure consistency
        $read = $conn->prepare("SELECT COALESCE(svip_score, 0) AS score FROM users WHERE id = ? LIMIT 1");
        if ($read) {
            $read->bind_param('i', $userId);
            $read->execute();
            $newScore = (int)($read->get_result()->fetch_assoc()['score'] ?? $newScore);
            $read->close();
        }

        $log = $conn->prepare("
            INSERT INTO svip_score_ledger
                (user_id, amount, balance_after, source_type, source_id, description)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        if ($log) {
            $desc = $description ?: "Recharge addition via {$sourceType}";
            $sId = $sourceId ?: '';
            $log->bind_param('iiisss', $userId, $amount, $newScore, $sourceType, $sId, $desc);
            $log->execute();
            $log->close();
        }

        return $newScore;
    }
}

if (!function_exists('svip_score_deduct')) {
    /**
     * Deduct required points upon SVIP exchange.
     * Deducts ONLY points_required and leaves remainder on user.
     * Does NOT deduct gold_coins.
     */
    function svip_score_deduct(
        mysqli $conn,
        int $userId,
        int $amount,
        string $sourceType = 'svip_exchange',
        ?string $sourceId = null,
        ?string $description = null
    ): int {
        if ($userId <= 0 || $amount <= 0) {
            return get_user_svip_score($conn, $userId);
        }
        svip_score_ensure_schema($conn);

        $currentScore = get_user_svip_score($conn, $userId);
        if ($currentScore < $amount) {
            throw new RuntimeException("Insufficient score to exchange. Required: {$amount}, available: {$currentScore}");
        }

        $newScore = max(0, $currentScore - $amount);

        $upd = $conn->prepare("
            UPDATE users 
            SET svip_score = IF(svip_score >= ?, svip_score - ?, 0) 
            WHERE id = ?
        ");
        if ($upd) {
            $upd->bind_param('iii', $amount, $amount, $userId);
            $upd->execute();
            $upd->close();
        }

        // Fetch actual updated balance from DB
        $read = $conn->prepare("SELECT COALESCE(svip_score, 0) AS score FROM users WHERE id = ? LIMIT 1");
        if ($read) {
            $read->bind_param('i', $userId);
            $read->execute();
            $newScore = (int)($read->get_result()->fetch_assoc()['score'] ?? $newScore);
            $read->close();
        }

        $negAmount = -1 * abs($amount);
        $log = $conn->prepare("
            INSERT INTO svip_score_ledger
                (user_id, amount, balance_after, source_type, source_id, description)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        if ($log) {
            $desc = $description ?: "Exchange deduction for {$sourceType}";
            $sId = $sourceId ?: '';
            $log->bind_param('iiisss', $userId, $negAmount, $newScore, $sourceType, $sId, $desc);
            $log->execute();
            $log->close();
        }

        return $newScore;
    }
}
