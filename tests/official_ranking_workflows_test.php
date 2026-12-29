<?php
/**
 * Official Ranking regression tests against an isolated, in-memory SQLite adapter.
 * Run: php tests/official_ranking_workflows_test.php
 */

if (extension_loaded('mysqli')) {
    $command = escapeshellarg(PHP_BINARY) . ' -n -d extension_dir=' . escapeshellarg(ini_get('extension_dir'))
        . ' -d extension=pdo_sqlite ' . escapeshellarg($_SERVER['SCRIPT_FILENAME']);
    foreach (array_slice($_SERVER['argv'], 1) as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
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
    public function __construct(private array $rows)
    {
        $this->num_rows = count($rows);
    }
    public function fetch_assoc(): ?array
    {
        return $this->rows[$this->offset++] ?? null;
    }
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
        foreach ($params as &$param) {
            $this->params[] =& $param;
        }
        return true;
    }
    public function execute(?array $params = null): bool
    {
        [$this->result, $this->affected_rows, $this->insert_id] = $this->conn->run($this->sql, $params ?? $this->params);
        return true;
    }
    public function get_result(): mysqli_result
    {
        return $this->result ?? new mysqli_result([]);
    }
    public function close(): bool
    {
        return true;
    }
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
    public function prepare(string $sql): mysqli_stmt
    {
        return new mysqli_stmt($this, $sql);
    }
    public function query(string $sql): mysqli_result|bool
    {
        if (trim($sql) === "SHOW TABLES LIKE 'incident_reconciliation_adjustments'") {
            return new mysqli_result([]);
        }
        return $this->run($sql, [])[0];
    }
    public function real_escape_string(string $v): string
    {
        return substr($this->db->quote($v), 1, -1);
    }
    public function begin_transaction(): bool
    {
        return $this->db->beginTransaction();
    }
    public function commit(): bool
    {
        return $this->db->commit();
    }
    public function rollback(): bool
    {
        return !$this->db->inTransaction() || $this->db->rollBack();
    }
    public function run(string $sql, array $params): array
    {
        $this->queries[] = $sql;
        $this->executed[] = ['sql' => $sql, 'params' => array_values($params)];
        if ($this->failContaining !== null && str_contains($sql, $this->failContaining)) {
            throw new RuntimeException('Injected test failure');
        }
        if (preg_match('/^\s*(CREATE TABLE|SET time_zone)/i', $sql)) {
            return [new mysqli_result([]), 0, 0];
        }
        if (str_contains($sql, 'DATE_FORMAT(UTC_TIMESTAMP()')) {
            return [new mysqli_result([['now_utc' => $this->now]]), 0, 0];
        }
        if (preg_match('/SHOW COLUMNS FROM (\w+)(?: LIKE \'([^\']+)\')?/i', $sql, $match)) {
            $rows = $this->db->query('PRAGMA table_info(' . $match[1] . ')')->fetchAll(PDO::FETCH_ASSOC);
            $rows = array_map(static fn($r) => ['Field' => $r['name']], $rows);
            if (isset($match[2])) {
                $rows = array_values(array_filter($rows, static fn($r) => $r['Field'] === $match[2]));
            }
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
                'official_ranking_rankings_snapshot' => 'event_id, official_user_id',
                'official_ranking_reward_claims' => 'event_id, official_user_id',
                'official_ranking_events' => 'event_key',
            ];
            $sql = preg_replace('/ON DUPLICATE KEY UPDATE/i', 'ON CONFLICT (' . $keys[$match[1]] . ') DO UPDATE SET', $sql);
            $sql = preg_replace('/VALUES\((\w+)\)/i', 'excluded.$1', $sql);
        }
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

require_once __DIR__ . '/../public/official_ranking_helper.php';

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    ++$checks;
    echo "PASS: {$message}\n";
}

function official_fixtures(): mysqli
{
    $conn = new mysqli();
    $conn->db->exec(<<<'SQL'
CREATE TABLE users (id INTEGER PRIMARY KEY, unique_user_id TEXT, name TEXT, username TEXT, profile_url TEXT, country TEXT, api_token TEXT, gold_coins NUMERIC DEFAULT 0, diamond_coins NUMERIC DEFAULT 0);
CREATE TABLE user_coins (user_id INTEGER PRIMARY KEY, gold_coins NUMERIC DEFAULT 0, diamond_coins NUMERIC DEFAULT 0, created_at TEXT, updated_at TEXT);
CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE user_roles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, role_id INTEGER, assigned_by INTEGER DEFAULT NULL, assigned_by_role TEXT DEFAULT NULL);
CREATE TABLE agencies (id INTEGER PRIMARY KEY, user_id INTEGER, agency_name TEXT, agency_code TEXT, logo_url TEXT, country TEXT, created_by_admin_id INTEGER DEFAULT 0, created_by_role TEXT DEFAULT '', created_at TEXT);
CREATE TABLE agency_members (agency_id INTEGER, user_id INTEGER, joined_at TEXT);
CREATE TABLE gift_transactions (sender_id INTEGER, receiver_id INTEGER, gift_price NUMERIC, quantity INTEGER, created_at TEXT);
CREATE TABLE coin_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, sender_id INTEGER, receiver_id INTEGER, gold_coins_sent NUMERIC DEFAULT 0, diamond_coins_received NUMERIC DEFAULT 0, transaction_type TEXT, description TEXT, created_at TEXT);
CREATE TABLE unique_id_change_history (id INTEGER PRIMARY KEY, user_id INTEGER, old_unique_id TEXT, new_unique_id TEXT, deleted_at TEXT);
CREATE TABLE official_ranking_events (id INTEGER PRIMARY KEY, event_key TEXT UNIQUE, title TEXT, ranking_metric TEXT, start_at_utc TEXT, end_at_utc TEXT, timezone TEXT, target_usd NUMERIC, coins_per_usd NUMERIC, target_coins NUMERIC, reward_coins NUMERIC, reward_item_name TEXT, reward_mode TEXT, is_active INTEGER, is_finalized INTEGER, finalized_at_utc TEXT);
CREATE TABLE official_ranking_rankings_snapshot (id INTEGER PRIMARY KEY, event_id INTEGER, country_code TEXT, official_user_id INTEGER, rank_position INTEGER, official_name TEXT, official_unique_id TEXT, official_avatar_url TEXT, primary_role TEXT, agency_count INTEGER, eligible_coins NUMERIC, eligible_usd NUMERIC, tx_count INTEGER, last_valid_tx_at TEXT, qualified INTEGER, reward_eligible INTEGER, frozen_at_utc TEXT, UNIQUE(event_id, official_user_id));
CREATE TABLE official_ranking_reward_claims (id INTEGER PRIMARY KEY, event_id INTEGER, country_code TEXT, official_user_id INTEGER, rank_position INTEGER, eligible_coins NUMERIC, eligible_usd NUMERIC, status TEXT DEFAULT 'eligible', coins_awarded NUMERIC DEFAULT 0, coin_transaction_id INTEGER DEFAULT NULL, physical_reward_status TEXT DEFAULT 'pending', approved_by_admin_id INTEGER, approved_at TEXT, fulfilled_by_admin_id INTEGER, fulfilled_at TEXT, notes TEXT, UNIQUE(event_id, official_user_id));
CREATE TABLE admin_logs (id INTEGER PRIMARY KEY, admin_id INTEGER, action TEXT, target_user_id INTEGER, old_value TEXT, new_value TEXT, created_at TEXT);

INSERT INTO official_ranking_events VALUES (1,'official_ranking_2026_12','Official Ranking','official_earnings','2026-11-25 19:00:00','2026-11-30 19:00:00','Asia/Karachi',35000,1000000,35000000000,60000000,'iPhone 17','top_qualifying_only',1,0,NULL);

INSERT INTO roles VALUES (6,'BD'),(8,'coins saller'),(10,'Admin'),(15,'Manager'),(16,'Super Admin'),(17,'Assistant Manager');

INSERT INTO users (id,unique_user_id,name,username,country,api_token,gold_coins) VALUES
(11,'off1','Official One','off1','Pakistan','tok-off1',1000),
(12,'off2','Official Two','off2','BD','tok-off2',0),
(13,'off3','Official Three','off3','IN','tok-off3',0),
(14,'off4','Official Four','off4','SA','tok-off4',0),
(15,'off5','Official Five','off5','PK','tok-off5',0),
(16,'seller1','Coin Seller Only','seller1','PK','tok-seller',0),
(101,'owner1','Agency Owner 1','owner1','PK','tok-o1',0),
(102,'host1','Host 1','host1','PK','tok-h1',0),
(103,'owner2','Agency Owner 2','owner2','BD','tok-o2',0),
(104,'owner3','Agency Owner 3','owner3','IN','tok-o3',0),
(105,'owner4','Agency Owner 4','owner4','SA','tok-o4',0),
(106,'owner5','Agency Owner 5','owner5','PK','tok-o5',0);

-- Official 11 holds 3 roles (Manager, Super Admin, BD) -> must deduplicate to 1 row with primary_role='manager'
INSERT INTO user_roles (user_id, role_id, assigned_by, assigned_by_role) VALUES
(11, 6, NULL, NULL),
(11, 16, NULL, NULL),
(11, 15, NULL, NULL),
(12, 17, 11, 'manager'),
(13, 10, 11, 'manager'),
(14, 6, 13, 'admin'),
(15, 16, NULL, NULL),
(16, 8, NULL, NULL); -- coins saller: must NOT enter Official Ranking

-- Official 11 created agencies 1 & 2; Official 12 created agency 3; Official 13->4, 14->5, 15->6
INSERT INTO agencies VALUES
(1,101,'Ag One A','AG1A','','Pakistan',11,'manager','2026-11-20 00:00:00'),
(2,101,'Ag One B','AG1B','','Pakistan',11,'bd','2026-11-20 00:00:00'),
(3,103,'Ag Two','AG2','','BD',12,'assistant_manager','2026-11-20 00:00:00'),
(4,104,'Ag Three','AG3','','IN',13,'admin','2026-11-20 00:00:00'),
(5,105,'Ag Four','AG4','','SA',14,'bd','2026-11-20 00:00:00'),
(6,106,'Ag Five','AG5','','PK',15,'super_admin','2026-11-20 00:00:00');

INSERT INTO agency_members VALUES
(1,102,'2026-11-27 00:00:00'),
(1,102,'2026-11-28 00:00:00');
SQL);
    return $conn;
}

if (defined('OFFICIAL_RANKING_FIXTURES_ONLY')) {
    return;
}

try {
    $conn = official_fixtures();
    official_ranking_ensure_schema($conn);
    $event = official_ranking_get_event($conn, 'official_ranking_2026_12', false);

    check($event['seconds_remaining'] === 198000, 'countdown derives from database UTC clock');
    check((float) $event['target_usd'] === 35000.0 && $event['target_coins_raw'] === '35000000000.00', 'default target is $35,000 / 35B coins');
    check(official_ranking_format_coins(35000000000) === '35B', '35 billion target formats compactly as 35B');

    $rules = official_ranking_rules_list($event);
    check(count($rules) === 7 && !preg_match('/\d{1,2}:\d{2}/', implode(' ', $rules)), 'seven rules omit closing clock time');
    check(str_contains($rules[3], '$35,000') && str_contains($rules[4], 'iPhone 17') && str_contains($rules[4], '60 million coins'), 'rules state $35,000 threshold, iPhone 17, and 60 million coins');

    check(official_ranking_decimal_multiply('35000.00', '1000000.00') === '35000000000.00', 'decimal multiply yields exact 35 billion');
    check(official_ranking_decimal_compare('35000000000.00', '34999999999.99') > 0, 'decimal compare enforces exact $35,000 boundary');

    $boundaryElig = official_ranking_apply_rank_and_eligibility([
        ['official_user_id' => 11, 'eligible_coins_raw' => '35000000000.00'],
        ['official_user_id' => 12, 'eligible_coins_raw' => '34999999999.99'],
    ], $event);
    check($boundaryElig[0]['qualified'] && $boundaryElig[0]['reward_eligible'], 'exact $35,000 qualifies and #1 gets reward eligibility');
    check(!$boundaryElig[1]['qualified'] && !$boundaryElig[1]['reward_eligible'], '$34,999.99 does not qualify for $35,000 target');

    $conn->db->exec(<<<'SQL'
INSERT INTO gift_transactions VALUES
-- Official 11 (agencies 1 + 2): 35,000,000,500 + 200*3 + prejoin ignored + negative ignored + out-of-window ignored
(999,101,17500000000,1,'2026-11-26 01:00:00'),
(999,102,200,3,'2026-11-27 01:00:00'),
(999,102,9999,1,'2026-11-26 01:00:00'), -- before member join_date 2026-11-27
(999,101,9999,1,'2026-11-24 01:00:00'), -- before event start
(999,101,9999,1,'2026-12-01 01:00:00'), -- after event end
(999,101,-50,1,'2026-11-27 01:00:00'),
(0,101,9999,1,'2026-11-27 01:00:00'),
-- Official 12 (BD, assigned by 11): reaches 35,000,000,000 too -> must NOT be counted in Official 11
(999,103,35000000000,1,'2026-11-27 02:00:00'),
-- Tie-break tests between 13, 14, 15 (all 300 coins)
(999,104,300,1,'2026-11-27 03:00:00'), -- 13: 300, 1 tx, 03:00
(999,105,100,3,'2026-11-27 02:00:00'), -- 14: 300, 1 tx, 02:00 -> beats 13 & 15? Wait: 15 has 2 tx at 02:00
(999,106,100,1,'2026-11-27 02:00:00'),
(999,106,200,1,'2026-11-27 02:00:00'); -- 15: 300, 2 tx, 02:00 -> beats 14 (1 tx)

INSERT INTO coin_transactions (sender_id,receiver_id,diamond_coins_received,transaction_type,created_at) VALUES
(999,101,40,' user_to_user ','2026-11-27 02:00:00'),
(999,102,60,'LUCKY_GIFT_SPLIT','2026-11-27 03:00:00'),
(999,101,9999,'merchant_to_user','2026-11-27 02:00:00'),
(999,102,9999,'user_to_user','2026-11-26 01:00:00'); -- before join_date
SQL);

    $rows = official_ranking_compute_global_rankings($conn, $event);
    check(count($rows) === 5 && !in_array(16, array_column($rows, 'official_user_id'), true), 'cohort has 5 deduplicated officials and excludes coins saller');
    check($rows[0]['official_user_id'] === 11 && $rows[0]['primary_role'] === 'manager' && $rows[0]['agency_count'] === 2, 'multi-role official deduplicates to 1 row with highest priority role and aggregates created agencies');
    // Official 11 owns agencies 1 and 2; owner 101 appears in both agencies (created_by=11), so owner 101's 17.5B + 40 counts once per agency (35B + 80) + member 102 (600 + 60) = 35,000,000,740
    check((float) $rows[0]['eligible_coins'] === 35000000740.0, 'official earnings sum across created agencies without subordinate tree double-counting');
    check(array_column($rows, 'official_user_id') === [11, 12, 15, 14, 13], 'global deterministic tie-breaking orders officials accurately');
    check($rows[0]['qualified'] && $rows[0]['reward_eligible'] && $rows[1]['qualified'] && !$rows[1]['reward_eligible'], 'only #1 global qualifying official gets reward_eligible under top_qualifying_only');

    $allEvent = $event;
    $allEvent['reward_mode'] = 'all_qualifying';
    $allRows = official_ranking_compute_global_rankings($conn, $allEvent);
    check($allRows[0]['reward_eligible'] && $allRows[1]['reward_eligible'] && !$allRows[2]['reward_eligible'], 'all_qualifying mode awards all officials reaching $35,000');

    // Upcoming event check
    $beforeStart = $conn->now;
    $conn->now = '2026-11-25 18:59:59';
    $upcoming = official_ranking_get_event($conn, null, false);
    check($upcoming['status'] === 'upcoming' && official_ranking_compute_global_rankings($conn, $upcoming)[0]['eligible_coins'] == 0, 'upcoming event yields zero earnings');
    $conn->now = $beforeStart;

    // Deadline auto-freeze + atomic claim workflow
    $conn->now = '2026-11-30 19:00:00';
    $frozen = official_ranking_get_event($conn, null, true);
    check($frozen['is_frozen'] && $frozen['seconds_remaining'] === 0, 'deadline automatically freezes final global leaderboard');
    check((int) $conn->db->query('SELECT COUNT(*) FROM official_ranking_reward_claims')->fetchColumn() === 1, 'freeze creates claim for #1 qualifying official');

    $snapshot = official_ranking_compute_global_rankings($conn, $frozen);
    $conn->db->exec("INSERT INTO gift_transactions VALUES (999,104,999999999999,1,'2026-11-27 04:00:00')");
    check(official_ranking_compute_global_rankings($conn, $frozen) === $snapshot, 'backfilled transaction cannot alter frozen standings');
    check(official_ranking_maybe_auto_freeze($conn, $frozen, true), 'repeated finalization is safe');
    check((int) $conn->db->query('SELECT COUNT(*) FROM official_ranking_reward_claims')->fetchColumn() === 1, 'repeated freeze does not create duplicate claims');

    $claimId = (int) $conn->db->query('SELECT id FROM official_ranking_reward_claims WHERE official_user_id=11')->fetchColumn();
    check(!official_ranking_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'fulfill requires separate approval');
    check(official_ranking_admin_process_claim($conn, $claimId, 9, 'approve')['ok'], 'eligible claim can be approved');

    $conn->failContaining = 'INSERT INTO coin_transactions';
    check(!official_ranking_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'ledger failure rolls back fulfillment');
    check((int) $conn->db->query('SELECT COUNT(*) FROM user_coins WHERE user_id=11')->fetchColumn() === 0, 'failed ledger write rolls back wallet credit');

    $conn->failContaining = null;
    check(official_ranking_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'approved claim fulfills 60M coins atomically');
    check((float) $conn->db->query('SELECT gold_coins FROM user_coins WHERE user_id=11')->fetchColumn() === 60001000.0, 'canonical wallet preserves prior balance + adds 60M coins');
    check((float) $conn->db->query('SELECT gold_coins FROM users WHERE id=11')->fetchColumn() === 60001000.0, 'users.gold_coins mirrors canonical wallet');
    check(!official_ranking_admin_process_claim($conn, $claimId, 9, 'fulfill')['ok'], 'duplicate fulfillment is blocked');
    check((int) $conn->db->query("SELECT COUNT(*) FROM coin_transactions WHERE transaction_type='official_ranking_reward'")->fetchColumn() === 1, 'only one reward ledger transaction exists');
    check(official_ranking_admin_process_claim($conn, $claimId, 9, 'mark_delivered')['ok'], 'physical iPhone 17 delivery can be recorded');

    // Global Top 50 cap test across 55 mixed-country officials
    $top50 = official_fixtures();
    for ($i = 20; $i <= 74; $i++) {
        $c = ($i % 3 === 0) ? 'BD' : (($i % 2 === 0) ? 'IN' : 'SA');
        $top50->db->exec("INSERT INTO users (id,unique_user_id,name,username,country,api_token,gold_coins) VALUES ({$i},'off{$i}','Official {$i}','u{$i}','{$c}','tok{$i}',0)");
        $top50->db->exec("INSERT INTO user_roles (user_id, role_id) VALUES ({$i}, 6)");
    }
    $topBoard = official_ranking_get_board_payload($top50, ['user_id' => 'off1', 'country' => 'PK']);
    $topCountries = array_unique(array_column($topBoard['rankings'], 'country_code'));
    check($topBoard['country']['code'] === 'GLOBAL' && count($topBoard['rankings']) === 50 && $topBoard['pagination']['total'] === 50 && count($topCountries) >= 3, 'board always returns Top 50 Global officials across countries');
    check($topBoard['viewer']['is_official'] && $topBoard['viewer']['official_rank'] === 1, 'viewer metadata resolves official rank');
    check($topBoard['reward']['item_image_url'] === '/assets/agency_pk/reward_iphone17_official.png' && $topBoard['reward']['coins_image_url'] === '/assets/agency_pk/figma/reward_coins_60m.png', 'reward payload uses exact same iPhone 17 and 60M coin images');

    $rewardPayload = official_ranking_get_reward_payload($conn, ['user_id' => 'off1']);
    check($rewardPayload['reward']['item_name'] === 'iPhone 17' && $rewardPayload['reward']['coins'] == 60000000 && $rewardPayload['viewer_claim']['status'] === 'fulfilled', 'reward payload returns iPhone 17, 60M coins, and viewer claim status');

    echo "\n{$checks} Official Ranking workflow checks passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
}
