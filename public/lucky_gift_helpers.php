<?php

/**
 * Lucky gift DB helpers — auto-create spins log table if missing.
 */

/**
 * Resolve mysqli from arg or $GLOBALS['conn'].
 */
if (!function_exists('lucky_gift_db')) {
    function lucky_gift_db(?mysqli $conn = null): ?mysqli
    {
        if ($conn instanceof mysqli) {
            return $conn;
        }
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            return $GLOBALS['conn'];
        }
        return null;
    }
}

/**
 * Lucky Gift kill switch (Admin → Feature Flags).
 * Default: disabled when setting is missing.
 * Does not affect lucky bag / normal gifts.
 */
if (!function_exists('lucky_gift_is_enabled')) {
    function lucky_gift_is_enabled(?mysqli $conn = null): bool
    {
        $db = lucky_gift_db($conn);
        if (!$db) {
            return false;
        }
        try {
            $row = @$db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'lucky_gift_enabled' LIMIT 1");
            if (!$row) {
                return false;
            }
            $val = $row->fetch_row();
            if ($val === null) {
                return false;
            }
            $raw = strtolower(trim((string) ($val[0] ?? '0')));
            return $raw === '1' || $raw === 'true' || $raw === 'yes' || $raw === 'on';
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('lucky_gift_disabled_message')) {
    function lucky_gift_disabled_message(?mysqli $conn = null): string
    {
        $fallback = 'Lucky Gift is temporarily disabled.';
        $db = lucky_gift_db($conn);
        if (!$db) {
            return $fallback;
        }
        try {
            $row = @$db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'lucky_gift_disabled_message' LIMIT 1");
            if (!$row) {
                return $fallback;
            }
            $val = $row->fetch_row();
            $msg = trim((string) ($val[0] ?? ''));
            return $msg !== '' ? $msg : $fallback;
        } catch (Throwable $e) {
            return $fallback;
        }
    }
}

if (!function_exists('ensure_lucky_gift_spins_table')) {
    function ensure_lucky_gift_spins_table(mysqli $conn): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS `lucky_gift_spins` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `sender_id` INT NOT NULL,
            `receiver_id` INT NOT NULL,
            `gift_price` DECIMAL(10,2) NOT NULL,
            `multiplier` INT NOT NULL,
            `win_coins` DECIMAL(10,2) NOT NULL,
            `mode` ENUM('boost', 'normal') DEFAULT 'normal',
            `limit_capped` TINYINT(1) DEFAULT 0,
            `spin_date` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_sender_id` (`sender_id`),
            KEY `idx_receiver_id` (`receiver_id`),
            KEY `idx_spin_date` (`spin_date`),
            KEY `idx_sender_date` (`sender_id`, `spin_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sql);
    }
}

if (!function_exists('ensure_lucky_gift_share_ledger_table')) {
    function ensure_lucky_gift_share_ledger_table(mysqli $conn): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS `lucky_gift_share_ledger` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `spin_id` INT NOT NULL DEFAULT 0,
            `sender_id` INT NOT NULL,
            `receiver_id` INT NOT NULL,
            `hit_index` INT NOT NULL DEFAULT 1,
            `hit_value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `receiver_share` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `company_share` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `room_id` INT NOT NULL DEFAULT 0,
            `gift_id` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_spin_id` (`spin_id`),
            KEY `idx_sender_id` (`sender_id`),
            KEY `idx_receiver_id` (`receiver_id`),
            KEY `idx_room_id` (`room_id`),
            KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sql);
    }
}

if (!function_exists('lucky_gift_fetch_gift_meta')) {
    /**
     * Load gift row without assuming gifts.gift_animation exists.
     * Animation is filled from gift_svg / gift_file / gift_video when needed.
     *
     * @return array<string,mixed>
     */
    function lucky_gift_fetch_gift_meta(mysqli $conn, int $giftId): array
    {
        if ($giftId <= 0) {
            return [];
        }
        try {
            $stmt = $conn->prepare('SELECT * FROM gifts WHERE id = ? LIMIT 1');
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('i', $giftId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) {
                return [];
            }
            $anim = '';
            foreach (['gift_animation', 'gift_svg', 'animation_file', 'gift_file', 'gift_video'] as $key) {
                $val = trim((string) ($row[$key] ?? ''));
                if ($val !== '') {
                    $anim = $val;
                    break;
                }
            }
            $row['gift_animation'] = $anim;
            $row['animation_file'] = $anim;
            return $row;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('lucky_gift_resolve_server_price')) {
    /**
     * Never trust client gift_price when gift_id is sent — load from DB.
     *
     * @return array{ok:bool,message?:string,code?:string,gift_price?:float,gift?:array}
     */
    function lucky_gift_resolve_server_price(mysqli $conn, int $giftId, float $clientPrice): array
    {
        if ($giftId <= 0) {
            if ($clientPrice <= 0) {
                return ['ok' => false, 'message' => 'gift_id or valid gift_price is required', 'code' => 'invalid_gift_price'];
            }
            return ['ok' => true, 'gift_price' => $clientPrice, 'gift' => []];
        }

        $gift = lucky_gift_fetch_gift_meta($conn, $giftId);
        if ($gift === []) {
            return ['ok' => false, 'message' => 'Gift not found', 'code' => 'gift_not_found'];
        }
        if (strtolower((string) ($gift['category'] ?? '')) !== 'lucky') {
            return ['ok' => false, 'message' => 'Gift is not a lucky gift', 'code' => 'not_lucky_gift'];
        }
        if ((int) ($gift['is_active'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'Gift is inactive', 'code' => 'gift_inactive'];
        }

        $serverPrice = round((float) ($gift['gift_price'] ?? 0), 2);
        if ($serverPrice <= 0) {
            return ['ok' => false, 'message' => 'Invalid gift price on server', 'code' => 'invalid_gift_price'];
        }

        return ['ok' => true, 'gift_price' => $serverPrice, 'gift' => $gift];
    }
}

if (!function_exists('ensure_lucky_gift_dynamic_tables')) {
    /**
     * Auto-create dynamic tables for lucky gift burst queue, batches, and sender streak history.
     */
    function ensure_lucky_gift_dynamic_tables(mysqli $conn): void
    {
        ensure_lucky_gift_spins_table($conn);
        ensure_lucky_gift_share_ledger_table($conn);

        $sqlHistory = "CREATE TABLE IF NOT EXISTS `lucky_gift_sender_history` (
            `id` BIGINT NOT NULL AUTO_INCREMENT,
            `sender_id` INT NOT NULL,
            `is_win` TINYINT NOT NULL DEFAULT 0,
            `win_coins` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
            `multiplier` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_sender_history` (`sender_id`, `id` DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sqlHistory);

        $sqlQueue = "CREATE TABLE IF NOT EXISTS `lucky_gift_burst_queue` (
            `id` BIGINT NOT NULL AUTO_INCREMENT,
            `sender_id` INT NOT NULL,
            `receiver_id` INT NOT NULL,
            `room_id` VARCHAR(64) NOT NULL,
            `gift_id` INT NOT NULL,
            `created_at_ts` DOUBLE NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_sender_lookup` (`sender_id`, `room_id`, `gift_id`, `created_at_ts`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sqlQueue);

        $sqlBatches = "CREATE TABLE IF NOT EXISTS `lucky_gift_send_batches` (
            `id` BIGINT NOT NULL AUTO_INCREMENT,
            `batch_key` VARCHAR(64) NOT NULL,
            `sender_id` INT NOT NULL,
            `room_id` VARCHAR(64) NOT NULL,
            `gift_id` INT NOT NULL,
            `mode` VARCHAR(16) NOT NULL DEFAULT 'normal',
            `recipient_count` INT NOT NULL DEFAULT 1,
            `receiver_ids` TEXT NOT NULL,
            `is_win` TINYINT NOT NULL DEFAULT 0,
            `multiplier` INT NOT NULL DEFAULT 0,
            `win_coins` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
            `type_key` VARCHAR(32) NOT NULL DEFAULT '',
            `winning_receiver_id` INT NOT NULL DEFAULT 0,
            `created_at_ts` DOUBLE NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_batch_key` (`batch_key`),
            KEY `idx_sender_time` (`sender_id`, `room_id`, `gift_id`, `created_at_ts`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sqlBatches);
    }
}

if (!function_exists('lucky_gift_default_config')) {
    /**
     * Complete admin-configurable defaults adhering strictly to:
     * - Recipient-count thresholds & probabilities
     * - Sender win/loss streak prevention
     * - 4 winning types (50+, 1000+, 2000+, 5000+)
     * - Multipliers 5 and 100 excluded from banner types (app suppresses notices on 5/100)
     */
    function lucky_gift_default_config(): array
    {
        return [
            'streak' => [
                'history_length' => 10,       // How many recent results to remember per sender
                'max_consecutive_wins' => 2,   // Maximum consecutive wins allowed before forced loss
                'max_consecutive_losses' => 2, // Maximum consecutive losses allowed before forced win
            ],
            'batch_window_ms' => 200,          // Window (ms) to detect concurrent receiver calls as 1 send
            'thresholds' => [
                [
                    'min_recipients' => 1,
                    'max_recipients' => 1,
                    'win_prob' => 25.0,        // 1 recipient: lowest win probability (~25%)
                    'weights' => [
                        'type_50' => 92,       // Wins usually stay in 50+
                        'type_1000' => 6,
                        'type_2000' => 2,
                        'type_5000' => 0,
                    ],
                ],
                [
                    'min_recipients' => 2,
                    'max_recipients' => 3,
                    'win_prob' => 45.0,
                    'weights' => [
                        'type_50' => 65,
                        'type_1000' => 22,
                        'type_2000' => 10,
                        'type_5000' => 3,
                    ],
                ],
                [
                    'min_recipients' => 4,
                    'max_recipients' => 6,
                    'win_prob' => 60.0,
                    'weights' => [
                        'type_50' => 40,
                        'type_1000' => 35,
                        'type_2000' => 17,
                        'type_5000' => 8,
                    ],
                ],
                [
                    'min_recipients' => 7,
                    'max_recipients' => 10,
                    'win_prob' => 75.0,        // High win probability for 7–10 recipients
                    'weights' => [
                        'type_50' => 15,
                        'type_1000' => 35,
                        'type_2000' => 30,
                        'type_5000' => 20,
                    ],
                ],
                [
                    'min_recipients' => 11,
                    'max_recipients' => 999,
                    'win_prob' => 85.0,
                    'weights' => [
                        'type_50' => 5,
                        'type_1000' => 25,
                        'type_2000' => 35,
                        'type_5000' => 35,
                    ],
                ],
            ],
            'types' => [
                'type_50' => [
                    'name' => '50+',
                    'label' => '50–999 (banner: bg_lucky_notice_50)',
                    'min_win_coins' => 50,
                    'max_win_coins' => 999,
                    'default_win_coins' => 200,
                    'default_multiplier' => 10,
                    'eligible_multipliers' => [2, 10, 20, 50],
                    'banner' => 'bg_lucky_notice_50',
                    'base_weight' => 50,
                ],
                'type_1000' => [
                    'name' => '1000+',
                    'label' => '1,000–1,999 (banner: bg_lucky_notice_1000)',
                    'min_win_coins' => 1000,
                    'max_win_coins' => 1999,
                    'default_win_coins' => 1250,
                    'default_multiplier' => 250,
                    'eligible_multipliers' => [250],
                    'banner' => 'bg_lucky_notice_1000',
                    'base_weight' => 25,
                ],
                'type_2000' => [
                    'name' => '2000+',
                    'label' => '2,000–4,999 (banner: bg_lucky_notice_2000)',
                    'min_win_coins' => 2000,
                    'max_win_coins' => 4999,
                    'default_win_coins' => 2500,
                    'default_multiplier' => 500,
                    'eligible_multipliers' => [500],
                    'banner' => 'bg_lucky_notice_2000',
                    'base_weight' => 15,
                ],
                'type_5000' => [
                    'name' => '5000+',
                    'label' => '5,000+ (banner: bg_lucky_notice_5000)',
                    'min_win_coins' => 5000,
                    'max_win_coins' => 10000,
                    'default_win_coins' => 5000,
                    'default_multiplier' => 1000,
                    'eligible_multipliers' => [1000, 2500, 5000],
                    'banner' => 'bg_lucky_notice_5000',
                    'base_weight' => 10,
                ],
            ],
        ];
    }
}

if (!function_exists('lucky_gift_get_dynamic_config')) {
    /**
     * Load admin config from app_settings with fallback to defaults.
     */
    function lucky_gift_get_dynamic_config(?mysqli $conn = null): array
    {
        $defaults = lucky_gift_default_config();
        $db = lucky_gift_db($conn);
        if (!$db) {
            return $defaults;
        }

        try {
            $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'lucky_gift_dynamic_config' LIMIT 1");
            if (!$stmt) {
                return $defaults;
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();

            if (!$row || empty($row['setting_value'])) {
                return $defaults;
            }

            $saved = json_decode((string) $row['setting_value'], true);
            if (!is_array($saved)) {
                return $defaults;
            }

            // Merge streak
            if (isset($saved['streak']) && is_array($saved['streak'])) {
                $defaults['streak']['history_length'] = max(1, (int) ($saved['streak']['history_length'] ?? $defaults['streak']['history_length']));
                $defaults['streak']['max_consecutive_wins'] = max(1, (int) ($saved['streak']['max_consecutive_wins'] ?? $defaults['streak']['max_consecutive_wins']));
                $defaults['streak']['max_consecutive_losses'] = max(1, (int) ($saved['streak']['max_consecutive_losses'] ?? $defaults['streak']['max_consecutive_losses']));
            }

            // Merge batch window
            if (isset($saved['batch_window_ms'])) {
                $defaults['batch_window_ms'] = max(50, min(1000, (int) $saved['batch_window_ms']));
            }

            // Merge thresholds
            if (!empty($saved['thresholds']) && is_array($saved['thresholds'])) {
                $validThresh = [];
                foreach ($saved['thresholds'] as $th) {
                    if (!is_array($th)) {
                        continue;
                    }
                    $minR = max(1, (int) ($th['min_recipients'] ?? 1));
                    $maxR = max($minR, (int) ($th['max_recipients'] ?? $minR));
                    $prob = max(0.0, min(100.0, (float) ($th['win_prob'] ?? 50.0)));
                    $weights = is_array($th['weights'] ?? null) ? $th['weights'] : [];
                    $validThresh[] = [
                        'min_recipients' => $minR,
                        'max_recipients' => $maxR,
                        'win_prob' => $prob,
                        'weights' => [
                            'type_50' => max(0, (int) ($weights['type_50'] ?? 25)),
                            'type_1000' => max(0, (int) ($weights['type_1000'] ?? 25)),
                            'type_2000' => max(0, (int) ($weights['type_2000'] ?? 25)),
                            'type_5000' => max(0, (int) ($weights['type_5000'] ?? 25)),
                        ],
                    ];
                }
                if ($validThresh !== []) {
                    usort($validThresh, static function ($a, $b) {
                        return $a['min_recipients'] <=> $b['min_recipients'];
                    });
                    $defaults['thresholds'] = $validThresh;
                }
            }

            // Merge types
            if (!empty($saved['types']) && is_array($saved['types'])) {
                foreach (['type_50', 'type_1000', 'type_2000', 'type_5000'] as $k) {
                    if (isset($saved['types'][$k]) && is_array($saved['types'][$k])) {
                        $st = $saved['types'][$k];
                        if (isset($st['min_win_coins'])) $defaults['types'][$k]['min_win_coins'] = max(1, (int) $st['min_win_coins']);
                        if (isset($st['max_win_coins'])) $defaults['types'][$k]['max_win_coins'] = max($defaults['types'][$k]['min_win_coins'], (int) $st['max_win_coins']);
                        if (isset($st['default_win_coins'])) $defaults['types'][$k]['default_win_coins'] = max(1, (int) $st['default_win_coins']);
                        if (isset($st['default_multiplier'])) $defaults['types'][$k]['default_multiplier'] = max(1, (int) $st['default_multiplier']);
                        if (isset($st['base_weight'])) $defaults['types'][$k]['base_weight'] = max(0, (int) $st['base_weight']);
                    }
                }
            }

            return $defaults;
        } catch (Throwable $e) {
            return $defaults;
        }
    }
}

if (!function_exists('lucky_gift_save_dynamic_config')) {
    /**
     * Persist dynamic settings into app_settings table.
     */
    function lucky_gift_save_dynamic_config(mysqli $conn, array $config): bool
    {
        $json = json_encode($config, JSON_UNESCAPED_UNICODE);
        if (!$json) {
            return false;
        }
        $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('lucky_gift_dynamic_config', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $json, $json);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool) $ok;
    }
}

if (!function_exists('lucky_gift_get_sender_history')) {
    /**
     * Retrieve last N win/loss results for a sender (newest first).
     * Returns array of 1s (win) and 0s (loss).
     *
     * @return array<int,int>
     */
    function lucky_gift_get_sender_history(mysqli $conn, int $senderId, int $limit = 10): array
    {
        if ($senderId <= 0) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $history = [];
        try {
            $stmt = $conn->prepare("SELECT is_win FROM lucky_gift_sender_history WHERE sender_id = ? ORDER BY id DESC LIMIT ?");
            if ($stmt) {
                $stmt->bind_param('ii', $senderId, $limit);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $history[] = (int) $row['is_win'];
                }
                $stmt->close();
            }
        } catch (Throwable $e) {
            // return empty
        }
        return $history;
    }
}

if (!function_exists('lucky_gift_record_sender_history')) {
    /**
     * Record win/loss result for a sender and prune old records.
     */
    function lucky_gift_record_sender_history(mysqli $conn, int $senderId, int $isWin, float $winCoins, int $multiplier): void
    {
        if ($senderId <= 0) {
            return;
        }
        $isWinVal = $isWin > 0 ? 1 : 0;
        $winCoinsVal = round(max(0.0, $winCoins), 2);
        $multVal = max(0, $multiplier);

        try {
            $stmt = $conn->prepare("INSERT INTO lucky_gift_sender_history (sender_id, is_win, win_coins, multiplier, created_at) VALUES (?, ?, ?, ?, NOW())");
            if ($stmt) {
                $stmt->bind_param('iidi', $senderId, $isWinVal, $winCoinsVal, $multVal);
                $stmt->execute();
                $stmt->close();
            }

            // Prune excess rows for this sender (keep at most 30)
            @$conn->query("DELETE FROM lucky_gift_sender_history WHERE sender_id = {$senderId} AND id NOT IN (SELECT id FROM (SELECT id FROM lucky_gift_sender_history WHERE sender_id = {$senderId} ORDER BY id DESC LIMIT 30) AS tmp)");
        } catch (Throwable $e) {
            // never break spin on history log
        }
    }
}

if (!function_exists('lucky_gift_calculate_streak')) {
    /**
     * Compute current consecutive wins or losses from history (ordered newest first).
     *
     * @param array<int,int> $history
     * @return array{consecutive_wins:int,consecutive_losses:int}
     */
    function lucky_gift_calculate_streak(array $history): array
    {
        if (empty($history)) {
            return ['consecutive_wins' => 0, 'consecutive_losses' => 0];
        }

        $wins = 0;
        $losses = 0;
        $first = $history[0];

        if ($first === 1) {
            foreach ($history as $res) {
                if ($res === 1) {
                    $wins++;
                } else {
                    break;
                }
            }
        } else {
            foreach ($history as $res) {
                if ($res === 0) {
                    $losses++;
                } else {
                    break;
                }
            }
        }

        return ['consecutive_wins' => $wins, 'consecutive_losses' => $losses];
    }
}

if (!function_exists('lucky_gift_find_threshold_for_count')) {
    /**
     * Find matching threshold row for the recipient count.
     */
    function lucky_gift_find_threshold_for_count(int $recipientCount, array $thresholds): array
    {
        $recipientCount = max(1, $recipientCount);
        $last = null;
        foreach ($thresholds as $th) {
            $last = $th;
            if ($recipientCount >= (int) $th['min_recipients'] && $recipientCount <= (int) $th['max_recipients']) {
                return $th;
            }
        }
        return $last ?? [
            'min_recipients' => 1,
            'max_recipients' => 1,
            'win_prob' => 25.0,
            'weights' => ['type_50' => 90, 'type_1000' => 8, 'type_2000' => 2, 'type_5000' => 0],
        ];
    }
}

if (!function_exists('lucky_gift_pick_winning_type')) {
    /**
     * Weighted random selection across the 4 types.
     */
    function lucky_gift_pick_winning_type(array $weights): string
    {
        $types = ['type_50', 'type_1000', 'type_2000', 'type_5000'];
        $totalWeight = 0;
        foreach ($types as $t) {
            $totalWeight += max(0, (int) ($weights[$t] ?? 0));
        }

        if ($totalWeight <= 0) {
            return 'type_50';
        }

        $rand = mt_rand(1, $totalWeight);
        $curr = 0;
        foreach ($types as $t) {
            $curr += max(0, (int) ($weights[$t] ?? 0));
            if ($rand <= $curr) {
                return $t;
            }
        }

        return 'type_50';
    }
}

if (!function_exists('lucky_gift_determine_prize')) {
    /**
     * Determine win_coins and multiplier landing strictly within the chosen type's range.
     * Note: Multipliers 5 and 100 hide global notices in app, so they are avoided for banner types.
     *
     * @return array{win_coins:float,multiplier:int,type_key:string}
     */
    function lucky_gift_determine_prize(string $typeKey, float $stake, array $typesConfig): array
    {
        $stake = max(1.0, (float) $stake);
        $type = $typesConfig[$typeKey] ?? $typesConfig['type_50'];

        $minCoins = (float) ($type['min_win_coins'] ?? 50);
        $maxCoins = (float) ($type['max_win_coins'] ?? 999);
        $defaultCoins = (float) ($type['default_win_coins'] ?? 200);
        $defaultMult = (int) ($type['default_multiplier'] ?? 10);
        $eligibleMults = (array) ($type['eligible_multipliers'] ?? []);

        // Filter eligible multipliers whose product with $stake falls into [minCoins, maxCoins]
        // and is neither 5 nor 100 (which hide global notices in app).
        $matchingMults = [];
        foreach ($eligibleMults as $m) {
            $m = (int) $m;
            if ($m === 5 || $m === 100 || $m <= 0) {
                continue;
            }
            $testWin = round($stake * $m, 2);
            if ($testWin >= $minCoins && $testWin <= $maxCoins) {
                $matchingMults[] = $m;
            }
        }

        if (!empty($matchingMults)) {
            $chosenMult = $matchingMults[array_rand($matchingMults)];
            $winCoins = round($stake * $chosenMult, 2);
            return [
                'win_coins' => (float) $winCoins,
                'multiplier' => (int) $chosenMult,
                'type_key' => $typeKey,
            ];
        }

        // If no multiplier * stake lands precisely in [minCoins, maxCoins],
        // keep the multiplier value you already return (from eligible multipliers or default_multiplier),
        // and set win_coins so the result lands in the chosen type.
        $chosenMult = $defaultMult;
        if (!empty($eligibleMults)) {
            $safeEligible = array_values(array_filter($eligibleMults, static function ($m) {
                return (int) $m !== 5 && (int) $m !== 100 && (int) $m > 0;
            }));
            if (!empty($safeEligible)) {
                $chosenMult = (int) $safeEligible[array_rand($safeEligible)];
            }
        }

        // Set win_coins strictly within [minCoins, maxCoins]
        $winCoins = $defaultCoins;
        if ($winCoins < $minCoins || $winCoins > $maxCoins) {
            $winCoins = mt_rand((int) $minCoins, (int) min($maxCoins, max($minCoins + 10, $minCoins * 1.5)));
        }

        return [
            'win_coins' => (float) round($winCoins, 2),
            'multiplier' => (int) $chosenMult,
            'type_key' => $typeKey,
        ];
    }
}

if (!function_exists('lucky_gift_evaluate_dynamic_spin')) {
    /**
     * Master winning evaluation:
     * 1. Check sender's streak history (enforces max_consecutive_wins & max_consecutive_losses).
     * 2. If not streak-forced, look up recipient count threshold for win probability.
     * 3. Decide win or loss first.
     * 4. If win: choose one of the 4 winning types weighted according to recipient count,
     *    and calculate win_coins and multiplier landing strictly in that type.
     *
     * @return array{is_win:int,multiplier:int,win_coins:float,type_key:string,forced_streak:?string}
     */
    function lucky_gift_evaluate_dynamic_spin(
        mysqli $conn,
        int $senderId,
        int $recipientCount,
        float $stake,
        string $mode,
        array $config
    ): array {
        $history = lucky_gift_get_sender_history($conn, $senderId, (int) ($config['streak']['history_length'] ?? 10));
        $streaks = lucky_gift_calculate_streak($history);

        $maxWins = max(1, (int) ($config['streak']['max_consecutive_wins'] ?? 2));
        $maxLosses = max(1, (int) ($config['streak']['max_consecutive_losses'] ?? 2));

        $forcedStreak = null;
        $isWin = 0;

        // Streak check
        if ($streaks['consecutive_wins'] >= $maxWins) {
            // Cannot win again! Forced loss.
            $isWin = 0;
            $forcedStreak = 'forced_loss';
        } elseif ($streaks['consecutive_losses'] >= $maxLosses) {
            // Cannot lose again! Forced win.
            $isWin = 1;
            $forcedStreak = 'forced_win';
        } else {
            // Normal probability roll based on recipient count
            $threshold = lucky_gift_find_threshold_for_count($recipientCount, $config['thresholds'] ?? []);
            $prob = (float) ($threshold['win_prob'] ?? 25.0);

            if (strtolower($mode) === 'boost') {
                $prob = max(90.0, $prob);
            }

            $roll = mt_rand(1, 10000) / 100.0;
            $isWin = ($roll <= $prob) ? 1 : 0;
        }

        if ($isWin === 1) {
            $threshold = lucky_gift_find_threshold_for_count($recipientCount, $config['thresholds'] ?? []);
            $typeWeights = $threshold['weights'] ?? [
                'type_50' => 90,
                'type_1000' => 8,
                'type_2000' => 2,
                'type_5000' => 0,
            ];
            $typeKey = lucky_gift_pick_winning_type($typeWeights);
            $prize = lucky_gift_determine_prize($typeKey, $stake, $config['types'] ?? []);

            return [
                'is_win' => 1,
                'multiplier' => (int) $prize['multiplier'],
                'win_coins' => (float) $prize['win_coins'],
                'type_key' => (string) $prize['type_key'],
                'forced_streak' => $forcedStreak,
            ];
        }

        return [
            'is_win' => 0,
            'multiplier' => 0,
            'win_coins' => 0.0,
            'type_key' => '',
            'forced_streak' => $forcedStreak,
        ];
    }
}

if (!function_exists('lucky_gift_coordinate_send_batch')) {
    /**
     * Detects and groups multiple concurrent HTTP calls for the same send into a single batch.
     * Returns the batch decision and whether THIS call is designated to award the win.
     *
     * @return array{
     *   batch_id: int,
     *   recipient_count: int,
     *   is_win: int,
     *   multiplier: int,
     *   win_coins: float,
     *   type_key: string,
     *   is_call_winner: bool,
     *   winning_receiver_id: int
     * }
     */
    function lucky_gift_coordinate_send_batch(
        mysqli $conn,
        int $senderId,
        int $receiverId,
        string $roomId,
        int $giftId,
        float $stake,
        string $mode,
        array $config,
        array $clientReceiverIds = []
    ): array {
        ensure_lucky_gift_dynamic_tables($conn);

        $nowTs = microtime(true);
        $safeRoom = trim($roomId);
        $lockKey = "lg_batch_{$senderId}_{$giftId}_{$safeRoom}";

        // Step 1: Register this request in the burst queue
        try {
            $qStmt = $conn->prepare("INSERT INTO lucky_gift_burst_queue (sender_id, receiver_id, room_id, gift_id, created_at_ts) VALUES (?, ?, ?, ?, ?)");
            if ($qStmt) {
                $qStmt->bind_param('iisid', $senderId, $receiverId, $safeRoom, $giftId, $nowTs);
                $qStmt->execute();
                $qStmt->close();
            }
        } catch (Throwable $e) {
            // ignore queue insert error
        }

        // Step 2: Acquire a short MySQL mutex lock for this sender + room + gift
        $gotLock = false;
        try {
            $lockRes = $conn->query("SELECT GET_LOCK('{$lockKey}', 2) AS lk");
            if ($lockRes) {
                $row = $lockRes->fetch_assoc();
                $gotLock = ((int) ($row['lk'] ?? 0)) === 1;
            }
        } catch (Throwable $e) {
            $gotLock = false;
        }

        try {
            // Step 3: Check if a batch already exists within the last 1.5 seconds
            $checkCutoff = $nowTs - 1.5;
            $batchRow = null;
            $stmt = $conn->prepare("SELECT * FROM lucky_gift_send_batches WHERE sender_id = ? AND room_id = ? AND gift_id = ? AND created_at_ts >= ? ORDER BY id DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('isid', $senderId, $safeRoom, $giftId, $checkCutoff);
                $stmt->execute();
                $res = $stmt->get_result();
                $batchRow = $res->fetch_assoc();
                $stmt->close();
            }

            if ($batchRow) {
                // Existing batch found! This request is a FOLLOWER.
                $winReceiver = (int) ($batchRow['winning_receiver_id'] ?? 0);
                $isBatchWin = (int) ($batchRow['is_win'] ?? 0);
                $isCallWinner = ($isBatchWin === 1 && $winReceiver === $receiverId);

                return [
                    'batch_id' => (int) $batchRow['id'],
                    'recipient_count' => (int) $batchRow['recipient_count'],
                    'is_win' => $isCallWinner ? 1 : 0,
                    'multiplier' => $isCallWinner ? (int) $batchRow['multiplier'] : 0,
                    'win_coins' => $isCallWinner ? (float) $batchRow['win_coins'] : 0.0,
                    'type_key' => $isCallWinner ? (string) $batchRow['type_key'] : '',
                    'is_call_winner' => $isCallWinner,
                    'winning_receiver_id' => $winReceiver,
                ];
            }

            // Step 4: No existing batch -> this call is the BATCH LEADER!
            // Wait brief debounce window so all concurrent requests in the burst register.
            $debounceMs = max(50, min(500, (int) ($config['batch_window_ms'] ?? 200)));
            if (count($clientReceiverIds) <= 1) {
                usleep($debounceMs * 1000);
            }

            // Gather all distinct receivers from the burst queue within the window
            $queueCutoff = $nowTs - 0.25;
            $distinctReceivers = [$receiverId];
            try {
                $qStmt = $conn->prepare("SELECT DISTINCT receiver_id FROM lucky_gift_burst_queue WHERE sender_id = ? AND room_id = ? AND gift_id = ? AND created_at_ts >= ?");
                if ($qStmt) {
                    $qStmt->bind_param('isid', $senderId, $safeRoom, $giftId, $queueCutoff);
                    $qStmt->execute();
                    $res = $qStmt->get_result();
                    while ($rRow = $res->fetch_assoc()) {
                        $rid = (int) $rRow['receiver_id'];
                        if ($rid > 0 && !in_array($rid, $distinctReceivers, true)) {
                            $distinctReceivers[] = $rid;
                        }
                    }
                    $qStmt->close();
                }
            } catch (Throwable $e) {
                // fallback to client receiver ids
            }

            foreach ($clientReceiverIds as $crid) {
                $crid = (int) $crid;
                if ($crid > 0 && !in_array($crid, $distinctReceivers, true)) {
                    $distinctReceivers[] = $crid;
                }
            }

            $recipientCount = max(1, count($distinctReceivers));

            // Step 5: Evaluate dynamic spin for this send
            $spinResult = lucky_gift_evaluate_dynamic_spin($conn, $senderId, $recipientCount, $stake, $mode, $config);

            // Record result in sender history (exactly 1 result per send)
            lucky_gift_record_sender_history(
                $conn,
                $senderId,
                (int) $spinResult['is_win'],
                (float) $spinResult['win_coins'],
                (int) $spinResult['multiplier']
            );

            $winningReceiverId = ($spinResult['is_win'] === 1) ? $receiverId : 0;
            $recJson = json_encode($distinctReceivers);
            $batchKey = 'batch_' . round($nowTs, 3) . '_' . $senderId . '_' . mt_rand(100, 999);

            // Step 6: Persist batch record
            $batchId = 0;
            try {
                $insBatch = $conn->prepare("INSERT INTO lucky_gift_send_batches
                    (batch_key, sender_id, room_id, gift_id, mode, recipient_count, receiver_ids, is_win, multiplier, win_coins, type_key, winning_receiver_id, created_at_ts)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if ($insBatch) {
                    $isWinInt = (int) $spinResult['is_win'];
                    $multInt = (int) $spinResult['multiplier'];
                    $winCoinsVal = (float) $spinResult['win_coins'];
                    $tKey = (string) $spinResult['type_key'];
                    $insBatch->bind_param(
                        'sisssisiidsid',
                        $batchKey,
                        $senderId,
                        $safeRoom,
                        $giftId,
                        $mode,
                        $recipientCount,
                        $recJson,
                        $isWinInt,
                        $multInt,
                        $winCoinsVal,
                        $tKey,
                        $winningReceiverId,
                        $nowTs
                    );
                    $insBatch->execute();
                    $batchId = (int) $insBatch->insert_id;
                    $insBatch->close();
                }
            } catch (Throwable $e) {
                // ignore
            }

            // Prune queue rows older than 60 seconds
            try {
                $pruneTs = $nowTs - 60.0;
                $conn->query("DELETE FROM lucky_gift_burst_queue WHERE created_at_ts < {$pruneTs}");
            } catch (Throwable $e) {
                // ignore
            }

            return [
                'batch_id' => $batchId,
                'recipient_count' => $recipientCount,
                'is_win' => (int) $spinResult['is_win'],
                'multiplier' => (int) $spinResult['multiplier'],
                'win_coins' => (float) $spinResult['win_coins'],
                'type_key' => (string) $spinResult['type_key'],
                'is_call_winner' => ($spinResult['is_win'] === 1),
                'winning_receiver_id' => $winningReceiverId,
            ];
        } finally {
            if ($gotLock) {
                @$conn->query("SELECT RELEASE_LOCK('{$lockKey}')");
            }
        }
    }
}

