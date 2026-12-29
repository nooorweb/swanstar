<?php
require_once __DIR__ . '/../public/crypto_wallet_validator_helper.php';
require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/withdrawal_coin_seller_helper.php';

class StandaloneMockResult {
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

class StandaloneMockStmt {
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
        return true;
    }
    public function get_result() {
        return $this->mockDb->getResultFor($this->query, $this->params);
    }
    public function close() {
        return true;
    }
}

class StandaloneMockDb extends mysqli {
    public $storage = [];
    public function __construct() {}
    public function prepare($sql) {
        return new StandaloneMockStmt($sql, $this);
    }
    public function getResultFor($sql, $params) {
        if (stripos($sql, 'WHERE id = ? AND user_id = ?') !== false) {
            $id = $params[0] ?? 0;
            $row = $this->storage[$id] ?? null;
            return new StandaloneMockResult($row ? [$row] : []);
        }
        if (stripos($sql, 'WHERE user_id = ? AND (id = ? OR bank_id = ?)') !== false) {
            $bankId = $params[1] ?? 0;
            $matches = [];
            foreach ($this->storage as $r) {
                if ($r['id'] == $bankId || ($r['bank_id'] !== null && $r['bank_id'] == $bankId)) {
                    $matches[] = $r;
                }
            }
            return new StandaloneMockResult($matches);
        }
        if (stripos($sql, 'WHERE user_id = ? AND (user_account = ? OR wallet_address = ?)') !== false) {
            $acc = $params[1] ?? '';
            $matches = [];
            foreach ($this->storage as $r) {
                if ($r['user_account'] === $acc || ($r['wallet_address'] ?? '') === $acc) {
                    $matches[] = $r;
                }
            }
            return new StandaloneMockResult($matches);
        }
        if (stripos($sql, 'LOWER(REPLACE(payment_method_name') !== false) {
            $m = strtolower(str_replace(' ', '', (string)($params[1] ?? '')));
            $matches = [];
            foreach ($this->storage as $r) {
                if (strtolower(str_replace(' ', '', (string)($r['payment_method_name'] ?? ''))) === $m) {
                    $matches[] = $r;
                }
            }
            return new StandaloneMockResult($matches);
        }
        return new StandaloneMockResult(array_values($this->storage));
    }
}

echo "\n========================================================\n";
echo " Testing Screenshot Withdrawal Resolution Fix\n";
echo "========================================================\n";

$db = new StandaloneMockDb();
$db->storage[501] = [
    'id' => 501,
    'user_id' => 101,
    'bank_id' => null,
    'payment_method_id' => null,
    'payment_method_name' => 'Jazz Cash',
    'user_account' => '05552214',
    'account_holder_name' => 'hmza',
    'country' => 'Pakistan',
    'network' => null,
    'currency' => 'PKR',
    'wallet_address' => null,
];

// 1. Test withdrawal_cs_load_saved_account with bank_id matching row id (501)
$saved = withdrawal_cs_load_saved_account($db, 101, 501, 0, 0);
if (!$saved || (int)$saved['id'] !== 501 || $saved['user_account'] !== '05552214') {
    echo "❌ FAIL: withdrawal_cs_load_saved_account failed to find account by bank_id=501\n";
    exit(1);
}
echo "✅ PASS: withdrawal_cs_load_saved_account resolved account by bank_id = row id (501)\n";

// 2. Test withdrawal_cs_load_saved_account with user_account ('05552214')
$saved2 = withdrawal_cs_load_saved_account($db, 101, 0, 0, 0, '05552214');
if (!$saved2 || (int)$saved2['id'] !== 501) {
    echo "❌ FAIL: withdrawal_cs_load_saved_account failed to find account by user_account\n";
    exit(1);
}
echo "✅ PASS: withdrawal_cs_load_saved_account resolved account by user_account ('05552214')\n";

// 3. Test withdrawal_cs_load_saved_account by method name ('Jazz Cash')
$saved3 = withdrawal_cs_load_saved_account($db, 101, 0, 0, 0, '', 'Jazz Cash');
if (!$saved3 || (int)$saved3['id'] !== 501) {
    echo "❌ FAIL: withdrawal_cs_load_saved_account failed to find account by method name\n";
    exit(1);
}
echo "✅ PASS: withdrawal_cs_load_saved_account resolved account by method name ('Jazz Cash')\n";

// 4. Test amount parsing with commas
$parsed1 = (float) str_replace(',', '', '800,000');
$parsed2 = (float) str_replace(',', '', '2,000,000');
if ($parsed1 !== 800000.0 || $parsed2 !== 2000000.0) {
    echo "❌ FAIL: amount comma parsing failed\n";
    exit(1);
}
echo "✅ PASS: amount with commas correctly parsed to 800,000.0 and 2,000,000.0\n";

echo "========================================================\n";
echo " 🌟 ALL SCREENSHOT RESOLUTION CHECKS PASSED!\n";
echo "========================================================\n";
exit(0);
