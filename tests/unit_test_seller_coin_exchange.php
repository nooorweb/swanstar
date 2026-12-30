<?php
declare(strict_types=1);

require_once __DIR__ . '/../public/coin_seller_helpers.php';

function assert_test(bool $cond, string $msg): void {
    if (!$cond) {
        echo "[FAIL] $msg\n";
        exit(1);
    }
    echo "[PASS] $msg\n";
}

echo "=== Running Seller Coin Exchange Unit Tests ===\n";

// 1. Test fee calculations (175k per 800k = 218,750 per 1M / 21.875%)
$calc0 = coin_seller_calc_exchange_fee(800000);
assert_test($calc0['gross'] === 800000, "800k gross is 800000");
assert_test($calc0['company_fee'] === 175000, "800k fee is 175000");
assert_test($calc0['credited'] === 625000, "800k credited is 625000");

$calc1 = coin_seller_calc_exchange_fee(1000000);
assert_test($calc1['gross'] === 1000000, "1M gross is 1000000");
assert_test($calc1['company_fee'] === 218750, "1M fee is 218750");
assert_test($calc1['credited'] === 781250, "1M credited is 781250");
assert_test($calc1['fee_per_million'] === 218750, "fee_per_million is 218750");
assert_test($calc1['fee_per_800k'] === 218750, "fee_per_800k matches fee per 1M base unit");
assert_test($calc1['exchange_unit'] === 1000000, "exchange_unit is 1000000");
assert_test($calc1['exchange_base_unit'] === 1000000, "exchange_base_unit is 1000000");

$calc2 = coin_seller_calc_exchange_fee(2500000);
assert_test($calc2['gross'] === 2500000, "2.5M gross is 2500000");
assert_test($calc2['company_fee'] === 546875, "2.5M fee is 546875");
assert_test($calc2['credited'] === 1953125, "2.5M credited is 1953125");

$expectedFee3 = (int) floor(1234567 * 175000 / 800000);
$calc3 = coin_seller_calc_exchange_fee(1234567);
assert_test($calc3['company_fee'] === $expectedFee3, "Arbitrary whole coin fee floor check matches ($expectedFee3)");
assert_test($calc3['credited'] === (1234567 - $expectedFee3), "Arbitrary credited matches");

// 1b. Test dynamic admin fee override
class DynamicFeeMockStmt {
    private $sql;
    public function __construct($sql) { $this->sql = $sql; }
    public function bind_param($types, ...$args) { return true; }
    public function execute() { return true; }
    public function get_result() {
        return new class {
            public function fetch_assoc() {
                return ['setting_value' => '80000']; // 80k per 800k = 10%
            }
        };
    }
    public function close() { return true; }
}

class DynamicFeeMockDb extends mysqli {
    public function __construct() {}
    public function prepare($sql) {
        return new DynamicFeeMockStmt($sql);
    }
}

$dynDb = new DynamicFeeMockDb();
$calcDyn = coin_seller_calc_exchange_fee(1000000, $dynDb);
assert_test($calcDyn['fee_per_800k'] === 100000, "Dynamic fee_per_800k matches fee per 1M base unit");
assert_test($calcDyn['fee_per_million'] === 100000, "Dynamic fee per 1M is 100000 (10%)");
assert_test($calcDyn['company_fee'] === 100000, "Dynamic 1M fee is 100000");
assert_test($calcDyn['credited'] === 900000, "Dynamic 1M credited is 900000");

// 2. Test eligibility check
assert_test(coin_seller_is_exchange_eligible(['merchant' => 1, 'seller_type' => 'super']) === true, "Super seller is eligible");
assert_test(coin_seller_is_exchange_eligible(['merchant' => 1, 'seller_type' => 'global']) === true, "Global seller is eligible");
assert_test(coin_seller_is_exchange_eligible(['merchant' => 1, 'seller_type' => 'merchant']) === true, "Merchant seller is eligible");
assert_test(coin_seller_is_exchange_eligible(['merchant' => 1, 'seller_type' => 'normal']) === false, "Normal seller is NOT eligible");
assert_test(coin_seller_is_exchange_eligible(['merchant' => 0, 'seller_type' => 'super']) === false, "Non-merchant is NOT eligible");

// 3. Test PIN validation
$validPins = ['1234', '0000', '9999'];
$invalidPins = ['123', '12345', 'abcd', '12a4', '', ' 1234 '];
foreach ($validPins as $vp) {
    assert_test(preg_match('/^\d{4}$/', $vp) === 1, "PIN $vp is valid 4-digit");
}
foreach ($invalidPins as $ip) {
    assert_test(preg_match('/^\d{4}$/', $ip) === 0, "PIN '$ip' is rejected");
}

// 4. Test PIN hashing and verification
$hash = password_hash('1234', PASSWORD_BCRYPT);
assert_test(password_verify('1234', $hash) === true, "Correct PIN verified against hash");
assert_test(password_verify('5678', $hash) === false, "Incorrect PIN rejected");

// 5. Test wallet fields format
$walletData = coin_seller_wallet_fields([
    'seller_type' => 'super',
    'merchant_coins' => 500000,
    'exchange_balance' => 2500000,
    'exchange_pin_hash' => $hash,
]);
assert_test($walletData['exchange_balance'] === 2500000, "exchange_balance present in wallet fields");
assert_test($walletData['exchange_pin_set'] === true, "exchange_pin_set true when hash exists");
assert_test($walletData['pin_set'] === true, "pin_set alias true");

$walletDataNoPin = coin_seller_wallet_fields([
    'seller_type' => 'super',
    'merchant_coins' => 500000,
    'exchange_balance' => 0,
    'exchange_pin_hash' => null,
]);
assert_test($walletDataNoPin['exchange_pin_set'] === false, "exchange_pin_set false when hash is null");

echo "=== All Unit Tests Passed Successfully ===\n";

