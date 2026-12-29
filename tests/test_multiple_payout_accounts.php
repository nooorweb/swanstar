<?php
/**
 * Test Suite: Multiple Payout Accounts Side-by-Side (JazzCash, Easypaisa, USDT, etc.)
 *
 * Verifies:
 * 1. add_bank creates separate rows for different payment methods.
 * 2. Updating USDT (TRC20 -> BEP20) updates USDT row only, does not overwrite other methods.
 * 3. Updating with saved_account_id updates that specific row only.
 * 4. Return payload sets data.id and data.bank_id to the user payout row ID (not catalog ID).
 * 5. get_banks returns all saved accounts side-by-side with logos and complete fields.
 * 6. delete_bank deletes only the targeted row.
 * 7. Withdrawal requests strictly honor submitted account fields.
 */

require_once __DIR__ . '/../public/crypto_wallet_validator_helper.php';
require_once __DIR__ . '/../public/withdrawal_coin_seller_helper.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function it(string $description, callable $fn) {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    try {
        $result = $fn();
        if ($result === true) {
            $passedTests++;
            echo "✅ PASS: $description\n";
        } else {
            $failedTests++;
            echo "❌ FAIL: $description\n";
        }
    } catch (Throwable $e) {
        $failedTests++;
        echo "❌ ERROR: $description (" . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . ")\n";
    }
}

echo "========================================================\n";
echo " Swan Star - Multiple Payout Accounts Test Suite\n";
echo "========================================================\n\n";

// --- MOCK DATABASE ENVIRONMENT ---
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
}

class MockStmt {
    private $query;
    private $params = [];
    private $mockDb;
    public $insert_id = 0;
    public $affected_rows = 0;
    public $error = '';

    public function __construct($query, $mockDb) {
        $this->query = $query;
        $this->mockDb = $mockDb;
    }
    public function bind_param($types, ...$args) {
        $this->params = $args;
        return true;
    }
    public function execute() {
        return $this->mockDb->executeStmt($this->query, $this->params, $this);
    }
    public function get_result() {
        return $this->mockDb->getResultFor($this->query, $this->params);
    }
    public function close() {
        return true;
    }
}

class MockDb extends mysqli {
    public $storage = [];
    private $autoInc = 500;
    public $queries = [];

    public function __construct() {
        // Do not call parent::__construct to avoid real connection attempt
    }

    public function query($sql, $resultmode = MYSQLI_STORE_RESULT) {
        $this->queries[] = $sql;
        if (stripos($sql, 'SHOW COLUMNS') !== false) {
            return new MockResult([
                ['Field' => 'id'], ['Field' => 'user_id'], ['Field' => 'bank_id'],
                ['Field' => 'payment_method_id'], ['Field' => 'payment_method_name'],
                ['Field' => 'user_account'], ['Field' => 'account_holder_name'],
                ['Field' => 'country'], ['Field' => 'network'], ['Field' => 'currency'],
                ['Field' => 'wallet_address'], ['Field' => 'is_active']
            ]);
        }
        if (stripos($sql, 'SELECT * FROM payment_methods WHERE is_active = 1') !== false) {
            return new MockResult([
                ['id' => 3, 'name' => 'JazzCash', 'image_path' => 'uploads/payment_methods/jazzcash.png', 'is_active' => 1, 'type' => 'fiat'],
                ['id' => 4, 'name' => 'Easypaisa', 'image_path' => 'uploads/payment_methods/easypaisa.png', 'is_active' => 1, 'type' => 'fiat'],
                ['id' => 12, 'name' => 'USDT', 'image_path' => 'uploads/payment_methods/usdt.png', 'is_active' => 1, 'type' => 'crypto', 'min_amount_usd' => 100.0, 'fee_percent' => 3.0]
            ]);
        }
        if (stripos($sql, 'SELECT id, name, logo, country FROM banks') !== false) {
            return new MockResult([]);
        }
        return new MockResult([]);
    }

    public function prepare($sql) {
        return new MockStmt($sql, $this);
    }

    public function real_escape_string($str) {
        return addslashes($str);
    }

    public function executeStmt($query, $params, $stmt) {
        $this->queries[] = ['query' => $query, 'params' => $params];

        // INSERT into user_withdrawal_accounts
        if (stripos($query, 'INSERT INTO user_withdrawal_accounts') !== false) {
            $this->autoInc++;
            $stmt->insert_id = $this->autoInc;
            $stmt->affected_rows = 1;

            // Map params: userId, bankId, pmId, methodName, userAccount, holder, country, network, currency, walletAddress
            $newRow = [
                'id' => $this->autoInc,
                'user_id' => $params[0],
                'bank_id' => $params[1],
                'payment_method_id' => $params[2],
                'payment_method_name' => $params[3],
                'user_account' => $params[4],
                'account_holder_name' => $params[5],
                'country' => $params[6],
                'network' => $params[7] ?? '',
                'currency' => $params[8] ?? 'USDT',
                'wallet_address' => $params[9] ?? $params[4],
            ];
            $this->storage[$this->autoInc] = $newRow;
            return true;
        }

        // UPDATE user_withdrawal_accounts
        if (stripos($query, 'UPDATE user_withdrawal_accounts') !== false) {
            // WHERE id = ? AND user_id = ?
            $pCopy = $params;
            $userId = array_pop($pCopy);
            $rowId = array_pop($pCopy);
            if (isset($this->storage[$rowId]) && $this->storage[$rowId]['user_id'] == $userId) {
                $this->storage[$rowId]['bank_id'] = $params[0];
                $this->storage[$rowId]['payment_method_id'] = $params[1];
                $this->storage[$rowId]['payment_method_name'] = $params[2];
                $this->storage[$rowId]['user_account'] = $params[3];
                $this->storage[$rowId]['account_holder_name'] = $params[4];
                $this->storage[$rowId]['country'] = $params[5];
                $this->storage[$rowId]['network'] = $params[6];
                $this->storage[$rowId]['currency'] = $params[7];
                $this->storage[$rowId]['wallet_address'] = $params[8];
                $stmt->affected_rows = 1;
                return true;
            }
            $stmt->affected_rows = 0;
            return true;
        }

        // DELETE FROM user_withdrawal_accounts
        if (stripos($query, 'DELETE FROM user_withdrawal_accounts') !== false) {
            // WHERE id = ? AND user_id = ?
            $accId = $params[0];
            $userId = $params[1];
            if (isset($this->storage[$accId]) && $this->storage[$accId]['user_id'] == $userId) {
                unset($this->storage[$accId]);
                $stmt->affected_rows = 1;
                return true;
            }
            $stmt->affected_rows = 0;
            return true;
        }

        return true;
    }

    public function getResultFor($query, $params) {
        // SELECT id FROM user_withdrawal_accounts WHERE id = ? AND user_id = ?
        if (stripos($query, 'SELECT id FROM user_withdrawal_accounts WHERE id = ? AND user_id = ?') !== false) {
            $id = $params[0];
            $userId = $params[1];
            if (isset($this->storage[$id]) && $this->storage[$id]['user_id'] == $userId) {
                return new MockResult([['id' => $id]]);
            }
            return new MockResult([]);
        }

        // SELECT id FROM user_withdrawal_accounts WHERE user_id = ? AND (payment_method_id = 12 OR UPPER(payment_method_name) LIKE '%USDT%'
        if (stripos($query, 'payment_method_id = 12 OR UPPER(payment_method_name) LIKE \'%USDT%\'') !== false) {
            $userId = $params[0];
            foreach (array_reverse($this->storage) as $row) {
                if ($row['user_id'] == $userId && ($row['payment_method_id'] == 12 || stripos($row['payment_method_name'], 'USDT') !== false || $row['currency'] === 'USDT')) {
                    return new MockResult([['id' => $row['id']]]);
                }
            }
            return new MockResult([]);
        }

        // SELECT id FROM user_withdrawal_accounts WHERE user_id = ? AND payment_method_id = ?
        if (stripos($query, 'SELECT id FROM user_withdrawal_accounts WHERE user_id = ? AND payment_method_id = ?') !== false) {
            $userId = $params[0];
            $pmId = $params[1];
            foreach (array_reverse($this->storage) as $row) {
                if ($row['user_id'] == $userId && $row['payment_method_id'] == $pmId) {
                    return new MockResult([['id' => $row['id']]]);
                }
            }
            return new MockResult([]);
        }

        // SELECT id FROM user_withdrawal_accounts WHERE user_id = ? AND bank_id = ?
        if (stripos($query, 'SELECT id FROM user_withdrawal_accounts WHERE user_id = ? AND bank_id = ?') !== false) {
            $userId = $params[0];
            $bankId = $params[1];
            foreach (array_reverse($this->storage) as $row) {
                if ($row['user_id'] == $userId && $row['bank_id'] == $bankId) {
                    return new MockResult([['id' => $row['id']]]);
                }
            }
            return new MockResult([]);
        }

        // SELECT * FROM user_withdrawal_accounts WHERE user_id = ? ORDER BY id DESC
        if (stripos($query, 'SELECT * FROM user_withdrawal_accounts WHERE user_id = ? ORDER BY id DESC') !== false) {
            $userId = $params[0];
            $userRows = [];
            foreach (array_reverse($this->storage) as $row) {
                if ($row['user_id'] == $userId) {
                    $userRows[] = $row;
                }
            }
            return new MockResult($userRows);
        }

        // Catalog lookup for withdrawal_cs_load_catalog_method
        if (stripos($query, 'SELECT * FROM payment_methods WHERE id = ?') !== false) {
            $id = $params[0];
            if ($id == 3) {
                return new MockResult([['id' => 3, 'name' => 'JazzCash', 'image_path' => 'uploads/payment_methods/jazzcash.png', 'is_active' => 1, 'type' => 'fiat']]);
            }
            if ($id == 4) {
                return new MockResult([['id' => 4, 'name' => 'Easypaisa', 'image_path' => 'uploads/payment_methods/easypaisa.png', 'is_active' => 1, 'type' => 'fiat']]);
            }
            if ($id == 12) {
                return new MockResult([['id' => 12, 'name' => 'USDT', 'image_path' => 'uploads/payment_methods/usdt.png', 'is_active' => 1, 'type' => 'crypto', 'min_amount_usd' => 100.0, 'fee_percent' => 3.0]]);
            }
            return new MockResult([]);
        }

        return new MockResult([]);
    }
}

$db = new MockDb();

// --- TEST SECTION 1: Adding multiple methods side-by-side ---
echo "[1] Testing Side-by-Side Account Creation\n";

it("Adds first method (JazzCash) and returns saved row id in data.id and data.bank_id", function() use ($db) {
    $res = withdrawal_cs_add_saved_account($db, 101, [
        'payment_method_id' => 3,
        'name' => 'JazzCash',
        'user_account' => '03001234567',
        'account_holder_name' => 'Ali Ismail',
        'allow_multiple' => 1,
        'replace_existing_method_only' => 1
    ]);
    return $res['ok'] === true &&
           $res['data']['id'] === 501 &&
           $res['data']['bank_id'] === 501 &&
           $res['data']['payment_method_id'] === 3 &&
           $res['data']['user_account'] === '03001234567';
});

it("Adds second method (USDT TRC20) side-by-side without overwriting JazzCash", function() use ($db) {
    $res = withdrawal_cs_add_saved_account($db, 101, [
        'payment_method_id' => 12,
        'name' => 'USDT',
        'network' => 'TRC20',
        'wallet_address' => 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9',
        'allow_multiple' => 1,
        'replace_existing_method_only' => 1
    ]);

    // Both row 501 (JazzCash) and row 502 (USDT) must exist
    $hasJazz = isset($db->storage[501]) && $db->storage[501]['user_account'] === '03001234567';
    $hasUsdt = isset($db->storage[502]) && $db->storage[502]['wallet_address'] === 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9';

    return $res['ok'] === true &&
           $res['data']['id'] === 502 &&
           $res['data']['bank_id'] === 502 &&
           $res['data']['network'] === 'TRC20' &&
           $hasJazz && $hasUsdt;
});

it("Adds third method (Easypaisa) side-by-side with JazzCash and USDT", function() use ($db) {
    $res = withdrawal_cs_add_saved_account($db, 101, [
        'payment_method_id' => 4,
        'name' => 'Easypaisa',
        'user_account' => '03007654321',
        'account_holder_name' => 'Ali Ismail',
        'allow_multiple' => 1,
        'replace_existing_method_only' => 1
    ]);

    return $res['ok'] === true &&
           $res['data']['id'] === 503 &&
           $res['data']['bank_id'] === 503 &&
           count($db->storage) === 3;
});

// --- TEST SECTION 2: Updating existing method without touching other methods ---
echo "\n[2] Testing Method-Scoped Replacement & Updates\n";

it("Updating USDT to BEP20 updates existing USDT row (502) and preserves JazzCash and Easypaisa", function() use ($db) {
    $res = withdrawal_cs_add_saved_account($db, 101, [
        'payment_method_id' => 12,
        'name' => 'USDT',
        'network' => 'BEP20',
        'wallet_address' => '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed',
        'allow_multiple' => 1,
        'replace_existing_method_only' => 1
    ]);

    // Must update row 502, NOT create row 504
    $row502 = $db->storage[502] ?? null;
    $row501 = $db->storage[501] ?? null;
    $row503 = $db->storage[503] ?? null;

    return $res['ok'] === true &&
           $res['message'] === 'Payout account updated' &&
           $res['data']['id'] === 502 &&
           $res['data']['bank_id'] === 502 &&
           $res['data']['network'] === 'BEP20' &&
           $row502['network'] === 'BEP20' &&
           $row502['wallet_address'] === '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed' &&
           $row501['user_account'] === '03001234567' && // JazzCash intact
           $row503['user_account'] === '03007654321' && // Easypaisa intact
           count($db->storage) === 3; // Exactly 3 rows
});

it("Updating with explicit saved_account_id updates that specific row only", function() use ($db) {
    $res = withdrawal_cs_add_saved_account($db, 101, [
        'saved_account_id' => 501, // JazzCash row
        'payment_method_id' => 3,
        'name' => 'JazzCash',
        'user_account' => '03009999999',
        'account_holder_name' => 'Ali Ismail Updated',
        'allow_multiple' => 1
    ]);

    $row501 = $db->storage[501] ?? null;
    $row502 = $db->storage[502] ?? null;

    return $res['ok'] === true &&
           $res['data']['id'] === 501 &&
           $row501['user_account'] === '03009999999' &&
           $row501['account_holder_name'] === 'Ali Ismail Updated' &&
           $row502['network'] === 'BEP20'; // USDT untouched
});

// --- TEST SECTION 3: get_banks and full list payload ---
echo "\n[3] Testing get_banks Returns All Saved Accounts with Logos\n";

it("get_banks returns all 3 saved accounts with logos, payees, and complete fields", function() use ($db) {
    $payload = withdrawal_cs_get_banks_payload($db, 'Pakistan', 101);
    $saved = $payload['saved_accounts'];

    if (count($saved) !== 3) {
        echo "   Expected 3 saved accounts, got " . count($saved) . "\n";
        return false;
    }

    $foundJazz = false;
    $foundUsdt = false;
    $foundEasy = false;

    foreach ($saved as $acc) {
        if ($acc['id'] === 501 && $acc['user_account'] === '03009999999') {
            $foundJazz = !empty($acc['logo']) && $acc['payee'] === 'Ali Ismail Updated';
        }
        if ($acc['id'] === 502 && $acc['network'] === 'BEP20') {
            $foundUsdt = !empty($acc['logo']) && $acc['wallet_address'] === '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';
        }
        if ($acc['id'] === 503 && $acc['user_account'] === '03007654321') {
            $foundEasy = !empty($acc['logo']) && $acc['payment_method_id'] === 4;
        }
    }

    return $foundJazz && $foundUsdt && $foundEasy && !empty($payload['methods']);
});

// --- TEST SECTION 4: delete_bank targeted row deletion ---
echo "\n[4] Testing Targeted delete_bank\n";

it("delete_bank deletes only the targeted row (Easypaisa 503), leaving others intact", function() use ($db) {
    $res = withdrawal_cs_delete_saved_account($db, 101, 503);

    $hasJazz = isset($db->storage[501]);
    $hasUsdt = isset($db->storage[502]);
    $hasEasy = isset($db->storage[503]);

    return $res['ok'] === true &&
           !$hasEasy && $hasJazz && $hasUsdt &&
           count($db->storage) === 2;
});

// --- SUMMARY ---
echo "\n========================================================\n";
echo " Test Results: $passedTests / $totalTests Passed (" . round(($passedTests / $totalTests) * 100) . "%)\n";
if ($failedTests > 0) {
    echo " ❌ $failedTests tests FAILED\n";
} else {
    echo " 🌟 ALL TESTS PASSED!\n";
}
echo "========================================================\n";

exit($failedTests === 0 ? 0 : 1);
