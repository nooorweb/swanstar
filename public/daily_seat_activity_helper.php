<?php
/**
 * Daily seat-time tracking.
 * NOTE: Hourly coin reward has been permanently disabled per management request.
 * Historical data is preserved.
 */

if (!defined('DAILY_SEAT_SECONDS_REQUIRED')) {
    define('DAILY_SEAT_SECONDS_REQUIRED', 3600);
}
if (!defined('DAILY_SEAT_REWARD_COINS')) {
    define('DAILY_SEAT_REWARD_COINS', 0);
}

if (!function_exists('daily_seat_ensure_schema')) {
    function daily_seat_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS daily_seat_time (
                user_id INT NOT NULL,
                activity_date DATE NOT NULL,
                total_seconds INT NOT NULL DEFAULT 0,
                reward_claimed TINYINT(1) NOT NULL DEFAULT 0,
                coins_awarded INT NOT NULL DEFAULT 0,
                rewarded_at DATETIME NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, activity_date),
                KEY idx_daily_seat_date (activity_date),
                KEY idx_daily_seat_claimed (activity_date, reward_claimed)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            INSERT IGNORE INTO app_settings (setting_key, setting_value)
            VALUES
                ('seat_time_enabled', '0'),
                ('seat_time_disabled_message', 'Seat time coin rewards have been removed.'),
                ('seat_time_reward_coins', '0')
        ");
        $done = true;
    }
}

if (!function_exists('daily_seat_get_setting')) {
    function daily_seat_get_setting(mysqli $conn, string $key, string $default = ''): string
    {
        daily_seat_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || $row['setting_value'] === null || $row['setting_value'] === '') {
            return $default;
        }
        return (string) $row['setting_value'];
    }
}

if (!function_exists('daily_seat_set_setting')) {
    function daily_seat_set_setting(mysqli $conn, string $key, string $value): bool
    {
        daily_seat_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $key, $value);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('daily_seat_enabled')) {
    /** Default OFF — hourly coin reward removed. */
    function daily_seat_enabled(mysqli $conn): bool
    {
        $raw = strtolower(trim(daily_seat_get_setting($conn, 'seat_time_enabled', '0')));
        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }
}

if (!function_exists('daily_seat_disabled_message')) {
    function daily_seat_disabled_message(mysqli $conn): string
    {
        $msg = trim(daily_seat_get_setting(
            $conn,
            'seat_time_disabled_message',
            'Seat time coin rewards have been removed.'
        ));
        return $msg !== '' ? $msg : 'Seat time coin rewards have been removed.';
    }
}

if (!function_exists('daily_seat_reward_coins')) {
    /** Gold coins paid for seat time. Disabled (returns 0). */
    function daily_seat_reward_coins(mysqli $conn): int
    {
        $raw = trim(daily_seat_get_setting($conn, 'seat_time_reward_coins', '0'));
        $coins = (int) $raw;
        if ($coins <= 0) {
            return 0;
        }
        return $coins;
    }
}

if (!function_exists('daily_seat_today')) {
    function daily_seat_today(mysqli $conn): string
    {
        $res = $conn->query('SELECT CURDATE() AS d');
        $row = $res ? $res->fetch_assoc() : null;
        return (string) ($row['d'] ?? date('Y-m-d'));
    }
}

if (!function_exists('daily_seat_resolve_user_id')) {
    function daily_seat_resolve_user_id(mysqli $conn, int $ref): int
    {
        if ($ref <= 0) {
            return 0;
        }
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $ref);
        }
        $st = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if ($st) {
            $key = (string) $ref;
            $st->bind_param('is', $ref, $key);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        return 0;
    }
}

if (!function_exists('daily_seat_credit_gold')) {
    function daily_seat_credit_gold(mysqli $conn, int $userId, int $amount): bool
    {
        // Hourly room seat coin rewards are permanently disabled.
        // Historical logs remain preserved in coin_transactions; new payouts are rejected.
        return false;
    }
}

if (!function_exists('daily_seat_add_seconds')) {
    /**
     * @return array{total_seconds:int,rewarded:bool,coins:int}
     */
    function daily_seat_add_seconds(mysqli $conn, int $userRef, int $seconds): array
    {
        daily_seat_ensure_schema($conn);
        $out = ['total_seconds' => 0, 'rewarded' => false, 'coins' => 0];
        if (!daily_seat_enabled($conn)) {
            return $out;
        }
        $seconds = (int) $seconds;
        if ($seconds <= 0) {
            return $out;
        }
        if ($seconds > 21600) {
            $seconds = 21600;
        }
        $userId = daily_seat_resolve_user_id($conn, $userRef);
        if ($userId <= 0) {
            return $out;
        }
        $today = daily_seat_today($conn);
        $ins = $conn->prepare('
            INSERT INTO daily_seat_time (user_id, activity_date, total_seconds)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE total_seconds = total_seconds + VALUES(total_seconds)
        ');
        if (!$ins) {
            return $out;
        }
        $ins->bind_param('isi', $userId, $today, $seconds);
        $ins->execute();
        $ins->close();

        $sel = $conn->prepare('
            SELECT total_seconds, reward_claimed
            FROM daily_seat_time
            WHERE user_id = ? AND activity_date = ?
            LIMIT 1
        ');
        $sel->bind_param('is', $userId, $today);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        if (!$row) {
            return $out;
        }
        $out['total_seconds'] = (int) $row['total_seconds'];
        $coins = daily_seat_reward_coins($conn);
        if ($coins <= 0 || (int) $row['total_seconds'] < DAILY_SEAT_SECONDS_REQUIRED || (int) $row['reward_claimed'] === 1) {
            return $out;
        }

        $lock = $conn->prepare('
            UPDATE daily_seat_time
            SET reward_claimed = 1, coins_awarded = ?, rewarded_at = NOW()
            WHERE user_id = ? AND activity_date = ? AND reward_claimed = 0
        ');
        $coins = daily_seat_reward_coins($conn);
        $lock->bind_param('iis', $coins, $userId, $today);
        $lock->execute();
        $claimed = $lock->affected_rows > 0;
        $lock->close();
        if (!$claimed) {
            return $out;
        }
        if (!daily_seat_credit_gold($conn, $userId, $coins)) {
            @$conn->query(
                'UPDATE daily_seat_time SET reward_claimed = 0, coins_awarded = 0, rewarded_at = NULL WHERE user_id = '
                . (int) $userId . " AND activity_date = '" . $conn->real_escape_string($today) . "'"
            );
            return $out;
        }
        $out['rewarded'] = true;
        $out['coins'] = $coins;
        return $out;
    }
}

if (!function_exists('daily_seat_flush_session')) {
    function daily_seat_flush_session(mysqli $conn, int $userRef, $occupiedAt): array
    {
        if ($userRef <= 0 || $occupiedAt === null || $occupiedAt === '') {
            return ['total_seconds' => 0, 'rewarded' => false, 'coins' => 0];
        }
        $st = $conn->prepare('SELECT TIMESTAMPDIFF(SECOND, ?, NOW()) AS elapsed');
        if (!$st) {
            return ['total_seconds' => 0, 'rewarded' => false, 'coins' => 0];
        }
        $at = (string) $occupiedAt;
        $st->bind_param('s', $at);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $elapsed = (int) ($row['elapsed'] ?? 0);
        if ($elapsed < 1) {
            return ['total_seconds' => 0, 'rewarded' => false, 'coins' => 0];
        }
        return daily_seat_add_seconds($conn, $userRef, $elapsed);
    }
}

if (!function_exists('daily_seat_flush_occupied')) {
    function daily_seat_flush_occupied(mysqli $conn): int
    {
        daily_seat_ensure_schema($conn);
        if (!daily_seat_enabled($conn)) {
            return 0;
        }
        $res = $conn->query("
            SELECT room_id, seat_number, user_id, occupied_at,
                   TIMESTAMPDIFF(SECOND, occupied_at, NOW()) AS elapsed
            FROM room_seats
            WHERE COALESCE(is_occupied, 0) <> 0
              AND user_id IS NOT NULL
              AND occupied_at IS NOT NULL
        ");
        if (!$res) {
            return 0;
        }
        $flushed = 0;
        $upd = $conn->prepare('
            UPDATE room_seats
            SET occupied_at = NOW()
            WHERE room_id = ? AND seat_number = ?
              AND COALESCE(is_occupied, 0) <> 0
              AND occupied_at = ?
        ');
        while ($row = $res->fetch_assoc()) {
            $elapsed = (int) ($row['elapsed'] ?? 0);
            if ($elapsed < 1) {
                continue;
            }
            $roomId = (int) $row['room_id'];
            $seatNo = (int) $row['seat_number'];
            $occupiedAt = (string) $row['occupied_at'];
            if ($upd) {
                $upd->bind_param('iis', $roomId, $seatNo, $occupiedAt);
                $upd->execute();
                if ($upd->affected_rows <= 0) {
                    continue;
                }
            }
            daily_seat_add_seconds($conn, (int) $row['user_id'], $elapsed);
            $flushed++;
        }
        if ($upd) {
            $upd->close();
        }
        return $flushed;
    }
}

if (!function_exists('daily_seat_format_duration')) {
    function daily_seat_format_duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        return sprintf('%d:%02d:%02d', $h, $m, $s);
    }
}
