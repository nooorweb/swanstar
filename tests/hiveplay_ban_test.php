<?php
declare(strict_types=1);

// Exercise the callback before token/order/wallet processing, without a real database.
function hiveplay_pick(array $data, array $keys, $fallback) {
    foreach ($keys as $key) { if (array_key_exists($key, $data)) { return $data[$key]; } }
    return $fallback;
}
function hiveplay_log($event, $data): void {}
function hiveplay_token_get_session_window($db, $id, $token) { return null; }
final class BanTestResult extends mysqli_result {
    public function __construct(private int $banned, private int $blocked) {}
    public function fetch_assoc(): array|null|false { return ['is_banned' => $this->banned, 'wallet_blocked' => $this->blocked]; }
}
final class BanTestStatement extends mysqli_stmt {
    public function __construct(private int $banned, private int $blocked) {}
    public function bind_param(string $types, mixed &...$vars): bool { return true; }
    public function execute(?array $params = null): bool { return true; }
    public function get_result(): mysqli_result|false { return new BanTestResult($this->banned, $this->blocked); }
    public function close(): true { return true; }
}
final class BanTestDatabase extends mysqli {
    public int $reads = 0;
    public int $banned = 1;
    public int $blocked = 0;
    public function __construct() {}
    public function prepare(string $query): mysqli_stmt|false {
        if (!str_starts_with($query, 'SELECT u.is_banned')) { throw new RuntimeException('Unexpected SQL: ' . $query); }
        $this->reads++;
        return new BanTestStatement($this->banned, $this->blocked);
    }
}
$projectRoot = $argv[1] ?? dirname(__DIR__);
$source = file_get_contents($projectRoot . '/server/hiveplay/wallet.php');
$start = strpos($source, 'function hiveplay_apply_balance_change(');
$end = strpos($source, 'function hiveplay_is_refund_diff_msg(', $start);
eval(substr($source, $start, $end - $start));
$db = new BanTestDatabase();
$request = ['user_id' => '90098581', 'ss_token' => 'test', 'order_id' => 'ban-regression', 'currency_diff' => -1];
$result = hiveplay_apply_balance_change($db, $request);
if ($result['message'] !== 'account unavailable' || $db->reads !== 1) { throw new RuntimeException('Banned debit was not rejected'); }
$db->banned = 0;
$result = hiveplay_apply_balance_change($db, $request);
if ($result['message'] !== 'invalid ss_token' || $db->reads !== 2) { throw new RuntimeException('Active account failed ban gate'); }
$db->blocked = 1;
$result = hiveplay_apply_balance_change($db, $request);
if ($result['message'] !== 'account unavailable' || $db->reads !== 3) { throw new RuntimeException('Unbanned held wallet allowed a debit'); }
$db->banned = 1;
$request['currency_diff'] = 1;
$result = hiveplay_apply_balance_change($db, $request);
if ($result['message'] !== 'invalid ss_token' || $db->reads !== 3) { throw new RuntimeException('Settlement incorrectly entered debit gate'); }
echo "HivePlay ban/hold: 4 callback scenarios passed without wallet writes\n";
