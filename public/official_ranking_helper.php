<?php
/**
 * Official Ranking Event Helpers.
 *
 * Implements Global Top 50 official rankings (across Manager, Assistant Manager,
 * Super Admin, Admin, and BD roles, deduplicated 1 row per user), server-synced
 * countdown/freeze, $35,000 reward eligibility, and duplicate-safe reward claims.
 */

require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/staff_commission_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';

/** Monetary arithmetic uses decimal strings; floats are only for display fields. */
function official_ranking_decimal($value): string
{
    $value = trim((string) $value);
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) {
        throw new InvalidArgumentException('Expected a non-negative amount with at most two decimal places');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 2, '0');
}

function official_ranking_decimal_compare($left, $right): int
{
    $a = ltrim(str_replace('.', '', official_ranking_decimal($left)), '0') ?: '0';
    $b = ltrim(str_replace('.', '', official_ranking_decimal($right)), '0') ?: '0';
    return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
}

function official_ranking_decimal_add($left, $right): string
{
    $a = str_replace('.', '', official_ranking_decimal($left));
    $b = str_replace('.', '', official_ranking_decimal($right));
    $i = strlen($a) - 1;
    $j = strlen($b) - 1;
    $carry = 0;
    $sum = '';
    while ($i >= 0 || $j >= 0 || $carry) {
        $digit = ($i >= 0 ? (int) $a[$i--] : 0) + ($j >= 0 ? (int) $b[$j--] : 0) + $carry;
        $sum = ($digit % 10) . $sum;
        $carry = intdiv($digit, 10);
    }
    $sum = str_pad($sum, 3, '0', STR_PAD_LEFT);
    return official_ranking_decimal(substr($sum, 0, -2) . '.' . substr($sum, -2));
}

function official_ranking_decimal_multiply($left, $right): string
{
    $a = str_replace('.', '', official_ranking_decimal($left));
    $b = str_replace('.', '', official_ranking_decimal($right));
    $digits = array_fill(0, strlen($a) + strlen($b), 0);
    for ($i = strlen($a) - 1; $i >= 0; $i--) {
        for ($j = strlen($b) - 1; $j >= 0; $j--) {
            $digits[$i + $j + 1] += (int) $a[$i] * (int) $b[$j];
        }
    }
    for ($i = count($digits) - 1; $i > 0; $i--) {
        $digits[$i - 1] += intdiv($digits[$i], 10);
        $digits[$i] %= 10;
    }
    $product = str_pad(implode('', $digits), 5, '0', STR_PAD_LEFT);
    $rounded = official_ranking_decimal(substr($product, 0, -4) . '.' . substr($product, -4, 2));
    return (int) substr($product, -2) >= 50 ? official_ranking_decimal_add($rounded, '0.01') : $rounded;
}

if (!function_exists('official_ranking_ensure_schema')) {
    /** Create Official Ranking tables and seed the default event idempotently. */
    function official_ranking_ensure_schema(mysqli $conn): void
    {
        static $connections = null;
        $connections ??= new WeakMap();
        if (isset($connections[$conn])) {
            return;
        }
        if (function_exists('mysqli_report')) {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        }
        $conn->query("SET time_zone = '+00:00'");

        $conn->query("
            CREATE TABLE IF NOT EXISTS official_ranking_events (
                id INT NOT NULL AUTO_INCREMENT,
                event_key VARCHAR(64) NOT NULL,
                title VARCHAR(120) NOT NULL DEFAULT 'Official Ranking',
                ranking_metric ENUM('official_earnings') NOT NULL DEFAULT 'official_earnings',
                start_at_utc DATETIME NOT NULL,
                end_at_utc DATETIME NULL DEFAULT NULL,
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
                target_usd DECIMAL(20,2) NOT NULL DEFAULT 35000.00,
                coins_per_usd DECIMAL(20,2) NOT NULL DEFAULT 1000000.00,
                target_coins DECIMAL(24,2) NOT NULL DEFAULT 35000000000.00,
                reward_coins DECIMAL(20,2) NOT NULL DEFAULT 60000000.00,
                reward_item_name VARCHAR(120) NOT NULL DEFAULT 'iPhone 17',
                reward_mode ENUM('top_qualifying_only', 'all_qualifying') NOT NULL DEFAULT 'top_qualifying_only',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_finalized TINYINT(1) NOT NULL DEFAULT 0,
                finalized_at_utc DATETIME NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_official_ranking_event_key (event_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS official_ranking_rankings_snapshot (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                event_id INT NOT NULL,
                country_code VARCHAR(16) NOT NULL DEFAULT 'XX',
                official_user_id INT NOT NULL,
                rank_position INT NOT NULL,
                official_name VARCHAR(255) NOT NULL,
                official_unique_id VARCHAR(64) NOT NULL DEFAULT '',
                official_avatar_url TEXT NULL,
                primary_role VARCHAR(32) NOT NULL DEFAULT '',
                agency_count INT NOT NULL DEFAULT 0,
                eligible_coins DECIMAL(24,2) NOT NULL DEFAULT 0.00,
                eligible_usd DECIMAL(20,2) NOT NULL DEFAULT 0.00,
                tx_count INT NOT NULL DEFAULT 0,
                last_valid_tx_at DATETIME NULL DEFAULT NULL,
                qualified TINYINT(1) NOT NULL DEFAULT 0,
                reward_eligible TINYINT(1) NOT NULL DEFAULT 0,
                frozen_at_utc DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_event_official (event_id, official_user_id),
                KEY idx_event_rank (event_id, rank_position)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS official_ranking_reward_claims (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                event_id INT NOT NULL,
                country_code VARCHAR(16) NOT NULL DEFAULT 'XX',
                official_user_id INT NOT NULL,
                rank_position INT NOT NULL,
                eligible_coins DECIMAL(24,2) NOT NULL DEFAULT 0.00,
                eligible_usd DECIMAL(20,2) NOT NULL DEFAULT 0.00,
                status ENUM('eligible', 'approved', 'fulfilled', 'rejected') NOT NULL DEFAULT 'eligible',
                coins_awarded DECIMAL(20,2) NOT NULL DEFAULT 0.00,
                coin_transaction_id BIGINT NULL DEFAULT NULL,
                physical_reward_status ENUM('pending', 'dispatched', 'delivered', 'rejected') NOT NULL DEFAULT 'pending',
                approved_by_admin_id INT NULL DEFAULT NULL,
                approved_at DATETIME NULL DEFAULT NULL,
                fulfilled_by_admin_id INT NULL DEFAULT NULL,
                fulfilled_at DATETIME NULL DEFAULT NULL,
                notes TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_event_official_claim (event_id, official_user_id),
                KEY idx_claim_event_status (event_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            INSERT IGNORE INTO official_ranking_events (
                event_key, title, ranking_metric, start_at_utc, end_at_utc, timezone,
                target_usd, coins_per_usd, target_coins, reward_coins, reward_item_name, reward_mode,
                is_active, is_finalized
            ) VALUES (
                'official_ranking_2026_12', 'Official Ranking', 'official_earnings',
                '2026-11-30 19:00:00', '2026-12-31 19:00:00', 'Asia/Karachi',
                35000.00, 1000000.00, 35000000000.00, 60000000.00, 'iPhone 17', 'top_qualifying_only',
                1, 0
            )
        ");
        $connections[$conn] = true;
    }
}

if (!function_exists('official_ranking_server_now_utc')) {
    /** Authoritative DB UTC timestamp string. */
    function official_ranking_server_now_utc(mysqli $conn): string
    {
        $res = $conn->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s') AS now_utc");
        if ($res && ($row = $res->fetch_assoc()) && !empty($row['now_utc'])) {
            return (string) $row['now_utc'];
        }
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('official_ranking_utc_to_ts')) {
    function official_ranking_utc_to_ts(string $utcDatetime): int
    {
        try {
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->getTimestamp();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('official_ranking_local_to_utc')) {
    function official_ranking_local_to_utc(string $localDatetime, string $tzName): ?string
    {
        $localDatetime = trim($localDatetime);
        if ($localDatetime === '') {
            return null;
        }
        try {
            $tz = new DateTimeZone($tzName ?: 'Asia/Karachi');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?$/D', $localDatetime)) {
                return null;
            }
            $localDatetime = str_replace('T', ' ', $localDatetime);
            if (strlen($localDatetime) === 16) {
                $localDatetime .= ':00';
            }
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $localDatetime, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            if (!$dt || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
                return null;
            }
            return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('official_ranking_utc_to_local')) {
    function official_ranking_utc_to_local(string $utcDatetime, string $tzName): string
    {
        try {
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($tzName ?: 'Asia/Karachi'))->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return $utcDatetime;
        }
    }
}

if (!function_exists('official_ranking_format_coins')) {
    /** Compact display formatting for large coin numbers without breaking 390px UI. */
    function official_ranking_format_coins(float $amount): string
    {
        $abs = abs($amount);
        $fmt = static function (float $scaled, string $suffix): string {
            $s = number_format($scaled, 2, '.', '');
            $s = rtrim(rtrim($s, '0'), '.');
            return $s . $suffix;
        };
        if ($abs >= 1e12) {
            return $fmt($amount / 1e12, 'T');
        }
        if ($abs >= 1e9) {
            return $fmt($amount / 1e9, 'B');
        }
        if ($abs >= 1e6) {
            return $fmt($amount / 1e6, 'M');
        }
        if ($abs >= 1e3) {
            return $fmt($amount / 1e3, 'K');
        }
        if (floor($amount) == $amount) {
            return number_format($amount, 0, '.', ',');
        }
        return number_format($amount, 2, '.', ',');
    }
}

if (!function_exists('official_ranking_format_usd')) {
    /** Compact dollar label for the ranking row. */
    function official_ranking_format_usd(float $usd): string
    {
        $sign = $usd < 0 ? '-' : '';
        $abs = abs($usd);
        $fmt = static function (float $scaled, string $suffix) use ($sign): string {
            $s = number_format($scaled, 2, '.', '');
            $s = rtrim(rtrim($s, '0'), '.');
            return $sign . '$' . $s . $suffix;
        };
        if ($abs >= 1e6) {
            return $fmt($abs / 1e6, 'M');
        }
        return $sign . '$' . number_format($abs, 2, '.', ',');
    }
}

if (!function_exists('official_ranking_display_usd')) {
    /**
     * Every official uses the phone Salary card: diamonds / 1,000,000.
     * Managers still use the country This Month total. Other roles use
     * their own agency work, then the same division.
     */
    function official_ranking_display_usd(string $role, float $coins): float
    {
        unset($role);
        return round($coins / 1000000.0, 2);
    }
}

if (!function_exists('official_ranking_media_url')) {
    function official_ranking_media_url(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }
        return '/' . ltrim($url, '/');
    }
}

if (!function_exists('official_ranking_rules_list')) {
    /** Official 7 event rules — intentionally omits any closing clock time. */
    function official_ranking_rules_list(array $event = []): array
    {
        $targetUsd = isset($event['target_usd']) ? (float) $event['target_usd'] : 35000.0;
        $targetFmt = '$' . number_format($targetUsd, 0);
        $itemName = trim((string) ($event['reward_item_name'] ?? 'iPhone 17')) ?: 'iPhone 17';
        $rewardCoins = isset($event['reward_coins']) ? (float) $event['reward_coins'] : 60000000.0;
        $coinsText = ($rewardCoins >= 1e6 && fmod($rewardCoins, 1e6) === 0.0)
            ? ((int) ($rewardCoins / 1e6)) . ' million coins'
            : official_ranking_format_coins($rewardCoins) . ' coins';

        $tz = new DateTimeZone((string) ($event['timezone'] ?? 'Asia/Karachi'));
        $startDate = (new DateTimeImmutable((string) ($event['start_at_utc'] ?? '2026-11-30 19:00:00'), new DateTimeZone('UTC')))->setTimezone($tz)->format('F j, Y');
        $periodRule = "1. The Official Ranking Event runs from {$startDate} with no end date.";
        if (!empty($event['end_at_utc'])) {
            $endDate = (new DateTimeImmutable((string) $event['end_at_utc'], new DateTimeZone('UTC')))->setTimezone($tz)->format('F j, Y');
            $periodRule = "1. The Official Ranking Event runs from {$startDate} until {$endDate}.";
        }
        $winnerRule = ($event['reward_mode'] ?? 'top_qualifying_only') === 'all_qualifying'
            ? "4. Every official reaching {$targetFmt} in eligible earnings during the event qualifies for the rewards."
            : "4. Only the highest-ranked official globally reaching {$targetFmt} in eligible earnings during the event qualifies for the rewards.";

        return [
            $periodRule,
            '2. Officials compete globally across all regions based on their work performance and total agency earnings.',
            '3. The leaderboard displays the top 50 officials globally during the event period.',
            $winnerRule,
            "5. The event rewards include an {$itemName} and {$coinsText}.",
            '6. Only successful and verified transactions completed during the event period will be considered.',
            '7. The platform reserves the right to verify event results and make final reward decisions.',
        ];
    }
}

if (!function_exists('official_ranking_is_valid_country')) {
    function official_ranking_is_valid_country(?string $raw): bool
    {
        $v = trim((string) $raw);
        if ($v === '') {
            return false;
        }
        if (in_array(strtolower($v), ['global', 'all', 'unknown', 'null', 'none'], true)) {
            return false;
        }
        return preg_match('/^[A-Z]{2}$/D', game_win_normalize_country($v)) === 1;
    }
}

if (!function_exists('official_ranking_role_key_from_name')) {
    /** Map raw roles.name strings to canonical official staff keys. */
    function official_ranking_role_key_from_name(string $roleName): string
    {
        $n = preg_replace('/[^a-z0-9]+/', '', strtolower(trim($roleName))) ?? '';
        if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
            return 'manager';
        }
        if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
            return 'super_admin';
        }
        if ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
            return 'assistant_manager';
        }
        if ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
            return 'bd';
        }
        if (
            $n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
            || $n === 'countryhead' || $n === 'countryheadmanager'
        ) {
            return 'admin';
        }
        return '';
    }
}

if (!function_exists('official_ranking_role_priority')) {
    function official_ranking_role_priority(string $roleKey): int
    {
        $map = [
            'manager' => 1,
            'assistant_manager' => 2,
            'super_admin' => 3,
            'admin' => 4,
            'bd' => 5,
        ];
        return $map[$roleKey] ?? 99;
    }
}

if (!function_exists('official_ranking_get_event')) {
    /** Load event metadata, compute server clock status, and auto-freeze if past deadline. */
    function official_ranking_get_event(mysqli $conn, ?string $eventKey = null, bool $autoFreeze = true): array
    {
        official_ranking_ensure_schema($conn);

        $row = null;
        if ($eventKey !== null && trim($eventKey) !== '') {
            $st = $conn->prepare('SELECT * FROM official_ranking_events WHERE event_key = ? LIMIT 1');
            if ($st) {
                $ek = trim($eventKey);
                $st->bind_param('s', $ek);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
            }
            if (!$row) {
                throw new InvalidArgumentException('Official Ranking event not found');
            }
        }
        if (!$row) {
            $res = $conn->query('SELECT * FROM official_ranking_events ORDER BY is_active DESC, id DESC LIMIT 1');
            $row = $res ? $res->fetch_assoc() : null;
        }
        if (!$row) {
            throw new RuntimeException('Official Ranking event configuration missing');
        }

        $nowUtc = official_ranking_server_now_utc($conn);
        $nowTs = official_ranking_utc_to_ts($nowUtc);
        $startTs = official_ranking_utc_to_ts((string) $row['start_at_utc']);
        $endTs = !empty($row['end_at_utc']) ? official_ranking_utc_to_ts((string) $row['end_at_utc']) : null;

        $isEnded = ($endTs !== null && $nowTs >= $endTs) || ((int) $row['is_finalized'] === 1);
        if ($autoFreeze && $endTs !== null && $nowTs >= $endTs && (int) $row['is_finalized'] === 0) {
            if (!official_ranking_maybe_auto_freeze($conn, $row, false)) {
                throw new RuntimeException('Final standings are being prepared. Please retry.');
            }
            $re = $conn->prepare('SELECT * FROM official_ranking_events WHERE id = ? LIMIT 1');
            if ($re) {
                $eid = (int) $row['id'];
                $re->bind_param('i', $eid);
                $re->execute();
                $fresh = $re->get_result()->fetch_assoc();
                $re->close();
                if ($fresh) {
                    $row = $fresh;
                }
            }
            $nowUtc = official_ranking_server_now_utc($conn);
            $nowTs = official_ranking_utc_to_ts($nowUtc);
            $isEnded = true;
        }

        $status = 'active';
        $secondsRemaining = $endTs !== null ? max(0, $endTs - $nowTs) : 0;
        if ((int) $row['is_finalized'] === 1 || ($endTs !== null && $nowTs >= $endTs)) {
            $status = 'ended';
            $secondsRemaining = 0;
        } elseif (!(int) $row['is_active']) {
            $status = 'inactive';
        } elseif ($nowTs < $startTs) {
            $status = 'upcoming';
            $secondsRemaining = $endTs !== null ? max(0, $endTs - $nowTs) : 0;
        }

        $tz = (string) ($row['timezone'] ?: 'Asia/Karachi');
        return [
            'id' => (int) $row['id'],
            'event_key' => (string) $row['event_key'],
            'title' => (string) $row['title'],
            'ranking_metric' => (string) $row['ranking_metric'],
            'start_at_utc' => (string) $row['start_at_utc'],
            'end_at_utc' => $row['end_at_utc'] ?: null,
            'start_at_local' => official_ranking_utc_to_local((string) $row['start_at_utc'], $tz),
            'end_at_local' => $endTs !== null ? official_ranking_utc_to_local((string) $row['end_at_utc'], $tz) : null,
            'timezone' => $tz,
            'target_usd' => (float) $row['target_usd'],
            'target_usd_raw' => official_ranking_decimal($row['target_usd']),
            'coins_per_usd' => (float) $row['coins_per_usd'],
            'coins_per_usd_raw' => official_ranking_decimal($row['coins_per_usd']),
            'target_coins' => (float) $row['target_coins'],
            'target_coins_raw' => official_ranking_decimal($row['target_coins']),
            'reward_coins' => (float) $row['reward_coins'],
            'reward_coins_raw' => official_ranking_decimal($row['reward_coins']),
            'reward_item_name' => (string) $row['reward_item_name'],
            'reward_mode' => (string) $row['reward_mode'],
            'is_active' => (int) $row['is_active'] === 1,
            'is_finalized' => (int) $row['is_finalized'] === 1,
            'finalized_at_utc' => $row['finalized_at_utc'] ? (string) $row['finalized_at_utc'] : null,
            'server_time_utc' => $nowUtc,
            'seconds_remaining' => $secondsRemaining,
            'seconds_elapsed' => max(0, $nowTs - $startTs),
            'is_ongoing' => $endTs === null,
            'status' => $status,
            'is_ended' => $isEnded,
            'is_frozen' => (int) $row['is_finalized'] === 1,
        ];
    }
}

if (!function_exists('official_ranking_extract_bearer_token')) {
    function official_ranking_extract_bearer_token(): string
    {
        $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        $auth = '';
        foreach ($headers as $k => $v) {
            if (strcasecmp((string) $k, 'Authorization') === 0) {
                $auth = trim((string) $v);
                break;
            }
        }
        if ($auth === '') {
            $auth = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
            return trim($m[1]);
        }
        return '';
    }
}

if (!function_exists('official_ranking_extract_user_ref')) {
    /** Return the first valid viewer reference across supported query/body parameter aliases. */
    function official_ranking_extract_user_ref(array $req): string
    {
        foreach (['user_id', 'userid', 'userId', 'uid', 'id', 'vanity', 'unique_user_id'] as $key) {
            if (!array_key_exists($key, $req)) {
                continue;
            }
            $val = trim((string) $req[$key]);
            if ($val === '' || $val === '0' || preg_match('~^\{.*\}$~', $val)
                || strcasecmp($val, 'null') === 0 || strcasecmp($val, 'undefined') === 0
            ) {
                continue;
            }
            return $val;
        }
        return '';
    }
}

if (!function_exists('official_ranking_resolve_viewer')) {
    /** Resolve viewer user and whether the viewer belongs to the Officials cohort. */
    function official_ranking_resolve_viewer(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        global $API_TOKEN;
        $userId = 0;
        $userRow = null;

        // 1. Try user Bearer api_token if it is not the static app API token
        $bearer = official_ranking_extract_bearer_token();
        if ($bearer !== '' && (!isset($API_TOKEN) || $bearer !== (string) $API_TOKEN)) {
            $st = $conn->prepare("
                SELECT id, unique_user_id,
                       COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name,
                       profile_url, country
                FROM users
                WHERE api_token = ?
                LIMIT 1
            ");
            if ($st) {
                $st->bind_param('s', $bearer);
                $st->execute();
                $userRow = $st->get_result()->fetch_assoc();
                $st->close();
                if ($userRow) {
                    $userId = (int) $userRow['id'];
                }
            }
        }

        // 2. Try query user reference
        if ($userId <= 0) {
            $rawUser = official_ranking_extract_user_ref($req);
            if ($rawUser !== '') {
                $resolved = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $rawUser) : 0;
                if ($resolved <= 0 && ctype_digit($rawUser)) {
                    $resolved = (int) $rawUser;
                }
                if ($resolved > 0) {
                    $st = $conn->prepare("
                        SELECT id, unique_user_id,
                               COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name,
                               profile_url, country
                        FROM users
                        WHERE id = ?
                        LIMIT 1
                    ");
                    if ($st) {
                        $st->bind_param('i', $resolved);
                        $st->execute();
                        $userRow = $st->get_result()->fetch_assoc();
                        $st->close();
                        if ($userRow) {
                            $userId = (int) $userRow['id'];
                        }
                    }
                }
            }
        }

        $countryCode = 'XX';
        if ($userRow && official_ranking_is_valid_country($userRow['country'] ?? '')) {
            $countryCode = game_win_normalize_country((string) $userRow['country']);
        }
        $countryLabel = ($countryCode !== 'XX') ? (game_win_country_label($countryCode) ?: $countryCode) : 'Global';

        return [
            'user_id' => $userId,
            'unique_user_id' => (string) ($userRow['unique_user_id'] ?? ''),
            'name' => (string) ($userRow['user_name'] ?? ($userId > 0 ? 'User' : 'Guest')),
            'profile_url' => official_ranking_media_url($userRow['profile_url'] ?? ''),
            'country_code' => $countryCode,
            'country_label' => $countryLabel,
            'is_official' => false,
            'official_rank' => null,
            'official_coins' => 0.0,
            'official_coins_raw' => '0.00',
            'official_coins_formatted' => '0',
            'official_qualified' => false,
            'official_reward_eligible' => false,
        ];
    }
}

if (!function_exists('official_ranking_load_officials_cohort')) {
    /**
     * Load all active Officials across Manager, Assistant Manager, Super Admin,
     * Admin, and BD roles, strictly deduplicated to 1 entry per users.id.
     *
     * @return array<int, array<string, mixed>>
     */
    function official_ranking_load_officials_cohort(mysqli $conn): array
    {
        $sql = "
            SELECT u.id AS official_user_id,
                   u.unique_user_id,
                   COALESCE(NULLIF(TRIM(u.name), ''), NULLIF(TRIM(u.username), ''), 'Official') AS official_name,
                   u.profile_url,
                   TRIM(IFNULL(u.country, '')) AS raw_country,
                   r.name AS role_name
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            INNER JOIN users u ON u.id = ur.user_id
            ORDER BY u.id ASC
        ";
        $officials = [];
        $res = $conn->query($sql);
        while ($res && ($row = $res->fetch_assoc())) {
            $uid = (int) ($row['official_user_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $roleKey = official_ranking_role_key_from_name((string) ($row['role_name'] ?? ''));
            if ($roleKey === '') {
                continue;
            }
            if (isset($officials[$uid])) {
                $existingPrio = official_ranking_role_priority($officials[$uid]['primary_role']);
                $newPrio = official_ranking_role_priority($roleKey);
                if ($newPrio < $existingPrio) {
                    $officials[$uid]['primary_role'] = $roleKey;
                }
                continue;
            }

            $rawCountry = (string) ($row['raw_country'] ?? '');
            $cCode = official_ranking_is_valid_country($rawCountry) ? game_win_normalize_country($rawCountry) : 'XX';
            $officials[$uid] = [
                'official_user_id' => $uid,
                'official_unique_id' => (string) ($row['unique_user_id'] ?? ''),
                'official_name' => (string) $row['official_name'],
                'official_avatar_url' => official_ranking_media_url($row['profile_url'] ?? ''),
                'primary_role' => $roleKey,
                'country_code' => $cCode !== '' ? $cCode : 'XX',
                'country_raw' => $rawCountry,
                'country_label' => ($cCode !== '' && $cCode !== 'XX') ? (game_win_country_label($cCode) ?: $cCode) : 'Global',
                'agency_count' => 0,
                'eligible_coins' => '0.00',
                'tx_count' => 0,
                'last_valid_tx_at' => null,
            ];
        }

        return $officials;
    }
}

if (!function_exists('official_ranking_score_and_sort_officials')) {
    /**
     * Score officials by gift/diamond coins on agencies they created.
     * A manager shows the event gifts of the other roles in that country.
     * Coin-ledger rows are not added on top of gift_transactions.
     * Every manager in the country gets that same total.
     * Dollars are diamonds / 1,000,000.
     */
    function official_ranking_score_and_sort_officials(mysqli $conn, array $event, array $officials): array
    {
        if ($officials === []) {
            return [];
        }

        $officialIds = array_keys($officials);
        $agencies = [];
        $agencyToOfficial = [];

        foreach (array_chunk($officialIds, 500) as $idChunk) {
            $inIds = implode(',', array_map('intval', $idChunk));
            $aRes = $conn->query("
                SELECT id AS agency_id, user_id AS owner_user_id, created_by_admin_id, created_at
                FROM agencies
                WHERE created_by_admin_id IN ({$inIds})
            ");
            while ($aRes && ($ar = $aRes->fetch_assoc())) {
                $aid = (int) ($ar['agency_id'] ?? 0);
                $oid = (int) ($ar['created_by_admin_id'] ?? 0);
                if ($aid <= 0 || $oid <= 0 || !isset($officials[$oid])) {
                    continue;
                }
                $agencies[$aid] = [
                    'agency_id' => $aid,
                    'owner_user_id' => (int) ($ar['owner_user_id'] ?? 0),
                    'created_at' => (string) ($ar['created_at'] ?: '2000-01-01 00:00:00'),
                ];
                $agencyToOfficial[$aid] = $oid;
                $officials[$oid]['agency_count']++;
            }
        }

        $startBound = (string) $event['start_at_utc'];
        $endBound = (string) $event['end_at_utc'];
        $nowUtc = official_ranking_server_now_utc($conn);
        $effectiveEnd = $endBound === '' || $nowUtc < $endBound ? $nowUtc : $endBound;
        $scoresActive = ($effectiveEnd >= $startBound) && ($agencies !== []);

        if ($scoresActive) {
            $joinMap = [];
            foreach ($agencies as $aid => $ag) {
                $ownerUid = (int) $ag['owner_user_id'];
                if ($ownerUid > 0) {
                    $joinMap[$aid . ':' . $ownerUid] = [
                        'agency_id' => $aid,
                        'user_id' => $ownerUid,
                        'join_date' => $ag['created_at'],
                    ];
                }
            }

            foreach (array_chunk(array_keys($agencies), 500) as $agencyChunk) {
                $inAgencies = implode(',', array_map('intval', $agencyChunk));
                $mRes = $conn->query("SELECT agency_id, user_id, joined_at FROM agency_members WHERE agency_id IN ({$inAgencies})");
                while ($mRes && ($mr = $mRes->fetch_assoc())) {
                    $aid = (int) ($mr['agency_id'] ?? 0);
                    $uid = (int) ($mr['user_id'] ?? 0);
                    if ($aid <= 0 || $uid <= 0 || !isset($agencies[$aid])) {
                        continue;
                    }
                    $jd = (string) ($mr['joined_at'] ?: '2000-01-01 00:00:00');
                    $k = $aid . ':' . $uid;
                    if (!isset($joinMap[$k]) || $jd < $joinMap[$k]['join_date']) {
                        $joinMap[$k] = ['agency_id' => $aid, 'user_id' => $uid, 'join_date' => $jd];
                    }
                }
            }

            if ($joinMap !== []) {
                $startEsc = $conn->real_escape_string($startBound);
                $endEsc = $conn->real_escape_string($effectiveEnd);
                $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';

                foreach (array_chunk(array_values($joinMap), 250) as $chunk) {
                    $parts = [];
                    foreach ($chunk as $jm) {
                        $jdEsc = $conn->real_escape_string($jm['join_date']);
                        $parts[] = 'SELECT ' . (int) $jm['agency_id'] . ' AS agency_id, '
                            . (int) $jm['user_id'] . " AS user_id, '{$jdEsc}' AS join_date";
                    }
                    $jTable = implode(' UNION ALL ', $parts);

                    $giftQ = $conn->query("
                        SELECT j.agency_id,
                               COALESCE(SUM(gt.gift_price * {$qtyExpr}), 0) AS total_coins,
                               COUNT(*) AS tx_cnt,
                               MAX(gt.created_at) AS max_tx_at
                        FROM ({$jTable}) j
                        INNER JOIN gift_transactions gt
                            ON gt.receiver_id = j.user_id
                           AND gt.sender_id > 0
                           AND gt.receiver_id > 0
                           AND gt.gift_price > 0
                           AND gt.created_at >= GREATEST(j.join_date, '{$startEsc}')
                           AND gt.created_at <= '{$endEsc}'
                        GROUP BY j.agency_id
                    ");
                    while ($giftQ && ($r = $giftQ->fetch_assoc())) {
                        $aid = (int) ($r['agency_id'] ?? 0);
                        $oid = $agencyToOfficial[$aid] ?? 0;
                        if ($oid <= 0 || !isset($officials[$oid])) {
                            continue;
                        }
                        $officials[$oid]['eligible_coins'] = official_ranking_decimal_add($officials[$oid]['eligible_coins'], $r['total_coins']);
                        $officials[$oid]['tx_count'] += (int) $r['tx_cnt'];
                        $maxAt = $r['max_tx_at'] ? (string) $r['max_tx_at'] : null;
                        if ($maxAt !== null && ($officials[$oid]['last_valid_tx_at'] === null || $maxAt > $officials[$oid]['last_valid_tx_at'])) {
                            $officials[$oid]['last_valid_tx_at'] = $maxAt;
                        }
                    }
                }
            }
        }

        // Managers share the event gift total of every non-manager in that country.
        $countryPool = [];
        foreach ($officials as $o) {
            if ((string) ($o['primary_role'] ?? '') === 'manager') {
                continue;
            }
            $cc = (string) ($o['country_code'] ?? 'XX');
            if ($cc === '' || $cc === 'XX') {
                continue;
            }
            if (!isset($countryPool[$cc])) {
                $countryPool[$cc] = [
                    'eligible_coins' => '0.00',
                    'tx_count' => 0,
                    'agency_count' => 0,
                    'last_valid_tx_at' => null,
                ];
            }
            $countryPool[$cc]['eligible_coins'] = official_ranking_decimal_add(
                $countryPool[$cc]['eligible_coins'],
                $o['eligible_coins'] ?? '0.00'
            );
            $countryPool[$cc]['tx_count'] += (int) ($o['tx_count'] ?? 0);
            $countryPool[$cc]['agency_count'] += (int) ($o['agency_count'] ?? 0);
            $maxAt = $o['last_valid_tx_at'] ?? null;
            if ($maxAt !== null && ($countryPool[$cc]['last_valid_tx_at'] === null || $maxAt > $countryPool[$cc]['last_valid_tx_at'])) {
                $countryPool[$cc]['last_valid_tx_at'] = $maxAt;
            }
        }
        foreach ($officials as $oid => $o) {
            if ((string) ($o['primary_role'] ?? '') !== 'manager') {
                continue;
            }
            $cc = (string) ($o['country_code'] ?? 'XX');
            $pool = $countryPool[$cc] ?? null;
            $officials[$oid]['eligible_coins'] = $pool['eligible_coins'] ?? '0.00';
            $officials[$oid]['tx_count'] = (int) ($pool['tx_count'] ?? 0);
            $officials[$oid]['agency_count'] = (int) ($pool['agency_count'] ?? 0);
            $officials[$oid]['last_valid_tx_at'] = $pool['last_valid_tx_at'] ?? null;
        }

        // Apply joint proofs after country pooling, once per displayed score.
        foreach ($officials as $oid => &$official) {
            $manager = (string) $official['primary_role'] === 'manager';
            $cc = (string) $official['country_code'];
            $eligibleAgencies = [];
            foreach ($agencyToOfficial as $aid => $creator) {
                if ((!$manager && $creator === $oid) || ($manager
                    && (string) $officials[$creator]['primary_role'] !== 'manager'
                    && (string) $officials[$creator]['country_code'] === $cc)) {
                    $eligibleAgencies[] = $aid;
                }
            }
            $key = ($manager ? 'country:' . $cc : 'official:' . $oid) . ':event:' . (string) $event['event_key'];
            $excluded = incident_earnings_exclusion($conn, $key, $eligibleAgencies, $startBound, $effectiveEnd);
            $official['eligible_coins'] = incident_amount_subtract($official['eligible_coins'], $excluded);
        }
        unset($official);

        // Deterministic sort: highest eligible_coins, earliest last_valid_tx_at, higher tx_count, lowest official_user_id
        $rows = array_values($officials);
        usort($rows, static function (array $a, array $b): int {
            $scoreCompare = official_ranking_decimal_compare($a['eligible_coins'], $b['eligible_coins']);
            if ($scoreCompare !== 0) {
                return -$scoreCompare;
            }
            $at = $a['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
            $bt = $b['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
            if ($at !== $bt) {
                return strcmp($at, $bt);
            }
            if ($a['tx_count'] !== $b['tx_count']) {
                return ($a['tx_count'] > $b['tx_count']) ? -1 : 1;
            }
            return $a['official_user_id'] <=> $b['official_user_id'];
        });

        return official_ranking_apply_rank_and_eligibility($rows, $event);
    }
}

if (!function_exists('official_ranking_compute_live_global_rankings')) {
    /** Dynamically calculate global rankings across all deduplicated officials. */
    function official_ranking_compute_live_global_rankings(mysqli $conn, array $event): array
    {
        $officials = official_ranking_load_officials_cohort($conn);
        return official_ranking_score_and_sort_officials($conn, $event, $officials);
    }
}

if (!function_exists('official_ranking_apply_rank_and_eligibility')) {
    /** Assign 1-based global ranks, USD value, $35,000 qualification, and winner eligibility. */
    function official_ranking_apply_rank_and_eligibility(array $rows, array $event): array
    {
        $targetUsd = $event['target_usd_raw'] ?? number_format((float) ($event['target_usd'] ?? 35000), 2, '.', '');
        $rewardMode = (string) ($event['reward_mode'] ?? 'top_qualifying_only');

        $winnerAssigned = false;
        $rank = 1;
        foreach ($rows as &$r) {
            $rawCoins = official_ranking_decimal($r['eligible_coins_raw'] ?? $r['eligible_coins'] ?? '0.00');
            $coins = (float) $rawCoins;
            $usd = official_ranking_display_usd((string) ($r['primary_role'] ?? ''), $coins);
            $r['commission_rate'] = 0;
            $r['eligible_usd'] = $usd;
            $r['eligible_usd_raw'] = number_format($usd, 2, '.', '');
            $r['eligible_coins'] = $coins;
            $r['eligible_coins_raw'] = $rawCoins;
        }
        unset($r);
        usort($rows, static function (array $a, array $b): int {
            $scoreCompare = official_ranking_decimal_compare($a['eligible_usd_raw'], $b['eligible_usd_raw']);
            if ($scoreCompare !== 0) {
                return -$scoreCompare;
            }
            $at = $a['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
            $bt = $b['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
            if ($at !== $bt) {
                return strcmp($at, $bt);
            }
            if (($a['tx_count'] ?? 0) !== ($b['tx_count'] ?? 0)) {
                return (($a['tx_count'] ?? 0) > ($b['tx_count'] ?? 0)) ? -1 : 1;
            }
            return ($a['official_user_id'] ?? 0) <=> ($b['official_user_id'] ?? 0);
        });
        foreach ($rows as &$r) {
            $usdRaw = (string) $r['eligible_usd_raw'];
            $qualified = official_ranking_decimal_compare($usdRaw, official_ranking_decimal($targetUsd)) >= 0;
            $rewardEligible = false;

            if ($qualified) {
                if ($rewardMode === 'all_qualifying') {
                    $rewardEligible = true;
                } elseif (!$winnerAssigned && $rewardMode === 'top_qualifying_only') {
                    $rewardEligible = true;
                    $winnerAssigned = true;
                }
            }

            $r['rank'] = $rank++;
            $r['eligible_coins_formatted'] = official_ranking_format_coins((float) $r['eligible_coins']);
            $r['eligible_usd_formatted'] = official_ranking_format_usd((float) $r['eligible_usd']);
            $r['qualified'] = $qualified;
            $r['reward_eligible'] = $rewardEligible;
            if (!isset($r['claim_status'])) {
                $r['claim_status'] = null;
            }
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('official_ranking_maybe_auto_freeze')) {
    /**
     * Atomically freeze final global official rankings and create `eligible`
     * claim rows (duplicate-safe via uk_event_official_claim).
     */
    function official_ranking_maybe_auto_freeze(mysqli $conn, array $event, bool $force = false): bool
    {
        $eventId = (int) ($event['id'] ?? 0);
        if ($eventId <= 0) {
            return false;
        }

        $conn->begin_transaction();
        try {
            $lk = $conn->prepare('SELECT * FROM official_ranking_events WHERE id = ? FOR UPDATE');
            $lk->bind_param('i', $eventId);
            $lk->execute();
            $lockedEvent = $lk->get_result()->fetch_assoc();
            $lk->close();

            if (!$lockedEvent || empty($lockedEvent['end_at_utc'])) {
                $conn->rollback();
                return false;
            }

            if ((int) $lockedEvent['is_finalized'] === 1) {
                $conn->commit();
                return true;
            }

            $nowUtc = official_ranking_server_now_utc($conn);
            if (!$force && $nowUtc < (string) $lockedEvent['end_at_utc']) {
                $conn->rollback();
                return false;
            }

            $snapIns = $conn->prepare("
                INSERT INTO official_ranking_rankings_snapshot (
                    event_id, country_code, official_user_id, rank_position, official_name,
                    official_unique_id, official_avatar_url, primary_role, agency_count,
                    eligible_coins, eligible_usd, tx_count, last_valid_tx_at,
                    qualified, reward_eligible, frozen_at_utc
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    country_code = VALUES(country_code),
                    rank_position = VALUES(rank_position),
                    official_name = VALUES(official_name),
                    official_unique_id = VALUES(official_unique_id),
                    official_avatar_url = VALUES(official_avatar_url),
                    primary_role = VALUES(primary_role),
                    agency_count = VALUES(agency_count),
                    eligible_coins = VALUES(eligible_coins),
                    eligible_usd = VALUES(eligible_usd),
                    tx_count = VALUES(tx_count),
                    last_valid_tx_at = VALUES(last_valid_tx_at),
                    qualified = VALUES(qualified),
                    reward_eligible = VALUES(reward_eligible),
                    frozen_at_utc = VALUES(frozen_at_utc)
            ");

            $claimIns = $conn->prepare("
                INSERT IGNORE INTO official_ranking_reward_claims (
                    event_id, country_code, official_user_id,
                    rank_position, eligible_coins, eligible_usd, status
                ) VALUES (?, ?, ?, ?, ?, ?, 'eligible')
            ");

            $list = official_ranking_compute_live_global_rankings($conn, $lockedEvent);
            foreach ($list as $item) {
                $cCode = (string) ($item['country_code'] ?? 'XX');
                $oid = (int) $item['official_user_id'];
                $rankPos = (int) $item['rank'];
                $oName = (string) $item['official_name'];
                $oUid = (string) ($item['official_unique_id'] ?? '');
                $oAvatar = (string) ($item['official_avatar_url'] ?? '');
                $pRole = (string) ($item['primary_role'] ?? '');
                $agCount = (int) ($item['agency_count'] ?? 0);
                $eCoins = $item['eligible_coins_raw'];
                $eUsd = number_format($item['eligible_usd'], 2, '.', '');
                $txCount = (int) $item['tx_count'];
                $lastTx = $item['last_valid_tx_at'];
                $qual = !empty($item['qualified']) ? 1 : 0;
                $rewElig = !empty($item['reward_eligible']) ? 1 : 0;

                if ($snapIns) {
                    $snapIns->bind_param(
                        'isiissssissisiis',
                        $eventId, $cCode, $oid, $rankPos, $oName,
                        $oUid, $oAvatar, $pRole, $agCount,
                        $eCoins, $eUsd, $txCount, $lastTx,
                        $qual, $rewElig, $nowUtc
                    );
                    $snapIns->execute();
                }

                if ($rewElig === 1 && $claimIns) {
                    $claimIns->bind_param(
                        'isiiss',
                        $eventId, $cCode, $oid, $rankPos, $eCoins, $eUsd
                    );
                    $claimIns->execute();
                }
            }

            if ($snapIns) {
                $snapIns->close();
            }
            if ($claimIns) {
                $claimIns->close();
            }

            $fin = $conn->prepare('UPDATE official_ranking_events SET is_finalized = 1, finalized_at_utc = ? WHERE id = ?');
            $fin->bind_param('si', $nowUtc, $eventId);
            $fin->execute();
            $fin->close();

            $conn->commit();
            return true;
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('official_ranking_maybe_auto_freeze error: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('official_ranking_compute_global_rankings')) {
    /** Return global rankings across all officials (snapshot if frozen, otherwise live). */
    function official_ranking_compute_global_rankings(mysqli $conn, array $event): array
    {
        $eventId = (int) $event['id'];
        $claimsByOfficial = [];
        $cSt = $conn->prepare('SELECT official_user_id, status FROM official_ranking_reward_claims WHERE event_id = ?');
        if ($cSt) {
            $cSt->bind_param('i', $eventId);
            $cSt->execute();
            $cRes = $cSt->get_result();
            while ($cr = $cRes->fetch_assoc()) {
                $claimsByOfficial[(int) $cr['official_user_id']] = (string) $cr['status'];
            }
            $cSt->close();
        }

        if (!empty($event['is_frozen'])) {
            $st = $conn->prepare("
                SELECT s.*, u.unique_user_id AS live_unique_id
                FROM official_ranking_rankings_snapshot s
                LEFT JOIN users u ON u.id = s.official_user_id
                WHERE s.event_id = ?
                ORDER BY s.rank_position ASC, s.official_user_id ASC
            ");
            if ($st) {
                $st->bind_param('i', $eventId);
                $st->execute();
                $res = $st->get_result();
                $rows = [];
                while ($r = $res->fetch_assoc()) {
                    $oid = (int) $r['official_user_id'];
                    $coins = (float) $r['eligible_coins'];
                    $cCode = (string) ($r['country_code'] ?? 'XX');
                    $usd = official_ranking_display_usd((string) ($r['primary_role'] ?? ''), $coins);
                    $rows[] = [
                        'rank' => (int) $r['rank_position'],
                        'official_user_id' => $oid,
                        'official_unique_id' => (string) ($r['live_unique_id'] ?: $r['official_unique_id'] ?: ''),
                        'official_name' => (string) $r['official_name'],
                        'official_avatar_url' => official_ranking_media_url($r['official_avatar_url'] ?? ''),
                        'primary_role' => (string) ($r['primary_role'] ?? ''),
                        'agency_count' => (int) ($r['agency_count'] ?? 0),
                        'country_code' => $cCode !== '' ? $cCode : 'XX',
                        'country_label' => ($cCode !== '' && $cCode !== 'XX') ? (game_win_country_label($cCode) ?: $cCode) : 'Global',
                        'eligible_coins' => $coins,
                        'eligible_coins_raw' => official_ranking_decimal($r['eligible_coins']),
                        'eligible_coins_formatted' => official_ranking_format_coins($coins),
                        'eligible_usd' => $usd,
                        'eligible_usd_formatted' => official_ranking_format_usd($usd),
                        'tx_count' => (int) $r['tx_count'],
                        'last_valid_tx_at' => $r['last_valid_tx_at'] ? (string) $r['last_valid_tx_at'] : null,
                        'qualified' => (int) $r['qualified'] === 1,
                        'reward_eligible' => (int) $r['reward_eligible'] === 1,
                        'claim_status' => $claimsByOfficial[$oid] ?? null,
                    ];
                }
                $st->close();
                return $rows;
            }
        }

        $rows = official_ranking_compute_live_global_rankings($conn, $event);
        foreach ($rows as &$r) {
            $oid = (int) $r['official_user_id'];
            $r['claim_status'] = $claimsByOfficial[$oid] ?? null;
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('official_ranking_get_board_payload')) {
    /** Build full JSON payload for GET action=board (Global Top 50 officials). */
    function official_ranking_get_board_payload(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, true);
        $viewer = official_ranking_resolve_viewer($conn, $req, $isAdminCaller);

        $allRows = official_ranking_compute_global_rankings($conn, $event);

        if (!empty($viewer['user_id'])) {
            foreach ($allRows as $row) {
                if ((int) $row['official_user_id'] === (int) $viewer['user_id']) {
                    $viewer['is_official'] = true;
                    $viewer['official_rank'] = (int) $row['rank'];
                    $viewer['official_coins'] = (float) $row['eligible_coins'];
                    $viewer['official_coins_raw'] = $row['eligible_coins_raw'];
                    $viewer['official_coins_formatted'] = (string) $row['eligible_coins_formatted'];
                    $viewer['official_qualified'] = (bool) $row['qualified'];
                    $viewer['official_reward_eligible'] = (bool) $row['reward_eligible'];
                    break;
                }
            }
        }

        $page = max(1, (int) ($req['page'] ?? 1));
        $limit = max(1, min(50, (int) ($req['limit'] ?? 50)));
        $topRows = array_slice($allRows, 0, 50);
        $total = count($topRows);
        $offset = ($page - 1) * $limit;
        $paged = array_slice($topRows, $offset, $limit);

        return [
            'success' => true,
            'status' => 'success',
            'server_time_utc' => $event['server_time_utc'],
            'event' => $event,
            'viewer' => $viewer,
            'country' => [
                'code' => 'GLOBAL',
                'label' => 'Global',
            ],
            'rankings' => $paged,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_all' => count($allRows),
                'has_more' => ($offset + count($paged)) < $total,
            ],
            'rules' => official_ranking_rules_list($event),
            'reward' => [
                'item_name' => $event['reward_item_name'],
                'coins' => $event['reward_coins'],
                'coins_formatted' => official_ranking_format_coins($event['reward_coins']),
                'item_image_url' => '/assets/agency_pk/reward_iphone17_official.png',
                'coins_image_url' => '/assets/agency_pk/figma/reward_coins_60m.png',
            ],
        ];
    }
}

if (!function_exists('official_ranking_get_reward_payload')) {
    /** Build JSON payload for GET action=reward. */
    function official_ranking_get_reward_payload(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, true);
        $viewer = official_ranking_resolve_viewer($conn, $req, $isAdminCaller);

        $viewerClaim = null;
        if (!empty($viewer['user_id'])) {
            foreach (official_ranking_compute_global_rankings($conn, $event) as $row) {
                if ((int) $row['official_user_id'] === (int) $viewer['user_id']) {
                    $viewer['is_official'] = true;
                    $viewer['official_rank'] = (int) $row['rank'];
                    $viewer['official_coins'] = (float) $row['eligible_coins'];
                    $viewer['official_coins_raw'] = $row['eligible_coins_raw'];
                    $viewer['official_coins_formatted'] = $row['eligible_coins_formatted'];
                    $viewer['official_qualified'] = (bool) $row['qualified'];
                    $viewer['official_reward_eligible'] = (bool) $row['reward_eligible'];
                    break;
                }
            }
            $st = $conn->prepare('SELECT status, physical_reward_status, coins_awarded, country_code FROM official_ranking_reward_claims WHERE event_id = ? AND official_user_id = ? LIMIT 1');
            if ($st) {
                $eid = (int) $event['id'];
                $uid = (int) $viewer['user_id'];
                $st->bind_param('ii', $eid, $uid);
                $st->execute();
                $viewerClaim = $st->get_result()->fetch_assoc() ?: null;
                $st->close();
            }
        }

        return [
            'success' => true,
            'status' => 'success',
            'server_time_utc' => $event['server_time_utc'],
            'event' => $event,
            'viewer' => $viewer,
            'reward' => [
                'item_name' => $event['reward_item_name'],
                'coins' => $event['reward_coins'],
                'coins_formatted' => official_ranking_format_coins($event['reward_coins']),
                'item_image_url' => '/assets/agency_pk/reward_iphone17_official.png',
                'coins_image_url' => '/assets/agency_pk/figma/reward_coins_60m.png',
            ],
            'viewer_claim' => $viewerClaim,
        ];
    }
}

if (!function_exists('official_ranking_admin_process_claim')) {
    /**
     * Strictly separates eligibility -> admin approval -> coin/item fulfillment
     * with row-level FOR UPDATE locking to prevent duplicate payouts.
     */
    function official_ranking_admin_process_claim(
        mysqli $conn,
        int $claimId,
        int $adminId,
        string $claimAction,
        string $notes = ''
    ): array {
        official_ranking_ensure_schema($conn);
        $claimAction = strtolower(trim($claimAction));
        if ($claimId <= 0 || $adminId <= 0) {
            return ['ok' => false, 'message' => 'Valid claim_id and admin_id are required'];
        }
        if (!in_array($claimAction, ['approve', 'fulfill', 'mark_delivered', 'reject'], true)) {
            return ['ok' => false, 'message' => 'Unsupported claim action'];
        }

        $conn->begin_transaction();
        try {
            $st = $conn->prepare('SELECT * FROM official_ranking_reward_claims WHERE id = ? FOR UPDATE');
            $st->bind_param('i', $claimId);
            $st->execute();
            $claim = $st->get_result()->fetch_assoc();
            $st->close();

            if (!$claim) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Claim record not found'];
            }

            $evSt = $conn->prepare('SELECT * FROM official_ranking_events WHERE id = ? LIMIT 1');
            $evId = (int) $claim['event_id'];
            $evSt->bind_param('i', $evId);
            $evSt->execute();
            $event = $evSt->get_result()->fetch_assoc();
            $evSt->close();

            $nowUtc = official_ranking_server_now_utc($conn);
            $status = (string) $claim['status'];
            $officialId = (int) $claim['official_user_id'];
            if (!$event || !(int) $event['is_finalized']) {
                throw new RuntimeException('Event standings must be finalized before processing claims');
            }
            $rewardCoins = official_ranking_decimal($event['reward_coins']);
            $noteClean = trim($notes);

            if ($claimAction === 'approve') {
                if ($status !== 'eligible') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => "Cannot approve claim in status '{$status}'"];
                }
                $u = $conn->prepare("
                    UPDATE official_ranking_reward_claims
                    SET status = 'approved',
                        approved_by_admin_id = ?,
                        approved_at = ?,
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('issi', $adminId, $nowUtc, $noteClean, $claimId);
                $u->execute();
                $u->close();
                official_ranking_write_admin_log($conn, $adminId, $officialId, 'official_ranking_reward_approve', "Approved Official Ranking claim #{$claimId} for official #{$officialId}");
            } elseif ($claimAction === 'fulfill') {
                if ($status !== 'approved') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Claim must be approved before fulfillment'];
                }
                if (!empty($claim['coin_transaction_id'])) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Coins have already been distributed for this claim'];
                }
                if ($officialId <= 0 || official_ranking_decimal_compare($rewardCoins, '0.00') <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Invalid official user or reward coin amount'];
                }

                // 1. Preserve legacy balances when the canonical wallet does not yet exist.
                $owner = $conn->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
                $owner->bind_param('i', $officialId);
                $owner->execute();
                if (!$owner->get_result()->fetch_assoc()) {
                    throw new RuntimeException('Official account no longer exists');
                }
                $owner->close();
                $seed = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                    SELECT id, GREATEST(COALESCE(gold_coins, 0), 0), 0.00, NOW(), NOW() FROM users WHERE id = ?
                    ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)');
                $seed->bind_param('i', $officialId);
                $seed->execute();
                $seed->close();

                // Atomic credit to canonical user_coins + mirror to users.gold_coins.
                $wc = $conn->prepare("
                    INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                    VALUES (?, ?, 0.00, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE
                        gold_coins = gold_coins + VALUES(gold_coins),
                        updated_at = NOW()
                ");
                $wc->bind_param('is', $officialId, $rewardCoins);
                $wc->execute();
                $wc->close();

                $mirror = $conn->prepare('UPDATE users u INNER JOIN user_coins w ON w.user_id = u.id SET u.gold_coins = w.gold_coins WHERE u.id = ?');
                $mirror->bind_param('i', $officialId);
                $mirror->execute();
                $mirror->close();

                // 2. Audit ledger in coin_transactions
                $desc = "Official Ranking Reward (Event #{$evId}, Official #{$officialId}, Claim #{$claimId})";
                $tx = $conn->prepare("
                    INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                    VALUES (?, ?, ?, 0.00, 'official_ranking_reward', ?)
                ");
                $tx->bind_param('iiss', $adminId, $officialId, $rewardCoins, $desc);
                $tx->execute();
                $txId = (int) $tx->insert_id;
                $tx->close();

                // 3. Mark fulfilled
                $u = $conn->prepare("
                    UPDATE official_ranking_reward_claims
                    SET status = 'fulfilled',
                        coins_awarded = ?,
                        coin_transaction_id = ?,
                        fulfilled_by_admin_id = ?,
                        fulfilled_at = ?,
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ? AND coin_transaction_id IS NULL
                ");
                $u->bind_param('siissi', $rewardCoins, $txId, $adminId, $nowUtc, $noteClean, $claimId);
                $u->execute();
                if ($u->affected_rows !== 1) {
                    $u->close();
                    throw new RuntimeException('Concurrent duplicate fulfillment prevented');
                }
                $u->close();

                official_ranking_write_admin_log($conn, $adminId, $officialId, 'official_ranking_reward_fulfill', "Credited {$rewardCoins} coins (tx #{$txId}) for Official Ranking claim #{$claimId}");
            } elseif ($claimAction === 'mark_delivered') {
                if (!in_array($status, ['approved', 'fulfilled'], true)) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Claim must be approved or fulfilled before marking iPhone 17 delivered'];
                }
                $u = $conn->prepare("
                    UPDATE official_ranking_reward_claims
                    SET physical_reward_status = 'delivered',
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('si', $noteClean, $claimId);
                $u->execute();
                $u->close();
                official_ranking_write_admin_log($conn, $adminId, $officialId, 'official_ranking_physical_delivered', "Marked iPhone 17 delivered for Official Ranking claim #{$claimId}");
            } elseif ($claimAction === 'reject') {
                if ($status === 'fulfilled' || !empty($claim['coin_transaction_id']) || $claim['physical_reward_status'] === 'delivered') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Cannot reject an already fulfilled claim'];
                }
                $u = $conn->prepare("
                    UPDATE official_ranking_reward_claims
                    SET status = 'rejected',
                        physical_reward_status = 'rejected',
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('si', $noteClean, $claimId);
                $u->execute();
                $u->close();
                official_ranking_write_admin_log($conn, $adminId, $officialId, 'official_ranking_reward_reject', "Rejected Official Ranking claim #{$claimId}");
            }

            $fresh = $conn->prepare('SELECT * FROM official_ranking_reward_claims WHERE id = ? LIMIT 1');
            $fresh->bind_param('i', $claimId);
            $fresh->execute();
            $updated = $fresh->get_result()->fetch_assoc();
            $fresh->close();
            $conn->commit();

            return ['ok' => true, 'message' => 'Claim updated', 'claim' => $updated];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Official Ranking claim processing failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Claim could not be processed; no changes were saved'];
        }
    }
}

if (!function_exists('official_ranking_write_admin_log')) {
    function official_ranking_write_admin_log(mysqli $conn, int $adminId, int $targetUserId, string $actionType, string $details): void
    {
        $st = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, new_value, created_at) VALUES (?, ?, NULLIF(?, 0), ?, NOW())');
        $st->bind_param('isis', $adminId, $actionType, $targetUserId, $details);
        $st->execute();
        $st->close();
    }
}
