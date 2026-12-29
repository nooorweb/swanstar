<?php
/**
 * Agency PK / Agency Activity Event Helpers.
 *
 * Implements country-isolated agency rankings, server-synced countdown/freeze,
 * reward eligibility calculation, and atomic duplicate-safe reward claims.
 */

require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';

/** Monetary arithmetic uses decimal strings; floats are only for display fields. */
function agency_pk_decimal($value): string
{
    $value = trim((string) $value);
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) {
        throw new InvalidArgumentException('Expected a non-negative amount with at most two decimal places');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 2, '0');
}

function agency_pk_decimal_compare($left, $right): int
{
    $a = ltrim(str_replace('.', '', agency_pk_decimal($left)), '0') ?: '0';
    $b = ltrim(str_replace('.', '', agency_pk_decimal($right)), '0') ?: '0';
    return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
}

function agency_pk_decimal_add($left, $right): string
{
    $a = str_replace('.', '', agency_pk_decimal($left));
    $b = str_replace('.', '', agency_pk_decimal($right));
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
    return agency_pk_decimal(substr($sum, 0, -2) . '.' . substr($sum, -2));
}

function agency_pk_decimal_multiply($left, $right): string
{
    $a = str_replace('.', '', agency_pk_decimal($left));
    $b = str_replace('.', '', agency_pk_decimal($right));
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
    $rounded = agency_pk_decimal(substr($product, 0, -4) . '.' . substr($product, -4, 2));
    return (int) substr($product, -2) >= 50 ? agency_pk_decimal_add($rounded, '0.01') : $rounded;
}

if (!function_exists('agency_pk_ensure_schema')) {
    /** Create Agency PK tables and seed the default event idempotently. */
    function agency_pk_ensure_schema(mysqli $conn): void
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
            CREATE TABLE IF NOT EXISTS agency_pk_events (
                id INT NOT NULL AUTO_INCREMENT,
                event_key VARCHAR(64) NOT NULL,
                title VARCHAR(120) NOT NULL DEFAULT 'Agency Activity',
                ranking_metric ENUM('agency_earnings', 'coin_sales') NOT NULL DEFAULT 'agency_earnings',
                start_at_utc DATETIME NOT NULL,
                end_at_utc DATETIME NULL DEFAULT NULL,
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
                target_usd DECIMAL(20,2) NOT NULL DEFAULT 25000.00,
                coins_per_usd DECIMAL(20,2) NOT NULL DEFAULT 1000000.00,
                target_coins DECIMAL(24,2) NOT NULL DEFAULT 25000000000.00,
                reward_coins DECIMAL(20,2) NOT NULL DEFAULT 60000000.00,
                reward_item_name VARCHAR(120) NOT NULL DEFAULT 'iPhone 17',
                reward_mode ENUM('top_qualifying_only', 'all_qualifying') NOT NULL DEFAULT 'top_qualifying_only',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_finalized TINYINT(1) NOT NULL DEFAULT 0,
                finalized_at_utc DATETIME NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_agency_pk_event_key (event_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS agency_pk_rankings_snapshot (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                event_id INT NOT NULL,
                country_code VARCHAR(16) NOT NULL,
                agency_id INT NOT NULL,
                rank_position INT NOT NULL,
                owner_user_id INT NOT NULL,
                agency_name VARCHAR(255) NOT NULL,
                agency_logo_url TEXT NULL,
                eligible_coins DECIMAL(24,2) NOT NULL DEFAULT 0.00,
                eligible_usd DECIMAL(20,2) NOT NULL DEFAULT 0.00,
                tx_count INT NOT NULL DEFAULT 0,
                last_valid_tx_at DATETIME NULL DEFAULT NULL,
                qualified TINYINT(1) NOT NULL DEFAULT 0,
                reward_eligible TINYINT(1) NOT NULL DEFAULT 0,
                frozen_at_utc DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_event_country_agency (event_id, country_code, agency_id),
                KEY idx_event_country_rank (event_id, country_code, rank_position)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS agency_pk_reward_claims (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                event_id INT NOT NULL,
                country_code VARCHAR(16) NOT NULL,
                agency_id INT NOT NULL,
                owner_user_id INT NOT NULL,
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
                UNIQUE KEY uk_event_agency_claim (event_id, agency_id),
                KEY idx_claim_event_status (event_id, status),
                KEY idx_claim_country (event_id, country_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            INSERT IGNORE INTO agency_pk_events (
                event_key, title, ranking_metric, start_at_utc, end_at_utc, timezone,
                target_usd, coins_per_usd, target_coins, reward_coins, reward_item_name, reward_mode,
                is_active, is_finalized
            ) VALUES (
                'agency_pk_2026_12', 'Agency Activity', 'agency_earnings',
                '2026-11-30 19:00:00', '2026-12-31 19:00:00', 'Asia/Karachi',
                25000.00, 1000000.00, 25000000000.00, 60000000.00, 'iPhone 17', 'top_qualifying_only',
                1, 0
            )
        ");
        $connections[$conn] = true;
    }
}

if (!function_exists('agency_pk_server_now_utc')) {
    /** Authoritative DB UTC timestamp string. */
    function agency_pk_server_now_utc(mysqli $conn): string
    {
        $res = $conn->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s') AS now_utc");
        if ($res && ($row = $res->fetch_assoc()) && !empty($row['now_utc'])) {
            return (string) $row['now_utc'];
        }
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('agency_pk_utc_to_ts')) {
    function agency_pk_utc_to_ts(string $utcDatetime): int
    {
        try {
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->getTimestamp();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('agency_pk_local_to_utc')) {
    function agency_pk_local_to_utc(string $localDatetime, string $tzName): ?string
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

if (!function_exists('agency_pk_utc_to_local')) {
    function agency_pk_utc_to_local(string $utcDatetime, string $tzName): string
    {
        try {
            $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
            return $dt->setTimezone(new DateTimeZone($tzName ?: 'Asia/Karachi'))->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return $utcDatetime;
        }
    }
}

if (!function_exists('agency_pk_format_coins')) {
    /** Compact display formatting for large coin numbers without breaking 390px UI. */
    function agency_pk_format_coins(float $amount): string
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

if (!function_exists('agency_pk_format_usd')) {
    /** Compact dollar label for the ranking row. */
    function agency_pk_format_usd(float $usd): string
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
        if ($abs >= 1e3) {
            return $fmt($abs / 1e3, 'K');
        }
        $decimals = $abs >= 100 ? 0 : 2;
        return $sign . '$' . number_format($abs, $decimals, '.', ',');
    }
}

if (!function_exists('agency_pk_media_url')) {
    function agency_pk_media_url(?string $url): string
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

if (!function_exists('agency_pk_rules_list')) {
    /** Official 7 event rules — intentionally omits any closing clock time. */
    function agency_pk_rules_list(array $event = []): array
    {
        $targetUsd = isset($event['target_usd']) ? (float) $event['target_usd'] : 25000.0;
        $targetFmt = '$' . number_format($targetUsd, 0);
        $itemName = trim((string) ($event['reward_item_name'] ?? 'iPhone 17')) ?: 'iPhone 17';
        $rewardCoins = isset($event['reward_coins']) ? (float) $event['reward_coins'] : 60000000.0;
        $coinsText = ($rewardCoins >= 1e6 && fmod($rewardCoins, 1e6) === 0.0)
            ? ((int) ($rewardCoins / 1e6)) . ' million coins'
            : agency_pk_format_coins($rewardCoins) . ' coins';

        $tz = new DateTimeZone((string) ($event['timezone'] ?? 'Asia/Karachi'));
        $startDate = (new DateTimeImmutable((string) ($event['start_at_utc'] ?? '2026-11-30 19:00:00'), new DateTimeZone('UTC')))->setTimezone($tz)->format('F j, Y');
        $periodRule = "1. The Agency Ranking Event runs from {$startDate} with no end date.";
        if (!empty($event['end_at_utc'])) {
            $endDate = (new DateTimeImmutable((string) $event['end_at_utc'], new DateTimeZone('UTC')))->setTimezone($tz)->format('F j, Y');
            $periodRule = "1. The Agency Ranking Event runs from {$startDate} until {$endDate}.";
        }
        $winnerRule = ($event['reward_mode'] ?? 'top_qualifying_only') === 'all_qualifying'
            ? "4. Every agency reaching {$targetFmt} during the event qualifies for the rewards."
            : "4. Only the highest-ranked agency in each country reaching {$targetFmt} during the event qualifies for the rewards.";
        return [
            $periodRule,
            '2. Agencies compete against other agencies from their respective countries.',
            '3. Rankings are determined by eligible agency performance during the event period.',
            $winnerRule,
            "5. The event rewards include an {$itemName} and {$coinsText}.",
            '6. Only successful and verified transactions completed during the event period will be considered.',
            '7. The platform reserves the right to verify event results and make final reward decisions.',
        ];
    }
}

if (!function_exists('agency_pk_country_aliases_all')) {
    /** Return lowercase unique aliases (ISO-2, ISO-3, full names) for country matching. */
    function agency_pk_country_aliases_all(string $countryCode): array
    {
        $norm = game_win_normalize_country($countryCode);
        if ($norm === '') {
            return [];
        }
        $aliases = [$norm, game_win_country_label($norm)];
        foreach (game_win_country_alias_map() as $alias => $iso) {
            if ($iso === $norm) {
                $aliases[] = $alias;
            }
        }
        if (function_exists('agency_salary_country_aliases')) {
            foreach (agency_salary_country_aliases(game_win_country_label($norm)) as $a) {
                $aliases[] = $a;
            }
        }
        $seen = [];
        $out = [];
        foreach ($aliases as $a) {
            $k = strtolower(trim((string) $a));
            if ($k !== '' && !isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $k;
            }
        }
        return $out;
    }
}

if (!function_exists('agency_pk_is_valid_country')) {
    function agency_pk_is_valid_country(?string $raw): bool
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

if (!function_exists('agency_pk_get_event')) {
    /** Load event metadata, compute server clock status, and auto-freeze if past deadline. */
    function agency_pk_get_event(mysqli $conn, ?string $eventKey = null, bool $autoFreeze = true): array
    {
        agency_pk_ensure_schema($conn);

        $row = null;
        if ($eventKey !== null && trim($eventKey) !== '') {
            $st = $conn->prepare('SELECT * FROM agency_pk_events WHERE event_key = ? LIMIT 1');
            if ($st) {
                $ek = trim($eventKey);
                $st->bind_param('s', $ek);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
            }
            if (!$row) {
                throw new InvalidArgumentException('Agency PK event not found');
            }
        }
        if (!$row) {
            $res = $conn->query('SELECT * FROM agency_pk_events ORDER BY is_active DESC, id DESC LIMIT 1');
            $row = $res ? $res->fetch_assoc() : null;
        }
        if (!$row) {
            throw new RuntimeException('Agency PK event configuration missing');
        }

        $nowUtc = agency_pk_server_now_utc($conn);
        $nowTs = agency_pk_utc_to_ts($nowUtc);
        $startTs = agency_pk_utc_to_ts((string) $row['start_at_utc']);
        $endTs = !empty($row['end_at_utc']) ? agency_pk_utc_to_ts((string) $row['end_at_utc']) : null;

        $isEnded = ($endTs !== null && $nowTs >= $endTs) || ((int) $row['is_finalized'] === 1);
        if ($autoFreeze && $endTs !== null && $nowTs >= $endTs && (int) $row['is_finalized'] === 0) {
            if (!agency_pk_maybe_auto_freeze($conn, $row, false)) {
                throw new RuntimeException('Final standings are being prepared. Please retry.');
            }
            $re = $conn->prepare('SELECT * FROM agency_pk_events WHERE id = ? LIMIT 1');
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
            $nowUtc = agency_pk_server_now_utc($conn);
            $nowTs = agency_pk_utc_to_ts($nowUtc);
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
            'start_at_local' => agency_pk_utc_to_local((string) $row['start_at_utc'], $tz),
            'end_at_local' => $endTs !== null ? agency_pk_utc_to_local((string) $row['end_at_utc'], $tz) : null,
            'timezone' => $tz,
            'target_usd' => (float) $row['target_usd'],
            'target_usd_raw' => agency_pk_decimal($row['target_usd']),
            'coins_per_usd' => (float) $row['coins_per_usd'],
            'coins_per_usd_raw' => agency_pk_decimal($row['coins_per_usd']),
            'target_coins' => (float) $row['target_coins'],
            'target_coins_raw' => agency_pk_decimal($row['target_coins']),
            'reward_coins' => (float) $row['reward_coins'],
            'reward_coins_raw' => agency_pk_decimal($row['reward_coins']),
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

if (!function_exists('agency_pk_extract_bearer_token')) {
    function agency_pk_extract_bearer_token(): string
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

if (!function_exists('agency_pk_extract_user_ref')) {
    /** Return the first valid viewer reference across supported query/body parameter aliases. */
    function agency_pk_extract_user_ref(array $req): string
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

if (!function_exists('agency_pk_resolve_viewer')) {
    /**
     * Resolve viewer user, country (strictly enforced when user has a country),
     * and viewer's own agency membership if any.
     */
    function agency_pk_resolve_viewer(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        global $API_TOKEN;
        $userId = 0;
        $userRow = null;

        // 1. Try user Bearer api_token if it is not the static app API token
        $bearer = agency_pk_extract_bearer_token();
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
            $rawUser = agency_pk_extract_user_ref($req);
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

        // Strict country resolution: authenticated viewer's country cannot be bypassed by ?country=
        $viewerCountryCode = '';
        if ($userRow && agency_pk_is_valid_country($userRow['country'] ?? '')) {
            $viewerCountryCode = game_win_normalize_country((string) $userRow['country']);
        }

        $requestedCountry = trim((string) ($req['country'] ?? $req['c'] ?? ''));
        $requestedCode = agency_pk_is_valid_country($requestedCountry)
            ? game_win_normalize_country($requestedCountry)
            : '';

        if ($viewerCountryCode !== '' && !$isAdminCaller) {
            $countryCode = $viewerCountryCode;
        } elseif ($requestedCode !== '') {
            $countryCode = $requestedCode;
        } elseif ($viewerCountryCode !== '') {
            $countryCode = $viewerCountryCode;
        } else {
            $countryCode = 'PK';
        }

        $countryLabel = game_win_country_label($countryCode) ?: $countryCode;

        // Check viewer's agency (owned or joined)
        $viewerAgencyId = 0;
        if ($userId > 0) {
            $aSt = $conn->prepare('SELECT id FROM agencies WHERE user_id = ? LIMIT 1');
            if ($aSt) {
                $aSt->bind_param('i', $userId);
                $aSt->execute();
                $aRow = $aSt->get_result()->fetch_assoc();
                $aSt->close();
                if ($aRow) {
                    $viewerAgencyId = (int) $aRow['id'];
                }
            }
            if ($viewerAgencyId <= 0) {
                $mSt = $conn->prepare('SELECT agency_id FROM agency_members WHERE user_id = ? ORDER BY joined_at ASC LIMIT 1');
                if ($mSt) {
                    $mSt->bind_param('i', $userId);
                    $mSt->execute();
                    $mRow = $mSt->get_result()->fetch_assoc();
                    $mSt->close();
                    if ($mRow) {
                        $viewerAgencyId = (int) $mRow['agency_id'];
                    }
                }
            }
        }

        return [
            'user_id' => $userId,
            'unique_user_id' => (string) ($userRow['unique_user_id'] ?? ''),
            'name' => (string) ($userRow['user_name'] ?? ($userId > 0 ? 'User' : 'Guest')),
            'profile_url' => agency_pk_media_url($userRow['profile_url'] ?? ''),
            'country_code' => $countryCode,
            'country_label' => $countryLabel,
            'agency_id' => $viewerAgencyId,
            'agency_rank' => null,
            'agency_coins' => 0.0,
            'agency_coins_formatted' => '0',
            'agency_qualified' => false,
        ];
    }
}

if (!function_exists('agency_pk_list_agency_countries')) {
    /** Return sorted unique normalized ISO-2 country codes for existing agencies. */
    function agency_pk_list_agency_countries(mysqli $conn): array
    {
        $sql = "
            SELECT DISTINCT COALESCE(NULLIF(TRIM(a.country), ''), TRIM(u.country)) AS raw_country
            FROM agencies a
            INNER JOIN users u ON u.id = a.user_id
        ";
        $res = $conn->query($sql);
        $codes = [];
        while ($res && ($row = $res->fetch_assoc())) {
            $raw = (string) ($row['raw_country'] ?? '');
            if (!agency_pk_is_valid_country($raw)) {
                continue;
            }
            $code = game_win_normalize_country($raw);
            if ($code !== '') {
                $codes[$code] = true;
            }
        }
        $list = array_keys($codes);
        sort($list);
        return $list;
    }
}

if (!function_exists('agency_pk_score_and_sort_agencies')) {
    /** Score a map of agencies over the event window, sort deterministically, and apply ranks. */
    function agency_pk_score_and_sort_agencies(mysqli $conn, array $event, array $agencies): array
    {
        if ($agencies === []) {
            return [];
        }

        // Convert event bounds to server DB timezone (transactions store server NOW(), which on server is UTC,
        // and agencies.created_at / joined_at also use NOW()).
        $startBound = (string) $event['start_at_utc'];
        $endBound = (string) $event['end_at_utc'];
        $nowUtc = agency_pk_server_now_utc($conn);
        $effectiveEnd = $endBound === '' || $nowUtc < $endBound ? $nowUtc : $endBound;

        // If event hasn't started yet, return 0 scores cleanly
        $scoresActive = ($effectiveEnd >= $startBound);

        if ($scoresActive) {
            $agencyIds = array_keys($agencies);
            $inIds = implode(',', array_map('intval', $agencyIds));

            // Deduplicate (agency_id, user_id) with earliest join date
            $joinMap = [];
            foreach ($agencies as $aid => $ag) {
                $uid = (int) $ag['owner_user_id'];
                if ($uid > 0) {
                    $joinMap[$aid . ':' . $uid] = [
                        'agency_id' => $aid,
                        'user_id' => $uid,
                        'join_date' => $ag['created_at'],
                    ];
                }
            }
            $mRes = $conn->query("SELECT agency_id, user_id, joined_at FROM agency_members WHERE agency_id IN ($inIds)");
            while ($mRes && ($mr = $mRes->fetch_assoc())) {
                $aid = (int) $mr['agency_id'];
                $uid = (int) $mr['user_id'];
                if ($aid <= 0 || $uid <= 0 || !isset($agencies[$aid])) {
                    continue;
                }
                $jd = (string) ($mr['joined_at'] ?: '2000-01-01 00:00:00');
                $k = $aid . ':' . $uid;
                if (!isset($joinMap[$k]) || $jd < $joinMap[$k]['join_date']) {
                    $joinMap[$k] = ['agency_id' => $aid, 'user_id' => $uid, 'join_date' => $jd];
                }
            }

            if ($joinMap !== []) {
                $metric = (string) ($event['ranking_metric'] ?? 'agency_earnings');
                $startEsc = $conn->real_escape_string($startBound);
                $endEsc = $conn->real_escape_string($effectiveEnd);

                // Build temp inline join table in chunks to avoid huge SQL queries
                foreach (array_chunk(array_values($joinMap), 250) as $chunk) {
                    $parts = [];
                    foreach ($chunk as $jm) {
                        $jdEsc = $conn->real_escape_string($jm['join_date']);
                        $parts[] = 'SELECT ' . (int) $jm['agency_id'] . ' AS agency_id, '
                            . (int) $jm['user_id'] . " AS user_id, '{$jdEsc}' AS join_date";
                    }
                    $jTable = implode(' UNION ALL ', $parts);

                    if ($metric === 'coin_sales') {
                        // Coin seller sales metric: merchant_to_user only, exclude self-transfers & refunds
                        $q = $conn->query("
                            SELECT j.agency_id,
                                   COALESCE(SUM(t.amount), 0) AS total_coins,
                                   COUNT(*) AS tx_cnt,
                                   MAX(t.released_at) AS max_tx_at
                            FROM ({$jTable}) j
                            INNER JOIN coin_seller_transfers t
                                ON t.seller_id = j.user_id
                               AND t.seller_id <> t.user_id
                               AND t.amount > 0
                               AND t.transfer_type = 'merchant_to_user'
                               AND t.released_at >= GREATEST(j.join_date, '{$startEsc}')
                               AND t.released_at <= '{$endEsc}'
                            LEFT JOIN coin_transactions ct ON ct.id = t.coin_transaction_id
                            WHERE (t.coin_transaction_id IS NULL OR ct.transaction_type = 'merchant_to_user')
                            GROUP BY j.agency_id
                        ");
                        while ($q && ($r = $q->fetch_assoc())) {
                            $aid = (int) $r['agency_id'];
                            if (!isset($agencies[$aid])) {
                                continue;
                            }
                            $agencies[$aid]['eligible_coins'] = agency_pk_decimal_add($agencies[$aid]['eligible_coins'], $r['total_coins']);
                            $agencies[$aid]['tx_count'] += (int) $r['tx_cnt'];
                            $maxAt = $r['max_tx_at'] ? (string) $r['max_tx_at'] : null;
                            if ($maxAt !== null && ($agencies[$aid]['last_valid_tx_at'] === null || $maxAt > $agencies[$aid]['last_valid_tx_at'])) {
                                $agencies[$aid]['last_valid_tx_at'] = $maxAt;
                            }
                        }
                    } else {
                        // Agency Work / Earnings metric (gift_transactions + coin_transactions user_to_user/lucky_gift_split)
                        $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';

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
                            $aid = (int) $r['agency_id'];
                            if (!isset($agencies[$aid])) {
                                continue;
                            }
                            $agencies[$aid]['eligible_coins'] = agency_pk_decimal_add($agencies[$aid]['eligible_coins'], $r['total_coins']);
                            $agencies[$aid]['tx_count'] += (int) $r['tx_cnt'];
                            $maxAt = $r['max_tx_at'] ? (string) $r['max_tx_at'] : null;
                            if ($maxAt !== null && ($agencies[$aid]['last_valid_tx_at'] === null || $maxAt > $agencies[$aid]['last_valid_tx_at'])) {
                                $agencies[$aid]['last_valid_tx_at'] = $maxAt;
                            }
                        }

                        $giftTypes = "'" . implode("','", agency_target_gift_coin_types()) . "'";
                        $coinQ = $conn->query("
                            SELECT j.agency_id,
                                   COALESCE(SUM(ct.diamond_coins_received), 0) AS total_coins,
                                   COUNT(*) AS tx_cnt,
                                   MAX(ct.created_at) AS max_tx_at
                            FROM ({$jTable}) j
                            INNER JOIN coin_transactions ct
                                ON ct.receiver_id = j.user_id
                               AND ct.sender_id > 0
                               AND ct.receiver_id > 0
                               AND ct.diamond_coins_received > 0
                               AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ({$giftTypes})
                               AND ct.created_at >= GREATEST(j.join_date, '{$startEsc}')
                               AND ct.created_at <= '{$endEsc}'
                            GROUP BY j.agency_id
                        ");
                        while ($coinQ && ($r = $coinQ->fetch_assoc())) {
                            $aid = (int) $r['agency_id'];
                            if (!isset($agencies[$aid])) {
                                continue;
                            }
                            $agencies[$aid]['eligible_coins'] = agency_pk_decimal_add($agencies[$aid]['eligible_coins'], $r['total_coins']);
                            $agencies[$aid]['tx_count'] += (int) $r['tx_cnt'];
                            $maxAt = $r['max_tx_at'] ? (string) $r['max_tx_at'] : null;
                            if ($maxAt !== null && ($agencies[$aid]['last_valid_tx_at'] === null || $maxAt > $agencies[$aid]['last_valid_tx_at'])) {
                                $agencies[$aid]['last_valid_tx_at'] = $maxAt;
                            }
                        }
                    }
                }
            }
        }

        if ((string) ($event['ranking_metric'] ?? 'agency_earnings') !== 'coin_sales') {
            foreach ($agencies as $aid => &$agency) {
                $excluded = incident_earnings_exclusion($conn,
                    'agency:' . $aid . ':event:' . (string) $event['event_key'], [$aid], $startBound, $effectiveEnd);
                $agency['eligible_coins'] = incident_amount_subtract($agency['eligible_coins'], $excluded);
            }
            unset($agency);
        }

        // Deterministic sort: highest eligible_coins, earliest last_valid_tx_at, higher tx_count, lowest agency_id
        $rows = array_values($agencies);
        usort($rows, static function (array $a, array $b): int {
            $scoreCompare = agency_pk_decimal_compare($a['eligible_coins'], $b['eligible_coins']);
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
            return $a['agency_id'] <=> $b['agency_id'];
        });

        return agency_pk_apply_rank_and_eligibility($rows, $event);
    }
}

if (!function_exists('agency_pk_compute_live_global_rankings')) {
    /** Dynamically calculate global agency rankings across all countries. */
    function agency_pk_compute_live_global_rankings(mysqli $conn, array $event): array
    {
        $sql = "
            SELECT a.id AS agency_id,
                   a.user_id AS owner_user_id,
                   a.agency_name,
                   a.agency_code,
                   a.logo_url,
                   a.created_at AS agency_created_at,
                   COALESCE(NULLIF(TRIM(a.country), ''), TRIM(u.country), '') AS effective_country,
                   u.profile_url AS owner_profile_url,
                   u.unique_user_id AS owner_unique_id
            FROM agencies a
            INNER JOIN users u ON u.id = a.user_id
        ";
        $agencies = [];
        $res = $conn->query($sql);
        while ($res && ($row = $res->fetch_assoc())) {
            $aid = (int) $row['agency_id'];
            $logo = agency_pk_media_url($row['logo_url'] ?? '');
            if ($logo === '') {
                $logo = agency_pk_media_url($row['owner_profile_url'] ?? '');
            }
            $rawCountry = (string) ($row['effective_country'] ?? '');
            $cCode = agency_pk_is_valid_country($rawCountry) ? game_win_normalize_country($rawCountry) : '';
            $agencies[$aid] = [
                'agency_id' => $aid,
                'owner_user_id' => (int) $row['owner_user_id'],
                'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
                'agency_name' => (string) $row['agency_name'],
                'agency_code' => (string) $row['agency_code'],
                'agency_logo_url' => $logo,
                'country_code' => $cCode !== '' ? $cCode : 'XX',
                'country_label' => $cCode !== '' ? (game_win_country_label($cCode) ?: $cCode) : 'Global',
                'created_at' => (string) ($row['agency_created_at'] ?: '2000-01-01 00:00:00'),
                'eligible_coins' => '0.00',
                'tx_count' => 0,
                'last_valid_tx_at' => null,
            ];
        }

        return agency_pk_score_and_sort_agencies($conn, $event, $agencies);
    }
}

if (!function_exists('agency_pk_compute_live_country_rankings')) {
    /**
     * Dynamically calculate country-specific agency rankings from MySQL records.
     * Supports both 'agency_earnings' (default) and 'coin_sales' metrics.
     */
    function agency_pk_compute_live_country_rankings(
        mysqli $conn,
        array $event,
        string $countryCode,
        bool $clampToDeadlineOnly = false
    ): array {
        $countryCode = game_win_normalize_country($countryCode);
        if ($countryCode === '') {
            return [];
        }
        $aliases = agency_pk_country_aliases_all($countryCode);
        if ($aliases === []) {
            return [];
        }

        // Resolve agencies belonging strictly to this country
        $placeholders = implode(',', array_fill(0, count($aliases), '?'));
        $types = str_repeat('s', count($aliases));
        $sql = "
            SELECT a.id AS agency_id,
                   a.user_id AS owner_user_id,
                   a.agency_name,
                   a.agency_code,
                   a.logo_url,
                   a.created_at AS agency_created_at,
                   COALESCE(NULLIF(TRIM(a.country), ''), TRIM(u.country)) AS effective_country,
                   u.profile_url AS owner_profile_url,
                   u.unique_user_id AS owner_unique_id
            FROM agencies a
            INNER JOIN users u ON u.id = a.user_id
            WHERE LOWER(TRIM(COALESCE(NULLIF(TRIM(a.country), ''), TRIM(u.country), ''))) IN ($placeholders)
              AND LOWER(TRIM(COALESCE(NULLIF(TRIM(a.country), ''), TRIM(u.country), ''))) NOT IN ('', 'global', 'all')
        ";

        $agencies = [];
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$aliases);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $aid = (int) $row['agency_id'];
            $logo = agency_pk_media_url($row['logo_url'] ?? '');
            if ($logo === '') {
                $logo = agency_pk_media_url($row['owner_profile_url'] ?? '');
            }
            $agencies[$aid] = [
                'agency_id' => $aid,
                'owner_user_id' => (int) $row['owner_user_id'],
                'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
                'agency_name' => (string) $row['agency_name'],
                'agency_code' => (string) $row['agency_code'],
                'agency_logo_url' => $logo,
                'country_code' => $countryCode,
                'country_label' => game_win_country_label($countryCode) ?: $countryCode,
                'created_at' => (string) ($row['agency_created_at'] ?: '2000-01-01 00:00:00'),
                'eligible_coins' => '0.00',
                'tx_count' => 0,
                'last_valid_tx_at' => null,
            ];
        }
        $stmt->close();

        return agency_pk_score_and_sort_agencies($conn, $event, $agencies);
    }
}

if (!function_exists('agency_pk_apply_rank_and_eligibility')) {
    /** Assign 1-based ranks, USD value, qualification, and single #1 winner eligibility. */
    function agency_pk_apply_rank_and_eligibility(array $rows, array $event): array
    {
        $coinsPerUsd = max(1.0, (float) ($event['coins_per_usd'] ?? 1000000.0));
        $targetCoins = $event['target_coins_raw'] ?? $event['target_coins'] ?? '25000000000.00';
        $rewardMode = (string) ($event['reward_mode'] ?? 'top_qualifying_only');

        $winnerAssigned = false;
        $rank = 1;
        foreach ($rows as &$r) {
            $rawCoins = agency_pk_decimal($r['eligible_coins_raw'] ?? $r['eligible_coins'] ?? '0.00');
            $coins = (float) $rawCoins;
            $usd = round($coins / $coinsPerUsd, 2);
            $qualified = agency_pk_decimal_compare($rawCoins, $targetCoins) >= 0;
            $rewardEligible = false;

            if ($qualified) {
                if ($rewardMode === 'all_qualifying') {
                    $rewardEligible = true;
                } elseif (!$winnerAssigned && $rank === 1) {
                    $rewardEligible = true;
                    $winnerAssigned = true;
                } elseif (!$winnerAssigned && $rewardMode === 'top_qualifying_only') {
                    // Highest-ranked agency that met target_coins
                    $rewardEligible = true;
                    $winnerAssigned = true;
                }
            }

            $r['rank'] = $rank++;
            $r['eligible_coins'] = $coins;
            $r['eligible_coins_raw'] = $rawCoins;
            $r['eligible_coins_formatted'] = agency_pk_format_coins($coins);
            $r['eligible_usd'] = $usd;
            $r['eligible_usd_formatted'] = agency_pk_format_usd($usd);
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

if (!function_exists('agency_pk_compute_country_rankings')) {
    /** Return frozen snapshot if event ended & finalized; otherwise live dynamic ranking. */
    function agency_pk_compute_country_rankings(mysqli $conn, array $event, string $countryCode): array
    {
        $countryCode = game_win_normalize_country($countryCode);
        if ($countryCode === '') {
            return [];
        }
        $eventId = (int) $event['id'];

        $claimsByAgency = [];
        $cSt = $conn->prepare('SELECT agency_id, status FROM agency_pk_reward_claims WHERE event_id = ? AND country_code = ?');
        if ($cSt) {
            $cSt->bind_param('is', $eventId, $countryCode);
            $cSt->execute();
            $cRes = $cSt->get_result();
            while ($cr = $cRes->fetch_assoc()) {
                $claimsByAgency[(int) $cr['agency_id']] = (string) $cr['status'];
            }
            $cSt->close();
        }

        if (!empty($event['is_frozen'])) {
            $st = $conn->prepare("
                SELECT s.*, a.agency_code, u.unique_user_id AS owner_unique_id
                FROM agency_pk_rankings_snapshot s
                LEFT JOIN agencies a ON a.id = s.agency_id
                LEFT JOIN users u ON u.id = s.owner_user_id
                WHERE s.event_id = ? AND s.country_code = ?
                ORDER BY s.rank_position ASC, s.agency_id ASC
            ");
            if ($st) {
                $st->bind_param('is', $eventId, $countryCode);
                $st->execute();
                $res = $st->get_result();
                $rows = [];
                while ($r = $res->fetch_assoc()) {
                    $aid = (int) $r['agency_id'];
                    $coins = (float) $r['eligible_coins'];
                    $rows[] = [
                        'rank' => (int) $r['rank_position'],
                        'agency_id' => $aid,
                        'owner_user_id' => (int) $r['owner_user_id'],
                        'owner_unique_id' => (string) ($r['owner_unique_id'] ?? ''),
                        'agency_name' => (string) $r['agency_name'],
                        'agency_code' => (string) ($r['agency_code'] ?? ''),
                        'agency_logo_url' => agency_pk_media_url($r['agency_logo_url'] ?? ''),
                        'country_code' => $countryCode,
                        'country_label' => game_win_country_label($countryCode) ?: $countryCode,
                        'eligible_coins' => $coins,
                        'eligible_coins_raw' => agency_pk_decimal($r['eligible_coins']),
                        'eligible_coins_formatted' => agency_pk_format_coins($coins),
                        'eligible_usd' => (float) $r['eligible_usd'],
                        'eligible_usd_formatted' => agency_pk_format_usd((float) $r['eligible_usd']),
                        'tx_count' => (int) $r['tx_count'],
                        'last_valid_tx_at' => $r['last_valid_tx_at'] ? (string) $r['last_valid_tx_at'] : null,
                        'qualified' => (int) $r['qualified'] === 1,
                        'reward_eligible' => (int) $r['reward_eligible'] === 1,
                        'claim_status' => $claimsByAgency[$aid] ?? null,
                    ];
                }
                $st->close();
                return $rows;
            }
        }

        $rows = agency_pk_compute_live_country_rankings($conn, $event, $countryCode, !empty($event['is_ended']));
        foreach ($rows as &$r) {
            $aid = (int) $r['agency_id'];
            $r['claim_status'] = $claimsByAgency[$aid] ?? null;
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('agency_pk_maybe_auto_freeze')) {
    /**
     * Atomically freeze final rankings across all countries and create `eligible`
     * claim rows (duplicate-safe via uk_event_agency_claim).
     */
    function agency_pk_maybe_auto_freeze(mysqli $conn, array $event, bool $force = false): bool
    {
        $eventId = (int) ($event['id'] ?? 0);
        if ($eventId <= 0) {
            return false;
        }

        $conn->begin_transaction();
        try {
            $lk = $conn->prepare('SELECT * FROM agency_pk_events WHERE id = ? FOR UPDATE');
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

            $nowUtc = agency_pk_server_now_utc($conn);
            if (!$force && $nowUtc < (string) $lockedEvent['end_at_utc']) {
                $conn->rollback();
                return false;
            }

            $countries = agency_pk_list_agency_countries($conn);

            $snapIns = $conn->prepare("
                INSERT INTO agency_pk_rankings_snapshot (
                    event_id, country_code, agency_id, rank_position, owner_user_id,
                    agency_name, agency_logo_url, eligible_coins, eligible_usd,
                    tx_count, last_valid_tx_at, qualified, reward_eligible, frozen_at_utc
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    rank_position = VALUES(rank_position),
                    owner_user_id = VALUES(owner_user_id),
                    agency_name = VALUES(agency_name),
                    agency_logo_url = VALUES(agency_logo_url),
                    eligible_coins = VALUES(eligible_coins),
                    eligible_usd = VALUES(eligible_usd),
                    tx_count = VALUES(tx_count),
                    last_valid_tx_at = VALUES(last_valid_tx_at),
                    qualified = VALUES(qualified),
                    reward_eligible = VALUES(reward_eligible),
                    frozen_at_utc = VALUES(frozen_at_utc)
            ");

            $claimIns = $conn->prepare("
                INSERT IGNORE INTO agency_pk_reward_claims (
                    event_id, country_code, agency_id, owner_user_id,
                    rank_position, eligible_coins, eligible_usd, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'eligible')
            ");

            foreach ($countries as $countryCode) {
                $list = agency_pk_compute_live_country_rankings($conn, $lockedEvent, $countryCode, true);
                foreach ($list as $item) {
                    $aid = (int) $item['agency_id'];
                    $rankPos = (int) $item['rank'];
                    $ownerId = (int) $item['owner_user_id'];
                    $agName = (string) $item['agency_name'];
                    $agLogo = (string) $item['agency_logo_url'];
                    $eCoins = $item['eligible_coins_raw'];
                    $eUsd = number_format($item['eligible_usd'], 2, '.', '');
                    $txCount = (int) $item['tx_count'];
                    $lastTx = $item['last_valid_tx_at'];
                    $qual = !empty($item['qualified']) ? 1 : 0;
                    $rewElig = !empty($item['reward_eligible']) ? 1 : 0;

                    if ($snapIns) {
                        $snapIns->bind_param(
                            'isiiissssisiis',
                            $eventId, $countryCode, $aid, $rankPos, $ownerId,
                            $agName, $agLogo, $eCoins, $eUsd,
                            $txCount, $lastTx, $qual, $rewElig, $nowUtc
                        );
                        $snapIns->execute();
                    }

                    if ($rewElig === 1 && $claimIns) {
                        $claimIns->bind_param(
                            'isiiiss',
                            $eventId, $countryCode, $aid, $ownerId, $rankPos, $eCoins, $eUsd
                        );
                        $claimIns->execute();
                    }
                }
            }

            if ($snapIns) {
                $snapIns->close();
            }
            if ($claimIns) {
                $claimIns->close();
            }

            $fin = $conn->prepare('UPDATE agency_pk_events SET is_finalized = 1, finalized_at_utc = ? WHERE id = ?');
            $fin->bind_param('si', $nowUtc, $eventId);
            $fin->execute();
            $fin->close();

            $conn->commit();
            return true;
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('agency_pk_maybe_auto_freeze error: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('agency_pk_compute_global_rankings')) {
    /** Return global rankings across all countries (snapshot if frozen, otherwise live). */
    function agency_pk_compute_global_rankings(mysqli $conn, array $event): array
    {
        $eventId = (int) $event['id'];
        $claimsByAgency = [];
        $cSt = $conn->prepare('SELECT agency_id, status FROM agency_pk_reward_claims WHERE event_id = ?');
        if ($cSt) {
            $cSt->bind_param('i', $eventId);
            $cSt->execute();
            $cRes = $cSt->get_result();
            while ($cr = $cRes->fetch_assoc()) {
                $claimsByAgency[(int) $cr['agency_id']] = (string) $cr['status'];
            }
            $cSt->close();
        }

        if (!empty($event['is_frozen'])) {
            $st = $conn->prepare("
                SELECT s.*, a.agency_code, u.unique_user_id AS owner_unique_id
                FROM agency_pk_rankings_snapshot s
                LEFT JOIN agencies a ON a.id = s.agency_id
                LEFT JOIN users u ON u.id = s.owner_user_id
                WHERE s.event_id = ?
            ");
            if ($st) {
                $st->bind_param('i', $eventId);
                $st->execute();
                $res = $st->get_result();
                $rows = [];
                while ($r = $res->fetch_assoc()) {
                    $aid = (int) $r['agency_id'];
                    $coins = (float) $r['eligible_coins'];
                    $cCode = (string) ($r['country_code'] ?? 'XX');
                    $rows[] = [
                        'rank' => 0,
                        'agency_id' => $aid,
                        'owner_user_id' => (int) $r['owner_user_id'],
                        'owner_unique_id' => (string) ($r['owner_unique_id'] ?? ''),
                        'agency_name' => (string) $r['agency_name'],
                        'agency_code' => (string) ($r['agency_code'] ?? ''),
                        'agency_logo_url' => agency_pk_media_url($r['agency_logo_url'] ?? ''),
                        'country_code' => $cCode !== '' ? $cCode : 'XX',
                        'country_label' => game_win_country_label($cCode) ?: ($cCode ?: 'Global'),
                        'eligible_coins' => $coins,
                        'eligible_coins_raw' => agency_pk_decimal($r['eligible_coins']),
                        'eligible_coins_formatted' => agency_pk_format_coins($coins),
                        'eligible_usd' => (float) $r['eligible_usd'],
                        'eligible_usd_formatted' => agency_pk_format_usd((float) $r['eligible_usd']),
                        'tx_count' => (int) $r['tx_count'],
                        'last_valid_tx_at' => $r['last_valid_tx_at'] ? (string) $r['last_valid_tx_at'] : null,
                        'qualified' => (int) $r['qualified'] === 1,
                        'reward_eligible' => (int) $r['reward_eligible'] === 1,
                        'claim_status' => $claimsByAgency[$aid] ?? null,
                    ];
                }
                $st->close();
                usort($rows, static function (array $a, array $b): int {
                    $cmp = agency_pk_decimal_compare($a['eligible_coins_raw'], $b['eligible_coins_raw']);
                    if ($cmp !== 0) {
                        return -$cmp;
                    }
                    $at = $a['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
                    $bt = $b['last_valid_tx_at'] ?? '9999-12-31 23:59:59';
                    if ($at !== $bt) {
                        return strcmp($at, $bt);
                    }
                    if ($a['tx_count'] !== $b['tx_count']) {
                        return ($a['tx_count'] > $b['tx_count']) ? -1 : 1;
                    }
                    return $a['agency_id'] <=> $b['agency_id'];
                });
                $rank = 1;
                foreach ($rows as &$row) {
                    $row['rank'] = $rank++;
                }
                unset($row);
                return $rows;
            }
        }

        $rows = agency_pk_compute_live_global_rankings($conn, $event);
        foreach ($rows as &$r) {
            $aid = (int) $r['agency_id'];
            $r['claim_status'] = $claimsByAgency[$aid] ?? null;
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('agency_pk_get_board_payload')) {
    /** Build full JSON payload for GET action=board (global top 50 unless country-locked admin). */
    function agency_pk_get_board_payload(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        $event = agency_pk_get_event($conn, $req['event_key'] ?? null, true);
        $viewer = agency_pk_resolve_viewer($conn, $req, $isAdminCaller);

        $scopedAdminCountry = '';
        if ($isAdminCaller && agency_pk_is_valid_country($req['country'] ?? '')) {
            $scopedAdminCountry = game_win_normalize_country((string) $req['country']);
        }

        if ($scopedAdminCountry !== '') {
            $countryCode = $scopedAdminCountry;
            $countryLabel = game_win_country_label($countryCode) ?: $countryCode;
            $allRows = agency_pk_compute_country_rankings($conn, $event, $countryCode);
        } else {
            $countryCode = 'GLOBAL';
            $countryLabel = 'Global';
            $allRows = agency_pk_compute_global_rankings($conn, $event);
        }

        if (!empty($viewer['agency_id'])) {
            foreach ($allRows as $row) {
                if ((int) $row['agency_id'] === (int) $viewer['agency_id']) {
                    $viewer['agency_rank'] = (int) $row['rank'];
                    $viewer['agency_coins'] = (float) $row['eligible_coins'];
                    $viewer['agency_coins_raw'] = $row['eligible_coins_raw'];
                    $viewer['agency_coins_formatted'] = (string) $row['eligible_coins_formatted'];
                    $viewer['agency_qualified'] = (bool) $row['qualified'];
                    break;
                }
            }
        }

        $page = max(1, (int) ($req['page'] ?? 1));
        $limit = max(1, min(100, (int) ($req['limit'] ?? 50)));
        $total = count($allRows);
        $offset = ($page - 1) * $limit;
        $paged = array_slice($allRows, $offset, $limit);

        return [
            'success' => true,
            'status' => 'success',
            'server_time_utc' => $event['server_time_utc'],
            'event' => $event,
            'viewer' => $viewer,
            'country' => [
                'code' => $countryCode,
                'label' => $countryLabel,
            ],
            'rankings' => $paged,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'has_more' => ($offset + count($paged)) < $total,
            ],
            'rules' => agency_pk_rules_list($event),
            'reward' => [
                'item_name' => $event['reward_item_name'],
                'coins' => $event['reward_coins'],
                'coins_formatted' => agency_pk_format_coins($event['reward_coins']),
                'item_image_url' => '/assets/agency_pk/reward_iphone17_official.png',
                'coins_image_url' => '/assets/agency_pk/figma/reward_coins_60m.png',
            ],
        ];
    }
}

if (!function_exists('agency_pk_get_reward_payload')) {
    /** Build JSON payload for GET action=reward. */
    function agency_pk_get_reward_payload(mysqli $conn, array $req, bool $isAdminCaller = false): array
    {
        $event = agency_pk_get_event($conn, $req['event_key'] ?? null, true);
        $viewer = agency_pk_resolve_viewer($conn, $req, $isAdminCaller);

        $viewerClaim = null;
        if (!empty($viewer['agency_id'])) {
            foreach (agency_pk_compute_country_rankings($conn, $event, $viewer['country_code']) as $row) {
                if ((int) $row['agency_id'] === (int) $viewer['agency_id']) {
                    $viewer['agency_rank'] = (int) $row['rank'];
                    $viewer['agency_coins'] = (float) $row['eligible_coins'];
                    $viewer['agency_coins_raw'] = $row['eligible_coins_raw'];
                    $viewer['agency_coins_formatted'] = $row['eligible_coins_formatted'];
                    $viewer['agency_qualified'] = (bool) $row['qualified'];
                    $viewer['agency_reward_eligible'] = (bool) $row['reward_eligible'];
                    break;
                }
            }
            $st = $conn->prepare('SELECT status, physical_reward_status, coins_awarded, country_code FROM agency_pk_reward_claims WHERE event_id = ? AND agency_id = ? AND country_code = ? LIMIT 1');
            if ($st) {
                $eid = (int) $event['id'];
                $aid = (int) $viewer['agency_id'];
                $countryCode = $viewer['country_code'];
                $st->bind_param('iis', $eid, $aid, $countryCode);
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
                'coins_formatted' => agency_pk_format_coins($event['reward_coins']),
                'item_image_url' => '/assets/agency_pk/reward_iphone17_official.png',
                'coins_image_url' => '/assets/agency_pk/figma/reward_coins_60m.png',
            ],
            'viewer_claim' => $viewerClaim,
        ];
    }
}

if (!function_exists('agency_pk_admin_process_claim')) {
    /**
     * Strictly separates eligibility -> admin approval -> coin/item fulfillment
     * with row-level FOR UPDATE locking to prevent duplicate payouts.
     */
    function agency_pk_admin_process_claim(
        mysqli $conn,
        int $claimId,
        int $adminId,
        string $claimAction,
        string $notes = ''
    ): array {
        agency_pk_ensure_schema($conn);
        $claimAction = strtolower(trim($claimAction));
        if ($claimId <= 0 || $adminId <= 0) {
            return ['ok' => false, 'message' => 'Valid claim_id and admin_id are required'];
        }
        if (!in_array($claimAction, ['approve', 'fulfill', 'mark_delivered', 'reject'], true)) {
            return ['ok' => false, 'message' => 'Unsupported claim action'];
        }

        $conn->begin_transaction();
        try {
            $st = $conn->prepare('SELECT * FROM agency_pk_reward_claims WHERE id = ? FOR UPDATE');
            $st->bind_param('i', $claimId);
            $st->execute();
            $claim = $st->get_result()->fetch_assoc();
            $st->close();

            if (!$claim) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Claim record not found'];
            }

            $evSt = $conn->prepare('SELECT * FROM agency_pk_events WHERE id = ? LIMIT 1');
            $evId = (int) $claim['event_id'];
            $evSt->bind_param('i', $evId);
            $evSt->execute();
            $event = $evSt->get_result()->fetch_assoc();
            $evSt->close();

            $nowUtc = agency_pk_server_now_utc($conn);
            $status = (string) $claim['status'];
            $ownerId = (int) $claim['owner_user_id'];
            if (!$event || !(int) $event['is_finalized']) {
                throw new RuntimeException('Event standings must be finalized before processing claims');
            }
            $rewardCoins = agency_pk_decimal($event['reward_coins']);
            $noteClean = trim($notes);

            if ($claimAction === 'approve') {
                if ($status !== 'eligible') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => "Cannot approve claim in status '{$status}'"];
                }
                $u = $conn->prepare("
                    UPDATE agency_pk_reward_claims
                    SET status = 'approved',
                        approved_by_admin_id = ?,
                        approved_at = ?,
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('issi', $adminId, $nowUtc, $noteClean, $claimId);
                $u->execute();
                $u->close();
                agency_pk_write_admin_log($conn, $adminId, $ownerId, 'agency_pk_reward_approve', "Approved Agency PK claim #{$claimId} for agency #{$claim['agency_id']}");
            } elseif ($claimAction === 'fulfill') {
                if ($status !== 'approved') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Claim must be approved before fulfillment'];
                }
                if (!empty($claim['coin_transaction_id'])) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Coins have already been distributed for this claim'];
                }
                if ($ownerId <= 0 || $rewardCoins <= 0) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Invalid agency owner or reward coin amount'];
                }

                // 1. Preserve legacy balances when the canonical wallet does not yet exist.
                $owner = $conn->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
                $owner->bind_param('i', $ownerId);
                $owner->execute();
                if (!$owner->get_result()->fetch_assoc()) {
                    throw new RuntimeException('Agency owner account no longer exists');
                }
                $owner->close();
                $seed = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                    SELECT id, GREATEST(COALESCE(gold_coins, 0), 0), 0.00, NOW(), NOW() FROM users WHERE id = ?
                    ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)');
                $seed->bind_param('i', $ownerId);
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
                $wc->bind_param('is', $ownerId, $rewardCoins);
                $wc->execute();
                $wc->close();

                $mirror = $conn->prepare('UPDATE users u INNER JOIN user_coins w ON w.user_id = u.id SET u.gold_coins = w.gold_coins WHERE u.id = ?');
                $mirror->bind_param('i', $ownerId);
                $mirror->execute();
                $mirror->close();

                // 2. Audit ledger in coin_transactions
                $desc = "Agency PK Reward (Event #{$evId}, Agency #{$claim['agency_id']}, Claim #{$claimId})";
                $tx = $conn->prepare("
                    INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                    VALUES (?, ?, ?, 0.00, 'agency_pk_reward', ?)
                ");
                $tx->bind_param('iiss', $adminId, $ownerId, $rewardCoins, $desc);
                $tx->execute();
                $txId = (int) $tx->insert_id;
                $tx->close();

                // 3. Mark fulfilled
                $u = $conn->prepare("
                    UPDATE agency_pk_reward_claims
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

                agency_pk_write_admin_log($conn, $adminId, $ownerId, 'agency_pk_reward_fulfill', "Credited {$rewardCoins} coins (tx #{$txId}) for Agency PK claim #{$claimId}");
            } elseif ($claimAction === 'mark_delivered') {
                if (!in_array($status, ['approved', 'fulfilled'], true)) {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Claim must be approved or fulfilled before marking iPhone 17 delivered'];
                }
                $u = $conn->prepare("
                    UPDATE agency_pk_reward_claims
                    SET physical_reward_status = 'delivered',
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('si', $noteClean, $claimId);
                $u->execute();
                $u->close();
                agency_pk_write_admin_log($conn, $adminId, $ownerId, 'agency_pk_physical_delivered', "Marked iPhone 17 delivered for Agency PK claim #{$claimId}");
            } elseif ($claimAction === 'reject') {
                if ($status === 'fulfilled' || !empty($claim['coin_transaction_id']) || $claim['physical_reward_status'] === 'delivered') {
                    $conn->rollback();
                    return ['ok' => false, 'message' => 'Cannot reject an already fulfilled claim'];
                }
                $u = $conn->prepare("
                    UPDATE agency_pk_reward_claims
                    SET status = 'rejected',
                        physical_reward_status = 'rejected',
                        notes = COALESCE(NULLIF(?, ''), notes)
                    WHERE id = ?
                ");
                $u->bind_param('si', $noteClean, $claimId);
                $u->execute();
                $u->close();
                agency_pk_write_admin_log($conn, $adminId, $ownerId, 'agency_pk_reward_reject', "Rejected Agency PK claim #{$claimId}");
            }

            $fresh = $conn->prepare('SELECT * FROM agency_pk_reward_claims WHERE id = ? LIMIT 1');
            $fresh->bind_param('i', $claimId);
            $fresh->execute();
            $updated = $fresh->get_result()->fetch_assoc();
            $fresh->close();
            $conn->commit();

            return ['ok' => true, 'message' => 'Claim updated', 'claim' => $updated];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Agency PK claim processing failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Claim could not be processed; no changes were saved'];
        }
    }
}

if (!function_exists('agency_pk_write_admin_log')) {
    function agency_pk_write_admin_log(mysqli $conn, int $adminId, int $targetUserId, string $actionType, string $details): void
    {
        $st = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, new_value, created_at) VALUES (?, ?, NULLIF(?, 0), ?, NOW())');
        $st->bind_param('isis', $adminId, $actionType, $targetUserId, $details);
        $st->execute();
        $st->close();
    }
}
