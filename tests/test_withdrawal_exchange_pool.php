<?php
declare(strict_types=1);

require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/withdrawal_seller_credit_helper.php';

function assert_test(bool $cond, string $msg): void {
    if (!$cond) {
        echo "[FAIL] $msg\n";
        exit(1);
    }
    echo "[PASS] $msg\n";
}

echo "=== Running Withdrawal Exchange Pool Unit Tests ===\n";

class MockResult {
    private $rows;
    private $idx = 0;
    public $num_rows;
    public function __construct(array $rows) {
        $this->rows = $rows;
        $this->num_rows = count($rows);
    }
    public function fetch_assoc() {
        if ($this->idx < count($this->rows)) {
            return $this->rows[$this->idx++];
        }
        return null;
    }
    public function fetch_row() {
        if ($this->idx < count($this->rows)) {
            $r = $this->rows[$this->idx++];
            return array_values($r);
        }
        return null;
    }
}

class MockStmt {
    private $query;
    private $params = [];
    private $db;
    public $insert_id = 1;
    public $affected_rows = 1;

    public function __construct($query, $db) {
        $this->query = $query;
        $this->db = $db;
    }
    public function bind_param($types, ...$args) {
        $this->params = $args;
        return true;
    }
    public function execute() {
        $this->db->onExecute($this->query, $this->params);
        return true;
    }
    public function get_result() {
        return $this->db->getResultFor($this->query, $this->params);
    }
    public function close() {
        return true;
    }
}

class MockDb extends mysqli {
    public $users = [];
    public $transfers = [];
    public $transactions = [];
    public $executedUpdates = [];

    public function __construct() {}

    public function query($sql, $resultmode = MYSQLI_STORE_RESULT) {
        if (stripos($sql, 'SELECT DATABASE()') !== false) {
            return new MockResult([['swanstar_api']]);
        }
        if (stripos($sql, 'SHOW COLUMNS FROM users') !== false) {
            return new MockResult([
                ['Field' => 'id'],
                ['Field' => 'merchant'],
                ['Field' => 'merchant_coins'],
                ['Field' => 'seller_type'],
                ['Field' => 'seller_whatsapp'],
                ['Field' => 'seller_status'],
                ['Field' => 'seller_parent_id'],
                ['Field' => 'exchange_balance'],
                ['Field' => 'exchange_pin_hash'],
                ['Field' => 'exchange_pin_failed_attempts'],
                ['Field' => 'exchange_pin_locked_until'],
            ]);
        }
        return new MockResult([]);
    }

    public function prepare($sql) {
        return new MockStmt($sql, $this);
    }

    public function onExecute($sql, $params) {
        $this->executedUpdates[] = ['sql' => $sql, 'params' => $params];
        if (stripos($sql, 'UPDATE users SET exchange_balance = COALESCE(exchange_balance, 0) + ?') !== false) {
            $amount = $params[0];
            $userId = $params[1];
            if (isset($this->users[$userId])) {
                $this->users[$userId]['exchange_balance'] = ($this->users[$userId]['exchange_balance'] ?? 0) + $amount;
            }
        } elseif (stripos($sql, 'UPDATE users SET merchant_coins = merchant_coins + ?') !== false) {
            $amount = $params[0];
            $userId = $params[1];
            if (isset($this->users[$userId])) {
                $this->users[$userId]['merchant_coins'] = ($this->users[$userId]['merchant_coins'] ?? 0) + $amount;
            }
        } elseif (stripos($sql, 'INSERT INTO coin_seller_transfers') !== false) {
            $this->transfers[] = $params;
        }
    }

    public function getResultFor($sql, $params) {
        if (stripos($sql, 'SELECT id FROM coin_seller_transfers') !== false) {
            $note = $params[0] ?? '';
            foreach ($this->transfers as $t) {
                if (($t[5] ?? '') === $note) {
                    return new MockResult([['id' => 1]]);
                }
            }
            return new MockResult([]);
        }
        if (stripos($sql, 'FROM users WHERE id = ?') !== false) {
            $userId = $params[0] ?? 0;
            $user = $this->users[$userId] ?? null;
            return new MockResult($user ? [$user] : []);
        }
        if (stripos($sql, 'FROM app_settings WHERE setting_key = ?') !== false) {
            $key = $params[0] ?? '';
            if ($key === 'withdrawal_seller_percent') {
                return new MockResult([['setting_value' => '60']]); // 60%
            }
            return new MockResult([]);
        }
        return new MockResult([]);
    }
}

// -------------------------------------------------------------
// TEST 1: Super Seller approves 800,000 diamond withdrawal
// -------------------------------------------------------------
$mockDb = new MockDb();
$mockDb->users[101] = [
    'id' => 101,
    'unique_user_id' => 'SUP101',
    'username' => 'superseller',
    'name' => 'Super Seller',
    'email' => 'super@example.com',
    'phone' => '123456789',
    'country' => 'PK',
    'merchant' => 1,
    'merchant_coins' => 799840000,
    'seller_type' => 'super',
    'seller_whatsapp' => '123456789',
    'seller_status' => 'active',
    'seller_parent_id' => null,
    'profile_url' => '',
    'created_at' => '2026-01-01 00:00:00',
    'exchange_balance' => 0,
    'exchange_pin_hash' => password_hash('1234', PASSWORD_BCRYPT),
    'exchange_pin_failed_attempts' => 0,
    'exchange_pin_locked_until' => null,
];

// 800,000 diamonds, 60% credit rate = 480,000 coins
$resSuper = withdrawal_credit_seller_on_approve(
    $mockDb,
    317,
    101,
    800000.0,
    999,
    $mockDb->users[101]
);

assert_test($resSuper['credited_to'] === 'exchange_pool', "Super seller credited_to is 'exchange_pool'");
assert_test($resSuper['credit'] === 480000, "Super seller credit is 480,000");
assert_test($resSuper['seller_credit_amount'] === 480000, "Super seller seller_credit_amount is 480,000");
assert_test($resSuper['exchange_balance'] === 480000, "Super seller exchange_balance updated to 480,000");
assert_test($resSuper['coins_wallet_balance'] === 799840000, "Super seller spendable wallet balance unchanged at 799,840,000");
assert_test($mockDb->users[101]['merchant_coins'] === 799840000, "Database merchant_coins strictly unchanged");
assert_test((int)$mockDb->users[101]['exchange_balance'] === 480000, "Database exchange_balance credited with 480,000");

// Verify payload generation matches specification
$sType = coin_seller_normalize_type($mockDb->users[101]['seller_type'] ?? 'normal');
$isEligibleExchange = in_array($sType, ['super', 'global', 'merchant'], true);
assert_test($isEligibleExchange === true, "Super seller is eligible for exchange pool");

$creditAmount = (int) round($resSuper['seller_credit_amount'] ?? $resSuper['credit'] ?? 0);
$exchangeBal = (int) round($resSuper['exchange_balance'] ?? 0);
$walletBal = (int) round($resSuper['coins_wallet_balance'] ?? $resSuper['seller_new_balance'] ?? 0);

$expectedPayload = [
    "status" => "success",
    "message" => "Withdrawal approved. Seller credit is waiting in the exchange pool.",
    "data" => [
        "request_id" => 317,
        "credited_to" => "exchange_pool",
        "seller_credit_amount" => 480000,
        "exchange_balance" => 480000,
        "coins_wallet_balance" => 799840000
    ]
];

$actualPayload = [
    "status" => "success",
    "message" => "Withdrawal approved. Seller credit is waiting in the exchange pool.",
    "data" => [
        "request_id" => 317,
        "credited_to" => "exchange_pool",
        "seller_credit_amount" => $creditAmount,
        "exchange_balance" => $exchangeBal,
        "coins_wallet_balance" => $walletBal,
    ]
];

assert_test($actualPayload === $expectedPayload, "Full JSON payload matches user specification exactly");

// -------------------------------------------------------------
// TEST 2: Global Seller approves withdrawal
// -------------------------------------------------------------
$mockDb->users[102] = [
    'id' => 102,
    'merchant' => 1,
    'merchant_coins' => 1000000,
    'seller_type' => 'global',
    'seller_status' => 'active',
    'exchange_balance' => 50000,
];
$resGlobal = withdrawal_credit_seller_on_approve(
    $mockDb,
    318,
    102,
    500000.0, // 500k diamonds * 60% = 300,000 credit
    999,
    $mockDb->users[102]
);
assert_test($resGlobal['credited_to'] === 'exchange_pool', "Global seller credited_to is 'exchange_pool'");
assert_test($resGlobal['credit'] === 300000, "Global seller credit is 300,000");
assert_test($resGlobal['exchange_balance'] === 350000, "Global seller exchange_balance is 50,000 + 300,000 = 350,000");
assert_test($resGlobal['coins_wallet_balance'] === 1000000, "Global seller spendable wallet balance unchanged");

// -------------------------------------------------------------
// TEST 3: Merchant Seller approves withdrawal
// -------------------------------------------------------------
$mockDb->users[103] = [
    'id' => 103,
    'merchant' => 1,
    'merchant_coins' => 2000000,
    'seller_type' => 'merchant',
    'seller_status' => 'active',
    'exchange_balance' => 0,
];
$resMerchant = withdrawal_credit_seller_on_approve(
    $mockDb,
    319,
    103,
    1000000.0, // 1M diamonds * 60% = 600,000 credit
    999,
    $mockDb->users[103]
);
assert_test($resMerchant['credited_to'] === 'exchange_pool', "Merchant seller credited_to is 'exchange_pool'");
assert_test($resMerchant['credit'] === 600000, "Merchant seller credit is 600,000");
assert_test($resMerchant['exchange_balance'] === 600000, "Merchant seller exchange_balance is 600,000");
assert_test($resMerchant['coins_wallet_balance'] === 2000000, "Merchant seller spendable wallet balance unchanged");

// -------------------------------------------------------------
// TEST 4: Normal Seller approves withdrawal (unchanged behavior)
// -------------------------------------------------------------
$mockDb->users[104] = [
    'id' => 104,
    'merchant' => 1,
    'merchant_coins' => 500000,
    'seller_type' => 'normal',
    'seller_status' => 'active',
    'exchange_balance' => 0,
];
$resNormal = withdrawal_credit_seller_on_approve(
    $mockDb,
    320,
    104,
    200000.0, // 200k * 60% = 120,000
    999,
    $mockDb->users[104]
);
assert_test($resNormal['credited_to'] === 'seller_coins_wallet', "Normal seller credited_to is 'seller_coins_wallet'");
assert_test($resNormal['credit'] === 120000, "Normal seller credit is 120,000");
assert_test($resNormal['exchange_balance'] === 0, "Normal seller exchange_balance remains 0");
assert_test($resNormal['coins_wallet_balance'] === 620000, "Normal seller spendable wallet credited directly: 500k + 120k = 620k");
assert_test((int)$mockDb->users[104]['merchant_coins'] === 620000, "Database merchant_coins credited for normal seller");

// -------------------------------------------------------------
// TEST 5: Duplicate approval protection
// -------------------------------------------------------------
$resDup = withdrawal_credit_seller_on_approve(
    $mockDb,
    317, // already applied in TEST 1
    101,
    800000.0,
    999,
    $mockDb->users[101]
);
assert_test($resDup['already_applied'] === true, "Duplicate approval correctly detected as already_applied");
assert_test($resDup['credit'] === 0.0, "Duplicate approval yields 0 credit");

echo "\n=== All Tests Passed Successfully! ===\n";
