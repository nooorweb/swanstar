<?php
/**
 * Recharge Legend — daily and weekly recharge milestones.
 *
 * Daily (Asia/Karachi, resets 00:00):
 *   50,000,000 / 100,000,000 / 200,000,000  → Nobility × 3 days each
 * Weekly (Monday 00:00 → next Monday):
 *   500,000,000 / 1,000,000,000 / 1,500,000,000
 *   → Vehicle × 7 days, Nobility × 10 days, Headwear × 7 days each
 *
 * Progress counts coin-seller recharges (merchant_to_user from a seller)
 * and Google Play purchases (play_store_purchase).
 */

if (!function_exists('recharge_legend_tiers')) {
    function recharge_legend_tiers(): array
    {
        $nobility3 = [
            ['kind' => 'nobility', 'name' => 'Nobility', 'days' => 3],
        ];
        $weeklyPack = [
            ['kind' => 'vehicle', 'name' => 'Vehicle', 'days' => 7],
            ['kind' => 'nobility', 'name' => 'Nobility', 'days' => 10],
            ['kind' => 'headwear', 'name' => 'Headwear', 'days' => 7],
        ];

        return [
            'daily' => [
                ['coins' => 50000000, 'rewards' => $nobility3],
                ['coins' => 100000000, 'rewards' => $nobility3],
                ['coins' => 200000000, 'rewards' => $nobility3],
            ],
            'weekly' => [
                ['coins' => 500000000, 'rewards' => $weeklyPack],
                ['coins' => 1000000000, 'rewards' => $weeklyPack],
                ['coins' => 1500000000, 'rewards' => $weeklyPack],
            ],
        ];
    }
}

if (!function_exists('recharge_legend_ensure_schema')) {
    function recharge_legend_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS recharge_legend_claims (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                period_type VARCHAR(16) NOT NULL,
                period_key VARCHAR(20) NOT NULL,
                tier_coins BIGINT UNSIGNED NOT NULL,
                rewards_json TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_recharge_legend_claim (user_id, period_type, period_key, tier_coins),
                KEY idx_recharge_legend_user (user_id, period_type, period_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

if (!function_exists('recharge_legend_db_clock_offset')) {
    function recharge_legend_db_clock_offset(mysqli $conn): int
    {
        static $offset = null;
        if ($offset !== null) {
            return $offset;
        }
        $offset = 0;
        $res = $conn->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS off');
        if ($res && ($row = $res->fetch_assoc())) {
            $offset = (int) $row['off'];
        }
        return $offset;
    }
}

if (!function_exists('recharge_legend_period')) {
    /**
     * @return array{type:string,key:string,start:string,end:string,resets_at:string,label:string}
     */
    function recharge_legend_period(mysqli $conn, string $type): array
    {
        $tz = new DateTimeZone('Asia/Karachi');
        $now = new DateTimeImmutable('now', $tz);
        if ($type === 'weekly') {
            $dow = (int) $now->format('N');
            $start = $now->setTime(0, 0, 0)->modify('-' . ($dow - 1) . ' days');
            $end = $start->modify('+7 days');
            $key = $start->format('o-\WW');
            $label = 'Weekly';
        } else {
            $type = 'daily';
            $start = $now->setTime(0, 0, 0);
            $end = $start->modify('+1 day');
            $key = $start->format('Y-m-d');
            $label = 'Daily';
        }

        $offset = recharge_legend_db_clock_offset($conn);
        $toDb = static function (DateTimeImmutable $moment) use ($offset): string {
            $utc = $moment->setTimezone(new DateTimeZone('UTC'));
            if ($offset !== 0) {
                $utc = $utc->modify(($offset > 0 ? '+' : '') . $offset . ' seconds');
            }
            return $utc->format('Y-m-d H:i:s');
        };

        return [
            'type' => $type,
            'key' => $key,
            'start' => $toDb($start),
            'end' => $toDb($end),
            'resets_at' => $end->format('Y-m-d H:i:s'),
            'label' => $label,
        ];
    }
}

if (!function_exists('recharge_legend_has_description')) {
    function recharge_legend_has_description(mysqli $conn): bool
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        $res = $conn->query("SHOW COLUMNS FROM coin_transactions LIKE 'description'");
        $has = $res && $res->num_rows > 0;
        return $has;
    }
}

if (!function_exists('recharge_legend_sum')) {
    function recharge_legend_sum(mysqli $conn, int $userId, string $start, string $end): int
    {
        $total = 0.0;

        $sellerSql = "
            SELECT COALESCE(SUM(ct.gold_coins_sent), 0) AS total
            FROM coin_transactions ct
            INNER JOIN users s ON s.id = ct.sender_id AND s.merchant = 1
            WHERE ct.receiver_id = ?
              AND ct.transaction_type = 'merchant_to_user'
              AND ct.gold_coins_sent > 0
              AND ct.created_at >= ?
              AND ct.created_at < ?
        ";
        if (recharge_legend_has_description($conn)) {
            $sellerSql .= " AND (ct.description IS NULL OR ct.description = '' OR ct.description NOT LIKE 'Review reward%')";
        }
        $stmt = $conn->prepare($sellerSql);
        if ($stmt) {
            $stmt->bind_param('iss', $userId, $start, $end);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $total += (float) ($row['total'] ?? 0);
        }

        $play = $conn->prepare("
            SELECT COALESCE(SUM(gold_coins_sent), 0) AS total
            FROM coin_transactions
            WHERE receiver_id = ?
              AND transaction_type = 'play_store_purchase'
              AND gold_coins_sent > 0
              AND created_at >= ?
              AND created_at < ?
        ");
        if ($play) {
            $play->bind_param('iss', $userId, $start, $end);
            $play->execute();
            $row = $play->get_result()->fetch_assoc();
            $play->close();
            $total += (float) ($row['total'] ?? 0);
        }

        return (int) round($total);
    }
}

if (!function_exists('recharge_legend_resolve_user')) {
    function recharge_legend_resolve_user(mysqli $conn, $raw): ?array
    {
        $raw = trim((string) $raw);
        if ($raw === '' || !preg_match('/^\d{1,12}$/', $raw)) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, unique_user_id, name, username FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user) {
            return null;
        }
        $userId = (int) $user['id'];
        $gold = 0;
        $coin = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1');
        if ($coin) {
            $coin->bind_param('i', $userId);
            $coin->execute();
            $row = $coin->get_result()->fetch_assoc();
            $coin->close();
            $gold = (int) round((float) ($row['gold_coins'] ?? 0));
        }
        $display = trim((string) ($user['unique_user_id'] ?? ''));
        if ($display === '') {
            $display = (string) $userId;
        }
        return [
            'id' => $userId,
            'display_id' => $display,
            'name' => (string) ($user['name'] ?: $user['username'] ?: ''),
            'gold_coins' => $gold,
        ];
    }
}

if (!function_exists('recharge_legend_abs_url')) {
    function recharge_legend_abs_url(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        $base = 'https://swanstarvoice.online';
        if (function_exists('banner_app_base_url')) {
            $base = banner_app_base_url();
        }
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('recharge_legend_pick_item')) {
    function recharge_legend_pick_item(mysqli $conn, string $category): ?array
    {
        static $cache = [];
        if (array_key_exists($category, $cache)) {
            return $cache[$category];
        }
        $stmt = $conn->prepare("
            SELECT id, item_name, image_url, category
            FROM mall_items
            WHERE status = 'active' AND category = ?
            ORDER BY (image_url IS NOT NULL AND image_url <> '') DESC, id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            $cache[$category] = null;
            return null;
        }
        $stmt->bind_param('s', $category);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            $cache[$category] = null;
            return null;
        }
        $cache[$category] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['item_name'],
            'image' => recharge_legend_abs_url((string) ($row['image_url'] ?? '')),
            'category' => (string) $row['category'],
        ];
        return $cache[$category];
    }
}

if (!function_exists('recharge_legend_reward_view')) {
    function recharge_legend_reward_view(mysqli $conn, array $reward): array
    {
        $kind = (string) $reward['kind'];
        $days = (int) $reward['days'];
        $name = (string) $reward['name'];
        $image = '';
        $itemId = 0;
        if ($kind === 'vehicle') {
            $item = recharge_legend_pick_item($conn, 'ride');
            if ($item) {
                $image = $item['image'];
                $itemId = $item['id'];
            }
        } elseif ($kind === 'headwear') {
            $item = recharge_legend_pick_item($conn, 'headwear');
            if ($item) {
                $image = $item['image'];
                $itemId = $item['id'];
            }
        }
        return [
            'kind' => $kind,
            'name' => $name,
            'days' => $days,
            'label' => $name . ' *' . $days . ' Days',
            'image' => $image,
            'item_id' => $itemId,
        ];
    }
}

if (!function_exists('recharge_legend_grant_nobility')) {
    function recharge_legend_grant_nobility(mysqli $conn, int $userId, int $days): array
    {
        $days = max(1, $days);
        $find = $conn->prepare('
            SELECT id, vip_level, expires_at
            FROM user_vips
            WHERE user_id = ? AND is_active = 1 AND expires_at > NOW()
            ORDER BY expires_at DESC
            LIMIT 1
        ');
        if (!$find) {
            throw new RuntimeException('Nobility lookup failed');
        }
        $find->bind_param('i', $userId);
        $find->execute();
        $row = $find->get_result()->fetch_assoc();
        $find->close();

        if ($row) {
            $base = max(time(), strtotime((string) $row['expires_at']) ?: time());
            $expires = date('Y-m-d H:i:s', $base + ($days * 86400));
            $id = (int) $row['id'];
            $note = 'recharge_legend';
            $upd = $conn->prepare('UPDATE user_vips SET expires_at = ?, grant_note = ? WHERE id = ?');
            if (!$upd) {
                throw new RuntimeException('Nobility extend failed');
            }
            $upd->bind_param('ssi', $expires, $note, $id);
            if (!$upd->execute()) {
                $err = $upd->error;
                $upd->close();
                throw new RuntimeException($err ?: 'Nobility extend failed');
            }
            $upd->close();
            return ['vip_level' => (int) $row['vip_level'], 'expires_at' => $expires, 'days' => $days];
        }

        $expires = date('Y-m-d H:i:s', time() + ($days * 86400));
        $level = 1;
        $note = 'recharge_legend';
        @$conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . $userId . ' AND is_active = 1');
        $ins = $conn->prepare('
            INSERT INTO user_vips (user_id, vip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note)
            VALUES (?, ?, NOW(), ?, 1, 0, ?)
        ');
        if (!$ins) {
            throw new RuntimeException('Nobility grant failed');
        }
        $ins->bind_param('iiss', $userId, $level, $expires, $note);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException($err ?: 'Nobility grant failed');
        }
        $ins->close();
        @$conn->query('UPDATE users SET vip_level = 1 WHERE id = ' . $userId . ' AND (vip_level IS NULL OR vip_level < 1)');
        return ['vip_level' => $level, 'expires_at' => $expires, 'days' => $days];
    }
}

if (!function_exists('recharge_legend_grant_item')) {
    function recharge_legend_grant_item(mysqli $conn, int $userId, int $itemId, int $days): array
    {
        $days = max(1, $days);
        $itemStmt = $conn->prepare('SELECT id, category FROM mall_items WHERE id = ? LIMIT 1');
        if (!$itemStmt) {
            throw new RuntimeException('Mall item lookup failed');
        }
        $itemStmt->bind_param('i', $itemId);
        $itemStmt->execute();
        $item = $itemStmt->get_result()->fetch_assoc();
        $itemStmt->close();
        if (!$item) {
            throw new RuntimeException('Mall item missing');
        }
        $category = (string) ($item['category'] ?? 'general');

        $find = $conn->prepare('
            SELECT id, expires_at, purchased_days
            FROM backpack
            WHERE user_id = ? AND item_id = ? AND expires_at > NOW()
            ORDER BY expires_at DESC
            LIMIT 1
        ');
        if ($find) {
            $find->bind_param('ii', $userId, $itemId);
            $find->execute();
            $existing = $find->get_result()->fetch_assoc();
            $find->close();
            if ($existing) {
                $base = max(time(), strtotime((string) $existing['expires_at']) ?: time());
                $expires = date('Y-m-d H:i:s', $base + ($days * 86400));
                $totalDays = (string) ((int) $existing['purchased_days'] + $days);
                $backpackId = (int) $existing['id'];
                $upd = $conn->prepare('UPDATE backpack SET expires_at = ?, purchased_days = ? WHERE id = ?');
                if (!$upd) {
                    throw new RuntimeException('Backpack extend failed');
                }
                $upd->bind_param('ssi', $expires, $totalDays, $backpackId);
                if (!$upd->execute()) {
                    $err = $upd->error;
                    $upd->close();
                    throw new RuntimeException($err ?: 'Backpack extend failed');
                }
                $upd->close();
                return ['backpack_id' => $backpackId, 'item_id' => $itemId, 'expires_at' => $expires, 'days' => $days];
            }
        }

        $expires = date('Y-m-d H:i:s', time() + ($days * 86400));
        $dayStr = (string) $days;
        $ins = $conn->prepare('
            INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at)
            VALUES (?, ?, ?, ?, ?)
        ');
        if (!$ins) {
            throw new RuntimeException('Backpack insert failed');
        }
        $ins->bind_param('iisss', $userId, $itemId, $category, $dayStr, $expires);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException($err ?: 'Backpack insert failed');
        }
        $backpackId = (int) $ins->insert_id;
        $ins->close();

        if (is_file(__DIR__ . '/mall_history_helpers.php')) {
            require_once __DIR__ . '/mall_history_helpers.php';
            if (function_exists('mall_history_log')) {
                try {
                    mall_history_log($conn, [
                        'source_type' => 'admin_send',
                        'user_id' => $userId,
                        'item_id' => $itemId,
                        'backpack_id' => $backpackId,
                        'sent_by_admin_id' => 0,
                        'days' => $days,
                        'expires_at' => $expires,
                    ]);
                } catch (Throwable $e) {
                    error_log('recharge_legend mall history: ' . $e->getMessage());
                }
            }
        }

        return ['backpack_id' => $backpackId, 'item_id' => $itemId, 'expires_at' => $expires, 'days' => $days];
    }
}

if (!function_exists('recharge_legend_claimed_map')) {
    function recharge_legend_claimed_map(mysqli $conn, int $userId, string $dailyKey, string $weeklyKey): array
    {
        $map = ['daily' => [], 'weekly' => []];
        $stmt = $conn->prepare('
            SELECT period_type, tier_coins
            FROM recharge_legend_claims
            WHERE user_id = ?
              AND ((period_type = "daily" AND period_key = ?) OR (period_type = "weekly" AND period_key = ?))
        ');
        if (!$stmt) {
            return $map;
        }
        $stmt->bind_param('iss', $userId, $dailyKey, $weeklyKey);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $type = (string) $row['period_type'];
            if (!isset($map[$type])) {
                $map[$type] = [];
            }
            $map[$type][(string) $row['tier_coins']] = true;
        }
        $stmt->close();
        return $map;
    }
}

if (!function_exists('recharge_legend_sync_user')) {
    /**
     * Grant every reached tier that has not been claimed in the current period.
     *
     * @return array<int, array<string, mixed>>
     */
    function recharge_legend_sync_user(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        recharge_legend_ensure_schema($conn);
        $daily = recharge_legend_period($conn, 'daily');
        $weekly = recharge_legend_period($conn, 'weekly');
        $sums = [
            'daily' => recharge_legend_sum($conn, $userId, $daily['start'], $daily['end']),
            'weekly' => recharge_legend_sum($conn, $userId, $weekly['start'], $weekly['end']),
        ];
        $periods = ['daily' => $daily, 'weekly' => $weekly];
        $claimed = recharge_legend_claimed_map($conn, $userId, $daily['key'], $weekly['key']);
        $granted = [];

        foreach (recharge_legend_tiers() as $type => $tiers) {
            foreach ($tiers as $tier) {
                $coins = (int) $tier['coins'];
                if ($sums[$type] < $coins) {
                    continue;
                }
                if (!empty($claimed[$type][(string) $coins])) {
                    continue;
                }

                $views = [];
                foreach ($tier['rewards'] as $reward) {
                    $view = recharge_legend_reward_view($conn, $reward);
                    if (($view['kind'] === 'vehicle' || $view['kind'] === 'headwear') && (int) $view['item_id'] <= 0) {
                        $views = [];
                        break;
                    }
                    $views[] = $view;
                }
                if ($views === []) {
                    continue;
                }

                $conn->begin_transaction();
                try {
                    $json = json_encode($views, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $periodKey = $periods[$type]['key'];
                    $ins = $conn->prepare('
                        INSERT INTO recharge_legend_claims (user_id, period_type, period_key, tier_coins, rewards_json)
                        VALUES (?, ?, ?, ?, ?)
                    ');
                    if (!$ins) {
                        throw new RuntimeException('Claim insert failed');
                    }
                    $ins->bind_param('issis', $userId, $type, $periodKey, $coins, $json);
                    if (!$ins->execute()) {
                        $dup = ((int) $conn->errno === 1062);
                        $ins->close();
                        if ($dup) {
                            $conn->rollback();
                            continue;
                        }
                        throw new RuntimeException('Claim insert failed');
                    }
                    $ins->close();

                    foreach ($views as $view) {
                        if ($view['kind'] === 'nobility') {
                            recharge_legend_grant_nobility($conn, $userId, (int) $view['days']);
                        } else {
                            recharge_legend_grant_item($conn, $userId, (int) $view['item_id'], (int) $view['days']);
                        }
                    }
                    $conn->commit();
                    $granted[] = [
                        'period' => $type,
                        'coins' => $coins,
                        'label' => number_format($coins),
                        'rewards' => $views,
                    ];
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('recharge_legend grant: ' . $e->getMessage());
                }
            }
        }

        return $granted;
    }
}

if (!function_exists('recharge_legend_status')) {
    function recharge_legend_status(mysqli $conn, int $userId): array
    {
        recharge_legend_ensure_schema($conn);
        $justGranted = $userId > 0 ? recharge_legend_sync_user($conn, $userId) : [];
        $daily = recharge_legend_period($conn, 'daily');
        $weekly = recharge_legend_period($conn, 'weekly');
        $sums = [
            'daily' => $userId > 0 ? recharge_legend_sum($conn, $userId, $daily['start'], $daily['end']) : 0,
            'weekly' => $userId > 0 ? recharge_legend_sum($conn, $userId, $weekly['start'], $weekly['end']) : 0,
        ];
        $claimed = $userId > 0
            ? recharge_legend_claimed_map($conn, $userId, $daily['key'], $weekly['key'])
            : ['daily' => [], 'weekly' => []];

        $blocks = [];
        foreach (['daily' => $daily, 'weekly' => $weekly] as $type => $period) {
            $tiers = [];
            foreach (recharge_legend_tiers()[$type] as $tier) {
                $coins = (int) $tier['coins'];
                $rewards = [];
                $ready = true;
                foreach ($tier['rewards'] as $reward) {
                    $view = recharge_legend_reward_view($conn, $reward);
                    if (($view['kind'] === 'vehicle' || $view['kind'] === 'headwear') && (int) $view['item_id'] <= 0) {
                        $ready = false;
                    }
                    unset($view['item_id']);
                    $rewards[] = $view;
                }
                $reached = $sums[$type] >= $coins;
                $isClaimed = !empty($claimed[$type][(string) $coins]);
                $tiers[] = [
                    'coins' => $coins,
                    'target_label' => number_format($coins),
                    'recharged' => $sums[$type],
                    'reached' => $reached,
                    'claimed' => $isClaimed,
                    'ready' => $ready,
                    'rewards' => $rewards,
                ];
            }
            $blocks[$type] = [
                'recharged' => $sums[$type],
                'period_key' => $period['key'],
                'resets_at' => $period['resets_at'],
                'tiers' => $tiers,
            ];
        }

        return [
            'daily' => $blocks['daily'],
            'weekly' => $blocks['weekly'],
            'just_granted' => $justGranted,
        ];
    }
}

if (!function_exists('recharge_legend_ensure_banner')) {
    function recharge_legend_ensure_banner(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $file = __DIR__ . '/admin/src/assets/banners/recharge_legend_banner.png';
        if (!is_file($file)) {
            return;
        }
        $check = $conn->query("SELECT id FROM banners WHERE redirect_url LIKE '%recharge_legend.php%' LIMIT 1");
        if ($check === false) {
            return;
        }
        if ($check->num_rows > 0) {
            return;
        }

        if (!function_exists('banner_app_base_url')) {
            require_once __DIR__ . '/banner_redirect_helper.php';
        }
        $base = rtrim(banner_app_base_url(), '/');
        $image = $base . '/admin/src/assets/banners/recharge_legend_banner.png';
        $redirect = $base . '/recharge_legend.php';
        $country = 'Global';
        $stmt = $conn->prepare('INSERT INTO banners (country, image_path, redirect_url) VALUES (?, ?, ?)');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('sss', $country, $image, $redirect);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok && function_exists('banner_api_clear_cache')) {
            banner_api_clear_cache();
        }
    }
}
