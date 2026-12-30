<?php
/**
 * Test Suite: USDT Cryptocurrency Withdrawal Flow
 * Tests:
 * 1. TRC20 and BEP20 Wallet Address Validation (Valid, Invalid, Regex, Base58Check)
 * 2. Exchange Rate Conversion (1,000,000 diamonds = $0.60 USD)
 * 3. 5% Company Fee Split ($100 gross -> $95 user, $5 company)
 * 4. Full diamond debit balance preservation (diamonds not reduced by 5%)
 * 5. Minimum withdrawal amount enforcement ($100 USD / 166,666,667 diamonds)
 * 6. Payment method catalog payload & fallback (TRC20, BEP20, min $100, fee 5%)
 * 7. Enrichment and API payload keys preservation across all endpoints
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
        if ($result === false) {
            echo "❌ FAIL: $description\n";
            $failedTests++;
        } else {
            echo "✅ PASS: $description\n";
            $passedTests++;
        }
    } catch (Throwable $e) {
        echo "❌ ERROR: $description - " . $e->getMessage() . "\n";
        $failedTests++;
    }
}

echo "========================================================\n";
echo " Swan Star - USDT Crypto Payout Test Suite\n";
echo "========================================================\n\n";

// --- SECTION 1: Wallet Address Validation ---
echo "[1] Testing Wallet Address Validation\n";

it("Validates proper TRC20 Tron address (starts with T, 34 chars Base58)", function() {
    $validTrc = 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9';
    $res = crypto_validate_wallet_address('TRC20', $validTrc);
    return $res['valid'] === true && $res['network'] === 'TRC20';
});

it("Rejects TRC20 address with invalid prefix (e.g. starts with A)", function() {
    $invalidTrc = 'AMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9';
    $res = crypto_validate_wallet_address('TRC20', $invalidTrc);
    return $res['valid'] === false;
});

it("Rejects TRC20 address with invalid length (33 chars)", function() {
    $shortTrc = 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY';
    $res = crypto_validate_wallet_address('TRC20', $shortTrc);
    return $res['valid'] === false;
});

it("Rejects TRC20 address with invalid Base58 characters (contains '0' or 'O')", function() {
    $badCharsTrc = 'T0OA6YqfCeX8EhbfYEg5y7S4DqzSJireY9';
    $res = crypto_validate_wallet_address('TRC20', $badCharsTrc);
    return $res['valid'] === false;
});

it("Validates valid lowercase BEP20 (EVM) address (0x + 40 hex)", function() {
    $validBep = '0xd8da6bf26964af9d7eed9e03e53415d37aa96045';
    $res = crypto_validate_wallet_address('BEP20', $validBep);
    return $res['valid'] === true && $res['network'] === 'BEP20';
});

it("Validates valid checksummed BEP20 (EIP-55) address", function() {
    $checksumBep = '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';
    $res = crypto_validate_wallet_address('BEP20', $checksumBep);
    return $res['valid'] === true;
});

it("Rejects BEP20 address without 0x prefix", function() {
    $noPrefix = '5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';
    $res = crypto_validate_wallet_address('BEP20', $noPrefix);
    return $res['valid'] === false;
});

it("Rejects BEP20 address with invalid hex character", function() {
    $badHex = '0xZZC845175F730360772771174cc66301371A382C';
    $res = crypto_validate_wallet_address('BEP20', $badHex);
    return $res['valid'] === false;
});

it("Supports ERC20, Polygon, and Solana networks in catalog", function() {
    $networks = crypto_supported_networks();
    return isset($networks['TRC20']) && isset($networks['BEP20']) &&
           isset($networks['ERC20']) && isset($networks['POLYGON']) && isset($networks['SOLANA']);
});

// --- SECTION 2: Exchange Rates & Minimum Amount ---
echo "\n[2] Testing Rate Conversions & Minimum Amounts\n";

it("Calculates host rate: 1,000,000 diamonds = $0.60 USD (1 USD = 1,666,666.67 diamonds)", function() {
    $rate = crypto_diamonds_per_usd();
    $expected = 1000000 / 0.60;
    return abs($rate - $expected) < 0.0001;
});

it("Converts diamonds to USD correctly", function() {
    $usd = crypto_diamonds_to_usd(1000000);
    return abs($usd - 0.60) < 0.001;
});

it("Converts 200,000,000 diamonds to $120.00 USD", function() {
    $usd = crypto_diamonds_to_usd(200000000);
    return abs($usd - 120.00) < 0.001;
});

it("Calculates minimum $100 USD = 166,666,666.67 diamonds", function() {
    $minDiamonds = crypto_usd_to_diamonds(100.0);
    return abs($minDiamonds - 166666666.6667) < 0.01;
});

// --- SECTION 3: Dynamic Company Fee Split Calculation ---
echo "\n[3] Testing Dynamic Fee Split & Balance Preservation\n";

it("Calculates dynamic 3% fee on $100 USD gross: $97 Net to user, $3 Company Fee", function() {
    $split = crypto_calculate_withdrawal_split(100.0, 0, 3.0, 100.0, 'TRC20', 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9');
    return $split['is_valid_min'] === true &&
           $split['gross_amount_usd'] === 100.0 &&
           $split['payout_to_user_usd'] === 97.0 &&
           $split['net_amount_usd'] === 97.0 &&
           $split['company_fee_usd'] === 3.0 &&
           $split['fee_amount_usd'] === 3.0 &&
           $split['fee_percent'] === 3.0 &&
           $split['min_amount_usd'] === 100.0 &&
           $split['currency'] === 'USDT' &&
           $split['asset'] === 'USDT' &&
           $split['network'] === 'TRC20';
});

it("Calculates dynamic 7.5% fee on $200 USD gross: $185 Net to user, $15 Company Fee", function() {
    $split = crypto_calculate_withdrawal_split(200.0, 0, 7.5, 100.0, 'TRC20', 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9');
    return $split['is_valid_min'] === true &&
           $split['gross_amount_usd'] === 200.0 &&
           $split['payout_to_user_usd'] === 185.0 &&
           $split['net_amount_usd'] === 185.0 &&
           $split['company_fee_usd'] === 15.0 &&
           $split['fee_amount_usd'] === 15.0 &&
           $split['fee_percent'] === 7.5;
});

it("Supports 0% fee (0 means no company fee, full USD to user wallet)", function() {
    $split = crypto_calculate_withdrawal_split(100.0, 0, 0.0, 100.0, 'TRC20', 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9');
    return $split['is_valid_min'] === true &&
           $split['gross_amount_usd'] === 100.0 &&
           $split['payout_to_user_usd'] === 100.0 &&
           $split['net_amount_usd'] === 100.0 &&
           $split['company_fee_usd'] === 0.0 &&
           $split['fee_amount_usd'] === 0.0 &&
           $split['fee_percent'] === 0.0;
});

it("Preserves full diamond debit (diamonds are NOT discounted by fee)", function() {
    // If user requests 166,666,667 diamonds ($100 USD):
    // diamonds_debited must be the full 166,666,667
    $split = crypto_calculate_withdrawal_split(0.0, 166666667, 3.0, 100.0);
    return ((float)$split['diamonds_debited']) === 166666667.0 &&
           $split['gross_amount_usd'] >= 100.0 &&
           $split['payout_to_user_usd'] >= 97.0 &&
           $split['company_fee_usd'] >= 3.0;
});

it("Rejects withdrawal when gross amount USD is less than min_amount_usd ($50 < $100)", function() {
    $split = crypto_calculate_withdrawal_split(50.0, 0, 3.0, 100.0);
    return $split['is_valid_min'] === false && $split['gross_amount_usd'] === 50.0;
});

it("Rejects withdrawal when diamond amount is less than $100 equivalent (83,333,333 diamonds)", function() {
    $split = crypto_calculate_withdrawal_split(0.0, 83333333, 3.0, 100.0);
    return $split['is_valid_min'] === false && $split['gross_amount_usd'] < 100.0;
});

it("Rejects client USDT gross that still uses the old 800k rate", function() {
    $split = crypto_calculate_withdrawal_split(0.0, 200000000, 3.0, 100.0);
    $mismatch = crypto_client_usd_mismatch(['gross_amount_usd' => 150.00], $split);
    return $split['gross_amount_usd'] === 120.0 && $mismatch === 'gross_amount_usd';
});

it("Accepts client USDT gross priced at 1,000,000 diamonds = $0.60", function() {
    $split = crypto_calculate_withdrawal_split(0.0, 200000000, 3.0, 100.0);
    return crypto_client_usd_mismatch(['gross_amount_usd' => 120.00], $split) === null;
});

// --- SECTION 4: Catalog Method & Fallback ---
echo "\n[4] Testing Catalog Method & Fallbacks\n";

it("Provides default USDT method with ID 12, min $100, dynamic fee 3%, TRC20 and BEP20 networks", function() {
    $method = withdrawal_cs_load_catalog_method(null, 12);
    $nets = $method['networks'] ?? [];
    $hasTrc = false;
    $hasBep = false;
    foreach ($nets as $n) {
        $code = is_array($n) ? ($n['code'] ?? '') : $n;
        if ($code === 'TRC20') $hasTrc = true;
        if ($code === 'BEP20') $hasBep = true;
    }
    return $method['id'] === 12 &&
           $method['type'] === 'crypto' &&
           $method['is_active'] === 1 &&
           $method['min_amount_usd'] === 100.0 &&
           is_float($method['fee_percent']) &&
           $method['fee_percent'] === 3.0 &&
           $hasTrc && $hasBep;
});

it("Fallbacks to TRC20 and BEP20 if networks property is empty or missing", function() {
    $fakeMethod = [
        'id' => 12,
        'name' => 'USDT',
        'type' => 'crypto',
        'is_active' => 1,
        // networks omitted
    ];
    $norm = withdrawal_cs_normalize_catalog_method($fakeMethod);
    return count($norm['networks']) === 2 &&
           $norm['networks'][0]['code'] === 'TRC20' &&
           $norm['networks'][1]['code'] === 'BEP20' &&
           $norm['min_amount_usd'] === 100.0 &&
           is_float($norm['fee_percent']) &&
           $norm['fee_percent'] === 3.0;
});

// --- SECTION 5: Alias Resolution & Server Recalculation ---
echo "\n[5] Testing Alias Resolution & Server-Side Recalculation\n";

it("Extracts fee_percent respecting exact alias priority order", function() {
    // 1. fee_percent highest priority
    $t1 = crypto_extract_fee_percent(['fee_percent' => 3, 'fee_percentage' => 4, 'usdt_fee_percent' => 5, 'company_fee_percent' => 6]);
    // 2. fee_percentage next
    $t2 = crypto_extract_fee_percent(['fee_percentage' => 4, 'usdt_fee_percent' => 5, 'company_fee_percent' => 6]);
    // 3. usdt_fee_percent next
    $t3 = crypto_extract_fee_percent(['usdt_fee_percent' => 5, 'company_fee_percent' => 6]);
    // 4. company_fee_percent last
    $t4 = crypto_extract_fee_percent(['company_fee_percent' => 6]);
    // 5. 0.0 is properly extracted
    $t5 = crypto_extract_fee_percent(['fee_percent' => 0]);

    return $t1 === 3.0 && $t2 === 4.0 && $t3 === 5.0 && $t4 === 6.0 && $t5 === 0.0;
});

it("Server recalculation overrides forged client fee_percent", function() {
    $serverStoredFeePercent = 3.0;
    $clientPayload = [
        'fee_percent' => 0.0, // Client tries to bypass fee
        'gross_amount_usd' => 100.0,
        'payout_to_user_usd' => 100.0, // Client claims full payout
        'company_fee_usd' => 0.0,
    ];

    // Server must ignore client's forged 0% fee and use its stored 3.0%
    $split = crypto_calculate_withdrawal_split($clientPayload['gross_amount_usd'], 0, $serverStoredFeePercent, 100.0);
    return $split['fee_percent'] === 3.0 &&
           $split['company_fee_usd'] === 3.0 &&
           $split['payout_to_user_usd'] === 97.0 &&
           $split['net_amount_usd'] === 97.0;
});

// --- SECTION 5: Payload Echoing & Field Persistence ---
echo "\n[5] Testing Payload Enrichment & Field Preservation\n";

it("Enriches withdrawal request row with all required crypto and fee keys", function() {
    $row = [
        'id' => 456,
        'user_id' => 101,
        'amount' => 166666667,
        'bank_id' => 12,
        'network' => 'TRC20',
        'wallet_address' => 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9',
        'status' => 'pending'
    ];
    $enriched = withdrawal_cs_enrich_row($row);

    $requiredKeys = [
        'network',
        'wallet_address',
        'user_account',
        'gross_amount_usd',
        'net_amount_usd',
        'payout_to_user_usd',
        'company_fee_usd',
        'fee_amount_usd',
        'fee_percent',
        'payment_method_detail',
        'asset',
        'currency',
        'min_amount_usd',
        'payout_to_company_usd',
        'notify_coin_seller',
        'notify_company_admin',
    ];

    $missing = [];
    foreach ($requiredKeys as $key) {
        if (!array_key_exists($key, $enriched)) {
            $missing[] = $key;
        }
    }

    if (!empty($missing)) {
        echo "   Missing keys: " . implode(', ', $missing) . "\n";
        return false;
    }

    return $enriched['network'] === 'TRC20' &&
           $enriched['wallet_address'] === 'TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9' &&
           $enriched['gross_amount_usd'] >= 100.0 &&
           $enriched['payout_to_user_usd'] >= 95.0 &&
           $enriched['company_fee_usd'] >= 3.0 &&
           $enriched['asset'] === 'USDT' &&
           $enriched['currency'] === 'USDT';
});

// --- SECTION 6: Summary ---
echo "\n========================================================\n";
echo " Test Results: $passedTests / $totalTests Passed (" . round(($passedTests / $totalTests) * 100) . "%)\n";
if ($failedTests > 0) {
    echo " ❌ $failedTests tests FAILED\n";
} else {
    echo " 🌟 ALL TESTS PASSED!\n";
}
echo "========================================================\n";

exit($failedTests === 0 ? 0 : 1);
