<?php
declare(strict_types=1);

function coin_seller_ensure_schema(mysqli $conn): void {}
function friend_ensure_schema(mysqli $conn): void {}
function friend_are_friends(mysqli $conn, int $a, int $b): bool { return false; }
function chat_is_protected_system_peer(mysqli $conn, int $id): bool { return false; }
function user_level_primary_display(mysqli $conn, int $userId): int { return 1; }
require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/friend_helpers.php';
require_once __DIR__ . '/../public/chat_realtime_helper.php';

class SellerDmResult extends mysqli_result
{
    private array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function fetch_assoc(): array|null|false { return array_shift($this->rows); }
}

class SellerDmStatement extends mysqli_stmt
{
    private array $params = [];
    public function __construct(private SellerDmDatabase $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$vars): bool
    {
        $this->params = $vars;
        return true;
    }
    public function execute(?array $params = null): bool { return true; }
    public function close(): true { return true; }
    public function get_result(): mysqli_result|false
    {
        $id = (int) ($this->params[0] ?? 0);
        if (str_contains($this->sql, 'FROM users WHERE id')) {
            $row = $this->db->users[$id] ?? null;
            if ($row && str_contains($this->sql, 'wealth_level')) {
                $row = ['wealth_level' => (int) ($row['wealth_level'] ?? 0)];
            }
            return new SellerDmResult($row ? [$row] : []);
        }
        if (str_contains($this->sql, 'FROM chat_blocked_users')) {
            $a = (int) ($this->params[0] ?? 0);
            $b = (int) ($this->params[1] ?? 0);
            foreach ($this->db->blocks as [$u, $v]) {
                if (($u === $a && $v === $b) || ($u === $b && $v === $a)) {
                    return new SellerDmResult([['1' => 1]]);
                }
            }
            return new SellerDmResult([]);
        }
        if (str_contains($this->sql, 'FROM friendships')) {
            return new SellerDmResult([]);
        }
        if (str_contains($this->sql, 'FROM cp_relationships')) {
            return new SellerDmResult([]);
        }
        throw new RuntimeException('Unexpected SQL: ' . $this->sql);
    }
}

class SellerDmDatabase extends mysqli
{
    public array $users = [];
    public array $blocks = [];
    public function __construct() {}
    public function prepare(string $query): mysqli_stmt|false
    {
        return new SellerDmStatement($this, $query);
    }
}

$checks = 0;
function seller_dm_check(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $checks++;
    echo "PASS: $label\n";
}

$row = coin_seller_public_row([
    'id' => 42,
    'unique_user_id' => 'S42',
    'username' => 'seller42',
    'name' => 'Gold Seller',
    'country' => 'Pakistan',
    'merchant' => 1,
    'merchant_coins' => 2500000,
    'gold_coins' => 99,
    'seller_type' => 'super',
    'seller_status' => 'active',
    'seller_whatsapp' => '+923001234567',
    'profile_url' => 'uploads/s42.png',
]);
seller_dm_check($row['id'] === 42 && $row['user_id'] === 42, 'Public row uses numeric app user id');
seller_dm_check($row['coins_wallet_balance'] === 2500000, 'Directory balance is seller stock');
seller_dm_check($row['merchant_coins'] === 2500000 && $row['seller_coins'] === 2500000 && $row['stock'] === 2500000, 'Stock aliases match merchant_coins');
seller_dm_check(!array_key_exists('gold_coins', $row), 'Personal gold_coins is not sent as directory balance');
seller_dm_check($row['seller_type'] === 'super' && $row['seller_status'] === 'active', 'Seller type and status are present');
seller_dm_check($row['is_id_changed'] === 1, 'Custom unique id sets is_id_changed');

$db = new SellerDmDatabase();
$db->users = [
    10 => ['merchant' => 0, 'seller_status' => 'active', 'wealth_level' => 1],
    20 => ['merchant' => 0, 'seller_status' => 'active', 'wealth_level' => 1],
    30 => ['merchant' => 1, 'seller_status' => 'active', 'wealth_level' => 1],
    40 => ['merchant' => 1, 'seller_status' => 'suspended', 'wealth_level' => 1],
];

seller_dm_check(!coin_seller_dm_bypass($db, 10, 20), 'Normal users do not bypass DM gates');
seller_dm_check(coin_seller_dm_bypass($db, 10, 30), 'User to active seller bypasses DM gates');
seller_dm_check(coin_seller_dm_bypass($db, 30, 10), 'Seller to user bypasses DM gates');
seller_dm_check(!coin_seller_dm_bypass($db, 10, 40), 'Suspended seller does not bypass DM gates');
seller_dm_check(friend_can_send_dm($db, 10, 30), 'Non-friend can DM an active coin seller');
seller_dm_check(friend_can_send_dm($db, 30, 10), 'Active coin seller can reply to a non-friend');
seller_dm_check(!friend_can_send_dm($db, 10, 20), 'Normal non-friends still cannot DM');
seller_dm_check(!friend_can_send_dm($db, 10, 40), 'Suspended seller still needs friendship');

$db->blocks[] = [10, 30];
seller_dm_check(!friend_can_send_dm($db, 10, 30), 'Blocked user cannot DM a coin seller');
seller_dm_check(!friend_can_send_dm($db, 30, 10), 'Coin seller cannot DM a user who blocked them');

$level = chat_can_send_dm_by_level($db, 10, 30);
seller_dm_check(!empty($level['ok']) && !empty($level['exempt']), 'Seller DM skips sending/wealth level gate');
$levelNormal = chat_can_send_dm_by_level($db, 10, 20);
seller_dm_check(empty($levelNormal['ok']), 'Normal DM still requires sending level 5');

echo "Coin seller public/DM checks: {$checks} passed\n";
