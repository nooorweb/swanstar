<?php
/**
 * End-to-End Simulation Test for Swan Star Screenshot Scenarios
 * Tests exact request paths, payloads, and responses without touching production data.
 */

require_once __DIR__ . '/../public/crypto_wallet_validator_helper.php';
require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/../public/withdrawal_coin_seller_helper.php';

// Mock Result
class E2EMockResult {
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
}

// Mock Statement
class E2EMockStmt {
    private $query;
    private $params = [];
    private $db;
    public $insert_id = 0;
    public $affected_rows = 0;
    public $error = '';

    public function __construct($query, $db) {
        $this->query = $query;
        $this->db = $db;
    }
    public function bind_param($types, ...$args) {
        $this->params = $args;
        return true;
    }
    public function execute() {
        return $this->db->executeStmt($this->query, $this->params, $this);
    }
    public function get_result() {
        return $this->db->getResultFor($this->query, $this->params);
    }
    public function close() {
        return true;
    }
}

// Mock Database
class E2EMockDb extends mysqli {
    public $users = [];
    public $user_coins = [];
    public $saved_accounts = [];
    public $withdrawal_requests = [];
    public $banks = [];
    public $payment_methods = [];
    private $autoReqId = 9001;

    public function __construct() {}

    public function prepare($sql) {
        return new E2EMockStmt($sql, $this);
    }

    public function query($sql, $resultmode = MYSQLI_STORE_RESULT) {
        if (stripos($sql, 'SHOW COLUMNS') !== false) {
            return new E2EMockResult([
                ['Field' => 'id'], ['Field' => 'expires_at'], ['Field' => 'request_type'],
                ['Field' => 'payout_method_name'], ['Field' => 'payout_country'],
                ['Field' => 'status', 'Type' => 'varchar(20)'], ['Field' => 'is_active'],
                ['Field' => 'diamond_amount'], ['Field' => 'account_number']
            ]);
        }
        if (stripos($sql, 'SELECT created_at, expires_at') !== false) {
            return new E2EMockResult([
                ['created_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', time() + 86400), 'remaining_seconds' => 86400]
            ]);
        }
        return new E2EMockResult([]);
    }

    public function begin_transaction($flags = 0, $name = null) { return true; }
    public function commit($flags = 0, $name = null) { return true; }
    public function rollback($flags = 0, $name = null) { return true; }
    public function real_escape_string($str) { return addslashes((string)$str); }

    public function executeStmt($query, $params, $stmt) {
        if (stripos($query, 'INSERT INTO withdrawal_requests') !== false) {
            $reqId = $this->autoReqId++;
            $stmt->insert_id = $reqId;
            $this->withdrawal_requests[$reqId] = [
                'id' => $reqId,
                'user_id' => $params[0] ?? 0,
                'amount' => $params[3] ?? 0,
                'user_account' => $params[5] ?? '',
                'merchant_id' => $params[8] ?? 0,
            ];
            return true;
        }
        if (stripos($query, 'UPDATE user_coins SET diamond_coins = diamond_coins -') !== false) {
            $amt = $params[0] ?? 0;
            $uid = $params[1] ?? 0;
            if (isset($this->user_coins[$uid])) {
                $this->user_coins[$uid]['diamond_coins'] -= $amt;
            }
            $stmt->affected_rows = 1;
            return true;
        }
        return true;
    }

    public function getResultFor($query, $params) {
        // Resolve user by unique_user_id OR username
        if (stripos($query, 'SELECT id FROM users WHERE unique_user_id = ? OR username = ?') !== false) {
            $val = $params[0] ?? '';
            foreach ($this->users as $u) {
                if (strcasecmp($u['unique_user_id'], $val) === 0 || strcasecmp($u['username'], $val) === 0) {
                    return new E2EMockResult([['id' => $u['id']]]);
                }
            }
            return new E2EMockResult([]);
        }

        // Fetch user record
        if (stripos($query, 'FROM users WHERE id = ?') !== false) {
            $uid = $params[0] ?? 0;
            $u = $this->users[$uid] ?? null;
            return new E2EMockResult($u ? [$u] : []);
        }

        // Lock user balance
        if (stripos($query, 'SELECT diamond_coins FROM user_coins WHERE user_id = ?') !== false) {
            $uid = $params[0] ?? 0;
            $c = $this->user_coins[$uid] ?? ['diamond_coins' => 0];
            return new E2EMockResult([$c]);
        }

        // Saved account by ID and user_id
        if (stripos($query, 'FROM user_withdrawal_accounts WHERE id = ? AND user_id = ?') !== false) {
            $aid = $params[0] ?? 0;
            $uid = $params[1] ?? 0;
            $r = $this->saved_accounts[$aid] ?? null;
            if ($r && $r['user_id'] == $uid) {
                return new E2EMockResult([$r]);
            }
            return new E2EMockResult([]);
        }

        // Saved account by bank_id / row id
        if (stripos($query, 'WHERE user_id = ? AND (id = ? OR bank_id = ?)') !== false) {
            $uid = $params[0] ?? 0;
            $bid = $params[1] ?? 0;
            $matches = [];
            foreach ($this->saved_accounts as $r) {
                if ($r['user_id'] == $uid && ($r['id'] == $bid || ($r['bank_id'] !== null && $r['bank_id'] == $bid))) {
                    $matches[] = $r;
                }
            }
            return new E2EMockResult($matches);
        }

        // Saved account by user_account
        if (stripos($query, 'WHERE user_id = ? AND (user_account = ? OR wallet_address = ?)') !== false) {
            $uid = $params[0] ?? 0;
            $acc = $params[1] ?? '';
            $matches = [];
            foreach ($this->saved_accounts as $r) {
                if ($r['user_id'] == $uid && ($r['user_account'] === $acc || ($r['wallet_address'] ?? '') === $acc)) {
                    $matches[] = $r;
                }
            }
            return new E2EMockResult($matches);
        }

        // Saved account by payment_method_name
        if (stripos($query, 'LOWER(REPLACE(payment_method_name') !== false) {
            $uid = $params[0] ?? 0;
            $norm = $params[1] ?? '';
            $matches = [];
            foreach ($this->saved_accounts as $r) {
                if ($r['user_id'] == $uid && strtolower(str_replace(' ', '', $r['payment_method_name'])) === $norm) {
                    $matches[] = $r;
                }
            }
            return new E2EMockResult($matches);
        }

        // Catalog banks lookup
        if (stripos($query, 'FROM banks WHERE id = ?') !== false) {
            $bid = $params[0] ?? 0;
            $b = $this->banks[$bid] ?? null;
            return new E2EMockResult($b ? [$b] : []);
        }
        if (stripos($query, 'FROM banks WHERE LOWER(REPLACE(name') !== false) {
            $norm = $params[0] ?? '';
            foreach ($this->banks as $b) {
                if (strtolower(str_replace(' ', '', $b['name'])) === $norm) {
                    return new E2EMockResult([$b]);
                }
            }
            return new E2EMockResult([]);
        }

        // Catalog payment_methods lookup
        if (stripos($query, 'FROM payment_methods WHERE id = ?') !== false) {
            $pid = $params[0] ?? 0;
            $p = $this->payment_methods[$pid] ?? null;
            return new E2EMockResult($p ? [$p] : []);
        }

        return new E2EMockResult([]);
    }
}

// SETUP ISOLATED TEST DATA
$db = new E2EMockDb();

// 1. Regular User (Sender)
$db->users[101] = [
    'id' => 101,
    'unique_user_id' => '10101',
    'username' => 'test_user',
    'name' => 'Test User',
    'country' => 'Pakistan',
    'merchant' => 0,
    'seller_status' => 'inactive',
    'seller_type' => 'normal',
];
$db->user_coins[101] = [
    'user_id' => 101,
    'diamond_coins' => 10000000.0,
];

// 2. Super Coins Seller "FLEX"
$db->users[202] = [
    'id' => 202,
    'unique_user_id' => 'FLEX',
    'username' => 'FLEX',
    'name' => 'FLEX 亗',
    'country' => 'Pakistan',
    'merchant' => 1,
    'seller_status' => 'active',
    'seller_type' => 'super',
];

// 3. Catalog Bank: Jazz Cash
$db->banks[1] = [
    'id' => 1,
    'name' => 'Jazz Cash',
    'country' => 'Pakistan',
    'logo' => 'https://swanstarvoice.online/uploads/banks/jazzcash.png',
];

// 4. Saved Payout Account (Jazz Cash)
$db->saved_accounts[501] = [
    'id' => 501,
    'user_id' => 101,
    'bank_id' => 1,
    'payment_method_id' => null,
    'payment_method_name' => 'Jazz Cash',
    'user_account' => '05552214',
    'account_holder_name' => 'hmza',
    'country' => 'Pakistan',
    'network' => null,
    'currency' => 'PKR',
    'wallet_address' => null,
];

echo "====================================================================\n";
echo " BIG STAR WITHDRAWAL E2E VERIFICATION TEST SUITE\n";
echo "====================================================================\n\n";

$pass = 0;
$fail = 0;

// TEST 1: SCREENSHOT 2 EXACT SCENARIO (JazzCash 800,000 diamonds, bank_id=501)
echo "--- TEST 1: Screenshot 2 Flow (800,000 Diamonds to FLEX via Jazz Cash) ---\n";
$payload1 = [
    'user_id' => 101,
    'merchant_id' => 'FLEX',
    'seller_id' => 'FLEX',
    'amount' => '800,000',
    'bank_id' => 501, // Sent as saved row ID
    'user_account' => '05552214',
    'account_holder_name' => 'hmza',
    'payment_method_name' => 'Jazz Cash',
];

// Resolve merchant_id using coin_seller_resolve_user_id
$resolvedSellerId = coin_seller_resolve_user_id($db, $payload1['merchant_id']);
$amount1 = floatval(str_replace(',', '', (string)$payload1['amount']));

$res1 = withdrawal_cs_create_pending($db, array_merge($payload1, [
    'user_id' => 101,
    'merchant_id' => $resolvedSellerId,
    'seller_id' => $resolvedSellerId,
    'amount' => $amount1,
]));

if ($res1['ok'] === true && $res1['data']['amount'] === 800000.0 && $res1['data']['merchant_id'] === 202) {
    echo "✅ PASS: Screenshot 2 request succeeded! Request ID: {$res1['data']['request_id']}, Bill: {$res1['data']['bill_number']}\n";
    echo "         Balance after: {$db->user_coins[101]['diamond_coins']} diamonds (deducted 800,000)\n";
    $pass++;
} else {
    echo "❌ FAIL: Screenshot 2 request failed: " . json_encode($res1) . "\n";
    $fail++;
}

// TEST 2: SCREENSHOT 1 EXACT SCENARIO (jaz cash 2,000,000 diamonds to FLEX)
echo "\n--- TEST 2: Screenshot 1 Flow (2,000,000 Diamonds to FLEX via jaz cash) ---\n";
$db->saved_accounts[502] = [
    'id' => 502,
    'user_id' => 101,
    'bank_id' => 1,
    'payment_method_id' => null,
    'payment_method_name' => 'jaz cash',
    'user_account' => '03124223632',
    'account_holder_name' => 'Mr Lucky',
    'country' => 'Pakistan',
    'network' => null,
    'currency' => 'PKR',
    'wallet_address' => null,
];

$payload2 = [
    'user_id' => 101,
    'merchant_id' => 'FLEX',
    'seller_id' => 'FLEX',
    'amount' => '2,000,000',
    'bank_id' => 502,
    'user_account' => '03124223632',
    'account_holder_name' => 'Mr Lucky',
    'payment_method_name' => 'jaz cash',
];

$resolvedSellerId2 = coin_seller_resolve_user_id($db, $payload2['merchant_id']);
$amount2 = floatval(str_replace(',', '', (string)$payload2['amount']));

$res2 = withdrawal_cs_create_pending($db, array_merge($payload2, [
    'user_id' => 101,
    'merchant_id' => $resolvedSellerId2,
    'seller_id' => $resolvedSellerId2,
    'amount' => $amount2,
]));

if ($res2['ok'] === true && $res2['data']['amount'] === 2000000.0 && $res2['data']['merchant_id'] === 202) {
    echo "✅ PASS: Screenshot 1 request succeeded! Request ID: {$res2['data']['request_id']}, Bill: {$res2['data']['bill_number']}\n";
    echo "         Balance after: {$db->user_coins[101]['diamond_coins']} diamonds (deducted 2,000,000)\n";
    $pass++;
} else {
    echo "❌ FAIL: Screenshot 1 request failed: " . json_encode($res2) . "\n";
    $fail++;
}

// TEST 3: SAFETY CHECK - Unresolvable Account MUST FAIL (No unsafe silent fallback to another account)
echo "\n--- TEST 3: Negative Test - Unresolvable Account ID 999 Must Reject Safely ---\n";
$payload3 = [
    'user_id' => 101,
    'merchant_id' => 202,
    'seller_id' => 202,
    'amount' => 500000,
    'bank_id' => 999, // Does not exist
    'user_account' => '', // Empty
    'account_holder_name' => '',
    'payment_method_name' => '',
];
$res3 = withdrawal_cs_create_pending($db, $payload3);
if ($res3['ok'] === false && ($res3['code'] === 'saved_account_required' || $res3['code'] === 'payout_details_required')) {
    echo "✅ PASS: Correctly rejected with code '{$res3['code']}' ({$res3['message']})\n";
    $pass++;
} else {
    echo "❌ FAIL: Unsafe behavior! Expected rejection but got: " . json_encode($res3) . "\n";
    $fail++;
}

// TEST 4: SAFETY CHECK - Inactive or Non-Existent Seller MUST FAIL
echo "\n--- TEST 4: Negative Test - Unknown Seller Must Reject Safely ---\n";
$unresolved = coin_seller_resolve_user_id($db, 'UNKNOWN_SELLER_XYZ');
if ($unresolved === 0) {
    echo "✅ PASS: Unknown seller correctly resolved to 0\n";
    $pass++;
} else {
    echo "❌ FAIL: Unknown seller resolved to: $unresolved\n";
    $fail++;
}

// TEST 5: SAFETY CHECK - Malformed Amount Strings
echo "\n--- TEST 5: Malformed Amount Validation ---\n";
$testCases = [
    'abc' => 0.0,
    '-1000' => -1000.0,
    '0' => 0.0,
];
$allMalformedRejected = true;
foreach ($testCases as $raw => $expectedVal) {
    $parsed = floatval(str_replace(',', '', (string)$raw));
    $check = withdrawal_cs_create_pending($db, [
        'user_id' => 101,
        'merchant_id' => 202,
        'amount' => $parsed,
        'bank_id' => 501,
    ]);
    if ($check['ok'] !== false) {
        $allMalformedRejected = false;
        echo "❌ FAIL: Malformed amount '$raw' was not rejected!\n";
    }
}
if ($allMalformedRejected) {
    echo "✅ PASS: All malformed amounts correctly rejected\n";
    $pass++;
} else {
    $fail++;
}

echo "\n====================================================================\n";
echo " RESULTS: $pass Passed, $fail Failed\n";
if ($fail === 0) {
    echo " 🌟 ALL END-TO-END SIMULATIONS PASSED COMPLETELY!\n";
}
echo "====================================================================\n";
exit($fail === 0 ? 0 : 1);
