<?php
declare(strict_types=1);

// Exercise the real resolvers and handlers without config.php or wallet writes.
function coin_seller_ensure_schema(mysqli $conn): void {}
function unique_id_history_ensure_schema(mysqli $conn): void {}
require_once __DIR__ . '/../public/coin_seller_helpers.php';

class ReceiverResult extends mysqli_result
{
    public function __construct(private array $rows) {}
    public function fetch_assoc(): array|null|false { return array_shift($this->rows); }
}

class ReceiverStatement extends mysqli_stmt
{
    private array $params = [];
    public function __construct(private string $sql, private array $users) {}
    public function bind_param(string $types, mixed &...$vars): bool
    {
        $this->params = $vars;
        return true;
    }
    public function execute(?array $params = null): bool { return true; }
    public function close(): true { return true; }
    public function get_result(): mysqli_result|false
    {
        $ref = (string) ($this->params[0] ?? '');
        $rows = [];
        if (str_contains($this->sql, 'unique_id_change_history') || str_contains($this->sql, 'coin_seller_transfers')) {
            return new ReceiverResult([]);
        }
        foreach ($this->users as $row) {
            $match = str_contains($this->sql, 'WHERE id = ?')
                ? (string) $row['id'] === $ref
                : $row['unique_user_id'] === $ref || (str_contains($this->sql, 'OR username = ?') && $row['username'] === $ref);
            if ($match) {
                $rows[] = $row;
            }
        }
        return new ReceiverResult($rows);
    }
}

class ReceiverDatabase extends mysqli
{
    public array $users;
    public function __construct()
    {
        $defaults = ['country' => 'Bangladesh', 'merchant' => 1, 'seller_type' => 'merchant', 'seller_status' => 'active'];
        $this->users = [
            ['id' => 60037053, 'unique_user_id' => '101', 'username' => 'Receiver'] + $defaults,
            ['id' => 80069130, 'unique_user_id' => 'seller-test', 'username' => 'Sender'] + $defaults,
        ];
    }
    public function prepare(string $query): mysqli_stmt|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT')) {
            throw new RuntimeException('Unexpected write in receiver test');
        }
        return new ReceiverStatement($query, $this->users);
    }
    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool
    {
        if ($query === "SHOW TABLES LIKE 'withdrawal_requests'") { return false; }
        throw new RuntimeException('Unexpected query in receiver test');
    }
}

// Extract handlers only: never run endpoint authentication or dispatch.
$source = file_get_contents(__DIR__ . '/../public/coin_seller_api.php');
foreach (['handle_check_receiver', 'handle_give_coins', 'handle_create_sub_seller', 'handle_user_history', 'handle_user_credits'] as $name) {
    $start = strpos($source, 'function ' . $name . '(');
    $tokens = token_get_all('<?php ' . substr($source, $start));
    $code = '';
    $depth = 0;
    $opened = false;
    foreach (array_slice($tokens, 1) as $token) {
        $code .= is_array($token) ? $token[1] : $token;
        if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) { $depth++; $opened = true; }
        if ($token === '}' && --$depth === 0 && $opened) { break; }
    }
    eval($code);
}

$db = new ReceiverDatabase();
$checks = 0;
function receiver_check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
function receiver_call(string $handler, mysqli $db, array $input): array
{
    ob_start();
    try { $handler($db, $input); return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR); }
    finally { ob_end_clean(); }
}

foreach (['101', '60037053', ' 101 ', 101, 101.0] as $ref) {
    receiver_check(coin_seller_resolve_receiver_id($db, ['user_id' => $ref]) === 60037053, 'Both IDs must resolve to the same account');
}
foreach (['user_id', 'target_id', 'receiver_id', 'seller_user_id', 'target_user_id', 'q', 'search', 'unique_user_id', 'unique_id', 'id'] as $key) {
    $input = [$key => '101'] + ['user_id' => '', 'seller_id' => '60037053', 'tab' => 'simple'];
    receiver_check(coin_seller_resolve_receiver_id($db, $input) === 60037053, 'Populated alias must survive blank user_id: ' . $key);
    $result = receiver_call('handle_check_receiver', $db, $input);
    receiver_check(($result['status'] ?? '') === 'success' && $result['receiver']['user_id'] === 60037053, 'Confirm must support alias ' . $key);
    receiver_check($result['send_mode'] === 'user', 'Self/Simple confirmation retains personal wallet');
    $result = receiver_call('handle_give_coins', $db, $input + ['amount' => 0]);
    receiver_check($result['message'] === 'seller_id, user_id and positive amount required', 'Zero-amount send must stop before any wallet write');
    foreach (['handle_user_history', 'handle_user_credits'] as $handler) {
        $result = receiver_call($handler, $db, $input);
        receiver_check($result['status'] === 'success' && ($result['user_id'] ?? $result['user']['id']) === 60037053, 'History lookup uses canonical ID');
    }
    $input['seller_id'] = 'seller-test';
    $input['seller_type'] = 'global';
    $result = receiver_call('handle_create_sub_seller', $db, $input);
    receiver_check($result['message'] === 'You cannot create this seller type.', 'Make Seller must resolve both creator and target before type gate');
}
foreach (['', ' ', 0, '0', [], true, '99999999', '60037053junk'] as $ref) {
    receiver_check(coin_seller_resolve_receiver_id($db, ['user_id' => $ref]) === 0, 'Reject missing, malformed and unknown IDs');
}
foreach ([null, '', ' ', 0, '0'] as $empty) {
    receiver_check(coin_seller_resolve_receiver_id($db, ['user_id' => $empty, 'unique_id' => '101']) === 60037053, 'Empty field cannot shadow unique ID');
}
receiver_check(coin_seller_resolve_receiver_id($db, ['user_id' => '99999999', 'unique_id' => '101']) === 0, 'Do not silently switch accounts after an unknown nonempty ID');
$db->users[0]['seller_status'] = 'suspended';
$result = receiver_call('handle_check_receiver', $db, ['seller_id' => 'seller-test', 'user_id' => '101']);
receiver_check($result['code'] === 'receiver_seller_suspended', 'Suspension restriction remains enforced');
echo "Seller receiver regression: {$checks} checks passed (no database or wallet writes).\n";
