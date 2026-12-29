<?php
/**
 * Weekly Stars Top 6 Reward Fulfillment Helper (Pakistan & Bangladesh Only) — Swan Star
 *
 * Implements automatic weekly Top 6 payouts per country (PK & BD only):
 *   - 10,000,000 Gold Coins credited to each Top 6 user in PK and BD
 *   - Official Inbox / Deliveries message sent via assistant_send_notice()
 *   - Rank 1 Astrolabe Luxury Avatar Frame tracked as `pending` in `weekly_stars_payouts`
 *     until added by admin in `mall_items`, then auto-delivered to Rank 1's `backpack`.
 */

require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/cumulative_recharge_fulfillment_helper.php';
if (is_file(__DIR__ . '/admin_notification_helper.php')) {
    require_once __DIR__ . '/admin_notification_helper.php';
}

if (!function_exists('weekly_stars_top1_reward_spec')) {
    function weekly_stars_top1_reward_spec(): array
    {
        return [
            'gold_coins' => 10000000,
            'allowed_countries' => ['PK', 'BD'],
            'top_limit' => 1,
            'avatar_frame_name' => 'Astrolabe Luxury Avatar Frame',
            'avatar_frame_days' => 7,
            'special_gift_name' => 'Special Gift',
            'special_gift_qty' => 500,
        ];
    }
}

if (!function_exists('weekly_stars_ensure_schema')) {
    function weekly_stars_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS weekly_stars_payouts (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                week_start DATE NOT NULL,
                week_end DATE NOT NULL,
                country_code VARCHAR(64) NOT NULL,
                country_name VARCHAR(80) NOT NULL DEFAULT '',
                rank_no TINYINT UNSIGNED NOT NULL DEFAULT 1,
                user_id INT NOT NULL,
                score DECIMAL(20,2) NOT NULL DEFAULT 0.00,
                gold_amount BIGINT NOT NULL DEFAULT 10000000,
                gold_status ENUM('pending','credited') NOT NULL DEFAULT 'pending',
                gold_credited_at DATETIME NULL,
                frame_item_id INT NULL,
                frame_status ENUM('pending','delivered','not_applicable') NOT NULL DEFAULT 'pending',
                frame_delivered_at DATETIME NULL,
                backpack_id INT NULL,
                reward_payload LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_ws_payout (week_start, country_code, rank_no),
                KEY idx_ws_frame_status (frame_status),
                KEY idx_ws_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $colRes = @$conn->query("SHOW COLUMNS FROM weekly_stars_payouts LIKE 'frame_status'");
        if ($colRes && ($col = $colRes->fetch_assoc())) {
            $typeStr = strtolower((string) ($col['Type'] ?? ''));
            if (strpos($typeStr, 'not_applicable') === false) {
                @$conn->query("
                    ALTER TABLE weekly_stars_payouts
                    MODIFY COLUMN frame_status ENUM('pending','delivered','not_applicable') NOT NULL DEFAULT 'pending'
                ");
            }
        }
        if ($colRes) {
            $colRes->free();
        }

        $done = true;
    }
}

if (!function_exists('weekly_stars_find_astrolabe_frame')) {
    /**
     * Looks up the Astrolabe Luxury Avatar Frame in `mall_items` (category = headwear).
     * Returns null when not yet added by admin.
     */
    function weekly_stars_find_astrolabe_frame(mysqli $conn): ?array
    {
        $sql = "
            SELECT id,
                   COALESCE(NULLIF(item_name, ''), NULLIF(name, ''), 'Astrolabe Luxury Avatar Frame') AS item_title,
                   category,
                   COALESCE(validity_days, 0) AS validity_days,
                   COALESCE(image_url, '') AS image_url,
                   COALESCE(svga_url, '') AS svga_url
            FROM mall_items
            WHERE (
                LOWER(TRIM(COALESCE(item_name, ''))) LIKE '%astrolabe%'
                OR LOWER(TRIM(COALESCE(name, ''))) LIKE '%astrolabe%'
            )
              AND LOWER(TRIM(COALESCE(category, ''))) IN ('headwear', 'frame', 'avatar_frame')
              AND LOWER(TRIM(COALESCE(status, 'active'))) = 'active'
            ORDER BY id DESC
            LIMIT 1
        ";
        $res = $conn->query($sql);
        if (!$res) {
            return null;
        }
        $row = $res->fetch_assoc();
        $res->free();
        if (!$row) {
            return null;
        }

        $spec = weekly_stars_top1_reward_spec();
        $days = (int) ($row['validity_days'] ?? 0);
        if ($days <= 0) {
            $days = $spec['avatar_frame_days'];
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['item_title'],
            'category' => 'headwear',
            'days' => $days,
            'image_url' => (string) ($row['image_url'] ?? ''),
            'svga_url' => (string) ($row['svga_url'] ?? ''),
        ];
    }
}

if (!function_exists('weekly_stars_build_payload')) {
    function weekly_stars_build_payload(
        int $goldAmount,
        string $goldStatus,
        string $frameStatus,
        ?int $frameItemId = null,
        ?int $backpackId = null,
        ?array $frameMeta = null,
        int $rankNo = 1
    ): array {
        $spec = weekly_stars_top1_reward_spec();
        $payload = [
            'rank' => $rankNo,
            'gold_coins' => [
                'amount' => $goldAmount,
                'status' => $goldStatus,
            ],
        ];

        if ($rankNo === 1) {
            $payload['avatar_frame'] = [
                'name' => $frameMeta['name'] ?? $spec['avatar_frame_name'],
                'category' => 'headwear',
                'days' => $frameMeta['days'] ?? $spec['avatar_frame_days'],
                'status' => $frameStatus,
                'item_id' => $frameItemId,
                'backpack_id' => $backpackId,
                'reason' => $frameStatus === 'pending' ? 'awaiting_admin_mall_item' : null,
            ];
            $payload['special_gift'] = [
                'name' => $spec['special_gift_name'],
                'quantity' => $spec['special_gift_qty'],
                'status' => 'pending_catalog',
            ];
        } else {
            $payload['avatar_frame'] = null;
        }

        return $payload;
    }
}

if (!function_exists('weekly_stars_credit_top1_gold')) {
    function weekly_stars_credit_top1_gold(
        mysqli $conn,
        int $userId,
        int $goldAmount,
        string $countryCode,
        string $weekStart,
        string $weekEnd,
        int $rankNo = 1,
        ?int $netDeltaGold = null
    ): bool {
        if ($userId <= 0 || $goldAmount <= 0) {
            return false;
        }

        // Seed missing user_coins row from users.gold_coins before incrementing.
        user_wallet_live_balances($conn, $userId);

        $creditNow = $netDeltaGold !== null ? (float) $netDeltaGold : (float) $goldAmount;
        if ($creditNow > 0) {
            $stmt = $conn->prepare('
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                VALUES (?, ?, 0, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    gold_coins = gold_coins + VALUES(gold_coins),
                    updated_at = NOW()
            ');
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('id', $userId, $creditNow);
            $ok = $stmt->execute();
            $stmt->close();
            if (!$ok) {
                return false;
            }
        }

        user_wallet_sync_users_gold_from_coins($conn, $userId);

        $loggedAmount = (float) $goldAmount;
        $desc = sprintf('Weekly Stars Rank #%d reward (%s %s to %s)', $rankNo, $countryCode, $weekStart, $weekEnd);
        $txType = 'weekly_stars_reward';
        $log = $conn->prepare('
            INSERT INTO coin_transactions
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, room_id)
            VALUES (0, ?, ?, 0.00, ?, ?, NULL)
        ');
        if ($log) {
            $log->bind_param('idss', $userId, $loggedAmount, $txType, $desc);
            $log->execute();
            $log->close();
        }

        return true;
    }
}

if (!function_exists('weekly_stars_notify_top1_coins')) {
    function weekly_stars_notify_top1_coins(
        mysqli $conn,
        int $userId,
        int $goldAmount,
        string $countryLabel,
        string $weekStart,
        string $weekEnd,
        bool $frameDelivered,
        int $rankNo = 1
    ): void {
        if ($userId <= 0 || !function_exists('assistant_send_notice')) {
            return;
        }
        try {
            $formatted = number_format($goldAmount);
            $title = '⭐ Weekly Star Reward Sent!';
            $content = "Congratulations! You finished Rank #{$rankNo} in Weekly Stars ({$countryLabel}, {$weekStart} to {$weekEnd}). Your Weekly Star reward of {$formatted} Gold Coins has been credited to your account.";
            $meta = [
                'action' => 'weekly_stars_reward',
                'rank' => $rankNo,
                'gold_coins' => $goldAmount,
                'country' => $countryLabel,
                'week_start' => $weekStart,
                'week_end' => $weekEnd,
                'delivery_channel' => 'inbox_and_deliveries',
            ];
            assistant_send_notice($conn, $userId, $title, $content, 'weekly_stars_reward', $meta);
        } catch (Throwable $e) {
            // Notification failure must never block payout
        }
    }
}

if (!function_exists('weekly_stars_get_country_top_n_for_week')) {
    /**
     * Returns flat list of Top $limit winners per country in $allowedCountries:
     * [['country_code', 'country_name', 'rank_no', 'user_id', 'score'], ...]
     * matching weekly_stars_api.php ordering and country normalization.
     */
    function weekly_stars_get_country_top_n_for_week(
        mysqli $conn,
        string $weekStart,
        string $weekEnd,
        ?array $allowedCountries = null,
        ?int $limit = null
    ): array {
        $spec = weekly_stars_top1_reward_spec();
        $allowedCountries = $allowedCountries ?? $spec['allowed_countries'];
        $limit = max(1, $limit ?? (int) $spec['top_limit']);
        $allowedSet = array_flip(array_map('strtoupper', $allowedCountries));

        $qtyExpr = '1';
        $qcol = @$conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
        if ($qcol && $qcol->num_rows > 0) {
            $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';
        }

        $startDt = $weekStart . ' 00:00:00';
        $endDt = $weekEnd . ' 00:00:00';

        $sql = "
            SELECT gt.sender_id AS user_id,
                   u.country,
                   COALESCE(SUM(gt.gift_price * {$qtyExpr}), 0) AS total_score
            FROM gift_transactions gt
            INNER JOIN users u ON u.id = gt.sender_id
            INNER JOIN gifts g ON g.id = gt.gift_id
            WHERE gt.created_at >= ?
              AND gt.created_at < ?
              AND (g.category = 'event' OR g.category = 'events')
            GROUP BY gt.sender_id, u.country
            HAVING total_score > 0
            ORDER BY total_score DESC, gt.sender_id ASC
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('ss', $startDt, $endDt);
        $stmt->execute();
        $res = $stmt->get_result();

        $byCountryUsers = [];
        while ($row = $res->fetch_assoc()) {
            $code = strtoupper(game_win_normalize_country((string) ($row['country'] ?? '')));
            if ($code === '' || !isset($allowedSet[$code])) {
                continue;
            }
            $score = (float) $row['total_score'];
            $uid = (int) $row['user_id'];
            if ($uid <= 0 || $score <= 0) {
                continue;
            }
            if (!isset($byCountryUsers[$code][$uid])) {
                $byCountryUsers[$code][$uid] = 0.0;
            }
            $byCountryUsers[$code][$uid] += $score;
        }
        $stmt->close();

        ksort($byCountryUsers);
        $winners = [];
        foreach ($byCountryUsers as $code => $userScores) {
            $rows = [];
            foreach ($userScores as $uid => $score) {
                $rows[] = ['user_id' => (int) $uid, 'score' => (float) $score];
            }
            usort($rows, static function (array $a, array $b): int {
                if ($a['score'] == $b['score']) {
                    return $a['user_id'] <=> $b['user_id'];
                }
                return ($a['score'] > $b['score']) ? -1 : 1;
            });

            $countryName = game_win_country_label($code);
            $rank = 1;
            foreach (array_slice($rows, 0, $limit) as $entry) {
                $winners[] = [
                    'country_code' => $code,
                    'country_name' => $countryName,
                    'rank_no' => $rank,
                    'user_id' => $entry['user_id'],
                    'score' => $entry['score'],
                ];
                $rank++;
            }
        }

        return $winners;
    }
}

if (!function_exists('weekly_stars_deliver_frame_for_payout')) {
    /**
     * Grants Astrolabe frame into Rank 1 winner's backpack and marks payout delivered.
     */
    function weekly_stars_deliver_frame_for_payout(mysqli $conn, int $payoutId, array $frameItem): ?array
    {
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare('
                SELECT id, rank_no, user_id, gold_amount, gold_status, frame_status
                FROM weekly_stars_payouts
                WHERE id = ?
                FOR UPDATE
            ');
            if (!$lock) {
                $conn->rollback();
                return null;
            }
            $lock->bind_param('i', $payoutId);
            $lock->execute();
            $row = $lock->get_result()->fetch_assoc();
            $lock->close();

            if (!$row || (int) $row['rank_no'] !== 1 || (string) $row['frame_status'] !== 'pending') {
                $conn->commit();
                return null;
            }

            $userId = (int) $row['user_id'];
            $grant = cumulative_recharge_grant_backpack_item(
                $conn,
                $userId,
                (int) $frameItem['id'],
                'headwear',
                (int) $frameItem['days']
            );
            $backpackId = (int) ($grant['backpack_id'] ?? 0);

            $payloadJson = json_encode(
                weekly_stars_build_payload(
                    (int) $row['gold_amount'],
                    (string) $row['gold_status'],
                    'delivered',
                    (int) $frameItem['id'],
                    $backpackId > 0 ? $backpackId : null,
                    $frameItem,
                    1
                ),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            $upd = $conn->prepare("
                UPDATE weekly_stars_payouts
                SET frame_item_id = ?,
                    frame_status = 'delivered',
                    frame_delivered_at = NOW(),
                    backpack_id = NULLIF(?, 0),
                    reward_payload = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            if (!$upd) {
                throw new RuntimeException('Failed to update frame delivery status');
            }
            $frameId = (int) $frameItem['id'];
            $upd->bind_param('iisi', $frameId, $backpackId, $payloadJson, $payoutId);
            $upd->execute();
            $upd->close();
            $conn->commit();

            if (function_exists('admin_notify_mall_item_granted')) {
                try {
                    admin_notify_mall_item_granted(
                        $conn,
                        $userId,
                        $frameId,
                        (string) $frameItem['name'],
                        'headwear',
                        (int) $frameItem['days'],
                        (string) ($grant['expires_at'] ?? ''),
                        0,
                        (string) ($frameItem['image_url'] ?? '')
                    );
                } catch (Throwable $e) {
                    // non-fatal
                }
            }

            return [
                'payout_id' => $payoutId,
                'user_id' => $userId,
                'frame_item_id' => $frameId,
                'backpack_id' => $backpackId,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return null;
        }
    }
}

if (!function_exists('weekly_stars_deliver_pending_items')) {
    /**
     * Delivers pending Astrolabe frames to Rank 1 winners once admin adds the item.
     * Safe to call even when the item does not exist yet.
     */
    function weekly_stars_deliver_pending_items(mysqli $conn): array
    {
        weekly_stars_ensure_schema($conn);
        $frameItem = weekly_stars_find_astrolabe_frame($conn);
        if ($frameItem === null) {
            return [
                'checked' => true,
                'frame_available' => false,
                'delivered' => 0,
                'items' => [],
            ];
        }

        $res = $conn->query("SELECT id FROM weekly_stars_payouts WHERE frame_status = 'pending' AND rank_no = 1 ORDER BY id ASC");
        $pendingIds = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $pendingIds[] = (int) $r['id'];
            }
            $res->free();
        }

        $delivered = [];
        foreach ($pendingIds as $pid) {
            $d = weekly_stars_deliver_frame_for_payout($conn, $pid, $frameItem);
            if ($d !== null) {
                $delivered[] = $d;
            }
        }

        return [
            'checked' => true,
            'frame_available' => true,
            'frame_item' => $frameItem,
            'delivered' => count($delivered),
            'items' => $delivered,
        ];
    }
}

if (!function_exists('weekly_stars_settle_week')) {
    /**
     * Idempotently settles Top 6 country-based rewards (PK & BD only, 10M Gold Coins each)
     * for a closed [weekStart, weekEnd) week.
     *
     * @param array<int,int> $netCreditOverrides Optional map [user_id => net_gold_to_add] for revert+recredit netting
     */
    function weekly_stars_settle_week(
        mysqli $conn,
        string $weekStart,
        string $weekEnd,
        array $netCreditOverrides = []
    ): array {
        weekly_stars_ensure_schema($conn);
        $spec = weekly_stars_top1_reward_spec();
        $goldAmount = (int) $spec['gold_coins'];
        $winners = weekly_stars_get_country_top_n_for_week($conn, $weekStart, $weekEnd);
        $frameItem = weekly_stars_find_astrolabe_frame($conn);

        $results = [];
        foreach ($winners as $w) {
            $countryCode = (string) $w['country_code'];
            $countryName = (string) $w['country_name'];
            $rankNo = (int) $w['rank_no'];
            $userId = (int) $w['user_id'];
            $score = (float) $w['score'];
            $defaultFrameStatus = ($rankNo === 1) ? 'pending' : 'not_applicable';

            $initialPayload = json_encode(
                weekly_stars_build_payload($goldAmount, 'pending', $defaultFrameStatus, null, null, $frameItem, $rankNo),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            $ins = $conn->prepare("
                INSERT IGNORE INTO weekly_stars_payouts
                    (week_start, week_end, country_code, country_name, rank_no, user_id, score, gold_amount, gold_status, frame_status, reward_payload, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW(), NOW())
            ");
            if ($ins) {
                $ins->bind_param('ssssiidiss', $weekStart, $weekEnd, $countryCode, $countryName, $rankNo, $userId, $score, $goldAmount, $defaultFrameStatus, $initialPayload);
                $ins->execute();
                $ins->close();
            }

            $payoutId = 0;
            $newlyCreditedGold = false;
            $goldStatus = 'pending';
            $frameStatus = $defaultFrameStatus;

            $conn->begin_transaction();
            try {
                $lock = $conn->prepare('
                    SELECT id, rank_no, user_id, gold_amount, gold_status, frame_status, frame_item_id, backpack_id
                    FROM weekly_stars_payouts
                    WHERE week_start = ? AND country_code = ? AND rank_no = ?
                    FOR UPDATE
                ');
                if (!$lock) {
                    throw new RuntimeException('Lock failed');
                }
                $lock->bind_param('ssi', $weekStart, $countryCode, $rankNo);
                $lock->execute();
                $row = $lock->get_result()->fetch_assoc();
                $lock->close();

                if ($row) {
                    $payoutId = (int) $row['id'];
                    $rankNo = (int) $row['rank_no'];
                    $userId = (int) $row['user_id'];
                    $goldAmount = (int) $row['gold_amount'];
                    $goldStatus = (string) $row['gold_status'];
                    $frameStatus = (string) $row['frame_status'];

                    if ($goldStatus === 'pending') {
                        $netOverride = array_key_exists($userId, $netCreditOverrides) ? (int) $netCreditOverrides[$userId] : null;
                        if (!weekly_stars_credit_top1_gold($conn, $userId, $goldAmount, $countryCode, $weekStart, $weekEnd, $rankNo, $netOverride)) {
                            throw new RuntimeException('Gold credit failed');
                        }
                        $goldStatus = 'credited';
                        $newlyCreditedGold = true;

                        $payloadJson = json_encode(
                            weekly_stars_build_payload(
                                $goldAmount,
                                $goldStatus,
                                $frameStatus,
                                $row['frame_item_id'] !== null ? (int) $row['frame_item_id'] : null,
                                $row['backpack_id'] !== null ? (int) $row['backpack_id'] : null,
                                $frameItem,
                                $rankNo
                            ),
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        );

                        $upd = $conn->prepare("
                            UPDATE weekly_stars_payouts
                            SET gold_status = 'credited',
                                gold_credited_at = NOW(),
                                reward_payload = ?,
                                updated_at = NOW()
                            WHERE id = ?
                        ");
                        if ($upd) {
                            $upd->bind_param('si', $payloadJson, $payoutId);
                            $upd->execute();
                            $upd->close();
                        }
                    }
                }
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
            }

            $frameDeliveredNow = false;
            if ($payoutId > 0 && $rankNo === 1 && $frameStatus === 'pending' && $frameItem !== null) {
                $d = weekly_stars_deliver_frame_for_payout($conn, $payoutId, $frameItem);
                if ($d !== null) {
                    $frameStatus = 'delivered';
                    $frameDeliveredNow = true;
                }
            }

            if ($newlyCreditedGold) {
                weekly_stars_notify_top1_coins(
                    $conn,
                    $userId,
                    $goldAmount,
                    $countryName,
                    $weekStart,
                    $weekEnd,
                    $frameDeliveredNow,
                    $rankNo
                );
            }

            $results[] = [
                'payout_id' => $payoutId,
                'country_code' => $countryCode,
                'country_name' => $countryName,
                'rank_no' => $rankNo,
                'user_id' => $userId,
                'score' => $score,
                'gold_amount' => $goldAmount,
                'gold_status' => $goldStatus,
                'frame_status' => $frameStatus,
                'newly_credited_gold' => $newlyCreditedGold,
            ];
        }

        return [
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'allowed_countries' => $spec['allowed_countries'],
            'top_limit' => $spec['top_limit'],
            'payouts_processed' => count($results),
            'frame_available' => $frameItem !== null,
            'payouts' => $results,
        ];
    }
}

if (!function_exists('weekly_stars_reconcile_1m_to_10m_top6')) {
    /**
     * One-time idempotent migration:
     *   1. Silently reverts earlier 1,000,000 payouts (netting for users who are also in PK/BD Top 6,
     *      clamping safely at 0 for non-PK/BD users if partially spent).
     *   2. Silently removes earlier `weekly_stars_reward` inbox notices.
     *   3. Settles PK & BD Top 6 at 10,000,000 Gold Coins each + sends official Inbox/Deliveries messages.
     */
    function weekly_stars_reconcile_1m_to_10m_top6(
        mysqli $conn,
        string $weekStart = '2026-11-16',
        string $weekEnd = '2026-11-23'
    ): array {
        weekly_stars_ensure_schema($conn);

        $oldRows = [];
        $res = $conn->prepare('
            SELECT id, country_code, user_id, gold_amount, gold_status
            FROM weekly_stars_payouts
            WHERE week_start = ? AND gold_amount = 1000000
            ORDER BY id ASC
        ');
        if ($res) {
            $res->bind_param('s', $weekStart);
            $res->execute();
            $rs = $res->get_result();
            while ($r = $rs->fetch_assoc()) {
                $oldRows[] = $r;
            }
            $res->close();
        }

        if (empty($oldRows)) {
            return ['reconciled' => false, 'reason' => 'no_1m_rows_to_revert'];
        }

        $newWinners = weekly_stars_get_country_top_n_for_week($conn, $weekStart, $weekEnd);
        $newWinnerMap = [];
        foreach ($newWinners as $nw) {
            $newWinnerMap[(int) $nw['user_id']] = true;
        }

        $spec = weekly_stars_top1_reward_spec();
        $newGold = (int) $spec['gold_coins'];
        $revertedLog = [];
        $netOverrides = [];

        foreach ($oldRows as $old) {
            $payoutId = (int) $old['id'];
            $uid = (int) $old['user_id'];
            $oldAmt = (float) $old['gold_amount'];
            $countryCode = (string) $old['country_code'];
            $wasCredited = ((string) $old['gold_status'] === 'credited');

            if ($wasCredited && $uid > 0 && $oldAmt > 0) {
                $bal = user_wallet_live_balances($conn, $uid);
                $liveGold = (float) ($bal['gold_coins'] ?? 0.0);

                if (isset($newWinnerMap[$uid])) {
                    // User is also a PK/BD Top 6 winner: net (-1M + 10M = +9M) without ever dipping negative
                    $netOverrides[$uid] = max(0, $newGold - (int) round($oldAmt));
                    $revertedAmt = $oldAmt;
                } else {
                    // Non-PK/BD user: silently deduct up to 1M, clamped safely at 0
                    $revertedAmt = min($oldAmt, max(0.0, $liveGold));
                    if ($revertedAmt > 0) {
                        $upd = $conn->prepare('
                            UPDATE user_coins
                            SET gold_coins = GREATEST(0, gold_coins - ?),
                                updated_at = NOW()
                            WHERE user_id = ?
                        ');
                        if ($upd) {
                            $upd->bind_param('di', $revertedAmt, $uid);
                            $upd->execute();
                            $upd->close();
                        }
                        user_wallet_sync_users_gold_from_coins($conn, $uid);
                    }
                }

                $desc = sprintf('Weekly Stars silent adjustment revert (%s %s to %s)', $countryCode, $weekStart, $weekEnd);
                $txType = 'weekly_stars_reward_revert';
                $negAmt = -$revertedAmt;
                $tx = $conn->prepare('
                    INSERT INTO coin_transactions
                        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, room_id)
                    VALUES (0, ?, ?, 0.00, ?, ?, NULL)
                ');
                if ($tx) {
                    $tx->bind_param('idss', $uid, $negAmt, $txType, $desc);
                    $tx->execute();
                    $tx->close();
                }

                $revertedLog[] = [
                    'user_id' => $uid,
                    'country_code' => $countryCode,
                    'reverted' => $revertedAmt,
                    'mode' => isset($newWinnerMap[$uid]) ? 'netted_into_10m' : 'silent_deduct',
                ];
            }

            $del = $conn->prepare('DELETE FROM weekly_stars_payouts WHERE id = ?');
            if ($del) {
                $del->bind_param('i', $payoutId);
                $del->execute();
                $del->close();
            }
        }

        // Silently clean earlier 1M weekly_stars_reward inbox messages so users only see the new 10M message
        $msgIds = [];
        $mRes = $conn->query("SELECT id FROM admin_messages WHERE message_type = 'weekly_stars_reward'");
        if ($mRes) {
            while ($m = $mRes->fetch_assoc()) {
                $msgIds[] = (int) $m['id'];
            }
            $mRes->free();
        }
        if (!empty($msgIds)) {
            $idList = implode(',', $msgIds);
            @$conn->query("DELETE FROM user_messages WHERE message_id IN ({$idList})");
            @$conn->query("DELETE FROM admin_messages WHERE id IN ({$idList})");
        }

        $settled = weekly_stars_settle_week($conn, $weekStart, $weekEnd, $netOverrides);

        return [
            'reconciled' => true,
            'reverted_count' => count($revertedLog),
            'reverted' => $revertedLog,
            'deleted_old_notices' => count($msgIds),
            'settled' => $settled,
        ];
    }
}

if (!function_exists('weekly_stars_settle_last_closed_week')) {
    /**
     * Settles the most recently closed Monday-to-Monday week (PK & BD Top 6 at 10M each)
     * and delivers any pending Rank 1 frames.
     */
    function weekly_stars_settle_last_closed_week(mysqli $conn): array
    {
        weekly_stars_ensure_schema($conn);
        $window = game_win_week_window('last_week');
        $res = $conn->query("SELECT DATE({$window['start_sql']}) AS ws, DATE({$window['end_sql']}) AS we");
        $row = $res ? $res->fetch_assoc() : null;
        if ($res) {
            $res->free();
        }
        if (!$row || empty($row['ws']) || empty($row['we'])) {
            return ['settled' => false, 'reason' => 'week_bounds_unavailable'];
        }

        $settled = weekly_stars_settle_week($conn, (string) $row['ws'], (string) $row['we']);
        $pending = weekly_stars_deliver_pending_items($conn);

        return [
            'settled' => true,
            'week' => $settled,
            'pending_delivery' => $pending,
        ];
    }
}

if (!function_exists('weekly_stars_get_payout_status')) {
    /**
     * Returns reward fulfillment payload for API responses (supports PK/BD Top 6 at 10M each).
     */
    function weekly_stars_get_payout_status(mysqli $conn, string $countryCode, string $weekStart): array
    {
        weekly_stars_ensure_schema($conn);
        $code = strtoupper(game_win_normalize_country($countryCode) ?: 'PK');
        $wsDate = substr(trim($weekStart), 0, 10);
        $frameItem = weekly_stars_find_astrolabe_frame($conn);
        $spec = weekly_stars_top1_reward_spec();
        $isEligibleCountry = in_array($code, $spec['allowed_countries'], true);

        $stmt = $conn->prepare('
            SELECT id, week_start, week_end, country_code, country_name, rank_no, user_id, score,
                   gold_amount, gold_status, gold_credited_at,
                   frame_item_id, frame_status, frame_delivered_at, backpack_id, reward_payload
            FROM weekly_stars_payouts
            WHERE week_start = ? AND country_code = ?
            ORDER BY rank_no ASC
        ');
        $rows = [];
        if ($stmt) {
            $stmt->bind_param('ss', $wsDate, $code);
            $stmt->execute();
            $rs = $stmt->get_result();
            while ($r = $rs->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }

        if (!empty($rows)) {
            $rank1Row = $rows[0];
            $rank1Payload = json_decode((string) ($rank1Row['reward_payload'] ?? ''), true);
            if (!is_array($rank1Payload)) {
                $rank1Payload = weekly_stars_build_payload(
                    (int) $rank1Row['gold_amount'],
                    (string) $rank1Row['gold_status'],
                    (string) $rank1Row['frame_status'],
                    $rank1Row['frame_item_id'] !== null ? (int) $rank1Row['frame_item_id'] : null,
                    $rank1Row['backpack_id'] !== null ? (int) $rank1Row['backpack_id'] : null,
                    $frameItem,
                    (int) $rank1Row['rank_no']
                );
            }

            $allPayouts = [];
            foreach ($rows as $r) {
                $p = json_decode((string) ($r['reward_payload'] ?? ''), true);
                if (!is_array($p)) {
                    $p = weekly_stars_build_payload(
                        (int) $r['gold_amount'],
                        (string) $r['gold_status'],
                        (string) $r['frame_status'],
                        $r['frame_item_id'] !== null ? (int) $r['frame_item_id'] : null,
                        $r['backpack_id'] !== null ? (int) $r['backpack_id'] : null,
                        $frameItem,
                        (int) $r['rank_no']
                    );
                }
                $allPayouts[] = [
                    'payout_id' => (int) $r['id'],
                    'rank' => (int) $r['rank_no'],
                    'user_id' => (int) $r['user_id'],
                    'rewards' => $p,
                ];
            }

            return [
                'settled' => true,
                'eligible_country' => $isEligibleCountry,
                'allowed_countries' => $spec['allowed_countries'],
                'top_limit' => $spec['top_limit'],
                'gold_per_winner' => (int) $spec['gold_coins'],
                'payout_id' => (int) $rank1Row['id'],
                'week_start' => (string) $rank1Row['week_start'],
                'week_end' => (string) $rank1Row['week_end'],
                'country_code' => (string) $rank1Row['country_code'],
                'winner_user_id' => (int) $rank1Row['user_id'],
                'payouts_count' => count($allPayouts),
                'rewards' => $rank1Payload,
                'winners_fulfillment' => $allPayouts,
            ];
        }

        return [
            'settled' => false,
            'eligible_country' => $isEligibleCountry,
            'allowed_countries' => $spec['allowed_countries'],
            'top_limit' => $spec['top_limit'],
            'gold_per_winner' => (int) $spec['gold_coins'],
            'week_start' => $wsDate,
            'country_code' => $code,
            'winner_user_id' => null,
            'payouts_count' => 0,
            'rewards' => weekly_stars_build_payload(
                (int) $spec['gold_coins'],
                'pending',
                $frameItem !== null ? 'ready' : 'pending',
                $frameItem['id'] ?? null,
                null,
                $frameItem,
                1
            ),
            'winners_fulfillment' => [],
        ];
    }
}
