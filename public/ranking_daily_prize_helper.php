<?php
/**
 * Daily Wealth / Charm prize window.
 * Country comes from the same viewer lookup as gift_102.php.
 * The day ends at local midnight in that country's timezone.
 * Top 3 are credited once, after that local day has closed.
 */

require_once __DIR__ . '/room_weekly_level_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';

if (!function_exists('ranking_daily_bearer_token')) {
    function ranking_daily_bearer_token(): string
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } elseif (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
        }
        if (!is_array($headers)) {
            $headers = [];
        }
        $auth = trim((string) (
            $headers['Authorization']
            ?? $headers['authorization']
            ?? $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? ''
        ));
        return preg_match('/^Bearer\s+(\S+)$/i', $auth, $matches)
            ? trim((string) $matches[1])
            : '';
    }
}

if (!function_exists('ranking_daily_resolve_country')) {
    /**
     * Same priority as gift_102 resolveGiftRankingCountry:
     * Bearer user, then viewer user_id, then explicit country.
     */
    function ranking_daily_resolve_country(mysqli $conn, string $userRef = ''): ?string
    {
        $token = ranking_daily_bearer_token();
        if ($token !== '') {
            $stmt = $conn->prepare("SELECT country FROM users WHERE api_token = ? AND country IS NOT NULL AND TRIM(country) <> '' LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('s', $token);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $country = trim((string) ($row['country'] ?? ''));
                if ($country !== '' && strcasecmp($country, 'global') !== 0 && strcasecmp($country, 'all') !== 0) {
                    return $country;
                }
            }
        }

        $userRef = trim($userRef);
        if ($userRef !== '') {
            $userId = ctype_digit($userRef) ? (int) $userRef : 0;
            $stmt = $conn->prepare("SELECT country FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('is', $userId, $userRef);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $country = trim((string) ($row['country'] ?? ''));
                if ($country !== '' && strcasecmp($country, 'global') !== 0 && strcasecmp($country, 'all') !== 0) {
                    return $country;
                }
            }
        }

        $countryParam = trim((string) ($_GET['country'] ?? ''));
        if ($countryParam !== '' && strcasecmp($countryParam, 'global') !== 0 && strcasecmp($countryParam, 'all') !== 0) {
            return $countryParam;
        }

        return null;
    }
}

if (!function_exists('ranking_daily_user_exists')) {
    function ranking_daily_user_exists(mysqli $conn, string $userRef): bool
    {
        $userRef = trim($userRef);
        if ($userRef === '' || !ctype_digit($userRef) || (int) $userRef <= 0) {
            return false;
        }
        $userId = (int) $userRef;
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $userId, $userRef);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('ranking_daily_ensure_schema')) {
    function ranking_daily_ensure_schema(mysqli $conn): void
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
            CREATE TABLE IF NOT EXISTS ranking_daily_prize_windows (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                country_key VARCHAR(80) NOT NULL,
                country_name VARCHAR(80) NOT NULL,
                board VARCHAR(16) NOT NULL,
                period_key CHAR(10) NOT NULL,
                timezone VARCHAR(64) NOT NULL,
                opened_at DATETIME NOT NULL,
                settled_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_ranking_daily_window (country_key, board, period_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS ranking_daily_prize_payouts (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                country_key VARCHAR(80) NOT NULL,
                board VARCHAR(16) NOT NULL,
                period_key CHAR(10) NOT NULL,
                rank_no TINYINT UNSIGNED NOT NULL,
                user_id INT NOT NULL,
                amount INT NOT NULL,
                score DECIMAL(18,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_ranking_daily_payout (country_key, board, period_key, rank_no)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $defaults = [
            'ranking_daily_prize_wealth_1' => '1000000',
            'ranking_daily_prize_wealth_2' => '500000',
            'ranking_daily_prize_wealth_3' => '250000',
            'ranking_daily_prize_charm_1' => '1000000',
            'ranking_daily_prize_charm_2' => '500000',
            'ranking_daily_prize_charm_3' => '250000',
        ];
        $stmt = $conn->prepare('INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)');
        if ($stmt) {
            foreach ($defaults as $key => $value) {
                $stmt->bind_param('ss', $key, $value);
                $stmt->execute();
            }
            $stmt->close();
        }
        $done = true;
    }
}

if (!function_exists('ranking_daily_prizes_for_board')) {
    /** @return array<int, array{rank:int, amount:int}> */
    function ranking_daily_prizes_for_board(mysqli $conn, string $board): array
    {
        $defaults = [1 => 1000000, 2 => 500000, 3 => 250000];
        $amounts = $defaults;
        $keys = [
            1 => 'ranking_daily_prize_' . $board . '_1',
            2 => 'ranking_daily_prize_' . $board . '_2',
            3 => 'ranking_daily_prize_' . $board . '_3',
        ];
        $in = "'" . implode("','", $keys) . "'";
        $result = $conn->query('SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN (' . $in . ')');
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $rank = (int) substr((string) $row['setting_key'], -1);
                if ($rank >= 1 && $rank <= 3 && is_numeric($row['setting_value'])) {
                    $amounts[$rank] = max(0, (int) $row['setting_value']);
                }
            }
            $result->free();
        }
        return [
            ['rank' => 1, 'amount' => $amounts[1]],
            ['rank' => 2, 'amount' => $amounts[2]],
            ['rank' => 3, 'amount' => $amounts[3]],
        ];
    }
}

if (!function_exists('ranking_daily_local_now')) {
    function ranking_daily_local_now(string $timezone): DateTime
    {
        return new DateTime('now', new DateTimeZone($timezone));
    }
}

if (!function_exists('ranking_daily_period_bounds_utc')) {
    /** @return array{start:string,end:string} UTC datetimes, end exclusive */
    function ranking_daily_period_bounds_utc(string $periodKey, string $timezone): array
    {
        $tz = new DateTimeZone($timezone);
        $utc = new DateTimeZone('UTC');
        $from = new DateTime($periodKey . ' 00:00:00', $tz);
        $to = clone $from;
        $to->modify('+1 day');
        $from->setTimezone($utc);
        $to->setTimezone($utc);
        return [
            'start' => $from->format('Y-m-d H:i:s'),
            'end' => $to->format('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('ranking_daily_open_window')) {
    function ranking_daily_open_window(mysqli $conn, string $country, string $board, string $periodKey, string $timezone): void
    {
        $countryKey = strtolower(trim($country));
        $stmt = $conn->prepare('
            INSERT IGNORE INTO ranking_daily_prize_windows
                (country_key, country_name, board, period_key, timezone, opened_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('sssss', $countryKey, $country, $board, $periodKey, $timezone);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('ranking_daily_top_users')) {
    /** @return array<int, array{user_id:int, score:float}> */
    function ranking_daily_top_users(mysqli $conn, string $country, string $board, string $periodKey, string $timezone): array
    {
        $bounds = ranking_daily_period_bounds_utc($periodKey, $timezone);
        $userCol = $board === 'charm' ? 'gt.receiver_id' : 'gt.sender_id';
        $sql = "
            SELECT {$userCol} AS user_id, SUM(gt.gift_price) AS score
            FROM gift_transactions gt
            INNER JOIN users u ON u.id = {$userCol}
            WHERE gt.created_at >= ? AND gt.created_at < ?
              AND LOWER(TRIM(u.country)) = LOWER(TRIM(?))
            GROUP BY {$userCol}
            HAVING score > 0
            ORDER BY score DESC, user_id ASC
            LIMIT 3
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('sss', $bounds['start'], $bounds['end'], $country);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                'user_id' => (int) $row['user_id'],
                'score' => (float) $row['score'],
            ];
        }
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('ranking_daily_credit_gold')) {
    function ranking_daily_credit_gold(mysqli $conn, int $userId, int $amount, string $board = '', int $rank = 0, string $country = '', string $periodKey = ''): bool
    {
        if ($userId <= 0 || $amount <= 0) {
            return false;
        }
        $gold = (float) $amount;
        $stmt = $conn->prepare('
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
            VALUES (?, ?, 0, NOW(), NOW())
            ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('id', $userId, $gold);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            user_wallet_sync_users_gold_from_coins($conn, $userId);

            $logDesc = sprintf('Daily %s Rank #%d prize (%s %s)', ucfirst($board), $rank, $country, $periodKey);
            $log = $conn->prepare('
                INSERT INTO coin_transactions
                    (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, room_id)
                VALUES (0, ?, ?, 0.00, "ranking_daily_prize", ?, NULL)
            ');
            if ($log) {
                $log->bind_param('ids', $userId, $gold, $logDesc);
                $log->execute();
                $log->close();
            }
        }
        return $ok;
    }
}

if (!function_exists('ranking_daily_settle_window')) {
    function ranking_daily_settle_window(mysqli $conn, int $windowId): void
    {
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare('
                SELECT id, country_key, country_name, board, period_key, timezone, settled_at
                FROM ranking_daily_prize_windows
                WHERE id = ?
                FOR UPDATE
            ');
            if (!$lock) {
                $conn->rollback();
                return;
            }
            $lock->bind_param('i', $windowId);
            $lock->execute();
            $window = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$window || $window['settled_at'] !== null) {
                $conn->commit();
                return;
            }

            $board = (string) $window['board'];
            $prizes = ranking_daily_prizes_for_board($conn, $board);
            $winners = ranking_daily_top_users(
                $conn,
                (string) $window['country_name'],
                $board,
                (string) $window['period_key'],
                (string) $window['timezone']
            );
            $insert = $conn->prepare('
                INSERT IGNORE INTO ranking_daily_prize_payouts
                    (country_key, board, period_key, rank_no, user_id, amount, score, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ');
            if (!$insert) {
                $conn->rollback();
                return;
            }
            foreach ($winners as $index => $winner) {
                $rank = $index + 1;
                $amount = 0;
                foreach ($prizes as $prize) {
                    if ((int) $prize['rank'] === $rank) {
                        $amount = (int) $prize['amount'];
                        break;
                    }
                }
                if ($amount <= 0 || $winner['user_id'] <= 0) {
                    continue;
                }
                $countryKey = (string) $window['country_key'];
                $periodKey = (string) $window['period_key'];
                $userId = (int) $winner['user_id'];
                $score = (float) $winner['score'];
                $insert->bind_param('sssiiid', $countryKey, $board, $periodKey, $rank, $userId, $amount, $score);
                $insert->execute();
                if ($insert->affected_rows === 1) {
                    if (!ranking_daily_credit_gold($conn, $userId, $amount, $board, $rank, (string) $window['country_name'], $periodKey)) {
                        throw new RuntimeException('gold credit failed');
                    }
                }
            }
            $insert->close();

            $mark = $conn->prepare('UPDATE ranking_daily_prize_windows SET settled_at = NOW() WHERE id = ? AND settled_at IS NULL');
            if (!$mark) {
                throw new RuntimeException('could not close prize window');
            }
            $mark->bind_param('i', $windowId);
            $mark->execute();
            $mark->close();
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
        }
    }
}

if (!function_exists('ranking_daily_settle_closed')) {
    function ranking_daily_settle_closed(mysqli $conn, ?string $country = null): void
    {
        $sql = 'SELECT id, timezone, period_key FROM ranking_daily_prize_windows WHERE settled_at IS NULL';
        $types = '';
        $params = [];
        if ($country !== null && trim($country) !== '') {
            $sql .= ' AND country_key = ?';
            $types = 's';
            $params[] = strtolower(trim($country));
        }
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return;
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $due = [];
        while ($row = $result->fetch_assoc()) {
            try {
                $today = ranking_daily_local_now((string) $row['timezone'])->format('Y-m-d');
            } catch (Throwable $e) {
                continue;
            }
            if ((string) $row['period_key'] < $today) {
                $due[] = (int) $row['id'];
            }
        }
        $stmt->close();
        foreach ($due as $windowId) {
            ranking_daily_settle_window($conn, $windowId);
        }
    }
}

if (!function_exists('ranking_daily_payload')) {
    function ranking_daily_payload(mysqli $conn, string $board, string $country): array
    {
        $timezone = rwl_country_to_timezone($country);
        $now = ranking_daily_local_now($timezone);
        $periodKey = $now->format('Y-m-d');
        ranking_daily_settle_closed($conn, $country);
        ranking_daily_open_window($conn, $country, $board, $periodKey, $timezone);

        $end = new DateTime($periodKey . ' 00:00:00', new DateTimeZone($timezone));
        $end->modify('+1 day');
        $remaining = $end->getTimestamp() - $now->getTimestamp();
        if ($remaining < 0) {
            $remaining = 0;
        }

        return [
            'board' => $board,
            'country' => $country,
            'timezone' => $timezone,
            'period' => 'daily',
            'remaining_seconds' => $remaining,
            'ends_at' => $end->format('Y-m-d\TH:i:sP'),
            'wallet' => 'gold',
            'prizes' => ranking_daily_prizes_for_board($conn, $board),
        ];
    }
}
