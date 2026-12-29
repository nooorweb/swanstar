<?php
/**
 * Agency PK regression tests against an isolated, in-memory SQLite adapter.
 * Run: php tests/agency_pk_workflows_test.php
 *
 * The application helper and its generated aggregate SQL execute unchanged.
 * The adapter translates MySQL DDL/upserts and records FOR UPDATE requests.
 * No production configuration, database connection, or network is loaded.
 * This verifies business workflows, not MySQL dialect or concurrent row locks.
 */

if (extension_loaded('mysqli')) {
    $command = escapeshellarg(PHP_BINARY) . ' -n -d extension_dir=' . escapeshellarg(ini_get('extension_dir'))
        . ' -d extension=pdo_sqlite ' . escapeshellarg($_SERVER['SCRIPT_FILENAME']);
    foreach (array_slice($_SERVER['argv'], 1) as $argument) { $command .= ' ' . escapeshellarg($argument); }
    passthru($command, $exitCode);
    exit($exitCode);
}
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "The pdo_sqlite extension is required for the isolated test adapter.\n");
    exit(1);
}

class mysqli_result
{
    public int $num_rows;
    private int $offset = 0;
    public function __construct(private array $rows) { $this->num_rows = count($rows); }
    public function fetch_assoc(): ?array { return $this->rows[$this->offset++] ?? null; }
}

class mysqli_stmt
{
    public int $affected_rows = 0;
    public int $insert_id = 0;
    private array $params = [];
    private ?mysqli_result $result = null;
    public function __construct(private mysqli $conn, private string $sql) {}
    public function bind_param(string $types, &...$params): bool
    {
        $this->params = [];
        foreach ($params as &$param) { $this->params[] =& $param; }
        return true;
    }
    public function execute(?array $params = null): bool
    {
        [$this->result, $this->affected_rows, $this->insert_id] = $this->conn->run($this->sql, $params ?? $this->params);
        return true;
    }
    public function get_result(): mysqli_result { return $this->result ?? new mysqli_result([]); }
    public function close(): bool { return true; }
}

class mysqli
{
    public ?string $connect_error = null;
    public PDO $db;
    public string $now = '2026-11-28 12:00:00';
    public array $queries = [];
    public array $executed = [];
    public ?string $failContaining = null;
    public function __construct()
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->sqliteCreateFunction('GREATEST', static fn(...$args) => max($args));
        $this->db->sqliteCreateFunction('LEAST', static fn(...$args) => min($args));
        $this->db->sqliteCreateFunction('TRUNCATE', static fn($v, $n) => floor($v * 10 ** $n) / 10 ** $n);
    }
    public function prepare(string $sql): mysqli_stmt { return new mysqli_stmt($this, $sql); }
    public function query(string $sql): mysqli_result|bool {
        if (trim($sql) === "SHOW TABLES LIKE 'incident_reconciliation_adjustments'") {
            return new mysqli_result([]);
        }
        return $this->run($sql, [])[0];
    }
    public function real_escape_string(string $v): string { return substr($this->db->quote($v), 1, -1); }
    public function begin_transaction(): bool { return $this->db->beginTransaction(); }
    public function commit(): bool { return $this->db->commit(); }
    public function rollback(): bool { return !$this->db->inTransaction() || $this->db->rollBack(); }
    public function run(string $sql, array $params): array
    {
        $this->queries[] = $sql;
        $this->executed[] = ['sql' => $sql, 'params' => array_values($params)];
        if ($this->failContaining !== null && str_contains($sql, $this->failContaining)) {
            throw new RuntimeException('Injected test failure');
        }
        if (preg_match('/^\s*(CREATE TABLE|SET time_zone)/i', $sql)) { return [new mysqli_result([]), 0, 0]; }
        if (str_contains($sql, 'DATE_FORMAT(UTC_TIMESTAMP()')) {
            return [new mysqli_result([['now_utc' => $this->now]]), 0, 0];
        }
        if (preg_match('/SHOW COLUMNS FROM (\w+)(?: LIKE \'([^\']+)\')?/i', $sql, $match)) {
            $rows = $this->db->query('PRAGMA table_info(' . $match[1] . ')')->fetchAll(PDO::FETCH_ASSOC);
            $rows = array_map(static fn($r) => ['Field' => $r['name']], $rows);
            if (isset($match[2])) { $rows = array_values(array_filter($rows, static fn($r) => $r['Field'] === $match[2])); }
            return [new mysqli_result($rows), 0, 0];
        }
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql);
        $sql = preg_replace('/INSERT\s+IGNORE\s+INTO/i', 'INSERT OR IGNORE INTO', $sql);
        $sql = preg_replace('/\b(?:UTC_TIMESTAMP|NOW)\(\)/i', $this->db->quote($this->now), $sql);
        $sql = preg_replace('/CONVERT\(\? USING utf8mb4\)/i', '?', $sql);
        $sql = preg_replace('/\s+COLLATE utf8mb4_unicode_ci/i', ' COLLATE NOCASE', $sql);
        $sql = str_replace(
            'UPDATE users u INNER JOIN user_coins w ON w.user_id = u.id SET u.gold_coins = w.gold_coins WHERE u.id = ?',
            'UPDATE users SET gold_coins = (SELECT gold_coins FROM user_coins WHERE user_id = users.id) WHERE id = ?',
            $sql
        );
        if (preg_match('/INSERT(?: OR IGNORE)? INTO\s+(\w+)/i', $sql, $match)
            && stripos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
            $keys = [
                'user_coins' => 'user_id',
                'agency_pk_rankings_snapshot' => 'event_id, country_code, agency_id',
                'agency_pk_reward_claims' => 'event_id, agency_id',
                'agency_pk_events' => 'event_key',
            ];
            $sql = preg_replace('/ON DUPLICATE KEY UPDATE/i', 'ON CONFLICT (' . $keys[$match[1]] . ') DO UPDATE SET', $sql);
            $sql = preg_replace('/VALUES\((\w+)\)/i', 'excluded.$1', $sql);
        }
        // SQLite requires a WHERE clause to disambiguate INSERT SELECT ... ON CONFLICT.
        $sql = preg_replace('/(FROM users WHERE id = \?)\s+(ON CONFLICT)/i', '$1 AND 1 $2', $sql);
        $statement = $this->db->prepare($sql);
        foreach (array_values($params) as $i => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $statement->bindValue($i + 1, $value, $type);
        }
        $statement->execute();
        $rows = $statement->columnCount() ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
        return [new mysqli_result($rows), $statement->rowCount(), (int) $this->db->lastInsertId()];
    }
}

require_once __DIR__ . '/../public/agency_pk_helper.php';

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    ++$checks;
    echo "PASS: {$message}\n";
}
function fixtures(): mysqli
{
    $conn = new mysqli();
    $conn->db->exec(<<<'SQL'
CREATE TABLE users (id INTEGER PRIMARY KEY, unique_user_id TEXT, name TEXT, username TEXT, profile_url TEXT, country TEXT, api_token TEXT, gold_coins NUMERIC DEFAULT 0, diamond_coins NUMERIC DEFAULT 0);
CREATE TABLE user_coins (user_id INTEGER PRIMARY KEY, gold_coins NUMERIC DEFAULT 0, diamond_coins NUMERIC DEFAULT 0, created_at TEXT, updated_at TEXT);
CREATE TABLE agencies (id INTEGER PRIMARY KEY, user_id INTEGER, agency_name TEXT, agency_code TEXT, logo_url TEXT, country TEXT, created_at TEXT);
CREATE TABLE agency_members (agency_id INTEGER, user_id INTEGER, joined_at TEXT);
CREATE TABLE gift_transactions (sender_id INTEGER, receiver_id INTEGER, gift_price NUMERIC, quantity INTEGER, created_at TEXT);
CREATE TABLE coin_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, sender_id INTEGER, receiver_id INTEGER, gold_coins_sent NUMERIC DEFAULT 0, diamond_coins_received NUMERIC DEFAULT 0, transaction_type TEXT, description TEXT, created_at TEXT);
CREATE TABLE coin_seller_transfers (seller_id INTEGER, user_id INTEGER, amount NUMERIC, transfer_type TEXT, released_at TEXT, coin_transaction_id INTEGER);
CREATE TABLE unique_id_change_history (id INTEGER PRIMARY KEY, user_id INTEGER, old_unique_id TEXT, new_unique_id TEXT, deleted_at TEXT);
CREATE TABLE agency_pk_events (id INTEGER PRIMARY KEY, event_key TEXT UNIQUE, title TEXT, ranking_metric TEXT, start_at_utc TEXT, end_at_utc TEXT, timezone TEXT, target_usd NUMERIC, coins_per_usd NUMERIC, target_coins NUMERIC, reward_coins NUMERIC, reward_item_name TEXT, reward_mode TEXT, is_active INTEGER, is_finalized INTEGER, finalized_at_utc TEXT);
CREATE TABLE agency_pk_rankings_snapshot (id INTEGER PRIMARY KEY, event_id INTEGER, country_code TEXT, agency_id INTEGER, rank_position INTEGER, owner_user_id INTEGER, agency_name TEXT, agency_logo_url TEXT, eligible_coins NUMERIC, eligible_usd NUMERIC, tx_count INTEGER, last_valid_tx_at TEXT, qualified INTEGER, reward_eligible INTEGER, frozen_at_utc TEXT, UNIQUE(event_id,country_code,agency_id));
CREATE TABLE agency_pk_reward_claims (id INTEGER PRIMARY KEY, event_id INTEGER, country_code TEXT, agency_id INTEGER, owner_user_id INTEGER, rank_position INTEGER, eligible_coins NUMERIC, eligible_usd NUMERIC, status TEXT DEFAULT 'eligible', coins_awarded NUMERIC DEFAULT 0, coin_transaction_id INTEGER DEFAULT NULL, physical_reward_status TEXT DEFAULT 'pending', approved_by_admin_id INTEGER, approved_at TEXT, fulfilled_by_admin_id INTEGER, fulfilled_at TEXT, notes TEXT, UNIQUE(event_id,agency_id));
CREATE TABLE admin_logs (id INTEGER PRIMARY KEY, admin_id INTEGER, action TEXT, target_user_id INTEGER, old_value TEXT, new_value TEXT, created_at TEXT);
INSERT INTO agency_pk_events VALUES (1,'agency_pk_2026_12','Agency Activity','agency_earnings','2026-11-25 19:00:00','2026-11-30 19:00:00','Asia/Karachi',25000,1000000,25000000000,60000000,'iPhone 17','top_qualifying_only',1,0,NULL);
INSERT INTO users (id,unique_user_id,name,username,country,api_token,gold_coins) VALUES
(101,'ownerpk','PK Owner','pk','Pakistan','pk-token',1234),(102,'memberpk','PK Member','member','PK','member-token',0),(201,'ownerbd','BD Owner','bd','Bangladesh','bd-token',0),
(103,'ownerpk2','PK Second','pk2','PK','pk2-token',0),(104,'ownerpk3','PK Third','pk3','PK','pk3-token',0),(105,'ownerpk4','PK Fourth','pk4','PK','pk4-token',0),(106,'ownerpk5','PK Fifth','pk5','PK','pk5-token',0);
INSERT INTO agencies VALUES
(1,101,'PK First','PK1','','Pakistan','2026-11-20 00:00:00'),(2,201,'BD First','BD1','','BD','2026-11-20 00:00:00'),
(3,103,'PK Second','PK2','','PK','2026-11-20 00:00:00'),(4,104,'PK Third','PK3','','PK','2026-11-20 00:00:00'),
(5,105,'PK Fourth','PK4','','PK','2026-11-20 00:00:00'),(6,106,'PK Fifth','PK5','','PK','2026-11-20 00:00:00');
INSERT INTO agency_members VALUES (1,101,'2026-11-21 00:00:00'),(1,102,'2026-11-27 00:00:00'),(1,102,'2026-11-28 00:00:00');
SQL);
    return $conn;
}

if (defined('AGENCY_PK_FIXTURES_ONLY')) { return; }

try {
    $conn = fixtures();
    agency_pk_ensure_schema($conn);
    $event = agency_pk_get_event($conn, 'agency_pk_2026_12', false);
    check($event['seconds_remaining'] === 198000, 'countdown derives from database UTC clock');
    check(agency_pk_local_to_utc('2026-12-01T00:00', 'Asia/Karachi') === '2026-11-30 19:00:00', 'PKT deadline converts to expected UTC');
    check(agency_pk_local_to_utc('2026-12-01T00:00:30', 'Asia/Karachi') === '2026-11-30 19:00:30', 'local datetime inputs preserve configured seconds');
    check(agency_pk_local_to_utc('2026-02-31T00:00', 'Asia/Karachi') === null, 'invalid calendar date is rejected');
    $rules = agency_pk_rules_list($event);
    check(count($rules) === 7 && !preg_match('/\d{1,2}:\d{2}/', implode(' ', $rules)), 'seven rules omit closing clock time');
    check(agency_pk_format_coins(25000000000) === '25B', '25 billion target fits compact display');
    check(str_contains($rules[3], 'Only the highest-ranked agency in each country'), 'public rules describe the single qualifying winner per country');
    check(!agency_pk_is_valid_country('not a country'), 'invalid country labels cannot enter frozen ISO country standings');
    require_once __DIR__ . '/../public/banner_redirect_helper.php';
    check(normalize_banner_redirect_url('agency_activity?user_id={user_id}&event_key=agency_pk_2026_12#reward', 'https://example.test', 0, 101)
        === 'https://example.test/agency_pk.php?user_id=101&event_key=agency_pk_2026_12#reward', 'banner aliases preserve event query, fragment and viewer substitution');
    check(normalize_banner_redirect_url('https://old.test/agency-pk.php?uid=%7Buid%7D', 'https://example.test', 0, 101)
        === 'https://example.test/agency_pk.php?uid=101', 'agency PK banner paths route to current app host');
    check(normalize_banner_redirect_url('https://example.test/agency_pk.php?userid={userid}', 'https://example.test', 0, 101)
        === 'https://example.test/agency_pk.php?userid=101', 'banner aliases substitute lowercase {userid} placeholder');
    check(normalize_banner_redirect_url('https://example.test/agency_pk.php', 'https://example.test', 0, 101)
        === 'https://example.test/agency_pk.php?user_id=101', 'bare agency_pk banner URL attaches logged-in user_id');
    check(normalize_banner_redirect_url('https://outside.test/news?topic=agency_pk', 'https://example.test')
        === 'https://outside.test/news?topic=agency_pk', 'unrelated URL query text cannot trigger agency event routing');
    check(agency_pk_decimal_add('99999999999999999999.99', '0.01') === '100000000000000000000.00', 'decimal addition retains cents above floating point precision');
    check(agency_pk_decimal_compare('25000000000.00', '24999999999.99') > 0, 'decimal comparison retains one cent at qualifying boundary');
    check(agency_pk_decimal_multiply('25000.00', '1000000.00') === '25000000000.00', 'target multiplication yields exact 25 billion');
    check(agency_pk_decimal_multiply('0.25', '0.02') === '0.01', 'decimal multiplication rounds half cent up');
    $precise = agency_pk_apply_rank_and_eligibility([
        ['agency_id' => 1, 'eligible_coins_raw' => '99999999999999999999.99'],
        ['agency_id' => 2, 'eligible_coins_raw' => '99999999999999999999.98'],
    ], ['target_coins_raw' => '99999999999999999999.99', 'coins_per_usd' => 1000000, 'reward_mode' => 'all_qualifying']);
    check($precise[0]['qualified'] && !$precise[1]['qualified'], 'qualification uses exact raw cents rather than rounded float display');
    check($precise[0]['eligible_coins_raw'] === '99999999999999999999.99', 'payload retains exact raw coin total');

    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer pk-token';
    $viewer = agency_pk_resolve_viewer($conn, ['country' => 'BD', 'user_id' => 'ownerbd']);
    check($viewer['user_id'] === 101 && $viewer['country_code'] === 'PK', 'bearer viewer country overrides supplied user and country');
    unset($_SERVER['HTTP_AUTHORIZATION']);
    $viewer = agency_pk_resolve_viewer($conn, ['unique_user_id' => 'ownerbd', 'country' => 'PK']);
    check($viewer['user_id'] === 201 && $viewer['country_code'] === 'BD', 'vanity viewer uses stored country');
    $viewer = agency_pk_resolve_viewer($conn, ['country' => 'BD']);
    check($viewer['country_code'] === 'BD', 'guest may select country');

    $conn->db->exec(<<<'SQL'
INSERT INTO gift_transactions VALUES
(999,101,25000000000,1,'2026-11-26 01:00:00'),
(999,102,200,3,'2026-11-27 01:00:00'),
(999,102,11,NULL,'2026-11-27 01:10:00'),
(999,102,12,0,'2026-11-27 01:20:00'),
(999,102,13,-2,'2026-11-27 01:30:00'),
(999,102,9999,1,'2026-11-26 01:00:00'),
(999,101,9999,1,'2026-11-24 01:00:00'),
(999,101,9999,1,'2026-12-01 01:00:00'),
(999,101,-99,1,'2026-11-27 01:00:00'),
(0,101,9999,1,'2026-11-27 01:00:00'),
(999,201,99999999999,1,'2026-11-27 01:00:00'),
(999,103,300,1,'2026-11-27 02:00:00'),
(999,104,300,1,'2026-11-27 03:00:00'),
(999,105,100,3,'2026-11-27 02:00:00'),
(999,106,100,1,'2026-11-27 02:00:00'),
(999,106,200,1,'2026-11-27 02:00:00');
INSERT INTO coin_transactions (sender_id,receiver_id,diamond_coins_received,transaction_type,created_at) VALUES
(999,101,40,' user_to_user ','2026-11-27 02:00:00'),
(999,102,60,'LUCKY_GIFT_SPLIT','2026-11-27 03:00:00'),
(999,101,9999,'admin_to_merchant','2026-11-27 02:00:00'),
(999,101,9999,'merchant_to_user','2026-11-27 02:00:00'),
(999,101,9999,'admin_refund_seller','2026-11-27 02:00:00'),
(999,101,9999,'lucky_bag_company_cut','2026-11-27 02:00:00'),
(999,101,0,'user_to_user','2026-11-27 02:00:00'),
(999,101,-50,'user_to_user','2026-11-27 02:00:00'),
(999,102,9999,'user_to_user','2026-11-26 01:00:00');
SQL);
    $rows = agency_pk_compute_country_rankings($conn, $event, 'PK');
    // Optional read-only SQL capture for validation against an actual MySQL server.
    $capturePath = getenv('AGENCY_PK_CAPTURE_SQL');
    if ($capturePath) {
        $capture = [];
        foreach ($conn->executed as $executed) {
            if (!str_contains($executed['sql'], 'FROM agencies a')
                && !str_contains($executed['sql'], 'INNER JOIN gift_transactions gt')
                && !str_contains($executed['sql'], 'INNER JOIN coin_transactions ct')) { continue; }
            $params = $executed['params'];
            $index = 0;
            $capture[] = preg_replace_callback('/\?/', static function () use (&$params, &$index, $conn) {
                $value = $params[$index++];
                return is_int($value) ? (string) $value : $conn->db->quote((string) $value);
            }, $executed['sql']);
        }
        file_put_contents($capturePath, json_encode(array_values(array_unique($capture)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
    check(count($rows) === 5 && !in_array(2, array_column($rows, 'agency_id'), true), 'PK leaderboard excludes BD agency');
    check((float) $rows[0]['eligible_coins'] === 25000000736.0, 'score includes quantity and valid gift types; excludes prejoin, negative, admin and future transactions');
    check($rows[0]['tx_count'] === 7, 'owner and duplicate member rows count each transaction once');
    check(array_column($rows, 'agency_id') === [1,6,3,5,4], 'ties resolve by last transaction time, count, then agency ID');
    check($rows[0]['reward_eligible'] && count(array_filter($rows, static fn($r) => $r['reward_eligible'])) === 1, 'only top qualifying agency receives eligibility');
    $bd = agency_pk_compute_country_rankings($conn, $event, 'BD');
    check(count($bd) === 1 && $bd[0]['agency_id'] === 2 && $bd[0]['reward_eligible'], 'BD receives its separate qualifying winner');
    $allEvent = $event;
    $allEvent['target_coins'] = 300;
    $allEvent['target_coins_raw'] = '300.00';
    $allEvent['reward_mode'] = 'all_qualifying';
    check(count(array_filter(agency_pk_compute_country_rankings($conn, $allEvent, 'PK'), static fn($r) => $r['reward_eligible'])) === 5, 'all qualifying mode awards all agencies reaching threshold');
    $beforeStart = $conn->now;
    $conn->now = '2026-11-25 18:59:59';
    $upcoming = agency_pk_get_event($conn, null, false);
    check($upcoming['status'] === 'upcoming' && agency_pk_compute_country_rankings($conn, $upcoming, 'PK')[0]['eligible_coins'] == 0, 'upcoming event yields zero earnings');
    $conn->now = $beforeStart;

    $conn->now = '2026-11-30 19:00:00';
    $frozen = agency_pk_get_event($conn, null, true);
    check($frozen['is_frozen'] && $frozen['seconds_remaining'] === 0, 'deadline automatically freezes final leaderboard');
    check((int) $conn->db->query('SELECT COUNT(*) FROM agency_pk_reward_claims')->fetchColumn() === 2, 'freeze creates one claim per qualifying country');
    $snapshot = agency_pk_compute_country_rankings($conn, $frozen, 'PK');
    $conn->db->exec("INSERT INTO gift_transactions VALUES (999,103,999999999999,1,'2026-11-27 04:00:00')");
    check(agency_pk_compute_country_rankings($conn, $frozen, 'PK') === $snapshot, 'backfilled transaction cannot alter frozen standings');
    check(agency_pk_maybe_auto_freeze($conn, $frozen, true), 'repeated finalization is safe');
    check(agency_pk_compute_country_rankings($conn, $frozen, 'PK') === $snapshot, 'forced repeat finalization preserves snapshot');
    check((int) $conn->db->query('SELECT COUNT(*) FROM agency_pk_reward_claims')->fetchColumn() === 2, 'repeated freeze does not create extra claims');
    check(count(array_filter($conn->queries, static fn($sql) => str_contains($sql, 'agency_pk_events WHERE id = ? FOR UPDATE'))) >= 2, 'freeze requests event row lock');

    $claimId = (int) $conn->db->query('SELECT id FROM agency_pk_reward_claims WHERE agency_id=1')->fetchColumn();
    check(!agency_pk_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'fulfill requires separate approval');
    check(agency_pk_admin_process_claim($conn, $claimId, 9, 'approve')['ok'], 'eligible claim can be approved');
    $conn->failContaining = 'INSERT INTO coin_transactions';
    check(!agency_pk_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'ledger failure rejects fulfillment');
    check((int) $conn->db->query('SELECT COUNT(*) FROM user_coins WHERE user_id=101')->fetchColumn() === 0, 'failed ledger write rolls back wallet credit');
    check($conn->db->query('SELECT status FROM agency_pk_reward_claims WHERE agency_id=1')->fetchColumn() === 'approved', 'ledger failure leaves approved claim retryable');
    $conn->failContaining = 'INSERT INTO admin_logs';
    check(!agency_pk_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'admin audit failure rejects fulfillment');
    check((int) $conn->db->query('SELECT COUNT(*) FROM user_coins WHERE user_id=101')->fetchColumn() === 0
        && (int) $conn->db->query("SELECT COUNT(*) FROM coin_transactions WHERE transaction_type='agency_pk_reward'")->fetchColumn() === 0,
        'admin audit failure rolls back wallet credit and reward ledger');
    $conn->failContaining = null;
    $fulfilled = agency_pk_admin_process_claim($conn, $claimId, 9, 'fulfill');
    check($fulfilled['ok'], 'approved claim fulfills successfully');
    check((float) $conn->db->query('SELECT gold_coins FROM user_coins WHERE user_id=101')->fetchColumn() === 60001234.0, 'missing canonical wallet preserves existing users balance before reward');
    check((float) $conn->db->query('SELECT gold_coins FROM users WHERE id=101')->fetchColumn() === 60001234.0, 'legacy user balance mirrors canonical wallet');
    check(!agency_pk_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'duplicate fulfillment is rejected');
    check((int) $conn->db->query("SELECT COUNT(*) FROM coin_transactions WHERE transaction_type='agency_pk_reward'")->fetchColumn() === 1, 'only one reward ledger entry exists');
    check(!agency_pk_admin_process_claim($conn, $claimId, 9, 'reject')['ok'], 'fulfilled reward cannot be rejected');
    check(agency_pk_admin_process_claim($conn, $claimId, 9, 'mark_delivered')['ok'], 'physical delivery can follow coin fulfillment');
    check(count(array_filter($conn->queries, static fn($sql) => str_contains($sql, 'agency_pk_reward_claims WHERE id = ? FOR UPDATE'))) >= 6, 'claim transitions request row locks');
    check((int) $conn->db->query('SELECT COUNT(*) FROM admin_logs')->fetchColumn() >= 3, 'successful approval, credit and delivery have admin audit entries');
    $board = agency_pk_get_board_payload($conn, ['user_id' => 'ownerpk', 'limit' => 2, 'page' => 2, 'country' => 'BD']);
    check($board['country']['code'] === 'GLOBAL' && count($board['rankings']) === 2 && $board['pagination']['has_more'], 'board pagination returns global rankings across countries');
    check($board['viewer']['agency_rank'] === 2 && $board['rankings'][0]['agency_id'] === 6, 'viewer rank reflects global standing across all countries');
    $useridBoard = agency_pk_get_board_payload($conn, ['userid' => '201', 'country' => 'PK']);
    $useridIds = array_column($useridBoard['rankings'], 'agency_id');
    check($useridBoard['country']['code'] === 'GLOBAL' && $useridIds[0] === 2 && in_array(1, $useridIds, true), 'lowercase userid board shows global rankings including all countries');
    $topFiftyConn = fixtures();
    for ($i = 7; $i <= 55; $i++) {
        $uid = 100 + $i;
        $c = ($i % 2 === 0) ? 'BD' : 'IN';
        $topFiftyConn->db->exec("INSERT INTO users (id,unique_user_id,name,username,country,api_token,gold_coins) VALUES ({$uid},'owner{$i}','User {$i}','u{$i}','{$c}','tok{$i}',0)");
        $topFiftyConn->db->exec("INSERT INTO agencies VALUES ({$i},{$uid},'Agency {$i}','AG{$i}','','{$c}','2026-11-20 00:00:00')");
    }
    $topFiftyBoard = agency_pk_get_board_payload($topFiftyConn, ['userid' => 'ownerpk']);
    $topFiftyCountries = array_unique(array_column($topFiftyBoard['rankings'], 'country_code'));
    check(count($topFiftyBoard['rankings']) === 50 && $topFiftyBoard['pagination']['limit'] === 50 && $topFiftyBoard['pagination']['total'] === 55 && count($topFiftyCountries) >= 3, 'default board payload returns top 50 agencies globally across multiple countries');
    $reward = agency_pk_get_reward_payload($conn, ['user_id' => 'ownerpk']);
    check($reward['reward']['item_name'] === 'iPhone 17' && $reward['reward']['coins'] == 60000000, 'reward payload contains configured phone and 60 million coins');
    check(!array_key_exists('notes', $reward['viewer_claim']) && !array_key_exists('approved_by_admin_id', $reward['viewer_claim']), 'public reward claim omits internal admin notes and identity');

    $bdClaimId = (int) $conn->db->query('SELECT id FROM agency_pk_reward_claims WHERE agency_id=2')->fetchColumn();
    $conn->db->exec("INSERT INTO user_coins VALUES (201,0,88,'2026-11-28 00:00:00','2026-11-28 00:00:00'); UPDATE users SET gold_coins=9999 WHERE id=201");
    check(agency_pk_admin_process_claim($conn, $bdClaimId, 9, 'approve')['ok'], 'second country claim can be independently approved');
    check(agency_pk_admin_process_claim($conn, $bdClaimId, 9, 'fulfill')['ok'], 'existing zero wallet can receive reward');
    check((float) $conn->db->query('SELECT gold_coins FROM user_coins WHERE user_id=201')->fetchColumn() === 60000000.0, 'existing zero wallet does not restore stale user balance');
    check((float) $conn->db->query('SELECT diamond_coins FROM user_coins WHERE user_id=201')->fetchColumn() === 88.0, 'reward preserves existing wallet diamonds');

    $early = fixtures();
    $early->db->exec("INSERT INTO gift_transactions VALUES (999,101,100,1,'2026-11-27 00:00:00'),(999,101,9999,1,'2026-11-29 00:00:00')");
    $earlyEvent = agency_pk_get_event($early, null, false);
    check(!agency_pk_maybe_auto_freeze($early, $earlyEvent, false), 'automatic freeze refuses active event');
    check(agency_pk_maybe_auto_freeze($early, $earlyEvent, true), 'admin can finalize active event early');
    $earlyFrozen = agency_pk_get_event($early, null, false);
    check(agency_pk_compute_country_rankings($early, $earlyFrozen, 'PK')[0]['eligible_coins'] == 100, 'early finalization excludes future dated transactions');

    $boundary = fixtures();
    $boundary->db->exec("INSERT INTO gift_transactions VALUES (999,101,99,1,'2026-11-25 18:59:59'),(999,101,1,1,'2026-11-25 19:00:00'),(999,101,2,1,'2026-11-30 19:00:00'),(999,101,99,1,'2026-11-30 19:00:01')");
    $boundary->now = '2026-11-30 19:00:01';
    $boundaryEvent = agency_pk_get_event($boundary, null, true);
    check(agency_pk_compute_country_rankings($boundary, $boundaryEvent, 'PK')[0]['eligible_coins'] == 3, 'event includes exact start and deadline and rejects adjacent outside seconds');
    echo "\n{$checks} Agency PK workflow checks passed. MySQL concurrency remains a separate integration check.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
}
