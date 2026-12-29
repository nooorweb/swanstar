<?php
/**
 * Invite Friends income.
 * Game = coins invited friends win in games.
 * Recharge = Play billing credits plus merchant/recharge coin transfers.
 * A day runs 00:00–24:00 in the inviter's country timezone.
 * Rate is 0.1% of that day's total.
 * Yesterday's reward is collected once. The one-time 1,000 gold invite reward is unchanged.
 */

if (!defined('INVITE_INCOME_TIER')) {
    define('INVITE_INCOME_TIER', 100000000);
}
if (!defined('INVITE_INCOME_RATE_LOW')) {
    define('INVITE_INCOME_RATE_LOW', 0.001);
}
if (!defined('INVITE_INCOME_RATE_HIGH')) {
    define('INVITE_INCOME_RATE_HIGH', 0.001);
}

if (!function_exists('invite_income_primary_zones')) {
    /** Countries with several timezones: use the main population zone. */
    function invite_income_primary_zones(): array
    {
        return [
            'US' => 'America/New_York',
            'CA' => 'America/Toronto',
            'AU' => 'Australia/Sydney',
            'BR' => 'America/Sao_Paulo',
            'RU' => 'Europe/Moscow',
            'MX' => 'America/Mexico_City',
            'ID' => 'Asia/Jakarta',
            'KZ' => 'Asia/Almaty',
            'CL' => 'America/Santiago',
            'PT' => 'Europe/Lisbon',
            'ES' => 'Europe/Madrid',
            'CD' => 'Africa/Kinshasa',
            'MN' => 'Asia/Ulaanbaatar',
        ];
    }
}

if (!function_exists('invite_income_timezone')) {
    function invite_income_timezone(?string $country): DateTimeZone
    {
        $raw = trim((string) $country);
        if ($raw !== '' && !function_exists('game_win_normalize_country')) {
            $helper = __DIR__ . '/game_win_helper.php';
            if (is_file($helper)) {
                require_once $helper;
            }
        }
        $iso = function_exists('game_win_normalize_country')
            ? game_win_normalize_country($raw)
            : strtoupper($raw);
        if (strlen($iso) !== 2) {
            return new DateTimeZone('UTC');
        }
        $primary = invite_income_primary_zones();
        $name = $primary[$iso] ?? '';
        if ($name === '') {
            $list = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $iso);
            $name = $list[0] ?? '';
        }
        if ($name === '') {
            return new DateTimeZone('UTC');
        }
        try {
            return new DateTimeZone($name);
        } catch (Exception $e) {
            return new DateTimeZone('UTC');
        }
    }
}

if (!function_exists('invite_income_day_label')) {
    function invite_income_day_label(DateTimeZone $tz): string
    {
        $now = new DateTime('now', $tz);
        $offset = $now->format('P');
        $name = $tz->getName();
        $slash = strrpos($name, '/');
        $city = str_replace('_', ' ', $slash === false ? $name : substr($name, $slash + 1));
        return '00:00 ' . $city . ' (UTC' . $offset . ')';
    }
}

if (!function_exists('invite_income_use_utc')) {
    function invite_income_use_utc(mysqli $conn): void
    {
        $conn->query("SET time_zone = '+00:00'");
    }
}

if (!function_exists('invite_income_bounds')) {
    /** @return array{today:string,yesterday:string,yday_start:string,today_start:string,tomorrow_start:string} */
    function invite_income_bounds(DateTimeZone $tz): array
    {
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $yesterday = (clone $today)->modify('-1 day');
        $tomorrow = (clone $today)->modify('+1 day');
        $utc = new DateTimeZone('UTC');
        return [
            'today' => $today->format('Y-m-d'),
            'yesterday' => $yesterday->format('Y-m-d'),
            'yday_start' => (clone $yesterday)->setTimezone($utc)->format('Y-m-d H:i:s'),
            'today_start' => (clone $today)->setTimezone($utc)->format('Y-m-d H:i:s'),
            'tomorrow_start' => (clone $tomorrow)->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('invite_income_ensure_schema')) {
    function invite_income_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS invite_income_claims (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                reward_date DATE NOT NULL,
                income_type VARCHAR(16) NOT NULL,
                base_amount BIGINT NOT NULL,
                rate_label VARCHAR(8) NOT NULL,
                coins INT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_invite_income_claim (user_id, reward_date, income_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $done = true;
    }
}

if (!function_exists('invite_income_table_exists')) {
    function invite_income_table_exists(mysqli $conn, string $table): bool
    {
        $safe = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        return $res && $res->num_rows > 0;
    }
}

if (!function_exists('invite_income_rate')) {
    /** @return array{rate:float,label:string} */
    function invite_income_rate(int $base): array
    {
        return ['rate' => INVITE_INCOME_RATE_LOW, 'label' => '0.1%'];
    }
}

if (!function_exists('invite_income_reward')) {
    function invite_income_reward(int $base): int
    {
        $rate = invite_income_rate($base);
        return (int) floor($base * $rate['rate']);
    }
}

if (!function_exists('invite_income_formula')) {
    function invite_income_formula(int $base): string
    {
        $rate = invite_income_rate($base);
        return number_format(invite_income_reward($base)) . '(' . number_format($base) . '×' . $rate['label'] . ')';
    }
}

if (!function_exists('invite_income_progress')) {
    function invite_income_progress(int $base): float
    {
        if ($base <= 0) {
            return 0.0;
        }
        return min(100.0, ($base / INVITE_INCOME_TIER) * 100);
    }
}

if (!function_exists('invite_income_profile_url')) {
    function invite_income_profile_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return 'https://swanstarvoice.online/' . ltrim($path, '/');
    }
}

if (!function_exists('invite_income_display_name')) {
    function invite_income_display_name(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        $username = trim((string) ($row['username'] ?? ''));
        return $username !== '' ? $username : 'User';
    }
}

if (!function_exists('invite_income_format_time')) {
    function invite_income_format_time(?string $utcTime, DateTimeZone $tz): string
    {
        $utcTime = trim((string) $utcTime);
        if ($utcTime === '') {
            return '';
        }
        try {
            $dt = new DateTime($utcTime, new DateTimeZone('UTC'));
            $dt->setTimezone($tz);
            return $dt->format('Y-m-d H:i');
        } catch (Exception $e) {
            return $utcTime;
        }
    }
}

if (!function_exists('invite_income_ensure_code')) {
    function invite_income_ensure_code(mysqli $conn, int $userId, ?string $current): string
    {
        $current = trim((string) $current);
        if ($current !== '' || $userId <= 0) {
            return $current;
        }
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
            $check = $conn->prepare('SELECT 1 FROM users WHERE my_referral_code = ? LIMIT 1');
            if (!$check) {
                return '';
            }
            $check->bind_param('s', $code);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();
        } while ($exists);

        $update = $conn->prepare('UPDATE users SET my_referral_code = ? WHERE id = ? AND (my_referral_code IS NULL OR my_referral_code = \'\')');
        if (!$update) {
            return '';
        }
        $update->bind_param('si', $code, $userId);
        $update->execute();
        $saved = $update->affected_rows > 0;
        $update->close();
        if ($saved) {
            return $code;
        }
        $again = $conn->prepare('SELECT my_referral_code FROM users WHERE id = ? LIMIT 1');
        if (!$again) {
            return '';
        }
        $again->bind_param('i', $userId);
        $again->execute();
        $row = $again->get_result()->fetch_assoc();
        $again->close();
        return trim((string) ($row['my_referral_code'] ?? ''));
    }
}

if (!function_exists('invite_income_sum_pair')) {
    /**
     * @param list<int> $ids
     * @return array<int,array{today:int,yesterday:int}>
     */
    function invite_income_sum_pair(mysqli $conn, string $sql, array $ids, array $bounds): array
    {
        $out = [];
        if (!$ids) {
            return $out;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare(sprintf($sql, $placeholders));
        if (!$stmt) {
            return $out;
        }
        $types = 'ssss' . str_repeat('i', count($ids));
        $params = [
            $bounds['today_start'],
            $bounds['tomorrow_start'],
            $bounds['yday_start'],
            $bounds['today_start'],
        ];
        foreach ($ids as $id) {
            $params[] = $id;
        }
        $params[] = $bounds['yday_start'];
        $params[] = $bounds['tomorrow_start'];
        $types .= 'ss';
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $out[(int) $row['user_id']] = [
                'today' => (int) $row['today_amt'],
                'yesterday' => (int) $row['yday_amt'],
            ];
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('invite_income_merge_pairs')) {
    function invite_income_merge_pairs(array $into, array $extra): array
    {
        foreach ($extra as $uid => $pair) {
            $uid = (int) $uid;
            if (!isset($into[$uid])) {
                $into[$uid] = ['today' => 0, 'yesterday' => 0];
            }
            $into[$uid]['today'] += (int) $pair['today'];
            $into[$uid]['yesterday'] += (int) $pair['yesterday'];
        }
        return $into;
    }
}

if (!function_exists('invite_income_game_by_user')) {
    function invite_income_game_by_user(mysqli $conn, array $ids, array $bounds): array
    {
        $out = [];
        if (!$ids) {
            return $out;
        }
        if (invite_income_table_exists($conn, 'game_transactions')) {
            $sql = "
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN coins_change ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN coins_change ELSE 0 END), 0) AS yday_amt
                FROM game_transactions
                WHERE coins_change > 0
                  AND type NOT IN ('consume', 'bet', 'loss', 'refund')
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ";
            $out = invite_income_merge_pairs($out, invite_income_sum_pair($conn, $sql, $ids, $bounds));
        } elseif (invite_income_table_exists($conn, 'game_match_wins')) {
            $sql = '
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN win_coins ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN win_coins ELSE 0 END), 0) AS yday_amt
                FROM game_match_wins
                WHERE win_coins > 0
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ';
            $out = invite_income_merge_pairs($out, invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        foreach (['hiveplay_transactions', 'hiveplay_transactions_archive'] as $table) {
            if (!invite_income_table_exists($conn, $table)) {
                continue;
            }
            $sql = "
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN currency_diff ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN currency_diff ELSE 0 END), 0) AS yday_amt
                FROM {$table}
                WHERE currency_diff > 0
                  AND LOWER(COALESCE(diff_msg, '')) NOT REGEXP 'refund|cancel|return|rollback|revert|void'
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ";
            $out = invite_income_merge_pairs($out, invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        if (invite_income_table_exists($conn, 'fahswe_settlements')) {
            $sql = '
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN FLOOR(payout_minor / 100) ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN FLOOR(payout_minor / 100) ELSE 0 END), 0) AS yday_amt
                FROM fahswe_settlements
                WHERE net_minor > 0 AND payout_minor > 0
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ';
            $out = invite_income_merge_pairs($out, invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        if (invite_income_table_exists($conn, 'leadercc_orders')) {
            $sql = "
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN FLOOR(coin_delta) ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN FLOOR(coin_delta) ELSE 0 END), 0) AS yday_amt
                FROM leadercc_orders
                WHERE coin_delta > 0 AND order_type LIKE '2:%%'
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ";
            $out = invite_income_merge_pairs($out, invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        return $out;
    }
}

if (!function_exists('invite_income_recharge_by_user')) {
    function invite_income_recharge_by_user(mysqli $conn, array $ids, array $bounds): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['today' => 0, 'yesterday' => 0];
        }
        if (!$ids) {
            return [];
        }
        $add = function (array $rows) use (&$out): void {
            foreach ($rows as $uid => $pair) {
                if (!isset($out[$uid])) {
                    $out[$uid] = ['today' => 0, 'yesterday' => 0];
                }
                $out[$uid]['today'] += $pair['today'];
                $out[$uid]['yesterday'] += $pair['yesterday'];
            }
        };
        if (invite_income_table_exists($conn, 'play_iap_orders')) {
            $sql = "
                SELECT user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN coins_credited ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN coins_credited ELSE 0 END), 0) AS yday_amt
                FROM play_iap_orders
                WHERE status IN ('credited', 'completed', 'success')
                  AND user_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY user_id
            ";
            $add(invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        if (invite_income_table_exists($conn, 'coin_transactions')) {
            $sql = "
                SELECT receiver_id AS user_id,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN gold_coins_sent ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN gold_coins_sent ELSE 0 END), 0) AS yday_amt
                FROM coin_transactions
                WHERE transaction_type IN ('merchant_to_user', 'recharge')
                  AND receiver_id IN (%s)
                  AND created_at >= ? AND created_at < ?
                GROUP BY receiver_id
            ";
            $add(invite_income_sum_pair($conn, $sql, $ids, $bounds));
        }
        return $out;
    }
}

if (!function_exists('invite_income_match_sql')) {
    function invite_income_match_sql(string $alias, int $codeCount): string
    {
        if (function_exists('referral_friend_sql')) {
            return referral_friend_sql($alias, $codeCount);
        }
        return $alias . '.id <> ? AND ' . $alias . '.id IN (SELECT user_id FROM invite_binds WHERE inviter_id = ?)';
    }
}

if (!function_exists('invite_income_joined_totals')) {
    /** @param array{0:string,1:string,2:string} $codes @return array{today:int,yesterday:int} */
    function invite_income_joined_totals(mysqli $conn, string $sql, array $codes, int $inviterId, array $bounds): array
    {
        $zero = ['today' => 0, 'yesterday' => 0];
        if ($inviterId <= 0) {
            return $zero;
        }
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return $zero;
        }
        $types = 'ssssii' . str_repeat('s', count($codes)) . 'ss';
        $params = [
            $bounds['today_start'],
            $bounds['tomorrow_start'],
            $bounds['yday_start'],
            $bounds['today_start'],
            $inviterId,
            $inviterId,
        ];
        foreach ($codes as $code) {
            $params[] = $code;
        }
        $params[] = $bounds['yday_start'];
        $params[] = $bounds['tomorrow_start'];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $zero;
        }
        return [
            'today' => (int) $row['today_amt'],
            'yesterday' => (int) $row['yday_amt'],
        ];
    }
}

if (!function_exists('invite_income_all_game')) {
    function invite_income_all_game(mysqli $conn, array $codes, int $inviterId, array $bounds): array
    {
        $total = ['today' => 0, 'yesterday' => 0];
        $add = static function (array $part) use (&$total): void {
            $total['today'] += (int) $part['today'];
            $total['yesterday'] += (int) $part['yesterday'];
        };
        $friend = invite_income_match_sql('u', count($codes));
        if (invite_income_table_exists($conn, 'game_transactions')) {
            $add(invite_income_joined_totals($conn, '
                SELECT COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.coins_change ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.coins_change ELSE 0 END), 0) AS yday_amt
                FROM game_transactions gt
                INNER JOIN users u ON u.id = gt.user_id
                WHERE gt.coins_change > 0
                  AND gt.type NOT IN (\'consume\', \'bet\', \'loss\', \'refund\')
                  AND ' . $friend . '
                  AND gt.created_at >= ? AND gt.created_at < ?
            ', $codes, $inviterId, $bounds));
        } elseif (invite_income_table_exists($conn, 'game_match_wins')) {
            $add(invite_income_joined_totals($conn, '
                SELECT COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.win_coins ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.win_coins ELSE 0 END), 0) AS yday_amt
                FROM game_match_wins gt
                INNER JOIN users u ON u.id = gt.user_id
                WHERE gt.win_coins > 0
                  AND ' . $friend . '
                  AND gt.created_at >= ? AND gt.created_at < ?
            ', $codes, $inviterId, $bounds));
        }
        foreach (['hiveplay_transactions', 'hiveplay_transactions_archive'] as $table) {
            if (!invite_income_table_exists($conn, $table)) {
                continue;
            }
            $add(invite_income_joined_totals($conn, '
                SELECT COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.currency_diff ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN gt.currency_diff ELSE 0 END), 0) AS yday_amt
                FROM ' . $table . ' gt
                INNER JOIN users u ON u.id = gt.user_id
                WHERE gt.currency_diff > 0
                  AND LOWER(COALESCE(gt.diff_msg, \'\')) NOT REGEXP \'refund|cancel|return|rollback|revert|void\'
                  AND ' . $friend . '
                  AND gt.created_at >= ? AND gt.created_at < ?
            ', $codes, $inviterId, $bounds));
        }
        if (invite_income_table_exists($conn, 'fahswe_settlements')) {
            $add(invite_income_joined_totals($conn, '
                SELECT COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN FLOOR(gt.payout_minor / 100) ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN FLOOR(gt.payout_minor / 100) ELSE 0 END), 0) AS yday_amt
                FROM fahswe_settlements gt
                INNER JOIN users u ON u.id = gt.user_id
                WHERE gt.net_minor > 0 AND gt.payout_minor > 0
                  AND ' . $friend . '
                  AND gt.created_at >= ? AND gt.created_at < ?
            ', $codes, $inviterId, $bounds));
        }
        if (invite_income_table_exists($conn, 'leadercc_orders')) {
            $add(invite_income_joined_totals($conn, '
                SELECT COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN FLOOR(gt.coin_delta) ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN gt.created_at >= ? AND gt.created_at < ? THEN FLOOR(gt.coin_delta) ELSE 0 END), 0) AS yday_amt
                FROM leadercc_orders gt
                INNER JOIN users u ON u.id = gt.user_id
                WHERE gt.coin_delta > 0 AND gt.order_type LIKE \'2:%\'
                  AND ' . $friend . '
                  AND gt.created_at >= ? AND gt.created_at < ?
            ', $codes, $inviterId, $bounds));
        }
        return $total;
    }
}

if (!function_exists('invite_income_all_recharge')) {
    function invite_income_all_recharge(mysqli $conn, array $codes, int $inviterId, array $bounds): array
    {
        $total = ['today' => 0, 'yesterday' => 0];
        if ($inviterId <= 0) {
            return $total;
        }
        if (invite_income_table_exists($conn, 'play_iap_orders')) {
            $part = invite_income_joined_totals($conn, "
                SELECT COALESCE(SUM(CASE WHEN p.created_at >= ? AND p.created_at < ? THEN p.coins_credited ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN p.created_at >= ? AND p.created_at < ? THEN p.coins_credited ELSE 0 END), 0) AS yday_amt
                FROM play_iap_orders p
                INNER JOIN users u ON u.id = p.user_id
                WHERE p.status IN ('credited', 'completed', 'success')
                  AND " . invite_income_match_sql('u', count($codes)) . "
                  AND p.created_at >= ? AND p.created_at < ?
            ", $codes, $inviterId, $bounds);
            $total['today'] += $part['today'];
            $total['yesterday'] += $part['yesterday'];
        }
        if (invite_income_table_exists($conn, 'coin_transactions')) {
            $part = invite_income_joined_totals($conn, "
                SELECT COALESCE(SUM(CASE WHEN c.created_at >= ? AND c.created_at < ? THEN c.gold_coins_sent ELSE 0 END), 0) AS today_amt,
                       COALESCE(SUM(CASE WHEN c.created_at >= ? AND c.created_at < ? THEN c.gold_coins_sent ELSE 0 END), 0) AS yday_amt
                FROM coin_transactions c
                INNER JOIN users u ON u.id = c.receiver_id
                WHERE c.transaction_type IN ('merchant_to_user', 'recharge')
                  AND " . invite_income_match_sql('u', count($codes)) . "
                  AND c.created_at >= ? AND c.created_at < ?
            ", $codes, $inviterId, $bounds);
            $total['today'] += $part['today'];
            $total['yesterday'] += $part['yesterday'];
        }
        return $total;
    }
}

if (!function_exists('invite_income_period')) {
    /** @return array{today:int,yesterday:int,today_reward:int,yesterday_reward:int,today_rate:string,yesterday_rate:string,today_formula:string,yesterday_formula:string,progress:float} */
    function invite_income_period(int $today, int $yesterday): array
    {
        return [
            'today' => $today,
            'yesterday' => $yesterday,
            'today_reward' => invite_income_reward($today),
            'yesterday_reward' => invite_income_reward($yesterday),
            'today_rate' => invite_income_rate($today)['label'],
            'yesterday_rate' => invite_income_rate($yesterday)['label'],
            'today_formula' => invite_income_formula($today),
            'yesterday_formula' => invite_income_formula($yesterday),
            'progress' => invite_income_progress($today),
        ];
    }
}

if (!function_exists('invite_income_claimed')) {
    /** @return array<string,bool> */
    function invite_income_claimed(mysqli $conn, int $userId, string $rewardDate): array
    {
        $claimed = ['game' => false, 'recharge' => false];
        $stmt = $conn->prepare('SELECT income_type FROM invite_income_claims WHERE user_id = ? AND reward_date = ?');
        if (!$stmt) {
            return $claimed;
        }
        $stmt->bind_param('is', $userId, $rewardDate);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $type = (string) ($row['income_type'] ?? '');
            if (isset($claimed[$type])) {
                $claimed[$type] = true;
            }
        }
        $stmt->close();
        return $claimed;
    }
}

if (!function_exists('invite_income_tz_offset')) {
    function invite_income_tz_offset(DateTimeZone $tz): string
    {
        $seconds = (new DateTime('now', $tz))->getOffset();
        $sign = $seconds < 0 ? '-' : '+';
        $seconds = abs($seconds);
        return sprintf('%s%02d:%02d', $sign, intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}

if (!function_exists('invite_income_sum_days')) {
    /** @return array<string,int> */
    function invite_income_sum_days(mysqli $conn, string $sql, array $codes, int $inviterId, string $offset, string $rangeStart, string $rangeEnd): array
    {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $types = 'sii' . str_repeat('s', count($codes)) . 'ss';
        $params = [$offset, $inviterId, $inviterId];
        foreach ($codes as $code) {
            $params[] = $code;
        }
        $params[] = $rangeStart;
        $params[] = $rangeEnd;
        $stmt->bind_param($types, ...$params);
        $out = [];
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $day = (string) ($row['reward_day'] ?? '');
                    if ($day === '') {
                        continue;
                    }
                    $out[$day] = ($out[$day] ?? 0) + (int) $row['amt'];
                }
            }
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('invite_income_merge_days')) {
    function invite_income_merge_days(array $into, array $extra): array
    {
        foreach ($extra as $day => $amount) {
            $into[$day] = ($into[$day] ?? 0) + (int) $amount;
        }
        return $into;
    }
}

if (!function_exists('invite_income_amount_by_day')) {
    /** @return array<string,int> */
    function invite_income_amount_by_day(mysqli $conn, string $kind, array $codes, int $inviterId, DateTimeZone $tz): array
    {
        $out = [];
        if ($inviterId <= 0 || $codes === []) {
            return $out;
        }
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $utc = new DateTimeZone('UTC');
        $rangeStart = (clone $today)->modify('-13 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $rangeEnd = (clone $today)->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $offset = invite_income_tz_offset($tz);
        $friend = invite_income_match_sql('u', count($codes));
        $queries = [];
        if ($kind === 'game') {
            if (invite_income_table_exists($conn, 'game_transactions')) {
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(gt.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(gt.coins_change), 0) AS amt
                    FROM game_transactions gt
                    INNER JOIN users u ON u.id = gt.user_id
                    WHERE gt.coins_change > 0
                      AND gt.type NOT IN (\'consume\', \'bet\', \'loss\', \'refund\')
                      AND ' . $friend . '
                      AND gt.created_at >= ? AND gt.created_at < ?
                    GROUP BY reward_day
                ';
            }
            foreach (['hiveplay_transactions', 'hiveplay_transactions_archive'] as $table) {
                if (!invite_income_table_exists($conn, $table)) {
                    continue;
                }
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(gt.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(gt.currency_diff), 0) AS amt
                    FROM ' . $table . ' gt
                    INNER JOIN users u ON u.id = gt.user_id
                    WHERE gt.currency_diff > 0
                      AND LOWER(COALESCE(gt.diff_msg, \'\')) NOT REGEXP \'refund|cancel|return|rollback|revert|void\'
                      AND ' . $friend . '
                      AND gt.created_at >= ? AND gt.created_at < ?
                    GROUP BY reward_day
                ';
            }
            if (invite_income_table_exists($conn, 'fahswe_settlements')) {
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(gt.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(FLOOR(gt.payout_minor / 100)), 0) AS amt
                    FROM fahswe_settlements gt
                    INNER JOIN users u ON u.id = gt.user_id
                    WHERE gt.net_minor > 0 AND gt.payout_minor > 0
                      AND ' . $friend . '
                      AND gt.created_at >= ? AND gt.created_at < ?
                    GROUP BY reward_day
                ';
            }
            if (invite_income_table_exists($conn, 'leadercc_orders')) {
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(gt.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(FLOOR(gt.coin_delta)), 0) AS amt
                    FROM leadercc_orders gt
                    INNER JOIN users u ON u.id = gt.user_id
                    WHERE gt.coin_delta > 0 AND gt.order_type LIKE \'2:%\'
                      AND ' . $friend . '
                      AND gt.created_at >= ? AND gt.created_at < ?
                    GROUP BY reward_day
                ';
            }
        } else {
            if (invite_income_table_exists($conn, 'play_iap_orders')) {
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(p.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(p.coins_credited), 0) AS amt
                    FROM play_iap_orders p
                    INNER JOIN users u ON u.id = p.user_id
                    WHERE p.status IN (\'credited\', \'completed\', \'success\')
                      AND ' . $friend . '
                      AND p.created_at >= ? AND p.created_at < ?
                    GROUP BY reward_day
                ';
            }
            if (invite_income_table_exists($conn, 'coin_transactions')) {
                $queries[] = '
                    SELECT DATE(CONVERT_TZ(c.created_at, \'+00:00\', ?)) AS reward_day,
                           COALESCE(SUM(c.gold_coins_sent), 0) AS amt
                    FROM coin_transactions c
                    INNER JOIN users u ON u.id = c.receiver_id
                    WHERE c.transaction_type IN (\'merchant_to_user\', \'recharge\')
                      AND ' . $friend . '
                      AND c.created_at >= ? AND c.created_at < ?
                    GROUP BY reward_day
                ';
            }
        }
        foreach ($queries as $sql) {
            $out = invite_income_merge_days($out, invite_income_sum_days($conn, $sql, $codes, $inviterId, $offset, $rangeStart, $rangeEnd));
        }
        return $out;
    }
}

if (!function_exists('invite_income_collected')) {
    /** @return array{game:int,recharge:int,game_dates:array<string,bool>,recharge_dates:array<string,bool>} */
    function invite_income_collected(mysqli $conn, int $userId): array
    {
        $out = ['game' => 0, 'recharge' => 0, 'game_dates' => [], 'recharge_dates' => []];
        $stmt = $conn->prepare('SELECT income_type, reward_date, coins FROM invite_income_claims WHERE user_id = ?');
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param('i', $userId);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $type = (string) ($row['income_type'] ?? '');
                    if ($type !== 'game' && $type !== 'recharge') {
                        continue;
                    }
                    $out[$type] += (int) $row['coins'];
                    $date = (string) ($row['reward_date'] ?? '');
                    if ($date !== '') {
                        $out[$type . '_dates'][$date] = true;
                    }
                }
            }
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('invite_income_history_rows')) {
    function invite_income_history_rows(DateTimeZone $tz, array $amounts, array $claimedDates): array
    {
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $todayKey = $today->format('Y-m-d');
        $rows = [];
        for ($i = 0; $i < 14; $i++) {
            $day = (clone $today)->modify('-' . $i . ' day');
            $key = $day->format('Y-m-d');
            $base = (int) ($amounts[$key] ?? 0);
            $reward = invite_income_reward($base);
            $claimed = !empty($claimedDates[$key]);
            if ($i > 1 && $base <= 0 && !$claimed) {
                continue;
            }
            if ($i === 0) {
                $label = 'Today';
            } elseif ($i === 1) {
                $label = 'Yesterday';
            } else {
                $label = $day->format('M j');
            }
            $rows[] = [
                'date' => $key,
                'label' => $label,
                'base' => $base,
                'reward' => $reward,
                'rate' => invite_income_rate($base)['label'],
                'formula' => invite_income_formula($base),
                'claimed' => $claimed,
                'can_claim' => $key !== $todayKey && !$claimed && $reward > 0,
            ];
        }
        return $rows;
    }
}

if (!function_exists('invite_income_load')) {
    function invite_income_load(mysqli $conn, int $userId): array
    {
        invite_income_use_utc($conn);
        invite_income_ensure_schema($conn);
        $tz = new DateTimeZone('UTC');
        $bounds = invite_income_bounds($tz);
        $emptyPeriod = invite_income_period(0, 0);
        $payload = [
            'found' => false,
            'user_id' => $userId,
            'viewer' => null,
            'timezone' => $tz->getName(),
            'day_label' => invite_income_day_label($tz),
            'code' => '',
            'inviter' => null,
            'friends' => [],
            'game' => $emptyPeriod,
            'recharge' => $emptyPeriod,
            'claimed' => ['game' => false, 'recharge' => false],
            'yesterday' => $bounds['yesterday'],
        ];
        if ($userId <= 0) {
            return $payload;
        }

        $stmt = $conn->prepare('SELECT id, name, username, country, unique_user_id, profile_url, my_referral_code, user_referral_code FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $payload;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $me = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$me) {
            return $payload;
        }
        $payload['found'] = true;
        $tz = invite_income_timezone($me['country'] ?? '');
        $bounds = invite_income_bounds($tz);
        $payload['timezone'] = $tz->getName();
        $payload['day_label'] = invite_income_day_label($tz);
        $payload['yesterday'] = $bounds['yesterday'];
        $payload['viewer'] = [
            'name' => invite_income_display_name($me),
            'profile_url' => invite_income_profile_url($me['profile_url'] ?? ''),
        ];
        $payload['code'] = function_exists('referral_public_code')
            ? referral_public_code($me)
            : trim((string) ($me['unique_user_id'] ?? ''));
        $matchCodes = function_exists('referral_collect_codes')
            ? referral_collect_codes($conn, $me)
            : [$payload['code'] !== '' ? $payload['code'] : '__no_invite_code__'];

        $used = strtoupper(trim((string) ($me['user_referral_code'] ?? '')));
        if ($used !== '' && function_exists('referral_find_inviter')) {
            $invRow = referral_find_inviter($conn, $used);
            if ($invRow && (int) $invRow['id'] !== $userId) {
                $payload['inviter'] = [
                    'name' => invite_income_display_name($invRow),
                    'unique_id' => (string) ($invRow['unique_id'] ?? ''),
                    'profile_url' => invite_income_profile_url($invRow['profile_url'] ?? ''),
                ];
            }
        }

        $friends = [];
        if (function_exists('referral_ensure_bind_schema')) {
            referral_ensure_bind_schema($conn);
        }
        if (function_exists('referral_backfill_binds')) {
            referral_backfill_binds($conn, $userId, $matchCodes);
        }
        $friendSql = invite_income_match_sql('u', count($matchCodes));
        $list = $conn->prepare('
            SELECT u.id, u.name, u.username, u.unique_user_id, u.profile_url,
                   COALESCE(b.applied_at, u.created_at) AS invited_at
            FROM users u
            LEFT JOIN invite_binds b ON b.user_id = u.id
            WHERE ' . $friendSql . '
            ORDER BY invited_at DESC, u.id DESC
            LIMIT 100
        ');
        $listReady = false;
        $listTypes = 'ii' . str_repeat('s', count($matchCodes));
        $listParams = [$userId, $userId];
        foreach ($matchCodes as $matchCode) {
            $listParams[] = $matchCode;
        }
        if ($list) {
            $list->bind_param($listTypes, ...$listParams);
            $listReady = $list->execute();
            if (!$listReady) {
                $list->close();
                $list = null;
            }
        }
        if (!$listReady) {
            $placeholders = implode(',', array_fill(0, count($matchCodes), '?'));
            $list = $conn->prepare('
                SELECT id, name, username, unique_user_id, profile_url, created_at AS invited_at
                FROM users
                WHERE id <> ?
                  AND TRIM(user_referral_code) <> \'\'
                  AND UPPER(TRIM(user_referral_code)) IN (' . $placeholders . ')
                ORDER BY created_at DESC, id DESC
                LIMIT 100
            ');
            if ($list) {
                $fallbackTypes = 'i' . str_repeat('s', count($matchCodes));
                $fallbackParams = [$userId];
                foreach ($matchCodes as $matchCode) {
                    $fallbackParams[] = $matchCode;
                }
                $list->bind_param($fallbackTypes, ...$fallbackParams);
                $listReady = $list->execute();
            }
        }
        if ($list && $listReady) {
            $res = $list->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $friends[(int) $row['id']] = $row;
                }
            }
        }
        if ($list) {
            $list->close();
        }

        $ids = array_keys($friends);
        $games = invite_income_game_by_user($conn, $ids, $bounds);
        $recharges = invite_income_recharge_by_user($conn, $ids, $bounds);
        $allGame = invite_income_all_game($conn, $matchCodes, $userId, $bounds);
        $allRecharge = invite_income_all_recharge($conn, $matchCodes, $userId, $bounds);
        $rows = [];
        foreach ($friends as $id => $row) {
            $game = $games[$id] ?? ['today' => 0, 'yesterday' => 0];
            $recharge = $recharges[$id] ?? ['today' => 0, 'yesterday' => 0];
            $rows[] = [
                'name' => invite_income_display_name($row),
                'unique_id' => (string) ($row['unique_user_id'] ?? ''),
                'profile_url' => invite_income_profile_url($row['profile_url'] ?? ''),
                'invited_at' => invite_income_format_time($row['invited_at'] ?? '', $tz),
                'game_today' => $game['today'],
                'game_yesterday' => $game['yesterday'],
                'recharge_today' => $recharge['today'],
                'recharge_yesterday' => $recharge['yesterday'],
            ];
        }
        $collected = invite_income_collected($conn, $userId);
        $gameDays = invite_income_amount_by_day($conn, 'game', $matchCodes, $userId, $tz);
        $rechargeDays = invite_income_amount_by_day($conn, 'recharge', $matchCodes, $userId, $tz);
        $gameDays[$bounds['today']] = $allGame['today'];
        $gameDays[$bounds['yesterday']] = $allGame['yesterday'];
        $rechargeDays[$bounds['today']] = $allRecharge['today'];
        $rechargeDays[$bounds['yesterday']] = $allRecharge['yesterday'];
        $payload['friends'] = $rows;
        $payload['game'] = invite_income_period($allGame['today'], $allGame['yesterday']);
        $payload['recharge'] = invite_income_period($allRecharge['today'], $allRecharge['yesterday']);
        $payload['game']['history'] = invite_income_history_rows($tz, $gameDays, $collected['game_dates']);
        $payload['recharge']['history'] = invite_income_history_rows($tz, $rechargeDays, $collected['recharge_dates']);
        $payload['game']['collected_total'] = $collected['game'];
        $payload['recharge']['collected_total'] = $collected['recharge'];
        $payload['claimed'] = [
            'game' => !empty($collected['game_dates'][$bounds['yesterday']]),
            'recharge' => !empty($collected['recharge_dates'][$bounds['yesterday']]),
        ];
        return $payload;
    }
}

if (!function_exists('invite_income_credit')) {
    function invite_income_credit(mysqli $conn, int $userId, int $coins, string $type, string $rewardDate): bool
    {
        $amount = (float) $coins;
        $wallet = $conn->prepare('
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
            VALUES (?, ?, 0, NOW(), NOW())
            ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
        ');
        if (!$wallet) {
            return false;
        }
        $wallet->bind_param('id', $userId, $amount);
        $ok = $wallet->execute();
        $wallet->close();
        if (!$ok) {
            return false;
        }
        $walletHelper = __DIR__ . '/user_wallet_helper.php';
        if (is_file($walletHelper)) {
            require_once $walletHelper;
            if (function_exists('user_wallet_sync_users_gold_from_coins')) {
                user_wallet_sync_users_gold_from_coins($conn, $userId);
            }
        }
        if (invite_income_table_exists($conn, 'coin_transactions')) {
            $txType = $type === 'recharge' ? 'invite_recharge_income' : 'invite_game_income';
            $description = 'Invite ' . $type . ' income for ' . $rewardDate;
            $tx = $conn->prepare('
                INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, created_at)
                VALUES (?, ?, ?, 0, ?, ?, NOW())
            ');
            if ($tx) {
                $tx->bind_param('iidss', $userId, $userId, $amount, $txType, $description);
                $tx->execute();
                $tx->close();
            }
        }
        return true;
    }
}

if (!function_exists('invite_income_claim')) {
    /** @return array{ok:bool,message:string,coins?:int} */
    function invite_income_claim(mysqli $conn, int $userId, string $type, string $rewardDate = ''): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Open this page from the app.'];
        }
        if ($type !== 'game' && $type !== 'recharge') {
            return ['ok' => false, 'message' => 'Choose game or recharge income.'];
        }
        invite_income_use_utc($conn);
        invite_income_ensure_schema($conn);
        $snapshot = invite_income_load($conn, $userId);
        if (empty($snapshot['found'])) {
            return ['ok' => false, 'message' => 'User not found.'];
        }
        $rewardDate = trim($rewardDate);
        if ($rewardDate === '') {
            $rewardDate = (string) $snapshot['yesterday'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rewardDate)) {
            return ['ok' => false, 'message' => 'Choose a reward day.'];
        }
        $period = $snapshot[$type];
        $day = null;
        foreach ($period['history'] ?? [] as $row) {
            if ((string) ($row['date'] ?? '') === $rewardDate) {
                $day = $row;
                break;
            }
        }
        if (!$day) {
            return ['ok' => false, 'message' => 'That reward day is not ready.'];
        }
        if (!empty($day['claimed'])) {
            return ['ok' => false, 'message' => 'This day’s reward is already collected.'];
        }
        if ($rewardDate === (string) ($period['history'][0]['date'] ?? '')) {
            return ['ok' => false, 'message' => 'Today’s reward can be collected after midnight.'];
        }
        $coins = (int) ($day['reward'] ?? 0);
        $base = (int) ($day['base'] ?? 0);
        $label = (string) ($day['rate'] ?? '');
        if ($coins <= 0) {
            return ['ok' => false, 'message' => 'There is no reward to collect yet.'];
        }

        $conn->begin_transaction();
        $ins = $conn->prepare('
            INSERT INTO invite_income_claims (user_id, reward_date, income_type, base_amount, rate_label, coins)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        if (!$ins) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Could not collect the reward.'];
        }
        $ins->bind_param('issisi', $userId, $rewardDate, $type, $base, $label, $coins);
        $saved = $ins->execute();
        $ins->close();
        if (!$saved) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Yesterday’s reward is already collected.'];
        }
        if (!invite_income_credit($conn, $userId, $coins, $type, $rewardDate)) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Could not add the coins.'];
        }
        $conn->commit();
        return [
            'ok' => true,
            'message' => number_format($coins) . ' coins added to your gold wallet.',
            'coins' => $coins,
        ];
    }
}
