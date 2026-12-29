<?php
/**
 * Game Win Announcement + Country Top-5 helpers
 *
 * Qualify rule:
 * - Win type = gain (coins credited)
 * - win_coins >= GAME_WIN_ANNOUNCE_MIN_COINS (default 50000 gold coins)
 * - user.country is set (empty/null => not announced / not ranked)
 * - Broadcast game_win:announcement ONLY to sockets in the winner's ISO country
 * - 50,000–99,999 gold → pati 50k; 100,000+ gold → pati 100k
 *
 * Top 5 definition (per country):
 * - Unique users ranked by their highest single qualified win_coins DESC
 * - Period: all | today | week | month (default: all)
 * - Snapshot kept in game_country_top_winners and refreshed on each qualified win
 */

if (!defined('GAME_WIN_ANNOUNCE_MIN_COINS')) {
    define('GAME_WIN_ANNOUNCE_MIN_COINS', 50000);
}
if (!defined('GAME_WIN_PATI_100K_COINS')) {
    define('GAME_WIN_PATI_100K_COINS', 100000);
}

function game_win_is_oniza(): bool
{
    $dir = str_replace('\\', '/', __DIR__);
    return (stripos($dir, 'oniza') !== false);
}

function game_win_is_shaheen(): bool
{
    $dir = str_replace('\\', '/', __DIR__);
    return (stripos($dir, 'shaheen') !== false);
}

function game_win_is_kingstar(): bool
{
    $dir = str_replace('\\', '/', __DIR__);
    return (stripos($dir, 'kingstar') !== false);
}

function game_win_base_url(): string
{
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '') {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        return ($https ? 'https' : 'http') . '://' . $host;
    }
    $env = getenv('APP_BASE_URL');
    if ($env !== false && trim($env) !== '') {
        return rtrim(trim($env), '/');
    }
    if (game_win_is_kingstar()) {
        return 'https://swanstarvoice.online';
    }
    if (game_win_is_oniza()) {
        return 'https://swanstarvoice.online';
    }
    if (game_win_is_shaheen()) {
        return 'https://swanstarvoice.online';
    }
    return 'https://swanstarvoice.online';
}

function game_win_absolute_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    return rtrim(game_win_base_url(), '/') . '/' . ltrim($path, '/');
}

function game_win_default_public_port(): int
{
    return 8098;
}

function game_win_default_internal_port(): int
{
    // Matches nginx websocket-ports pattern: Oniza 18xxx, Shaheen 28xxx, KingStar 48198
    if (game_win_is_kingstar()) {
        return 48198;
    }
    return 58098;
}

function game_win_internal_token(): string
{
    $env = getenv('GAME_WIN_WS_INTERNAL_TOKEN');
    if ($env !== false && trim($env) !== '') {
        return trim($env);
    }
    return '<CHANGE_ME>';
}

/**
 * ISO-2 + common name aliases. Clients connect with ?country=PK|PH|NG;
 * users.country may be "Pakistan" / "Philippines" / "Nigeria".
 */
function game_win_country_alias_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [
        'pk' => 'PK', 'pakistan' => 'PK', 'pak' => 'PK',
        'ph' => 'PH', 'philippines' => 'PH', 'philippine' => 'PH', 'pilipinas' => 'PH',
        'ng' => 'NG', 'nigeria' => 'NG',
        'in' => 'IN', 'india' => 'IN',
        'bd' => 'BD', 'bangladesh' => 'BD',
        'ae' => 'AE', 'uae' => 'AE', 'united arab emirates' => 'AE',
        'sa' => 'SA', 'saudi' => 'SA', 'saudi arabia' => 'SA', 'ksa' => 'SA',
        'us' => 'US', 'usa' => 'US', 'united states' => 'US', 'united states of america' => 'US',
        'uk' => 'GB', 'gb' => 'GB', 'united kingdom' => 'GB', 'great britain' => 'GB',
        'eg' => 'EG', 'egypt' => 'EG',
        'id' => 'ID', 'indonesia' => 'ID',
        'my' => 'MY', 'malaysia' => 'MY',
        'tr' => 'TR', 'turkey' => 'TR', 'turkiye' => 'TR', 'türkiye' => 'TR',
        'ke' => 'KE', 'kenya' => 'KE',
        'gh' => 'GH', 'ghana' => 'GH',
        'za' => 'ZA', 'south africa' => 'ZA',
        'np' => 'NP', 'nepal' => 'NP',
        'lk' => 'LK', 'sri lanka' => 'LK',
        'iq' => 'IQ', 'iraq' => 'IQ',
        'ir' => 'IR', 'iran' => 'IR',
        'af' => 'AF', 'afghanistan' => 'AF',
        'cn' => 'CN', 'china' => 'CN',
        'ma' => 'MA', 'morocco' => 'MA',
        'dz' => 'DZ', 'algeria' => 'DZ',
        'tn' => 'TN', 'tunisia' => 'TN',
        'sd' => 'SD', 'sudan' => 'SD',
        'ye' => 'YE', 'yemen' => 'YE',
        'jo' => 'JO', 'jordan' => 'JO',
        'lb' => 'LB', 'lebanon' => 'LB',
        'kw' => 'KW', 'kuwait' => 'KW',
        'qa' => 'QA', 'qatar' => 'QA',
        'om' => 'OM', 'oman' => 'OM',
        'bh' => 'BH', 'bahrain' => 'BH',
        'az' => 'AZ', 'azerbaijan' => 'AZ',
        'uz' => 'UZ', 'uzbekistan' => 'UZ',
        'th' => 'TH', 'thailand' => 'TH',
        'vn' => 'VN', 'vietnam' => 'VN', 'viet nam' => 'VN',
        'mm' => 'MM', 'myanmar' => 'MM',
        'kh' => 'KH', 'cambodia' => 'KH',
        'sg' => 'SG', 'singapore' => 'SG',
        'br' => 'BR', 'brazil' => 'BR',
        'mx' => 'MX', 'mexico' => 'MX',
        'ca' => 'CA', 'canada' => 'CA',
        'au' => 'AU', 'australia' => 'AU',
        'de' => 'DE', 'germany' => 'DE',
        'fr' => 'FR', 'france' => 'FR',
        'it' => 'IT', 'italy' => 'IT',
        'es' => 'ES', 'spain' => 'ES',
        'ru' => 'RU', 'russia' => 'RU',
        'ua' => 'UA', 'ukraine' => 'UA',
        'et' => 'ET', 'ethiopia' => 'ET',
        'tz' => 'TZ', 'tanzania' => 'TZ',
        'ug' => 'UG', 'uganda' => 'UG',
        'cm' => 'CM', 'cameroon' => 'CM',
        'ci' => 'CI', 'ivory coast' => 'CI', "cote d'ivoire" => 'CI',
        'sn' => 'SN', 'senegal' => 'SN',
    ];
    return $map;
}

function game_win_country_labels(): array
{
    return [
        'PK' => 'Pakistan',
        'PH' => 'Philippines',
        'NG' => 'Nigeria',
        'IN' => 'India',
        'BD' => 'Bangladesh',
        'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia',
        'US' => 'United States',
        'GB' => 'United Kingdom',
        'EG' => 'Egypt',
        'ID' => 'Indonesia',
        'MY' => 'Malaysia',
        'TR' => 'Turkey',
        'KE' => 'Kenya',
        'GH' => 'Ghana',
        'ZA' => 'South Africa',
        'NP' => 'Nepal',
        'LK' => 'Sri Lanka',
        'IQ' => 'Iraq',
        'IR' => 'Iran',
        'AF' => 'Afghanistan',
        'CN' => 'China',
        'MA' => 'Morocco',
        'DZ' => 'Algeria',
        'TN' => 'Tunisia',
        'SD' => 'Sudan',
        'YE' => 'Yemen',
        'JO' => 'Jordan',
        'LB' => 'Lebanon',
        'KW' => 'Kuwait',
        'QA' => 'Qatar',
        'OM' => 'Oman',
        'BH' => 'Bahrain',
        'AZ' => 'Azerbaijan',
        'UZ' => 'Uzbekistan',
        'TH' => 'Thailand',
        'VN' => 'Vietnam',
        'MM' => 'Myanmar',
        'KH' => 'Cambodia',
        'SG' => 'Singapore',
        'BR' => 'Brazil',
        'MX' => 'Mexico',
        'CA' => 'Canada',
        'AU' => 'Australia',
        'DE' => 'Germany',
        'FR' => 'France',
        'IT' => 'Italy',
        'ES' => 'Spain',
        'RU' => 'Russia',
        'UA' => 'Ukraine',
        'ET' => 'Ethiopia',
        'TZ' => 'Tanzania',
        'UG' => 'Uganda',
        'CM' => 'Cameroon',
        'CI' => "Cote d'Ivoire",
        'SN' => 'Senegal',
    ];
}

/**
 * Normalize country for matching: Pakistan/PK => PK, Philippines/PH => PH, etc.
 */
function game_win_normalize_country(?string $country): string
{
    $c = trim((string) $country);
    if ($c === '' || strcasecmp($c, 'global') === 0 || strcasecmp($c, 'null') === 0
        || strcasecmp($c, 'all') === 0) {
        return '';
    }

    $lower = strtolower($c);
    $map = game_win_country_alias_map();
    if (isset($map[$lower])) {
        return $map[$lower];
    }

    if (preg_match('/^[A-Za-z]{2}$/', $c)) {
        return strtoupper($c);
    }

    return strtoupper($c);
}

function game_win_country_label(string $codeOrName): string
{
    $n = game_win_normalize_country($codeOrName);
    $labels = game_win_country_labels();
    if ($n !== '' && isset($labels[$n])) {
        return $labels[$n];
    }
    if (strlen(trim($codeOrName)) > 2) {
        return trim($codeOrName);
    }
    return $n !== '' ? $n : trim($codeOrName);
}

/**
 * SQL predicate matching users.country against a normalized country code.
 */
function game_win_country_match_sql(string $userCountryExpr, string $normalizedCode): array
{
    $code = game_win_normalize_country($normalizedCode);
    if ($code === '') {
        return ['1=0', []];
    }

    $aliases = [$code, game_win_country_label($code)];
    foreach (game_win_country_alias_map() as $alias => $iso) {
        if ($iso === $code) {
            $aliases[] = $alias;
            $aliases[] = strtoupper($alias);
            $aliases[] = ucwords($alias);
        }
    }

    $aliases = array_values(array_unique(array_filter(array_map('trim', $aliases))));
    $placeholders = implode(',', array_fill(0, count($aliases), '?'));
    // Case-insensitive compare
    $sql = "UPPER(TRIM({$userCountryExpr})) IN (" . implode(',', array_fill(0, count($aliases), 'UPPER(?)')) . ')';
    return [$sql, $aliases];
}

function game_win_ensure_schema(mysqli $conn): void
{
    return;
}

/**
 * Record one settled winning round for country-scoped weekly rankings.
 * Multiple positive payouts for the same user/game/round count as one win.
 */
function game_win_record_match(
    mysqli $conn,
    int $userId,
    string $gameId,
    int $winCoins,
    ?string $orderId = null,
    ?string $roundId = null,
    ?string $provider = null
): array {
    if ($userId <= 0 || $winCoins <= 0) {
        return ['recorded' => false, 'reason' => 'invalid_win'];
    }

    game_win_ensure_schema($conn);
    $user = game_win_fetch_user($conn, $userId);
    if (!$user) {
        return ['recorded' => false, 'reason' => 'user_not_found'];
    }

    $countryCode = game_win_normalize_country((string) ($user['country'] ?? ''));
    if ($countryCode === '') {
        return ['recorded' => false, 'reason' => 'missing_country'];
    }

    $provider = strtolower(trim((string) $provider));
    $provider = preg_replace('/[^a-z0-9_-]/', '', $provider);
    if ($provider === '') {
        $provider = 'unknown';
    }
    $provider = substr($provider, 0, 32);

    $gameId = substr(trim($gameId), 0, 64);
    if ($gameId === '') {
        $gameId = $provider;
    }
    $roundId = substr(trim((string) $roundId), 0, 128);
    $orderId = substr(trim((string) $orderId), 0, 191);

    // Prefer round identity so split payout callbacks cannot inflate the count.
    // Fall back to the provider order ID when a provider omits round_id.
    $identity = $roundId !== '' ? 'round:' . $roundId : 'order:' . $orderId;
    if ($identity === 'order:') {
        return ['recorded' => false, 'reason' => 'missing_round_and_order'];
    }
    $eventKey = hash('sha256', implode('|', [$provider, $userId, $gameId, $identity]));

    $stmt = $conn->prepare("
        INSERT IGNORE INTO game_match_wins
        (event_key, provider, user_id, country_code, game_id, round_id, order_id, win_coins, created_at)
        VALUES (?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, NOW())
    ");
    if (!$stmt) {
        return ['recorded' => false, 'reason' => 'prepare_failed'];
    }
    $stmt->bind_param(
        'ssissssi',
        $eventKey,
        $provider,
        $userId,
        $countryCode,
        $gameId,
        $roundId,
        $orderId,
        $winCoins
    );
    $stmt->execute();
    $recorded = $stmt->affected_rows > 0;
    $stmt->close();

    return [
        'recorded' => $recorded,
        'duplicate' => !$recorded,
        'country_code' => $countryCode,
        'event_key' => $eventKey,
    ];
}

function game_win_week_window(string $period): array
{
    $period = strtolower(trim($period));
    if ($period === 'last_week') {
        return [
            'period' => 'last_week',
            'start_sql' => 'DATE_SUB(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY)',
            'end_sql' => 'DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)',
        ];
    }
    return [
        'period' => 'this_week',
        'start_sql' => 'DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)',
        'end_sql' => 'DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY)',
    ];
}

/** Return the top users (default 50) with the most coins won for one country/week. */
function game_win_get_weekly_top4(mysqli $conn, string $countryCode, string $period = 'this_week', int $limit = 50): array
{
    game_win_ensure_schema($conn);
    $countryCode = game_win_normalize_country($countryCode);
    if ($countryCode === '') {
        return [];
    }
    $limit = max(1, min(100, $limit));
    $window = game_win_week_window($period);
    $sql = "
        SELECT w.user_id,
               COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'User') AS user_name,
               u.profile_url,
               COUNT(*) AS wins,
               COALESCE(SUM(w.win_coins), 0) AS total_win_coins,
               COALESCE(MAX(w.win_coins), 0) AS biggest_win,
               MAX(w.created_at) AS last_win_at
        FROM game_match_wins w
        LEFT JOIN users u ON u.id = w.user_id
        WHERE w.country_code = ?
          AND w.created_at >= {$window['start_sql']}
          AND w.created_at < {$window['end_sql']}
        GROUP BY w.user_id, u.name, u.username, u.profile_url
        ORDER BY total_win_coins DESC, wins DESC, biggest_win DESC, w.user_id ASC
        LIMIT ?
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('si', $countryCode, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    $rank = 1;
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'rank' => $rank++,
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'profile_url' => game_win_absolute_url($row['profile_url'] ?? ''),
            'wins' => (int) $row['wins'],
            'total_win_coins' => (int) $row['total_win_coins'],
            'biggest_win' => (int) $row['biggest_win'],
            'last_win_at' => (string) $row['last_win_at'],
        ];
    }
    $stmt->close();
    return $rows;
}

if (!function_exists('game_win_get_weekly_top50')) {
    function game_win_get_weekly_top50(mysqli $conn, string $countryCode, string $period = 'this_week', int $limit = 50): array
    {
        return game_win_get_weekly_top4($conn, $countryCode, $period, $limit);
    }
}

function game_win_table_exists(mysqli $conn, string $table): bool
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($table === '') {
        return false;
    }
    static $known = [];
    if (array_key_exists($table, $known)) {
        return $known[$table];
    }
    require_once __DIR__ . '/schema_runtime_gate.php';
    $cached = schema_runtime_flag('table:' . $table, 600);
    if ($cached !== null) {
        $known[$table] = $cached;
        return $cached;
    }
    $escaped = $conn->real_escape_string(str_replace(
        ['\\', '_', '%'],
        ['\\\\', '\\_', '\\%'],
        $table
    ));
    $res = $conn->query("SHOW TABLES LIKE '{$escaped}'");
    $known[$table] = $res && $res->num_rows > 0;
    schema_runtime_flag_set('table:' . $table, $known[$table]);
    return $known[$table];
}

/**
 * One-time country-scoped import for the current and previous calendar weeks.
 * This lets the new page show existing winners immediately after deployment.
 */
function game_win_backfill_recent_country(mysqli $conn, string $countryCode): array
{
    game_win_ensure_schema($conn);
    $countryCode = game_win_normalize_country($countryCode);
    if ($countryCode === '') {
        return ['backfilled' => false, 'reason' => 'missing_country'];
    }

    $check = $conn->prepare('SELECT backfilled_at FROM game_match_win_backfill_state WHERE country_code = ? LIMIT 1');
    if ($check) {
        $check->bind_param('s', $countryCode);
        $check->execute();
        $done = (bool) $check->get_result()->fetch_assoc();
        $check->close();
        if ($done) {
            return ['backfilled' => false, 'reason' => 'already_done'];
        }
    }

    $aliases = [$countryCode, game_win_country_label($countryCode)];
    foreach (game_win_country_alias_map() as $alias => $iso) {
        if ($iso === $countryCode) {
            $aliases[] = $alias;
        }
    }
    $aliases = array_values(array_unique(array_filter(array_map('trim', $aliases))));
    $countryValues = implode(',', array_map(
        static fn(string $value): string => "'" . $conn->real_escape_string(strtoupper($value)) . "'",
        $aliases
    ));
    $cc = $conn->real_escape_string($countryCode);
    $start = 'DATE_SUB(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY)';
    $queries = [];

    if (game_win_table_exists($conn, 'game_transactions')) {
        // The primary-key lower bound avoids a full scan on older installs that
        // do not yet have a created_at index on this hot transaction table.
        $queries[] = "
            INSERT IGNORE INTO game_match_wins
            (event_key, provider, user_id, country_code, game_id, round_id, order_id, win_coins, created_at)
            SELECT SHA2(CONCAT('sud|', t.user_id, '|', t.game_id, '|',
                        CASE WHEN TRIM(t.round_id) <> '' THEN CONCAT('round:', t.round_id)
                             ELSE CONCAT('order:', t.order_id) END), 256),
                   'sud', t.user_id, '{$cc}', LEFT(t.game_id, 64), NULLIF(t.round_id, ''),
                   t.order_id, ABS(t.coins_change), t.created_at
            FROM game_transactions t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.id >= (SELECT GREATEST(COALESCE(MAX(gt.id), 0) - 100000, 0) FROM game_transactions gt)
              AND t.created_at >= {$start}
              AND t.type = 'gain' AND t.coins_change > 0
              AND UPPER(TRIM(u.country)) IN ({$countryValues})
        ";
    }

    foreach (['hiveplay_transactions', 'hiveplay_transactions_archive'] as $hiveTable) {
        if (!game_win_table_exists($conn, $hiveTable)) {
            continue;
        }
        $queries[] = "
            INSERT IGNORE INTO game_match_wins
            (event_key, provider, user_id, country_code, game_id, round_id, order_id, win_coins, created_at)
            SELECT SHA2(CONCAT('hiveplay|', t.user_id, '|', COALESCE(NULLIF(t.game_id, ''), 'hiveplay'), '|',
                        CASE WHEN TRIM(COALESCE(t.game_round_id, '')) <> '' THEN CONCAT('round:', t.game_round_id)
                             ELSE CONCAT('order:', t.order_id) END), 256),
                   'hiveplay', t.user_id, '{$cc}', LEFT(COALESCE(NULLIF(t.game_id, ''), 'hiveplay'), 64),
                   NULLIF(t.game_round_id, ''), t.order_id, t.currency_diff, t.created_at
            FROM {$hiveTable} t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.created_at >= {$start}
              AND t.currency_diff > 0
              AND LOWER(COALESCE(t.diff_msg, '')) NOT REGEXP 'refund|cancel|return|rollback|revert|void'
              AND UPPER(TRIM(u.country)) IN ({$countryValues})
        ";
    }

    if (game_win_table_exists($conn, 'fahswe_settlements')) {
        $queries[] = "
            INSERT IGNORE INTO game_match_wins
            (event_key, provider, user_id, country_code, game_id, round_id, order_id, win_coins, created_at)
            SELECT SHA2(CONCAT('fahswe|', t.user_id, '|', COALESCE(NULLIF(t.game_slug, ''), 'fahswe'),
                        '|order:', t.settlement_id), 256),
                   'fahswe', t.user_id, '{$cc}', LEFT(COALESCE(NULLIF(t.game_slug, ''), 'fahswe'), 64),
                   NULL, t.settlement_id, FLOOR(t.payout_minor / 100), t.created_at
            FROM fahswe_settlements t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.created_at >= {$start}
              AND t.net_minor > 0 AND t.payout_minor > 0
              AND UPPER(TRIM(u.country)) IN ({$countryValues})
        ";
    }

    if (game_win_table_exists($conn, 'leadercc_orders')) {
        $queries[] = "
            INSERT IGNORE INTO game_match_wins
            (event_key, provider, user_id, country_code, game_id, round_id, order_id, win_coins, created_at)
            SELECT SHA2(CONCAT('leadercc|', t.user_id, '|', COALESCE(NULLIF(t.game_id, ''), 'leadercc'),
                        '|order:', t.order_id), 256),
                   'leadercc', t.user_id, '{$cc}', LEFT(COALESCE(NULLIF(t.game_id, ''), 'leadercc'), 64),
                   NULL, t.order_id, FLOOR(t.coin_delta), t.created_at
            FROM leadercc_orders t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.created_at >= {$start}
              AND t.coin_delta > 0 AND t.order_type LIKE '2:%'
              AND UPPER(TRIM(u.country)) IN ({$countryValues})
        ";
    }

    $inserted = 0;
    $failed = false;
    foreach ($queries as $sql) {
        if ($conn->query($sql)) {
            $inserted += max(0, (int) $conn->affected_rows);
        } else {
            $failed = true;
        }
    }

    if (!$failed) {
        $mark = $conn->prepare(
            'INSERT INTO game_match_win_backfill_state (country_code, backfilled_at) VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE backfilled_at = VALUES(backfilled_at)'
        );
        if ($mark) {
            $mark->bind_param('s', $countryCode);
            $mark->execute();
            $mark->close();
        }
    }

    return ['backfilled' => !$failed, 'inserted' => $inserted, 'failed' => $failed];
}

function game_win_ensure_column(mysqli $conn, string $table, string $column, string $ddl): void
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    if ($table === '' || $column === '') {
        return;
    }
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if ($res && $res->num_rows === 0) {
        $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$ddl}");
    }
}

function game_win_pati_tier(int $winCoins): string
{
    return $winCoins >= (int) GAME_WIN_PATI_100K_COINS ? '100k' : '50k';
}

function game_win_public_user_id(array $user, int $userId): string
{
    $uid = trim((string) ($user['unique_user_id'] ?? ''));
    return $uid !== '' ? $uid : (string) $userId;
}

function game_win_resolve_game_name(string $gameId, ?string $fallback = null): string
{
    $fallback = trim((string) $fallback);
    if ($fallback !== '') {
        return $fallback;
    }
    $gameId = trim($gameId);
    if ($gameId === '') {
        return 'Game';
    }
    return $gameId;
}

function game_win_lookup_row(mysqli $conn, string $sql, string $a, string $b): ?array
{
    $stmt = @$conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ss', $a, $b);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/**
 * Resolve display name + image from HivePlay / Fahswe catalogs.
 */
function game_win_resolve_game_meta(
    mysqli $conn,
    string $gameId,
    ?string $fallbackName = null,
    ?string $fallbackImage = null
): array {
    $gameId = trim($gameId);
    $name = trim((string) $fallbackName);
    $image = trim((string) $fallbackImage);

    if ($gameId !== '' && ($name === '' || $image === '')) {
        $hp = game_win_lookup_row(
            $conn,
            'SELECT name, icon FROM hiveplay_games WHERE engame_id = ? OR third_party_id = ? LIMIT 1',
            $gameId,
            $gameId
        );
        if ($hp) {
            if ($name === '') {
                $name = trim((string) ($hp['name'] ?? ''));
            }
            if ($image === '') {
                $image = trim((string) ($hp['icon'] ?? ''));
            }
        }
    }

    if ($gameId !== '' && $name === '') {
        $fs = game_win_lookup_row(
            $conn,
            'SELECT game_name FROM fahswe_game_visibility WHERE game_slug = ? OR game_id = ? LIMIT 1',
            $gameId,
            $gameId
        );
        if ($fs) {
            $name = trim((string) ($fs['game_name'] ?? ''));
        }
    }

    // LeaderCC / Quantum catalog (visibility table synced from game list).
    if ($gameId !== '' && $name === '') {
        $lcc = game_win_lookup_row(
            $conn,
            'SELECT game_name, game_title FROM leadercc_game_visibility WHERE game_id = ? OR game_id = ? LIMIT 1',
            $gameId,
            $gameId
        );
        if ($lcc) {
            $name = trim((string) ($lcc['game_name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($lcc['game_title'] ?? ''));
            }
        }
    }
    if ($gameId !== '' && $image === '' && function_exists('leadercc_icon_url_for_game')) {
        $image = trim((string) leadercc_icon_url_for_game($gameId));
    }

    return [
        'game_name' => game_win_resolve_game_name($gameId, $name !== '' ? $name : null),
        'game_image' => game_win_absolute_url($image),
    ];
}

function game_win_fetch_user(mysqli $conn, int $userId): ?array
{
    $sqlWithUid = "
        SELECT id,
               unique_user_id,
               COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name,
               profile_url,
               country
        FROM users
        WHERE id = ?
        LIMIT 1
    ";
    $sqlNoUid = "
        SELECT id,
               COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name,
               profile_url,
               country
        FROM users
        WHERE id = ?
        LIMIT 1
    ";
    $stmt = $conn->prepare($sqlWithUid);
    if (!$stmt) {
        $stmt = $conn->prepare($sqlNoUid);
    }
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function game_win_qualifies(int $winCoins, ?string $country): bool
{
    if ($winCoins < (int) GAME_WIN_ANNOUNCE_MIN_COINS) {
        return false;
    }
    return game_win_normalize_country($country) !== '';
}

function game_win_period_where(string $period, string $createdExpr = 'created_at'): string
{
    $period = strtolower(trim($period));
    switch ($period) {
        case 'today':
            return "DATE({$createdExpr}) = CURDATE()";
        case 'week':
            return "{$createdExpr} >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        case 'month':
            return "{$createdExpr} >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        case 'all':
        default:
            return '1=1';
    }
}

/**
 * Build top-5 rows for a country+period from announcements.
 * Unique users by max(win_coins).
 */
function game_win_compute_top5(mysqli $conn, string $countryCode, string $period = 'all'): array
{
    game_win_ensure_schema($conn);
    $countryCode = game_win_normalize_country($countryCode);
    if ($countryCode === '') {
        return [];
    }

    $period = in_array($period, ['all', 'today', 'week', 'month'], true) ? $period : 'all';
    $periodWhere = game_win_period_where($period, 'created_at');

    // Avoid ONLY_FULL_GROUP_BY issues: fetch ordered wins then unique users in PHP.
    $sql = "
        SELECT user_id, user_name, profile_url, country, country_code,
               game_id, game_name, game_image, win_coins, round_id, order_id, created_at AS win_created_at
        FROM game_win_announcements
        WHERE country_code = ? AND {$periodWhere}
        ORDER BY win_coins DESC, created_at DESC
        LIMIT 100
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('s', $countryCode);
    $stmt->execute();
    $res = $stmt->get_result();
    $seen = [];
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $uid = (int) $row['user_id'];
        if (isset($seen[$uid])) {
            continue;
        }
        $seen[$uid] = true;
        $rows[] = $row;
        if (count($rows) >= 5) {
            break;
        }
    }
    $stmt->close();
    return $rows;
}

function game_win_format_winner_row(array $row, int $rank): array
{
    $winCoins = (int) ($row['win_coins'] ?? 0);
    $countryCode = (string) ($row['country_code'] ?? game_win_normalize_country($row['country'] ?? ''));
    return [
        'rank' => $rank,
        'user_id' => (int) ($row['user_id'] ?? 0),
        'user_name' => (string) ($row['user_name'] ?? ''),
        'profile_url' => game_win_absolute_url($row['profile_url'] ?? ''),
        'country' => game_win_country_label($countryCode !== '' ? $countryCode : (string) ($row['country'] ?? '')),
        'country_code' => $countryCode,
        'game_id' => (string) ($row['game_id'] ?? ''),
        'game_name' => (string) ($row['game_name'] ?? ''),
        'game_image' => game_win_absolute_url($row['game_image'] ?? ''),
        'win_coins' => $winCoins,
        'pati' => game_win_pati_tier($winCoins),
        'round_id' => (string) ($row['round_id'] ?? ''),
        'order_id' => (string) ($row['order_id'] ?? ''),
        'created_at' => (string) ($row['win_created_at'] ?? $row['created_at'] ?? ''),
    ];
}

function game_win_top5_fingerprint(array $winners): string
{
    $parts = [];
    foreach ($winners as $w) {
        $parts[] = ($w['user_id'] ?? '') . ':' . ($w['win_coins'] ?? '') . ':' . ($w['order_id'] ?? '');
    }
    return md5(implode('|', $parts));
}

/**
 * Refresh snapshot table for country+period. Returns [winners, changed].
 */
function game_win_refresh_top5(mysqli $conn, string $countryCode, string $period = 'all'): array
{
    game_win_ensure_schema($conn);
    $countryCode = game_win_normalize_country($countryCode);
    $period = in_array($period, ['all', 'today', 'week', 'month'], true) ? $period : 'all';
    if ($countryCode === '') {
        return [[], false];
    }

    $oldRows = [];
    $oldStmt = $conn->prepare("
        SELECT user_id, win_coins, order_id
        FROM game_country_top_winners
        WHERE country_code = ? AND period = ?
        ORDER BY rank_no ASC
    ");
    if ($oldStmt) {
        $oldStmt->bind_param('ss', $countryCode, $period);
        $oldStmt->execute();
        $oldRes = $oldStmt->get_result();
        while ($r = $oldRes->fetch_assoc()) {
            $oldRows[] = $r;
        }
        $oldStmt->close();
    }
    $oldFp = game_win_top5_fingerprint($oldRows);

    $computed = game_win_compute_top5($conn, $countryCode, $period);
    $winners = [];
    foreach ($computed as $i => $row) {
        $winners[] = game_win_format_winner_row($row, $i + 1);
    }
    $newFp = game_win_top5_fingerprint($winners);

    $del = $conn->prepare("DELETE FROM game_country_top_winners WHERE country_code = ? AND period = ?");
    if ($del) {
        $del->bind_param('ss', $countryCode, $period);
        $del->execute();
        $del->close();
    }

    $ins = $conn->prepare("
        REPLACE INTO game_country_top_winners
        (country_code, period, rank_no, user_id, user_name, profile_url, country, game_id, game_name, game_image, win_coins, round_id, order_id, win_created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($ins) {
    foreach ($winners as $w) {
        $rank = (int) $w['rank'];
        $uid = (int) $w['user_id'];
        $uname = $w['user_name'];
        $purl = $w['profile_url'];
        $country = $w['country'];
        $gid = $w['game_id'];
        $gname = $w['game_name'];
        $gimage = $w['game_image'] ?? '';
        $coins = (int) $w['win_coins'];
        $rid = $w['round_id'];
        $oid = $w['order_id'];
        $cat = $w['created_at'];
        $ins->bind_param(
            'ssiissssssisss',
            $countryCode,
            $period,
            $rank,
            $uid,
            $uname,
            $purl,
            $country,
            $gid,
            $gname,
            $gimage,
            $coins,
            $rid,
            $oid,
            $cat
        );
        $ins->execute();
    }
        $ins->close();
    }

    return [$winners, $oldFp !== $newFp];
}

function game_win_get_top5(mysqli $conn, string $countryCode, string $period = 'all', bool $refresh = true): array
{
    if ($refresh) {
        [$winners] = game_win_refresh_top5($conn, $countryCode, $period);
        return $winners;
    }

    game_win_ensure_schema($conn);
    $countryCode = game_win_normalize_country($countryCode);
    $period = in_array($period, ['all', 'today', 'week', 'month'], true) ? $period : 'all';

    $stmt = $conn->prepare("
        SELECT rank_no AS `rank`, user_id, user_name, profile_url, country, country_code,
               game_id, game_name, game_image, win_coins, round_id, order_id, win_created_at AS created_at
        FROM game_country_top_winners
        WHERE country_code = ? AND period = ?
        ORDER BY rank_no ASC
        LIMIT 5
    ");
    $stmt->bind_param('ss', $countryCode, $period);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'rank' => (int) $row['rank'],
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'profile_url' => game_win_absolute_url($row['profile_url'] ?? ''),
            'country' => (string) $row['country'],
            'country_code' => (string) $row['country_code'],
            'game_id' => (string) $row['game_id'],
            'game_name' => (string) $row['game_name'],
            'game_image' => game_win_absolute_url($row['game_image'] ?? ''),
            'win_coins' => (int) $row['win_coins'],
            'pati' => game_win_pati_tier((int) $row['win_coins']),
            'round_id' => (string) $row['round_id'],
            'order_id' => (string) $row['order_id'],
            'created_at' => (string) $row['created_at'],
        ];
    }
    $stmt->close();

    if (!$rows) {
        [$rows] = game_win_refresh_top5($conn, $countryCode, $period);
    }
    return $rows;
}

function game_win_build_announcement_payload(array $row): array
{
    $winCoins = (int) ($row['win_coins'] ?? 0);
    $countryCode = (string) ($row['country_code'] ?? '');
    $userId = $row['user_id'] ?? '';
    return [
        'user_id' => (string) $userId,
        'user_name' => (string) ($row['user_name'] ?? ''),
        'profile_url' => game_win_absolute_url($row['profile_url'] ?? ''),
        'country' => $countryCode !== '' ? game_win_country_label($countryCode) : (string) ($row['country'] ?? ''),
        'country_code' => $countryCode,
        'game_id' => (string) ($row['game_id'] ?? ''),
        'game_name' => (string) ($row['game_name'] ?? ''),
        'game_image' => game_win_absolute_url($row['game_image'] ?? ''),
        'win_coins' => $winCoins,
        'pati' => game_win_pati_tier($winCoins),
        'order_id' => (string) ($row['order_id'] ?? ''),
        'round_id' => (string) ($row['round_id'] ?? ''),
        'created_at' => (string) ($row['created_at'] ?? ''),
    ];
}

/**
 * Record a qualified win (does NOT credit coins — caller already did that).
 * Returns ['qualified'=>bool, 'announcement'=>?, 'top5'=>?, 'top5_changed'=>bool]
 */
function game_win_process_qualified_win(
    mysqli $conn,
    int $userId,
    string $gameId,
    int $winCoins,
    ?string $orderId = null,
    ?string $roundId = null,
    ?string $gameName = null,
    ?int $roomId = null,
    ?string $gameImage = null
): array {
    game_win_ensure_schema($conn);

    $user = game_win_fetch_user($conn, $userId);
    if (!$user) {
        return ['qualified' => false, 'reason' => 'user_not_found'];
    }

    $countryRaw = (string) ($user['country'] ?? '');
    $countryCode = game_win_normalize_country($countryRaw);
    if (!game_win_qualifies($winCoins, $countryRaw)) {
        return [
            'qualified' => false,
            'reason' => $winCoins < GAME_WIN_ANNOUNCE_MIN_COINS
                ? 'below_threshold'
                : 'missing_country',
            'min_coins' => (int) GAME_WIN_ANNOUNCE_MIN_COINS,
            'win_coins' => $winCoins,
            'country' => $countryRaw,
        ];
    }

    $userName = (string) ($user['user_name'] ?? 'User');
    $publicUserId = game_win_public_user_id($user, $userId);
    $profileUrl = game_win_absolute_url($user['profile_url'] ?? '');
    $countryLabel = game_win_country_label($countryCode);
    $gameId = substr(trim($gameId), 0, 64);
    if ($gameId === '') {
        $gameId = 'unknown';
    }
    $meta = game_win_resolve_game_meta($conn, $gameId, $gameName, $gameImage);
    $gameName = $meta['game_name'];
    $gameImage = $meta['game_image'];
    $orderId = trim((string) $orderId);
    if ($orderId === '') {
        $orderId = 'gw_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(3));
    }
    $roundId = trim((string) $roundId);
    if ($roundId === '') {
        $roundId = 'round_' . time();
    }

    // Deduplicate by order_id
    $check = $conn->prepare("SELECT id FROM game_win_announcements WHERE order_id = ? LIMIT 1");
    $check->bind_param('s', $orderId);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        $check->close();
        $top5 = game_win_get_top5($conn, $countryCode, 'all', true);
        return [
            'qualified' => true,
            'duplicate' => true,
            'announcement' => null,
            'top5' => $top5,
            'top5_changed' => false,
            'country_code' => $countryCode,
        ];
    }
    $check->close();

    $ins = $conn->prepare("
        INSERT INTO game_win_announcements
        (user_id, user_name, profile_url, country, country_code, game_id, game_name, game_image, win_coins, round_id, order_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $ins->bind_param(
        'isssssssiss',
        $userId,
        $userName,
        $profileUrl,
        $countryLabel,
        $countryCode,
        $gameId,
        $gameName,
        $gameImage,
        $winCoins,
        $roundId,
        $orderId
    );
    $ins->execute();
    $announcementId = (int) $conn->insert_id;
    $ins->close();

    $createdAt = date('Y-m-d H:i:s');
    $get = $conn->prepare("SELECT created_at FROM game_win_announcements WHERE id = ?");
    if ($get) {
        $get->bind_param('i', $announcementId);
        $get->execute();
        $r = $get->get_result()->fetch_assoc();
        if ($r) {
            $createdAt = $r['created_at'];
        }
        $get->close();
    }

    $announcement = game_win_build_announcement_payload([
        'user_id' => $publicUserId,
        'user_name' => $userName,
        'profile_url' => $profileUrl,
        'country' => $countryLabel,
        'country_code' => $countryCode,
        'game_id' => $gameId,
        'game_name' => $gameName,
        'game_image' => $gameImage,
        'win_coins' => $winCoins,
        'round_id' => $roundId,
        'order_id' => $orderId,
        'created_at' => $createdAt,
    ]);

    // Refresh all + today leaderboards
    [$top5All, $changedAll] = game_win_refresh_top5($conn, $countryCode, 'all');
    [$top5Today, $changedToday] = game_win_refresh_top5($conn, $countryCode, 'today');
    $top5Changed = $changedAll || $changedToday;

    // Push websocket events (best-effort)
    game_win_push_event('game_win:announcement', $announcement, $countryCode);
    if ($top5Changed) {
        game_win_push_event('game_win:top5_updated', [
            'country' => $countryLabel,
            'country_code' => $countryCode,
            'period' => 'all',
            'winners' => $top5All,
            'today_winners' => $top5Today,
            'updated_at' => date('Y-m-d H:i:s'),
        ], $countryCode);
    }

    // Removed room weekly level hook (handled independently in settlement callbacks)

    return [
        'qualified' => true,
        'duplicate' => false,
        'announcement' => $announcement,
        'top5' => $top5All,
        'top5_today' => $top5Today,
        'top5_changed' => $top5Changed,
        'country_code' => $countryCode,
        'announcement_id' => $announcementId,
    ];
}

/**
 * Best-effort country broadcast after coins were already credited.
 * Never throws — settlement/score APIs must not fail because of pati.
 */
function game_win_announce_gold_win(
    mysqli $conn,
    int $userId,
    string $gameId,
    int $winCoins,
    ?string $orderId = null,
    ?string $roundId = null,
    ?string $gameName = null,
    $roomId = null,
    ?string $gameImage = null,
    ?string $provider = null
): array {
    try {
        $ranking = game_win_record_match(
            $conn,
            $userId,
            $gameId,
            $winCoins,
            $orderId,
            $roundId,
            $provider
        );
        if ($winCoins < (int) GAME_WIN_ANNOUNCE_MIN_COINS) {
            return [
                'qualified' => false,
                'reason' => 'below_threshold',
                'win_coins' => $winCoins,
                'min_coins' => (int) GAME_WIN_ANNOUNCE_MIN_COINS,
                'ranking' => $ranking,
            ];
        }
        $roomInt = null;
        if ($roomId !== null && $roomId !== '' && is_numeric($roomId)) {
            $roomInt = (int) $roomId;
            if ($roomInt <= 0) {
                $roomInt = null;
            }
        }
        $announcement = game_win_process_qualified_win(
            $conn,
            $userId,
            $gameId,
            $winCoins,
            $orderId,
            $roundId,
            $gameName,
            $roomInt,
            $gameImage
        );
        $announcement['ranking'] = $ranking;
        return $announcement;
    } catch (Throwable $e) {
        error_log('game_win_announce_gold_win: ' . $e->getMessage());
        return ['qualified' => false, 'reason' => 'exception', 'error' => $e->getMessage()];
    }
}

function game_win_check_server(string $host = '127.0.0.1', ?int $port = null): bool
{
    $port = $port ?? game_win_default_internal_port();
    $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
    if ($socket === false) {
        return false;
    }
    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 1, 'usec' => 0]);
    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 1, 'usec' => 0]);
    $ok = @socket_connect($socket, $host, $port);
    socket_close($socket);
    return $ok !== false;
}

function game_win_push_event(string $event, array $data, ?string $countryCode = null, string $host = '127.0.0.1', ?int $port = null): bool
{
    $port = $port ?? game_win_default_internal_port();
    if (!game_win_check_server($host, $port)) {
        error_log("game_win_push_event: websocket not listening on {$host}:{$port} event={$event} country={$countryCode}");
        return false;
    }

    try {
        $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($socket === false) {
            return false;
        }
        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 2, 'usec' => 0]);
        socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 2, 'usec' => 0]);
        if (@socket_connect($socket, $host, $port) === false) {
            socket_close($socket);
            return false;
        }

        $key = base64_encode(random_bytes(16));
        $handshake = "GET /?internal=1 HTTP/1.1\r\n" .
            "Host: {$host}:{$port}\r\n" .
            "Upgrade: websocket\r\n" .
            "Connection: Upgrade\r\n" .
            "Sec-WebSocket-Key: {$key}\r\n" .
            "Sec-WebSocket-Version: 13\r\n\r\n";
        if (@socket_write($socket, $handshake) === false) {
            socket_close($socket);
            return false;
        }
        $response = @socket_read($socket, 2048);
        if ($response === false || strpos($response, '101 Switching Protocols') === false) {
            socket_close($socket);
            return false;
        }

        $payload = json_encode([
            'action' => 'push_event',
            'token' => game_win_internal_token(),
            'event' => $event,
            'country_code' => $countryCode,
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $len = strlen($payload);
        $mask = random_bytes(4);
        $frame = chr(0x81);
        if ($len < 126) {
            $frame .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $frame .= chr(0x80 | 127) . pack('N', 0) . pack('N', $len);
        }
        $frame .= $mask;
        $masked = '';
        for ($i = 0; $i < $len; $i++) {
            $masked .= $payload[$i] ^ $mask[$i % 4];
        }
        $frame .= $masked;
        @socket_write($socket, $frame);
        socket_close($socket);
        return true;
    } catch (Throwable $e) {
        error_log('game_win_push_event failed: ' . $e->getMessage());
        return false;
    }
}
