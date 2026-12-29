<?php
/**
 * Weekly Room Level System (levels 1-16) + Monday reward distribution.
 */

if (!function_exists('rwl_timezone')) {
    function rwl_timezone(): string
    {
        static $tz = null;
        if ($tz !== null) {
            return $tz;
        }
        $tz = 'Asia/Karachi';
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            $res = $GLOBALS['conn']->query("SELECT setting_value FROM app_settings WHERE setting_key = 'weekly_reset_timezone' LIMIT 1");
            if ($res && ($row = $res->fetch_assoc()) && trim((string) $row['setting_value']) !== '') {
                $tz = trim((string) $row['setting_value']);
            }
        }
        return $tz;
    }
}

if (!function_exists('rwl_country_to_timezone')) {
    function rwl_country_to_timezone(?string $country): string
    {
        $key = strtolower(trim((string) $country));
        $map = [
            'pakistan' => 'Asia/Karachi',
            'pk' => 'Asia/Karachi',
            'uae' => 'Asia/Dubai',
            'united arab emirates' => 'Asia/Dubai',
            'dubai' => 'Asia/Dubai',
            'saudi arabia' => 'Asia/Riyadh',
            'ksa' => 'Asia/Riyadh',
            'saudi' => 'Asia/Riyadh',
            'india' => 'Asia/Kolkata',
            'in' => 'Asia/Kolkata',
            'bangladesh' => 'Asia/Dhaka',
            'bd' => 'Asia/Dhaka',
            'egypt' => 'Africa/Cairo',
            'eg' => 'Africa/Cairo',
            'turkey' => 'Europe/Istanbul',
            'tr' => 'Europe/Istanbul',
            'qatar' => 'Asia/Qatar',
            'kuwait' => 'Asia/Kuwait',
            'bahrain' => 'Asia/Bahrain',
            'oman' => 'Asia/Muscat',
            'iraq' => 'Asia/Baghdad',
            'iran' => 'Asia/Tehran',
            'afghanistan' => 'Asia/Kabul',
            'uk' => 'Europe/London',
            'united kingdom' => 'Europe/London',
            'usa' => 'America/New_York',
            'united states' => 'America/New_York',
            'global' => rwl_timezone(),
        ];
        return $map[$key] ?? rwl_timezone();
    }
}

if (!function_exists('rwl_room_country')) {
    function rwl_room_country(mysqli $conn, int $roomId): string
    {
        if ($roomId <= 0) {
            return 'Global';
        }
        $stmt = $conn->prepare('
            SELECT COALESCE(NULLIF(TRIM(u.country), ""), "Global") AS country
            FROM rooms r
            LEFT JOIN users u ON u.id = r.creator_id
            WHERE r.id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return 'Global';
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return trim((string) ($row['country'] ?? 'Global')) ?: 'Global';
    }
}

if (!function_exists('rwl_normalize_timezone')) {
    /** Return a valid IANA timezone name, or null if invalid/empty. */
    function rwl_normalize_timezone(?string $timezone): ?string
    {
        $timezone = trim((string) $timezone);
        if ($timezone === '') {
            return null;
        }
        try {
            new DateTimeZone($timezone);
            return $timezone;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('rwl_column_exists')) {
    function rwl_column_exists(mysqli $conn, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        require_once __DIR__ . '/schema_runtime_gate.php';
        $known = schema_runtime_flag('col:' . $key, 600);
        if ($known !== null) {
            $cache[$key] = $known;
            return $known;
        }
        try {
            $safeTable = $conn->real_escape_string($table);
            $safeColumn = $conn->real_escape_string($column);
            $res = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
            $cache[$key] = $res instanceof mysqli_result && $res->num_rows > 0;
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        schema_runtime_flag_set('col:' . $key, $cache[$key]);
        return $cache[$key];
    }
}

if (!function_exists('rwl_index_exists')) {
    function rwl_index_exists(mysqli $conn, string $table, string $index): bool
    {
        static $cache = [];
        $key = $table . '.' . $index;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $safeTable = $conn->real_escape_string($table);
            $safeIndex = $conn->real_escape_string($index);
            $res = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
            $cache[$key] = $res instanceof mysqli_result && $res->num_rows > 0;
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        return $cache[$key];
    }
}

if (!function_exists('rwl_room_timezone')) {
    /**
     * Monday reset timezone for a room:
     * 1) owner's stored users.timezone
     * 2) country default for that owner
     * 3) app fallback (Asia/Karachi)
     */
    function rwl_room_timezone(mysqli $conn, int $roomId): string
    {
        if ($roomId <= 0) {
            return rwl_timezone();
        }
        $hasTimezone = rwl_column_exists($conn, 'users', 'timezone');
        $tzSelect = $hasTimezone ? 'COALESCE(NULLIF(TRIM(u.timezone), ""), "") AS owner_timezone,' : '"" AS owner_timezone,';
        $stmt = $conn->prepare("
            SELECT
                {$tzSelect}
                COALESCE(NULLIF(TRIM(u.country), \"\"), \"Global\") AS owner_country
            FROM rooms r
            LEFT JOIN users u ON u.id = COALESCE(NULLIF(r.creator_id, 0), NULLIF(r.host_user_id, 0))
            WHERE r.id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return rwl_country_to_timezone(rwl_room_country($conn, $roomId));
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $explicit = rwl_normalize_timezone($row['owner_timezone'] ?? null);
        if ($explicit !== null) {
            return $explicit;
        }
        return rwl_country_to_timezone($row['owner_country'] ?? rwl_room_country($conn, $roomId));
    }
}

if (!function_exists('rwl_next_reset_at')) {
    /** Next Monday 00:00:00 in given timezone. */
    function rwl_next_reset_at(?string $timezone = null): string
    {
        $tz = new DateTimeZone($timezone ?: rwl_timezone());
        $now = new DateTimeImmutable('now', $tz);
        $thisMonday = $now->modify('monday this week')->setTime(0, 0, 0);
        if ($now < $thisMonday) {
            return $thisMonday->format('Y-m-d H:i:s');
        }
        return $thisMonday->modify('+7 days')->format('Y-m-d H:i:s');
    }
}

if (!function_exists('rwl_week_bounds')) {
    function rwl_week_bounds(?DateTimeInterface $ref = null, ?string $timezone = null): array
    {
        $tzName = $timezone ?: rwl_timezone();
        $tz = new DateTimeZone($tzName);
        $dt = $ref ? DateTimeImmutable::createFromInterface($ref)->setTimezone($tz) : new DateTimeImmutable('now', $tz);
        $monday = $dt->modify('monday this week')->setTime(0, 0, 0);
        $sunday = $monday->modify('+6 days')->setTime(23, 59, 59);
        return [
            'week_start' => $monday->format('Y-m-d'),
            'week_end' => $sunday->format('Y-m-d'),
            'week_start_dt' => $monday,
            'week_end_dt' => $sunday,
            'timezone' => $tzName,
        ];
    }
}

if (!function_exists('rwl_week_bounds_for_room')) {
    function rwl_week_bounds_for_room(mysqli $conn, int $roomId, ?DateTimeInterface $ref = null): array
    {
        return rwl_week_bounds($ref, rwl_room_timezone($conn, $roomId));
    }
}

if (!function_exists('rwl_ensure_schema')) {
    function rwl_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('rwl_official_level_requirements')) {
    /** Official room level coin requirements (scaled so level 1 starts at 0 and targets are reachable: 100M–1.1B). */
    function rwl_official_level_requirements(): array
    {
        return [
            1 => ['min_gift_coins' => 0, 'min_game_wins' => 0],
            2 => ['min_gift_coins' => 100000000, 'min_game_wins' => 1],
            3 => ['min_gift_coins' => 120000000, 'min_game_wins' => 2],
            4 => ['min_gift_coins' => 145000000, 'min_game_wins' => 3],
            5 => ['min_gift_coins' => 175000000, 'min_game_wins' => 4],
            6 => ['min_gift_coins' => 210000000, 'min_game_wins' => 5],
            7 => ['min_gift_coins' => 250000000, 'min_game_wins' => 6],
            8 => ['min_gift_coins' => 300000000, 'min_game_wins' => 7],
            9 => ['min_gift_coins' => 360000000, 'min_game_wins' => 8],
            10 => ['min_gift_coins' => 430000000, 'min_game_wins' => 9],
            11 => ['min_gift_coins' => 510000000, 'min_game_wins' => 10],
            12 => ['min_gift_coins' => 600000000, 'min_game_wins' => 11],
            13 => ['min_gift_coins' => 700000000, 'min_game_wins' => 12],
            14 => ['min_gift_coins' => 820000000, 'min_game_wins' => 13],
            15 => ['min_gift_coins' => 950000000, 'min_game_wins' => 14],
            16 => ['min_gift_coins' => 1100000000, 'min_game_wins' => 15],
        ];
    }
}

if (!function_exists('rwl_sync_official_level_requirements')) {
    function rwl_sync_official_level_requirements(mysqli $conn): void
    {
        $version = 'pdf_coin_requirements_v4';
        if (rwl_setting($conn, 'rwl_level_requirements_version') === $version) {
            return;
        }

        $requirements = rwl_official_level_requirements();
        $stmt = $conn->prepare('
            INSERT INTO room_weekly_level_config
            (level_number, name, min_gift_coins, min_game_wins, reward_type, reward_amount, reward_description, is_active)
            VALUES (?, ?, ?, ?, \'gold\', ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                min_gift_coins = VALUES(min_gift_coins),
                min_game_wins = VALUES(min_game_wins),
                updated_at = NOW()
        ');
        if (!$stmt) {
            return;
        }
        foreach ($requirements as $lvl => $req) {
            $name = 'Room Level ' . $lvl;
            $minGifts = (float) $req['min_gift_coins'];
            $minWins = (int) $req['min_game_wins'];
            $reward = $lvl * 100;
            $desc = 'Weekly reward for reaching level ' . $lvl;
            $stmt->bind_param('isdids', $lvl, $name, $minGifts, $minWins, $reward, $desc);
            $stmt->execute();
        }
        $stmt->close();

        $stmt = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        if ($stmt) {
            $versionKey = 'rwl_level_requirements_version';
            $stmt->bind_param('ss', $versionKey, $version);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('rwl_owner_reward_slots')) {
    function rwl_owner_reward_slots(): array
    {
        return ['badge', 'room_cover_badge', 'room_cover_frame', 'extra_banner', 'extra_crown', 'extra_frame'];
    }
}

if (!function_exists('rwl_contribution_reward_slots')) {
    function rwl_contribution_reward_slots(): array
    {
        return [
            'badge', 'headwear', 'entry_effect', 'chat_bubble',
            'vip', 'profile_floating', 'luxury_mic_seat', 'room_background',
        ];
    }
}

if (!function_exists('rwl_seed_default_reward_rules')) {
    function rwl_seed_default_reward_rules(mysqli $conn): void
    {
        $check = $conn->query('SELECT COUNT(*) AS c FROM room_weekly_owner_reward_rules');
        if ($check && (int) ($check->fetch_assoc()['c'] ?? 0) > 0) {
            return;
        }

        $ownerIns = $conn->prepare('
            INSERT IGNORE INTO room_weekly_owner_reward_rules (level_number, reward_slot, icon_url, duration_days)
            VALUES (?, ?, ?, ?)
        ');
        $contribIns = $conn->prepare('
            INSERT IGNORE INTO room_weekly_contribution_reward_rules (level_number, reward_slot, icon_url, duration_days)
            VALUES (?, ?, ?, ?)
        ');
        if (!$ownerIns || !$contribIns) {
            return;
        }

        for ($lvl = 1; $lvl <= 16; $lvl++) {
            foreach (rwl_owner_reward_slots() as $slot) {
                $icon = null;
                $days = 0;
                if ($slot === 'badge' && $lvl <= 12) {
                    $icon = 'uploads/room_level/owner_badge.png';
                    $days = 7;
                } elseif ($slot === 'room_cover_badge' && $lvl >= 3) {
                    $icon = 'uploads/room_level/owner_cover_badge.png';
                    $days = 7;
                } elseif ($slot === 'room_cover_frame' && $lvl >= 5) {
                    $icon = 'uploads/room_level/owner_cover_frame.png';
                    $days = 7;
                }
                $ownerIns->bind_param('issi', $lvl, $slot, $icon, $days);
                $ownerIns->execute();
            }
            foreach (rwl_contribution_reward_slots() as $slot) {
                $icon = null;
                $days = 0;
                if ($slot === 'badge' && $lvl <= 12) {
                    $icon = 'uploads/room_level/contrib_badge.png';
                    $days = 7;
                } elseif ($slot === 'headwear' && $lvl >= 2) {
                    $icon = 'uploads/room_level/contrib_headwear.png';
                    $days = 3;
                } elseif ($slot === 'vip' && $lvl >= 8) {
                    $icon = 'uploads/room_level/contrib_vip.png';
                    $days = 7;
                }
                $contribIns->bind_param('issi', $lvl, $slot, $icon, $days);
                $contribIns->execute();
            }
        }
        $ownerIns->close();
        $contribIns->close();

        rwl_ensure_rules_config_defaults($conn);
    }
}

if (!function_exists('rwl_setting')) {
    function rwl_setting(mysqli $conn, string $key, ?string $default = null): ?string
    {
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $val = trim((string) ($row['setting_value'] ?? ''));
        return $val !== '' ? $val : $default;
    }
}

if (!function_exists('rwl_weekly_reward_enabled')) {
    /** Admin dashboard switch. Missing setting stays on so existing payouts keep running. */
    function rwl_weekly_reward_enabled(mysqli $conn): bool
    {
        $raw = strtolower(trim((string) rwl_setting($conn, 'weekly_reward_enabled', '1')));
        return !in_array($raw, ['0', 'false', 'no', 'off'], true);
    }
}

if (!function_exists('rwl_set_weekly_reward_enabled')) {
    function rwl_set_weekly_reward_enabled(mysqli $conn, bool $enabled): bool
    {
        $key = 'weekly_reward_enabled';
        $val = $enabled ? '1' : '0';
        $stmt = $conn->prepare('
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $key, $val);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('rwl_ensure_rules_config_defaults')) {
    function rwl_ensure_rules_config_defaults(mysqli $conn): void
    {
        $defaults = [
            'rwl_host_reward_description' => 'Room owners who reach the weekly level can claim virtual rewards. Rewards are issued to the room host account.',
            'rwl_issuance_description' => 'Top contributors in the room during the week may receive virtual rewards based on room level reached.',
            'rwl_claim_deadline_weekday' => '4',
            'rwl_claim_deadline_time' => '12:00:00',
        ];
        foreach ($defaults as $key => $value) {
            if (rwl_setting($conn, $key) !== null) {
                continue;
            }
            $stmt = $conn->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)');
            if ($stmt) {
                $stmt->bind_param('ss', $key, $value);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}

if (!function_exists('rwl_format_reward_item')) {
    function rwl_format_reward_item(?string $iconUrl, int $durationDays): ?array
    {
        $iconUrl = trim((string) $iconUrl);
        if ($iconUrl === '' || $durationDays <= 0) {
            return null;
        }
        return [
            'icon_url' => $iconUrl,
            'duration_days' => $durationDays,
            'label' => '*' . $durationDays . 'Days',
        ];
    }
}

if (!function_exists('rwl_next_claim_deadline')) {
    function rwl_next_claim_deadline(mysqli $conn): string
    {
        rwl_ensure_rules_config_defaults($conn);
        $tz = new DateTimeZone(rwl_timezone());
        $weekday = max(1, min(7, (int) rwl_setting($conn, 'rwl_claim_deadline_weekday', '4')));
        $time = rwl_setting($conn, 'rwl_claim_deadline_time', '12:00:00') ?: '12:00:00';
        $now = new DateTimeImmutable('now', $tz);
        $daysUntil = ($weekday - (int) $now->format('N') + 7) % 7;
        $target = $now->modify('+' . $daysUntil . ' days');
        if ($daysUntil === 0 && $now->format('H:i:s') > $time) {
            $target = $target->modify('+7 days');
        }
        return $target->format('Y-m-d') . ' ' . $time;
    }
}

if (!function_exists('rwl_get_rules_config')) {
    function rwl_get_rules_config(mysqli $conn): array
    {
        rwl_ensure_rules_config_defaults($conn);
        $bounds = rwl_week_bounds();
        return [
            'host_reward_description' => rwl_setting($conn, 'rwl_host_reward_description', ''),
            'issuance_description' => rwl_setting($conn, 'rwl_issuance_description', ''),
            'auto_claim_deadline' => rwl_next_claim_deadline($conn),
            'timezone' => rwl_timezone(),
            'week_start' => $bounds['week_start'],
            'week_end' => $bounds['week_end'],
            'game_metric' => 'wins',
        ];
    }
}

if (!function_exists('rwl_fetch_reward_rules')) {
    function rwl_fetch_reward_rules(mysqli $conn, string $table, array $slots): array
    {
        rwl_ensure_schema($conn);
        $levels = [];
        for ($lvl = 1; $lvl <= 16; $lvl++) {
            $row = ['level' => $lvl, 'level_label' => 'LV.' . $lvl];
            foreach ($slots as $slot) {
                $row[$slot] = null;
            }
            $levels[$lvl] = $row;
        }

        $activeSql = rwl_table_has_column($conn, $table, 'is_active')
            ? 'WHERE is_active = 1'
            : '';
        $sql = "SELECT level_number, reward_slot, icon_url, duration_days
                FROM {$table} {$activeSql} ORDER BY level_number ASC";
        $res = $conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $lvl = (int) $r['level_number'];
                $slot = (string) $r['reward_slot'];
                if (!isset($levels[$lvl]) || !in_array($slot, $slots, true)) {
                    continue;
                }
                $levels[$lvl][$slot] = rwl_format_reward_item(
                    $r['icon_url'] ?? null,
                    (int) ($r['duration_days'] ?? 0)
                );
            }
        }

        if ($table === 'room_weekly_owner_reward_rules') {
            $ownerExtras = ['extra_banner', 'extra_crown', 'extra_frame'];
            foreach ($levels as $lvl => &$row) {
                $extras = [];
                foreach ($ownerExtras as $ex) {
                    if (!empty($row[$ex])) {
                        $extras[] = array_merge(['type' => str_replace('extra_', '', $ex)], $row[$ex]);
                    }
                    unset($row[$ex]);
                }
                $row['extras'] = $extras ?: null;
            }
            unset($row);
        }

        return array_values($levels);
    }
}

if (!function_exists('rwl_get_owner_reward_rules')) {
    function rwl_get_owner_reward_rules(mysqli $conn): array
    {
        return rwl_fetch_reward_rules($conn, 'room_weekly_owner_reward_rules', rwl_owner_reward_slots());
    }
}

if (!function_exists('rwl_get_contribution_reward_rules')) {
    function rwl_get_contribution_reward_rules(mysqli $conn): array
    {
        return rwl_fetch_reward_rules($conn, 'room_weekly_contribution_reward_rules', rwl_contribution_reward_slots());
    }
}

if (!function_exists('rwl_get_levels_formatted')) {
    function rwl_get_levels_formatted(mysqli $conn): array
    {
        $activeSql = rwl_table_has_column($conn, 'room_weekly_level_config', 'is_active')
            ? 'WHERE is_active = 1'
            : '';
        $res = $conn->query("
            SELECT level_number, name, min_gift_coins, min_game_wins, reward_type, reward_amount, reward_description
            FROM room_weekly_level_config {$activeSql} ORDER BY level_number ASC
        ");
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $out = [];
        foreach ($rows as $row) {
            $lvl = (int) $row['level_number'];
            $out[] = [
                'level' => $lvl,
                'level_number' => $lvl,
                'upgrade_requirement' => 'LV.' . $lvl,
                'name' => $row['name'],
                'min_gift_coins' => (float) $row['min_gift_coins'],
                'diamond_income_min' => (float) $row['min_gift_coins'],
                'room_diamond_income_min' => (float) $row['min_gift_coins'],
                'min_game_wins' => (int) $row['min_game_wins'],
                'game_input_min' => (int) $row['min_game_wins'],
                'roc_game_input_min' => (int) $row['min_game_wins'],
                'reward_type' => $row['reward_type'],
                'reward_amount' => (float) $row['reward_amount'],
                'reward_description' => $row['reward_description'],
            ];
        }
        return $out;
    }
}

if (!function_exists('rwl_get_task_rules')) {
    function rwl_get_task_rules(mysqli $conn): array
    {
        return [
            'upgrade_requirements' => rwl_get_levels_formatted($conn),
            'owner_reward_rules' => rwl_get_owner_reward_rules($conn),
            'contribution_reward_rules' => rwl_get_contribution_reward_rules($conn),
            'rules_config' => rwl_get_rules_config($conn),
        ];
    }
}

if (!function_exists('rwl_get_progress')) {
    function rwl_get_progress(mysqli $conn, int $roomId, ?string $weekStart = null): array
    {
        rwl_ensure_schema($conn);
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $weekStart = $weekStart ?? $bounds['week_start'];
        $weekEnd = $bounds['week_end'];
        if ($weekStart !== $bounds['week_start']) {
            $tz = new DateTimeZone(rwl_room_timezone($conn, $roomId));
            $ws = new DateTimeImmutable($weekStart, $tz);
            $weekEnd = $ws->modify('+6 days')->format('Y-m-d');
        }

        $stmt = $conn->prepare('SELECT * FROM room_weekly_progress WHERE room_id = ? AND week_start = ? LIMIT 1');
        if (!$stmt) {
            return [
                'room_id' => $roomId,
                'week_start' => $weekStart,
                'week_end' => $weekEnd,
                'gift_coins' => 0,
                'game_wins' => 0,
                'current_level' => 1,
            ];
        }
        $stmt->bind_param('is', $roomId, $weekStart);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }

        $ins = $conn->prepare('
            INSERT INTO room_weekly_progress (room_id, week_start, week_end, current_level)
            VALUES (?, ?, ?, 1)
        ');
        if ($ins) {
            $ins->bind_param('iss', $roomId, $weekStart, $weekEnd);
            $ins->execute();
            $ins->close();
        }
        return [
            'room_id' => $roomId,
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'gift_coins' => 0,
            'game_wins' => 0,
            'current_level' => 1,
            'is_finalized' => 0,
            'rewards_distributed' => 0,
        ];
    }
}

if (!function_exists('rwl_table_has_column')) {
    function rwl_table_has_column(mysqli $conn, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        if ($table === '' || $column === '') {
            return $cache[$key] = false;
        }
        try {
            $res = @$conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            $cache[$key] = ($res && $res->num_rows > 0);
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        return $cache[$key];
    }
}

if (!function_exists('rwl_level_for_progress')) {
    function rwl_level_for_progress(mysqli $conn, float $giftCoins, int $gameWins): int
    {
        rwl_ensure_schema($conn);
        $activeSql = rwl_table_has_column($conn, 'room_weekly_level_config', 'is_active')
            ? 'AND is_active = 1'
            : '';
        $stmt = $conn->prepare("
            SELECT level_number FROM room_weekly_level_config
            WHERE min_gift_coins <= ? AND min_game_wins <= ?
            {$activeSql}
            ORDER BY level_number DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return 1;
        }
        $stmt->bind_param('di', $giftCoins, $gameWins);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return max(1, min(16, (int) ($row['level_number'] ?? 1)));
    }
}

if (!function_exists('rwl_gift_week_utc_bounds')) {
    /** Gift DATETIMEs are UTC; the room's Monday/Sunday dates are local. */
    function rwl_gift_week_utc_bounds(string $weekStart, string $weekEnd, string $timezone): array
    {
        $local = new DateTimeZone($timezone);
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($weekStart . ' 00:00:00', $local);
        $end = (new DateTimeImmutable($weekEnd . ' 00:00:00', $local))->modify('+1 day');
        return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}

if (!function_exists('rwl_sum_gift_transactions_for_week')) {
    /** Swan Star logs normal gifts and lucky spend in separate committed ledgers. */
    function rwl_sum_gift_transactions_for_week(mysqli $conn, int $roomId, string $weekStart, string $weekEnd): float
    {
        if ($roomId <= 0) {
            return 0.0;
        }
        $hasQty = rwl_column_exists($conn, 'gift_transactions', 'quantity');
        $qtyExpr = $hasQty ? 'COALESCE(quantity, 1)' : '1';
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(contribution_value), 0) AS total FROM (
                SELECT gift_price * {$qtyExpr} AS contribution_value
                FROM gift_transactions WHERE room_id = ? AND created_at >= ? AND created_at < ?
                UNION ALL
                SELECT hit_value AS contribution_value
                FROM lucky_gift_share_ledger WHERE room_id = ? AND created_at >= ? AND created_at < ?
            ) AS weekly_gifts
        ");
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare weekly gift total');
        }
        [$startDt, $endDt] = rwl_gift_week_utc_bounds($weekStart, $weekEnd, rwl_room_timezone($conn, $roomId));
        $stmt->bind_param('ississ', $roomId, $startDt, $endDt, $roomId, $startDt, $endDt);
        if (!$stmt->execute()) {
            throw new RuntimeException('Failed to read weekly gift total');
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (float) ($row['total'] ?? 0);
    }
}

if (!function_exists('rwl_apply_gift_coin_total')) {
    /** Write absolute weekly gift total + recompute level (skips finalized weeks). */
    function rwl_apply_gift_coin_total(mysqli $conn, int $roomId, float $giftCoins, string $weekStart): array
    {
        $progress = rwl_get_progress($conn, $roomId, $weekStart);
        if (!empty($progress['is_finalized'])) {
            return $progress;
        }
        $gameWins = (int) ($progress['game_wins'] ?? 0);
        $level = rwl_level_for_progress($conn, $giftCoins, $gameWins);
        $upd = $conn->prepare('
            UPDATE room_weekly_progress
            SET gift_coins = ?, current_level = ?, updated_at = NOW()
            WHERE room_id = ? AND week_start = ?
        ');
        if ($upd) {
            $upd->bind_param('diis', $giftCoins, $level, $roomId, $weekStart);
            $upd->execute();
            $upd->close();
        }
        return rwl_get_progress($conn, $roomId, $weekStart);
    }
}

if (!function_exists('rwl_reconcile_gift_progress')) {
    /** Rebuild from committed gifts, including lucky gifts, rather than a cached peak. */
    function rwl_reconcile_gift_progress(mysqli $conn, int $roomId): array
    {
        if ($roomId <= 0) {
            return [];
        }
        rwl_ensure_schema($conn);
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $progress = rwl_get_progress($conn, $roomId, $bounds['week_start']);
        if (!empty($progress['is_finalized'])) {
            return $progress;
        }
        $fromTx = rwl_sum_gift_transactions_for_week(
            $conn,
            $roomId,
            $bounds['week_start'],
            $bounds['week_end']
        );
        $current = (float) ($progress['gift_coins'] ?? 0);
        $newGifts = $fromTx;
        $expectedLevel = rwl_level_for_progress($conn, $newGifts, (int) ($progress['game_wins'] ?? 0));
        if (abs($newGifts - $current) < 0.0001 && (int) ($progress['current_level'] ?? 1) === $expectedLevel) {
            return $progress;
        }
        return rwl_apply_gift_coin_total($conn, $roomId, $newGifts, $bounds['week_start']);
    }
}

if (!function_exists('rwl_add_gift_progress')) {
    function rwl_add_gift_progress(mysqli $conn, int $roomId, float $giftCoins, ?int $giftTransactionId = null): array
    {
        if ($roomId <= 0 || $giftCoins <= 0) {
            return [];
        }
        rwl_ensure_schema($conn);
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $progress = rwl_get_progress($conn, $roomId, $bounds['week_start']);
        if (!empty($progress['is_finalized'])) {
            return $progress;
        }

        // Normal and lucky gifts commit their ledgers before this hook; retries cannot add twice.
        $fromTx = rwl_sum_gift_transactions_for_week(
            $conn,
            $roomId,
            $bounds['week_start'],
            $bounds['week_end']
        );
        $newGifts = $fromTx;

        $progress = rwl_apply_gift_coin_total($conn, $roomId, $newGifts, $bounds['week_start']);

        if ($giftTransactionId) {
            $ownerPool = round($giftCoins * 0.08, 2);
            $backup = round($giftCoins * 0.10, 2);
            $led = $conn->prepare('
                INSERT INTO room_reward_ledger (room_id, gift_transaction_id, receiver_backup, owner_weekly_pool, week_start, week_end)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            if ($led) {
                $led->bind_param('iiddss', $roomId, $giftTransactionId, $backup, $ownerPool, $bounds['week_start'], $bounds['week_end']);
                $led->execute();
                $led->close();
            }
        }

        return $progress;
    }
}

if (!function_exists('rwl_room_exists')) {
    function rwl_room_exists(mysqli $conn, int $roomId): bool
    {
        static $cache = [];
        if ($roomId <= 0) {
            return false;
        }
        if (array_key_exists($roomId, $cache)) {
            return $cache[$roomId];
        }
        $stmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        $cache[$roomId] = $exists;
        return $exists;
    }
}

if (!function_exists('rwl_add_game_win')) {
    function rwl_add_game_win(mysqli $conn, int $roomId, int $increment = 1): array
    {
        if ($roomId <= 0 || !rwl_room_exists($conn, $roomId)) {
            return [];
        }
        rwl_ensure_schema($conn);
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $progress = rwl_get_progress($conn, $roomId, $bounds['week_start']);
        if (!empty($progress['is_finalized'])) {
            return $progress;
        }
        $newWins = (int) ($progress['game_wins'] ?? 0) + max(1, $increment);
        $giftCoins = (float) ($progress['gift_coins'] ?? 0);
        $level = rwl_level_for_progress($conn, $giftCoins, $newWins);
        $upd = $conn->prepare('
            UPDATE room_weekly_progress
            SET game_wins = ?, current_level = ?, updated_at = NOW()
            WHERE room_id = ? AND week_start = ?
        ');
        if ($upd) {
            $upd->bind_param('iiis', $newWins, $level, $roomId, $bounds['week_start']);
            $upd->execute();
            $upd->close();
        }
        return rwl_get_progress($conn, $roomId, $bounds['week_start']);
    }
}

if (!function_exists('rwl_credit_user')) {
    function rwl_credit_user(mysqli $conn, int $userId, string $rewardType, float $amount): bool
    {
        if ($userId <= 0 || $amount <= 0) {
            return false;
        }
        if ($rewardType === 'diamond') {
            $stmt = $conn->prepare('UPDATE users SET diamonds = diamonds + ? WHERE id = ?');
        } else {
            $stmt = $conn->prepare('UPDATE users SET gold = gold + ? WHERE id = ?');
        }
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('di', $amount, $userId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('rwl_eligible_users')) {
    function rwl_eligible_users(mysqli $conn, int $roomId): array
    {
        $users = [];
        $creator = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ? LIMIT 1');
        if ($creator) {
            $creator->bind_param('i', $roomId);
            $creator->execute();
            $row = $creator->get_result()->fetch_assoc();
            $creator->close();
            if ($row && (int) $row['creator_id'] > 0) {
                $users[(int) $row['creator_id']] = true;
            }
        }
        $parts = $conn->prepare('SELECT DISTINCT user_id FROM room_participants WHERE room_id = ?');
        if ($parts) {
            $parts->bind_param('i', $roomId);
            $parts->execute();
            $res = $parts->get_result();
            while ($r = $res->fetch_assoc()) {
                $uid = (int) ($r['user_id'] ?? 0);
                if ($uid > 0) {
                    $users[$uid] = true;
                }
            }
            $parts->close();
        }
        return array_keys($users);
    }
}

if (!function_exists('rwl_distribute_weekly_rewards')) {
    /**
     * Pay 10% room-owner weekly gold.
     *
     * Default: for each room, when local owner/country time is at or after
     * Monday 00:00 this week, settle the previous week (idempotent).
     *
     * @param string|null $forWeekStart Force a specific week start (Y-m-d) for all rooms
     * @param bool $forceAll Ignore local Monday gate; settle each room's previous local week now
     */
    function rwl_distribute_weekly_rewards(
        mysqli $conn,
        ?string $forWeekStart = null,
        bool $forceAll = false
    ): array {
        rwl_ensure_schema($conn);
        if (!rwl_weekly_reward_enabled($conn)) {
            return [
                'mode' => 'disabled',
                'rooms_processed' => 0,
                'paid' => 0,
                'skipped' => 0,
                'already_processed' => 0,
                'errors' => [],
                'details' => [],
                'message' => 'Weekly reward is turned off',
            ];
        }
        $fixedWeek = ($forWeekStart !== null && trim($forWeekStart) !== '')
            ? trim((string) $forWeekStart)
            : null;

        $summary = [
            'mode' => $forceAll ? 'force_all_countries' : ($fixedWeek ? 'forced_week' : 'local_monday_catchup'),
            'rooms_processed' => 0,
            'paid' => 0,
            'skipped' => 0,
            'already_processed' => 0,
            'errors' => [],
            'details' => [],
        ];

        $rooms = $conn->query('SELECT id FROM rooms ORDER BY id ASC LIMIT 20000');
        if (!($rooms instanceof mysqli_result)) {
            return $summary;
        }

        while ($r = $rooms->fetch_assoc()) {
            $roomId = (int) ($r['id'] ?? 0);
            if ($roomId <= 0) {
                continue;
            }

            $tzName = rwl_room_timezone($conn, $roomId);
            try {
                $tz = new DateTimeZone($tzName);
            } catch (Throwable $e) {
                $tz = new DateTimeZone(rwl_timezone());
                $tzName = rwl_timezone();
            }
            $now = new DateTimeImmutable('now', $tz);
            $mondayThisWeek = $now->modify('monday this week')->setTime(0, 0, 0);

            // Country-wise Monday 00:00: only settle after local Monday starts,
            // unless forceAll (ops catch-up for every country right now).
            if (!$forceAll && $fixedWeek === null && $now < $mondayThisWeek) {
                continue;
            }

            $weekStart = $fixedWeek
                ?? $mondayThisWeek->modify('-7 days')->format('Y-m-d');

            $result = rwl_distribute_room_weekly_10pct_reward($conn, $roomId, $weekStart);
            $summary['rooms_processed']++;
            $status = (string) ($result['status'] ?? 'error');
            if ($status === 'success') {
                $summary['paid']++;
            } elseif ($status === 'skipped' || $status === 'cancelled') {
                $summary['skipped']++;
            } elseif ($status === 'already_processed') {
                $summary['already_processed']++;
            } else {
                $summary['errors'][] = [
                    'room_id' => $roomId,
                    'message' => $result['message'] ?? 'unknown error',
                ];
            }
            // Keep details short so ops output stays readable
            if (count($summary['details']) < 200 || $status === 'success' || $status === 'error') {
                $summary['details'][] = [
                    'room_id' => $roomId,
                    'timezone' => $tzName,
                    'week_start' => $weekStart,
                    'status' => $status,
                    'weekly_contribution' => $result['weekly_contribution'] ?? null,
                    'reward_gold' => $result['reward_gold'] ?? 0,
                    'cancel_reason' => $result['cancel_reason'] ?? null,
                ];
            }
        }

        return $summary;
    }
}

if (!function_exists('rwl_reset_new_week')) {
    function rwl_reset_new_week(mysqli $conn): void
    {
        $rooms = $conn->query('SELECT id FROM rooms LIMIT 20000');
        if (!($rooms instanceof mysqli_result)) {
            return;
        }
        while ($r = $rooms->fetch_assoc()) {
            $roomId = (int) ($r['id'] ?? 0);
            if ($roomId > 0) {
                $bounds = rwl_week_bounds_for_room($conn, $roomId);
                rwl_get_progress($conn, $roomId, $bounds['week_start']);
            }
        }
    }
}

if (!function_exists('rwl_should_run_monday_job')) {
    /**
     * True when at least one room owner's local clock is at/after Monday 00:00
     * this week (country-wise catch-up window).
     */
    function rwl_should_run_monday_job(mysqli $conn): bool
    {
        rwl_ensure_schema($conn);
        $seen = [];
        $rooms = $conn->query('SELECT id FROM rooms ORDER BY id ASC LIMIT 5000');
        if (!($rooms instanceof mysqli_result)) {
            $tz = new DateTimeZone(rwl_timezone());
            $now = new DateTimeImmutable('now', $tz);
            $monday = $now->modify('monday this week')->setTime(0, 0, 0);
            return $now >= $monday && (int) $now->format('N') === 1;
        }
        while ($r = $rooms->fetch_assoc()) {
            $roomId = (int) ($r['id'] ?? 0);
            if ($roomId <= 0) {
                continue;
            }
            $tzName = rwl_room_timezone($conn, $roomId);
            if (isset($seen[$tzName])) {
                continue;
            }
            $seen[$tzName] = true;
            try {
                $now = new DateTimeImmutable('now', new DateTimeZone($tzName));
            } catch (Throwable $e) {
                continue;
            }
            $monday = $now->modify('monday this week')->setTime(0, 0, 0);
            // Run throughout Monday (and later catch-up hours) after local 00:00.
            if ($now >= $monday) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('rwl_mark_monday_job_done')) {
    function rwl_mark_monday_job_done(mysqli $conn): void
    {
        // Per-room idempotency is enforced in room_weekly_reward_log.
        // Keep a light global tick marker for ops visibility.
        $key = 'weekly_room_rewards_tick_' . gmdate('Y-m-d-H');
        $conn->query("
            INSERT INTO app_settings (setting_key, setting_value, updated_at)
            VALUES ('{$conn->real_escape_string($key)}', '1', NOW())
            ON DUPLICATE KEY UPDATE setting_value = '1', updated_at = NOW()
        ");
    }
}

if (!function_exists('rwl_contribution_list_size')) {
    function rwl_contribution_list_size(): int
    {
        return 50;
    }
}

if (!function_exists('rwl_percent')) {
    function rwl_percent(float $current, float $target): float
    {
        if ($target <= 0) {
            return 100.0;
        }
        return min(100.0, round(($current / $target) * 100, 2));
    }
}

if (!function_exists('rwl_get_level_config')) {
    function rwl_get_level_config(mysqli $conn, int $levelNumber): ?array
    {
        rwl_ensure_schema($conn);
        $activeSql = rwl_table_has_column($conn, 'room_weekly_level_config', 'is_active')
            ? 'AND is_active = 1'
            : '';
        $stmt = $conn->prepare("
            SELECT * FROM room_weekly_level_config
            WHERE level_number = ?
            {$activeSql}
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $levelNumber);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('rwl_get_room_meta')) {
    function rwl_get_room_meta(mysqli $conn, int $roomId): array
    {
        $hasTimezone = rwl_column_exists($conn, 'users', 'timezone');
        $tzSelect = $hasTimezone ? 'u.timezone AS owner_timezone' : '"" AS owner_timezone';
        $stmt = $conn->prepare("
            SELECT r.id, r.room_code, r.name, r.room_name, r.creator_id, r.host_user_id,
                   COALESCE(NULLIF(TRIM(u.name), \"\"), u.username, CONCAT(\"User \", u.id)) AS owner_name,
                   u.country AS owner_country, {$tzSelect}
            FROM rooms r
            LEFT JOIN users u ON (u.id = r.creator_id OR u.id = r.host_user_id)
            WHERE r.id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return ['room_id' => $roomId, 'room_code' => null, 'room_name' => null, 'owner_id' => 0, 'owner_name' => ''];
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['room_id' => $roomId, 'room_code' => null, 'room_name' => null, 'owner_id' => 0, 'owner_name' => ''];
        }
        $ownerId = (int)($row['creator_id'] ?: $row['host_user_id'] ?: 0);
        return [
            'room_id' => (int) $row['id'],
            'room_code' => $row['room_code'] ?? null,
            'room_name' => $row['room_name'] ?? $row['name'] ?? ('Room ' . $roomId),
            'owner_id' => $ownerId,
            'owner_name' => $row['owner_name'] ?? ('User ' . $ownerId),
            'owner_country' => $row['owner_country'] ?? 'PK',
            'owner_timezone' => $row['owner_timezone'] ?? '',
        ];
    }
}

if (!function_exists('rwl_credit_owner_gold')) {
    /** Credit gold coins to canonical user_coins wallet + sync users.gold_coins. */
    function rwl_credit_owner_gold(mysqli $conn, int $userId, int $gold): bool
    {
        if ($userId <= 0 || $gold <= 0) {
            return false;
        }
        if (is_file(__DIR__ . '/user_wallet_helper.php')) {
            require_once __DIR__ . '/user_wallet_helper.php';
        }
        $amt = (float) $gold;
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
        $stmt->bind_param('id', $userId, $amt);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return false;
        }
        if (function_exists('user_wallet_live_balances') && function_exists('user_wallet_sync_users_gold')) {
            $live = user_wallet_live_balances($conn, $userId);
            user_wallet_sync_users_gold($conn, $userId, (float) $live['gold_coins']);
        } else {
            @$conn->query('UPDATE users SET gold_coins = gold_coins + ' . (int) $gold . ' WHERE id = ' . (int) $userId);
        }
        return true;
    }
}

if (!function_exists('rwl_reset_week_contribution')) {
    /** Zero Contribution / available reward for a settled week and open the new week at 0. */
    function rwl_reset_week_contribution(mysqli $conn, int $roomId, string $weekStart): void
    {
        $zero = 0.0;
        $upd = $conn->prepare('
            UPDATE room_weekly_progress
            SET gift_coins = ?, is_finalized = 1, rewards_distributed = 1, updated_at = NOW()
            WHERE room_id = ? AND week_start = ?
        ');
        if ($upd) {
            $upd->bind_param('dis', $zero, $roomId, $weekStart);
            $upd->execute();
            $upd->close();
        }

        // Open the new week without erasing gifts/game wins already recorded after midnight.
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $currentStart = $bounds['week_start'];
        rwl_get_progress($conn, $roomId, $currentStart);

        // Zero room-header gold trophy (total_sent_value) for this room.
        if (!function_exists('room_trophy_reset_one')) {
            $trophyHelper = __DIR__ . '/room_trophy_helper.php';
            if (is_file($trophyHelper)) {
                require_once $trophyHelper;
            }
        }
        if (function_exists('room_trophy_reset_one')) {
            room_trophy_reset_one($conn, $roomId);
        }
    }
}

if (!function_exists('rwl_send_assistant_notice')) {
    /**
     * Private Swan Star Assistant inbox notice (admin_messages + user_messages).
     * Not a public room chat.
     */
    function rwl_send_assistant_notice(mysqli $conn, int $receiverId, string $title, string $content): bool
    {
        if ($receiverId <= 0 || trim($content) === '') {
            return false;
        }
        $title = trim($title) !== '' ? trim($title) : 'Swan Star Assistant';
        $messageType = 'room_weekly_reward';
        $country = '';
        $isGlobal = 0;
        $imagePath = '';

        $msg = $conn->prepare('
            INSERT INTO admin_messages
                (message_type, title, content, message, image_path, country, is_global, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ');
        if (!$msg) {
            return false;
        }
        $msg->bind_param('ssssssi', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal);
        if (!$msg->execute()) {
            $msg->close();
            return false;
        }
        $mid = (int) $msg->insert_id;
        $msg->close();

        @$conn->query(
            "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
             target_type = 'user'
             WHERE id = " . (int) $mid
        );

        $um = $conn->prepare('INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())');
        if (!$um) {
            return false;
        }
        $um->bind_param('ii', $receiverId, $mid);
        $ok = $um->execute();
        $um->close();

        if ($ok) {
            $fcmConfig = __DIR__ . '/fcm_config.php';
            if (is_file($fcmConfig)) {
                include_once $fcmConfig;
            }
            include_once __DIR__ . '/fcm_send_helper.php';
            try {
                if (function_exists('fcm_notify_assistant')) {
                    fcm_notify_assistant($conn, $receiverId, $title, $content, [
                        'type' => 'assistant',
                        'message_type' => 'room_weekly_reward',
                        'sender_name' => 'Swan Star Assistant',
                    ]);
                } elseif (function_exists('send_fcm_to_user')) {
                    send_fcm_to_user($conn, $receiverId, $title, $content, [
                        'type' => 'assistant',
                        'message_type' => 'room_weekly_reward',
                        'sender_name' => 'Swan Star Assistant',
                        'title' => $title,
                        'body' => $content,
                    ]);
                }
            } catch (Throwable $e) {
                // non-fatal
            }
        }
        return $ok;
    }
}

if (!function_exists('rwl_check_owner_reward_eligibility')) {
    /**
     * Existing cancel rules for weekly room owner 10% payout.
     * @return array{eligible:bool,reason:?string}
     */
    function rwl_check_owner_reward_eligibility(
        mysqli $conn,
        int $roomId,
        int $ownerId,
        string $weekStart,
        string $weekEnd
    ): array {
        if ($ownerId <= 0) {
            return ['eligible' => false, 'reason' => 'missing_owner'];
        }

        $u = $conn->prepare('SELECT id, COALESCE(is_banned, 0) AS is_banned FROM users WHERE id = ? LIMIT 1');
        if (!$u) {
            return ['eligible' => false, 'reason' => 'owner_lookup_failed'];
        }
        $u->bind_param('i', $ownerId);
        $u->execute();
        $owner = $u->get_result()->fetch_assoc();
        $u->close();
        if (!$owner) {
            return ['eligible' => false, 'reason' => 'owner_not_found'];
        }
        if (!empty($owner['is_banned'])) {
            return ['eligible' => false, 'reason' => 'owner_banned'];
        }

        // Minor owner account when an age/DOB column exists.
        foreach (['age', 'birthday', 'date_of_birth', 'birth_date'] as $col) {
            $colChk = @$conn->query("SHOW COLUMNS FROM users LIKE '" . $conn->real_escape_string($col) . "'");
            if (!$colChk || $colChk->num_rows === 0) {
                continue;
            }
            $qs = $conn->prepare("SELECT `{$col}` AS v FROM users WHERE id = ? LIMIT 1");
            if (!$qs) {
                continue;
            }
            $qs->bind_param('i', $ownerId);
            $qs->execute();
            $row = $qs->get_result()->fetch_assoc();
            $qs->close();
            if (!$row || $row['v'] === null || $row['v'] === '') {
                continue;
            }
            if ($col === 'age') {
                if ((int) $row['v'] > 0 && (int) $row['v'] < 18) {
                    return ['eligible' => false, 'reason' => 'minor_owner_account'];
                }
                continue;
            }
            try {
                $dob = new DateTimeImmutable((string) $row['v']);
                if ($dob->diff(new DateTimeImmutable('today'))->y < 18) {
                    return ['eligible' => false, 'reason' => 'minor_owner_account'];
                }
            } catch (Throwable $e) {
                // ignore bad DOB
            }
        }

        // Fake recharge / Play IAP refund-void → cancel.
        $voidChk = @$conn->query("SHOW TABLES LIKE 'play_iap_orders'");
        if ($voidChk && $voidChk->num_rows > 0) {
            // Clone databases can have the base IAP table before the refund/void
            // migration has added all audit columns. Build the fraud predicate
            // only from columns that exist so a missing optional column cannot
            // abort the entire Monday payout batch.
            $voidPredicates = [];
            if (rwl_column_exists($conn, 'play_iap_orders', 'refunded_at')) {
                $voidPredicates[] = 'refunded_at IS NOT NULL';
            }
            if (rwl_column_exists($conn, 'play_iap_orders', 'voided_at')) {
                $voidPredicates[] = 'voided_at IS NOT NULL';
            }
            if (rwl_column_exists($conn, 'play_iap_orders', 'gold_shortfall')) {
                $voidPredicates[] = 'IFNULL(gold_shortfall, 0) = 1';
            }
            if (rwl_column_exists($conn, 'play_iap_orders', 'status')) {
                $voidPredicates[] = "LOWER(COALESCE(status, '')) IN ('refunded', 'voided')";
            }

            $vs = null;
            if ($voidPredicates) {
                $vs = $conn->prepare("
                    SELECT id FROM play_iap_orders
                    WHERE user_id = ?
                      AND (" . implode(' OR ', $voidPredicates) . ")
                    LIMIT 1
                ");
            }
            if ($vs) {
                $vs->bind_param('i', $ownerId);
                $vs->execute();
                if ($vs->get_result()->num_rows > 0) {
                    $vs->close();
                    return ['eligible' => false, 'reason' => 'fake_recharge_or_refund'];
                }
                $vs->close();
            }
        }

        // Manual cancel flag table (optional).
        $cancelTbl = @$conn->query("SHOW TABLES LIKE 'room_weekly_reward_cancels'");
        if ($cancelTbl && $cancelTbl->num_rows > 0) {
            $activeSql = rwl_table_has_column($conn, 'room_weekly_reward_cancels', 'is_active')
                ? 'AND is_active = 1'
                : '';
            $cs = $conn->prepare("
                SELECT id, reason FROM room_weekly_reward_cancels
                WHERE room_id = ? AND week_start = ?
                {$activeSql}
                LIMIT 1
            ");
            if ($cs) {
                $cs->bind_param('is', $roomId, $weekStart);
                if (@$cs->execute()) {
                    $crow = $cs->get_result()->fetch_assoc();
                    if ($crow) {
                        $cs->close();
                        return ['eligible' => false, 'reason' => (string) ($crow['reason'] ?? 'manual_cancel')];
                    }
                }
                $cs->close();
            }
        }

        // Soft weekly activity rules (hosts/active days/spend/broadcast) are advisory
        // in product docs but must not block the Monday 10% owner payout + reset.
        // Hard cancels above (banned / minor / refund-void / manual) still apply.

        return ['eligible' => true, 'reason' => null];
    }
}

if (!function_exists('rwl_distribute_room_weekly_10pct_reward')) {
    function rwl_distribute_room_weekly_10pct_reward(mysqli $conn, int $roomId, ?string $forWeekStart = null): array
    {
        if ($roomId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid room ID'];
        }
        if (!rwl_weekly_reward_enabled($conn)) {
            return ['status' => 'skipped', 'message' => 'Weekly reward is turned off', 'reward_gold' => 0];
        }

        if (is_file(__DIR__ . '/coin_seller_helpers.php')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
            if (function_exists('coin_seller_private_message_types')) {
                // Ensure Assistant notice stays out of Admin feed if helper is patched later.
            }
        }

        $roomMeta = rwl_get_room_meta($conn, $roomId);
        $ownerId = (int) ($roomMeta['owner_id'] ?? 0);
        if ($ownerId <= 0) {
            return ['status' => 'error', 'message' => 'Room owner not found'];
        }

        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        if ($forWeekStart === null || trim($forWeekStart) === '') {
            $tz = new DateTimeZone($bounds['timezone']);
            $now = new DateTimeImmutable('now', $tz);
            $forWeekStart = $now->modify('monday last week')->format('Y-m-d');
        }
        $forWeekStart = trim((string) $forWeekStart);
        try {
            $weekEnd = (new DateTimeImmutable($forWeekStart, new DateTimeZone($bounds['timezone'])))
                ->modify('+6 days')
                ->format('Y-m-d');
        } catch (Throwable $e) {
            $weekEnd = $forWeekStart;
        }

        $rewardType = 'owner_10pct';

        // Idempotency: one payout decision per room per week.
        $chk = $conn->prepare("
            SELECT id, reward_amount FROM room_weekly_reward_log
            WHERE room_id = ? AND week_start = ? AND reward_type = ?
            LIMIT 1
        ");
        if ($chk) {
            $chk->bind_param('iss', $roomId, $forWeekStart, $rewardType);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($existing) {
                return [
                    'status' => 'already_processed',
                    'message' => 'Reward already processed for this week',
                    'reward_gold' => (int) ($existing['reward_amount'] ?? 0),
                    'week_start' => $forWeekStart,
                ];
            }
        }

        // Reconcile then read settled week contribution (Room Reward "Contribution").
        rwl_reconcile_gift_progress_for_week($conn, $roomId, $forWeekStart, $weekEnd);
        $progress = rwl_get_progress($conn, $roomId, $forWeekStart);
        $weeklyContribution = (float) ($progress['gift_coins'] ?? 0);
        $rewardGold = (int) floor($weeklyContribution * 0.10);
        $roomName = (string) ($roomMeta['room_name'] ?? ('Room ' . $roomId));

        $eligibility = rwl_check_owner_reward_eligibility($conn, $roomId, $ownerId, $forWeekStart, $weekEnd);
        $eligible = !empty($eligibility['eligible']);
        $cancelReason = $eligibility['reason'] ?? null;

        $conn->begin_transaction();
        try {
            // Re-check idempotency inside the transaction.
            $chk2 = $conn->prepare("
                SELECT id FROM room_weekly_reward_log
                WHERE room_id = ? AND week_start = ? AND reward_type = ?
                LIMIT 1
                FOR UPDATE
            ");
            if ($chk2) {
                $chk2->bind_param('iss', $roomId, $forWeekStart, $rewardType);
                $chk2->execute();
                if ($chk2->get_result()->num_rows > 0) {
                    $chk2->close();
                    $conn->rollback();
                    return [
                        'status' => 'already_processed',
                        'message' => 'Reward already processed for this week',
                        'week_start' => $forWeekStart,
                    ];
                }
                $chk2->close();
            }

            $credited = 0;
            $status = 'skipped';
            $message = 'Reward cancelled; weekly contribution reset';

            if ($eligible && $rewardGold > 0) {
                if (!rwl_credit_owner_gold($conn, $ownerId, $rewardGold)) {
                    throw new RuntimeException('Failed to credit gold wallet');
                }
                $credited = $rewardGold;
                $status = 'success';
                $message = '10% room owner weekly reward credited successfully';

                $description = "10% weekly room reward: room {$roomId}, week {$forWeekStart}";
                $audit = $conn->prepare("INSERT INTO coin_transactions
                    (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, room_id, description, created_at)
                    VALUES (0, ?, ?, 0, 'room_weekly_reward', ?, ?, UTC_TIMESTAMP())");
                if (!$audit) {
                    throw new RuntimeException('Failed to prepare weekly reward wallet audit');
                }
                $auditAmount = (float) $credited;
                $audit->bind_param('idis', $ownerId, $auditAmount, $roomId, $description);
                if (!$audit->execute()) {
                    throw new RuntimeException('Failed to record weekly reward wallet audit');
                }
                $audit->close();
            } elseif ($eligible && $rewardGold <= 0) {
                $status = 'skipped';
                $message = 'Zero contribution, no gold credited';
                $cancelReason = null;
            } else {
                $status = 'cancelled';
                $message = 'Reward cancelled: ' . ($cancelReason ?: 'ineligible');
                // Optional cancel note — keep quiet by default; uncomment path if product wants it.
                // rwl_send_assistant_notice($conn, $ownerId, 'Swan Star Assistant',
                //     "Dear User,\nYour Weekly Room Reward was cancelled for this week. The weekly contribution has been reset.");
            }

            // Always reset contribution for the settled week (paid or cancelled).
            rwl_reset_week_contribution($conn, $roomId, $forWeekStart);

            $levelReached = max(1, (int) ($progress['current_level'] ?? 1));
            $log = $conn->prepare('
                INSERT INTO room_weekly_reward_log
                    (room_id, user_id, week_start, level_reached, reward_type, reward_amount, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ');
            if (!$log) {
                throw new RuntimeException('Failed to prepare weekly reward settlement log');
            }
            $logAmt = (float) $credited;
            $log->bind_param('iisisd', $roomId, $ownerId, $forWeekStart, $levelReached, $rewardType, $logAmt);
            if (!$log->execute()) {
                throw new RuntimeException('Failed to record weekly reward settlement');
            }
            $log->close();

            $conn->commit();
            if ($credited > 0) {
                try {
                    $msgText = "Dear User,\nYour Weekly Room Reward Coins have been successfully added to your wallet. Please check your wallet balance.";
                    if (!rwl_send_assistant_notice($conn, $ownerId, 'Swan Star Assistant', $msgText)) {
                        error_log("Weekly room reward notice failed for room {$roomId}, week {$forWeekStart}");
                    }
                } catch (Throwable $noticeError) {
                    error_log("Weekly room reward notice failed for room {$roomId}, week {$forWeekStart}");
                }
            }
            return [
                'status' => $status,
                'owner_id' => $ownerId,
                'owner_name' => $roomMeta['owner_name'] ?? '',
                'room_id' => $roomId,
                'room_name' => $roomName,
                'week_start' => $forWeekStart,
                'week_end' => $weekEnd,
                'timezone' => $bounds['timezone'],
                'weekly_contribution' => $weeklyContribution,
                'reward_rate_percent' => 10,
                'reward_gold' => $credited,
                'available_reward' => $rewardGold,
                'cancel_reason' => $cancelReason,
                'message' => $message,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('rwl_reconcile_gift_progress_for_week')) {
    /** Sync gift_coins from gift_transactions for a specific week (settlement). */
    function rwl_reconcile_gift_progress_for_week(
        mysqli $conn,
        int $roomId,
        string $weekStart,
        string $weekEnd
    ): array {
        if ($roomId <= 0) {
            return [];
        }
        $progress = rwl_get_progress($conn, $roomId, $weekStart);
        if (!empty($progress['is_finalized']) && !empty($progress['rewards_distributed'])) {
            return $progress;
        }
        $fromTx = rwl_sum_gift_transactions_for_week($conn, $roomId, $weekStart, $weekEnd);
        $current = (float) ($progress['gift_coins'] ?? 0);
        $newGifts = $fromTx;
        if (abs($newGifts - $current) < 0.0001) {
            return $progress;
        }
        return rwl_apply_gift_coin_total($conn, $roomId, $newGifts, $weekStart);
    }
}

if (!function_exists('rwl_format_progress_response')) {
    /** Flutter Room Level tab + Lv chip payload. */
    function rwl_format_progress_response(mysqli $conn, int $roomId): array
    {
        rwl_sync_official_level_requirements($conn);
        // Catch up gift_coins from gift_transactions (HTTP gifts were previously missed).
        rwl_reconcile_gift_progress($conn, $roomId);
        $progress = rwl_get_progress($conn, $roomId);
        $roomMeta = rwl_get_room_meta($conn, $roomId);
        $currentLevel = max(0, (int) ($progress['current_level'] ?? 1));
        $nextLevelNum = min(16, $currentLevel + 1);
        $nextCfg = rwl_get_level_config($conn, $nextLevelNum) ?? [];

        $giftCurrent = (float) ($progress['gift_coins'] ?? 0);
        $gameCurrent = (int) ($progress['game_wins'] ?? 0);
        $giftTarget = (float) ($nextCfg['min_gift_coins'] ?? 0);
        $gameTarget = (int) ($nextCfg['min_game_wins'] ?? 0);

        if ($currentLevel >= 16) {
            $maxCfg = rwl_get_level_config($conn, 16) ?? [];
            $giftTarget = max($giftTarget, (float) ($maxCfg['min_gift_coins'] ?? 0));
            $gameTarget = max($gameTarget, (int) ($maxCfg['min_game_wins'] ?? 0));
        }

        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $roomTz = $bounds['timezone'];
        $roomCountry = rwl_room_country($conn, $roomId);

        // 10% Weekly Room Reward
        $weeklyContribution = (int) round($giftCurrent);
        $availableRewardGold = (int) floor($giftCurrent * 0.10);

        return [
            'room_id' => $roomId,
            'room_code' => $roomMeta['room_code'],
            'room_name' => $roomMeta['room_name'],
            'room_country' => $roomCountry,
            'owner_id' => $roomMeta['owner_id'] ?? 0,
            'owner_name' => $roomMeta['owner_name'] ?? '',
            'current_level' => $currentLevel,
            'next_level' => $nextLevelNum,
            'gift_coins_current' => $giftCurrent,
            'gift_coins_target' => $giftTarget,
            'gift_coins_percent' => rwl_percent($giftCurrent, $giftTarget),
            'game_exp_current' => $gameCurrent,
            'game_exp_target' => $gameTarget,
            'game_exp_percent' => rwl_percent((float) $gameCurrent, (float) $gameTarget),
            'game_metric' => 'wins',
            'reward_rate_percent' => 10,
            'weekly_contribution' => $weeklyContribution,
            'available_reward' => $availableRewardGold,
            'reward_gold' => $availableRewardGold,
            'week_start' => $progress['week_start'] ?? $bounds['week_start'],
            'week_end' => $progress['week_end'] ?? $bounds['week_end'],
            'timezone' => $roomTz,
            'reset_timezone_mode' => 'per_room_country',
            'reset_rule' => 'Every Monday 00:00 in room owner country timezone',
            'next_reset_at' => rwl_next_reset_at($roomTz),
            'upgrade_buttons' => 'display_only',
            'raw' => $progress,
        ];
    }
}

if (!function_exists('rwl_user_public')) {
    function rwl_user_public(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [
                'user_id' => 0,
                'name' => 'Unknown',
                'avatar' => null,
                'unique_user_id' => null,
            ];
        }
        $stmt = $conn->prepare('SELECT id, name, username, profile_url, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['user_id' => $userId, 'name' => 'User ' . $userId, 'avatar' => null, 'unique_user_id' => null];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['user_id' => $userId, 'name' => 'User ' . $userId, 'avatar' => null, 'unique_user_id' => null];
        }
        return [
            'user_id' => (int) $row['id'],
            'name' => $row['name'] ?: ($row['username'] ?? ('User ' . $userId)),
            'avatar' => $row['profile_url'] ?? null,
            'unique_user_id' => $row['unique_user_id'] ?? null,
        ];
    }
}

if (!function_exists('rwl_get_contribution')) {
    function rwl_get_contribution(mysqli $conn, int $roomId, int $userId): array
    {
        rwl_ensure_schema($conn);
        $bounds = rwl_week_bounds_for_room($conn, $roomId);
        $weekStart = $bounds['week_start'];
        $weekEnd = $bounds['week_end'];
        $roomTz = $bounds['timezone'];
        $listSize = rwl_contribution_list_size();
        [$startUtc, $endUtc] = rwl_gift_week_utc_bounds($weekStart, $weekEnd, $roomTz);

        // Real weekly diamond spend in this room (unit price × quantity). Not seeded/demo data.
        $hasQty = rwl_column_exists($conn, 'gift_transactions', 'quantity');
        $qtyExpr = $hasQty ? 'COALESCE(gt.quantity, 1)' : '1';
        $stmt = $conn->prepare("
            SELECT weekly_gifts.sender_id AS user_id, SUM(weekly_gifts.contribution_value) AS contribution_value
            FROM (
                SELECT gt.sender_id, gt.gift_price * {$qtyExpr} AS contribution_value
                FROM gift_transactions gt WHERE gt.room_id = ? AND gt.created_at >= ? AND gt.created_at < ?
                UNION ALL
                SELECT sender_id, hit_value AS contribution_value
                FROM lucky_gift_share_ledger WHERE room_id = ? AND created_at >= ? AND created_at < ?
            ) AS weekly_gifts
            GROUP BY weekly_gifts.sender_id
            ORDER BY contribution_value DESC, weekly_gifts.sender_id ASC
        ");
        $ranked = [];
        if ($stmt) {
            $stmt->bind_param('ississ', $roomId, $startUtc, $endUtc, $roomId, $startUtc, $endUtc);
            $stmt->execute();
            $res = $stmt->get_result();
            $rank = 0;
            while ($row = $res->fetch_assoc()) {
                $rank++;
                $uid = (int) $row['user_id'];
                $user = rwl_user_public($conn, $uid);
                $ranked[] = array_merge($user, [
                    'rank' => $rank,
                    'contribution_value' => (float) $row['contribution_value'],
                ]);
            }
            $stmt->close();
        }

        $totalContribution = array_sum(array_column($ranked, 'contribution_value'));
        $top3 = [];
        foreach (array_slice($ranked, 0, 3) as $row) {
            $top3[] = [
                'rank' => (int) $row['rank'],
                'user_id' => (int) $row['user_id'],
                'name' => $row['name'],
                'avatar' => $row['avatar'],
                'contribution_value' => (float) $row['contribution_value'],
            ];
        }

        $myRow = null;
        $myRank = null;
        foreach ($ranked as $row) {
            if ((int) $row['user_id'] === $userId) {
                $myRow = $row;
                $myRank = (int) $row['rank'];
                break;
            }
        }

        $isOnList = $myRank !== null && $myRank <= $listSize;
        $myValue = (float) ($myRow['contribution_value'] ?? 0);
        $myPercent = $totalContribution > 0 ? round(($myValue / $totalContribution) * 100, 2) : 0.0;

        // Reward list size = list_size (top N). Needed diamonds uses that same cutoff.
        $diamondsNeeded = 0.0;
        if (!$isOnList) {
            if (count($ranked) >= $listSize) {
                $cutoff = (float) ($ranked[$listSize - 1]['contribution_value'] ?? 0);
                $diamondsNeeded = max(0, round($cutoff - $myValue + 0.01, 2));
            } elseif ($myRank === null) {
                // List has empty slots — any positive spend qualifies (not last-place total).
                $diamondsNeeded = $myValue > 0 ? 0.0 : 1.0;
            }
        }

        $meUser = rwl_user_public($conn, $userId);
        $rankLabel = $myRank;
        if ($myRank !== null && $myRank > $listSize) {
            $rankLabel = $listSize . '+';
        }

        $message = $isOnList
            ? 'You are on the contribution list for this room this week.'
            : sprintf(
                'Your contribution rank in this room is not on the list. You need %s more diamonds spending to qualify for rewards.',
                number_format($diamondsNeeded, 0, '.', ',')
            );

        return [
            'room_id' => $roomId,
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'timezone' => $roomTz,
            'room_country' => rwl_room_country($conn, $roomId),
            'next_reset_at' => rwl_next_reset_at($roomTz),
            'list_size' => $listSize,
            'top3' => $top3,
            'me' => [
                'rank' => $rankLabel,
                'user_id' => $userId,
                'name' => $meUser['name'],
                'avatar' => $meUser['avatar'],
                'contribution_value' => $myValue,
                'contribution_percent' => $myPercent,
                'is_on_list' => $isOnList,
            ],
            'is_on_list' => $isOnList,
            'my_rank' => $myRank,
            'diamonds_needed_for_rewards' => $diamondsNeeded,
            'message' => $message,
            'total_contribution' => $totalContribution,
            // Aliases (same live values)
            'diamonds_needed' => $diamondsNeeded,
            'total_contribution_value' => $totalContribution,
        ];
    }
}

if (!function_exists('rwl_owner_badge_by_level')) {
    /** @return array<int,string|null> */
    function rwl_owner_badge_by_level(mysqli $conn): array
    {
        static $cache = null;
        if (is_array($cache)) {
            return $cache;
        }
        $cache = [];
        rwl_ensure_schema($conn);
        $whereActive = rwl_table_has_column($conn, 'room_weekly_owner_reward_rules', 'is_active')
            ? 'is_active = 1 AND'
            : '';
        try {
            $res = $conn->query("
                SELECT level_number, reward_slot, icon_url
                FROM room_weekly_owner_reward_rules
                WHERE {$whereActive}
                      reward_slot IN ('badge', 'room_cover_badge')
                  AND icon_url IS NOT NULL AND icon_url != ''
                ORDER BY FIELD(reward_slot, 'room_cover_badge', 'badge')
            ");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $lvl = (int) ($row['level_number'] ?? 0);
                    if ($lvl > 0 && empty($cache[$lvl])) {
                        $cache[$lvl] = (string) $row['icon_url'];
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return $cache;
    }
}

if (!function_exists('rwl_list_display_map')) {
    /**
     * Batch room-level + Top 1 fields for room list / join payloads.
     *
     * @param int[] $roomIds
     * @return array<int,array<string,mixed>>
     */
    function rwl_list_display_map(mysqli $conn, array $roomIds): array
    {
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds))));
        $out = [];
        foreach ($roomIds as $id) {
            $out[$id] = [
                'room_level' => 1,
                'room_level_badge' => null,
                'is_top_1_room' => false,
                'top_1_message' => null,
            ];
        }
        if ($roomIds === []) {
            return $out;
        }

        rwl_ensure_schema($conn);
        try {
            $weekStart = rwl_week_bounds()['week_start'];
            $idList = implode(',', $roomIds);
            $badges = rwl_owner_badge_by_level($conn);

            $res = $conn->query("
                SELECT room_id, current_level, gift_coins
                FROM room_weekly_progress
                WHERE week_start = '{$weekStart}'
                  AND room_id IN ({$idList})
            ");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rid = (int) $row['room_id'];
                    $level = max(1, min(16, (int) ($row['current_level'] ?? 1)));
                    $out[$rid]['room_level'] = $level;
                    $out[$rid]['room_level_badge'] = $badges[$level] ?? null;
                }
            }

            $top1Id = 0;
            $topStmt = $conn->prepare("
                SELECT room_id
                FROM room_weekly_progress
                WHERE week_start = ?
                ORDER BY current_level DESC, gift_coins DESC, room_id ASC
                LIMIT 1
            ");
            if ($topStmt) {
                $topStmt->bind_param('s', $weekStart);
                $topStmt->execute();
                $topRow = $topStmt->get_result()->fetch_assoc();
                $topStmt->close();
                $top1Id = (int) ($topRow['room_id'] ?? 0);
            }

            if ($top1Id > 0 && isset($out[$top1Id])) {
                $out[$top1Id]['is_top_1_room'] = true;
                $out[$top1Id]['top_1_message'] = 'Top 1 Room this week';
            }
        } catch (Throwable $e) {
        }

        return $out;
    }
}

if (!function_exists('rwl_attach_list_fields')) {
    function rwl_attach_list_fields(mysqli $conn, array $rooms): array
    {
        $ids = [];
        foreach ($rooms as $room) {
            $ids[] = (int) ($room['id'] ?? 0);
        }
        $map = rwl_list_display_map($conn, $ids);
        foreach ($rooms as &$room) {
            $id = (int) ($room['id'] ?? 0);
            if ($id > 0 && isset($map[$id])) {
                $room['room_level'] = (int) $map[$id]['room_level'];
                $room['room_level_badge'] = $map[$id]['room_level_badge'];
                $room['is_top_1_room'] = (bool) $map[$id]['is_top_1_room'];
                $room['top_1_message'] = $map[$id]['top_1_message'];
            } else {
                $room['room_level'] = (int) ($room['room_level'] ?? 1);
                $room['room_level_badge'] = $room['room_level_badge'] ?? null;
                $room['is_top_1_room'] = (bool) ($room['is_top_1_room'] ?? false);
                $room['top_1_message'] = $room['top_1_message'] ?? null;
            }
        }
        unset($room);
        return $rooms;
    }
}

if (!function_exists('rwl_room_display_fields')) {
    function rwl_room_display_fields(mysqli $conn, int $roomId): array
    {
        $map = rwl_list_display_map($conn, [$roomId]);
        return $map[$roomId] ?? [
            'room_level' => 1,
            'room_level_badge' => null,
            'is_top_1_room' => false,
            'top_1_message' => null,
        ];
    }
}

if (!function_exists('rwl_json')) {
    function rwl_json(int $code, array $payload): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
