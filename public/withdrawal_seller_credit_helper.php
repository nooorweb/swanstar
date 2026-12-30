<?php
/**
 * Host withdrawal → coin seller credit (app-specific rates).
 *
 * ONIZA (Super/Global): Seller Coins = (X ÷ 180,000) × 96,000
 * SUKOON / Shaheen:     Seller Coins = X × (admin_multiplier)
 *   Admin stores percent where 100 = 1x, 800 = 8x (4M → 32M).
 *   Do NOT force 60% — that was the King Star / Sukoon payout bug.
 */

if (!function_exists('withdrawal_detect_app_brand')) {
    function withdrawal_detect_app_brand(?mysqli $conn = null): string
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        if ($conn instanceof mysqli) {
            $dbResult = $conn->query('SELECT DATABASE()');
            if ($dbResult) {
                $dbRow = $dbResult->fetch_row();
                $dbn = strtolower(trim((string) ($dbRow[0] ?? '')));
                if ($dbn !== '') {
                    if (str_contains($dbn, 'oniza')) {
                        return 'oniza';
                    }
                    if (str_contains($dbn, 'foorparty')) {
                        return 'foorparty';
                    }
                    if (str_contains($dbn, 'shaheen')) {
                        return 'sukoon';
                    }
                }
            }
        }

        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '' && (str_contains($host, 'onizavoice') || str_contains($host, 'oniza.'))) {
            return 'oniza';
        }
        if ($host !== '' && str_contains($host, 'foorparty')) {
            return 'foorparty';
        }
        if ($host !== '' && (str_contains($host, 'sukoonstar') || str_contains($host, 'shaheenstar'))) {
            return 'sukoon';
        }

        global $db;
        if (isset($db) && is_string($db)) {
            $dbn = strtolower($db);
            if (str_contains($dbn, 'oniza')) {
                return 'oniza';
            }
            if (str_contains($dbn, 'foorparty')) {
                return 'foorparty';
            }
            if (str_contains($dbn, 'shaheen')) {
                return 'sukoon';
            }
        }

        return 'sukoon';
    }
}

if (!function_exists('withdrawal_ensure_settings_table')) {
    function withdrawal_ensure_settings_table(?mysqli $conn = null): void
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        if (!$conn instanceof mysqli) {
            return;
        }
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('withdrawal_setting_get')) {
    function withdrawal_setting_get(string $key, string $default = '', ?mysqli $conn = null): string
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        if (!$conn instanceof mysqli) {
            return $default;
        }
        withdrawal_ensure_settings_table($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $val = trim((string) ($row['setting_value'] ?? ''));
        return $val !== '' ? $val : $default;
    }
}

if (!function_exists('withdrawal_setting_set')) {
    function withdrawal_setting_set(string $key, string $value, ?mysqli $conn = null): bool
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        if (!$conn instanceof mysqli) {
            return false;
        }
        withdrawal_ensure_settings_table($conn);
        $stmt = $conn->prepare(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $key, $value);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('withdrawal_configured_min_amount')) {
    function withdrawal_configured_min_amount(?mysqli $conn = null): float
    {
        $raw = withdrawal_setting_get('withdrawal_min_amount', '50000000', $conn);
        $min = (float) $raw;
        return $min > 0 ? $min : 50000000.0;
    }
}

if (!function_exists('withdrawal_configured_seller_percent')) {
    function withdrawal_configured_seller_percent(?mysqli $conn = null): float
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        $raw = withdrawal_setting_get('withdrawal_seller_percent', '60', $conn);
        $pct = (float) $raw;
        if ($pct <= 0) {
            return 60.0;
        }
        if ($pct > 100000) {
            return 60.0;
        }
        return $pct;
    }
}

if (!function_exists('withdrawal_truthy_setting')) {
    function withdrawal_truthy_setting(string $value, bool $default = true): bool
    {
        $v = strtolower(trim($value));
        if ($v === '') {
            return $default;
        }
        return !in_array($v, ['0', 'false', 'no', 'off'], true);
    }
}

/** Official (company) withdrawal — default ON. */
if (!function_exists('withdrawal_official_enabled')) {
    function withdrawal_official_enabled(?mysqli $conn = null): bool
    {
        return withdrawal_truthy_setting(
            withdrawal_setting_get('withdrawal_official_enabled', '1', $conn),
            true
        );
    }
}

/** Coins Seller withdrawal — default ON. */
if (!function_exists('withdrawal_coin_seller_enabled')) {
    function withdrawal_coin_seller_enabled(?mysqli $conn = null): bool
    {
        return withdrawal_truthy_setting(
            withdrawal_setting_get('withdrawal_coin_seller_enabled', '1', $conn),
            true
        );
    }
}

/**
 * @param 'official'|'coin_seller' $channel
 * @return array{ok:bool,message?:string,code?:string,http?:int,data?:array}|null null = allowed
 */
if (!function_exists('withdrawal_channel_deny')) {
    function withdrawal_channel_deny(string $channel, ?mysqli $conn = null): ?array
    {
        $channel = strtolower(trim($channel));
        if ($channel === 'official' || $channel === 'company') {
            if (withdrawal_official_enabled($conn)) {
                return null;
            }
            return [
                'ok' => false,
                'message' => 'Official withdrawal is temporarily disabled by admin.',
                'code' => 'official_withdraw_disabled',
                'http' => 403,
                'data' => [
                    'official_enabled' => false,
                    'coin_seller_enabled' => withdrawal_coin_seller_enabled($conn),
                ],
            ];
        }
        if ($channel === 'coin_seller' || $channel === 'seller') {
            if (withdrawal_coin_seller_enabled($conn)) {
                return null;
            }
            return [
                'ok' => false,
                'message' => 'Coins Seller withdrawal is temporarily disabled by admin.',
                'code' => 'coin_seller_withdraw_disabled',
                'http' => 403,
                'data' => [
                    'official_enabled' => withdrawal_official_enabled($conn),
                    'coin_seller_enabled' => false,
                ],
            ];
        }
        return null;
    }
}

if (!function_exists('withdrawal_save_admin_settings')) {
    /**
     * @return array{ok:bool,message:string,min_amount:float,seller_percent:float,official_enabled?:bool,coin_seller_enabled?:bool}
     */
    function withdrawal_save_admin_settings(
        float $minAmount,
        float $sellerPercent,
        ?mysqli $conn = null,
        ?bool $officialEnabled = null,
        ?bool $coinSellerEnabled = null
    ): array {
        if ($minAmount < 1) {
            return ['ok' => false, 'message' => 'Minimum withdrawal must be at least 1', 'min_amount' => $minAmount, 'seller_percent' => $sellerPercent];
        }
        // 800 = 8x multiplier (same as King Star). Values above 100 are multipliers×100.
        if ($sellerPercent <= 0 || $sellerPercent > 100000) {
            return ['ok' => false, 'message' => 'Seller percent/multiplier must be between 1 and 100000 (800 = 8x)', 'min_amount' => $minAmount, 'seller_percent' => $sellerPercent];
        }
        $minOk = withdrawal_setting_set('withdrawal_min_amount', (string) (int) $minAmount, $conn);
        $pctOk = withdrawal_setting_set('withdrawal_seller_percent', (string) $sellerPercent, $conn);
        $toggleOk = true;
        if ($officialEnabled !== null) {
            $toggleOk = withdrawal_setting_set('withdrawal_official_enabled', $officialEnabled ? '1' : '0', $conn) && $toggleOk;
        }
        if ($coinSellerEnabled !== null) {
            $toggleOk = withdrawal_setting_set('withdrawal_coin_seller_enabled', $coinSellerEnabled ? '1' : '0', $conn) && $toggleOk;
        }
        if (!$minOk || !$pctOk || !$toggleOk) {
            return ['ok' => false, 'message' => 'Failed to save settings', 'min_amount' => $minAmount, 'seller_percent' => $sellerPercent];
        }
        return [
            'ok' => true,
            'message' => 'Withdrawal settings saved',
            'min_amount' => withdrawal_configured_min_amount($conn),
            'seller_percent' => withdrawal_configured_seller_percent($conn),
            'official_enabled' => withdrawal_official_enabled($conn),
            'coin_seller_enabled' => withdrawal_coin_seller_enabled($conn),
        ];
    }
}

if (!function_exists('withdrawal_minimum_amount')) {
    /** Minimum host withdrawal (demand units / diamonds) per app. */
    function withdrawal_minimum_amount(?string $brand = null): float
    {
        $conn = $GLOBALS['conn'] ?? null;
        if ($conn instanceof mysqli) {
            return withdrawal_configured_min_amount($conn);
        }
        $brand = $brand ?? withdrawal_detect_app_brand();
        if ($brand === 'oniza') {
            return 180000.0;
        }
        return 50000000.0;
    }
}

if (!function_exists('withdrawal_agent_minimum_amount')) {
    /** Agent / coin-seller tab minimum: 1,000,000 diamonds = $0.60. */
    function withdrawal_agent_minimum_amount(): float
    {
        return 1000000.0;
    }
}

if (!function_exists('withdrawal_validate_minimum')) {
    /**
     * @return array{ok:bool,message?:string,code?:string,min?:float,brand?:string}
     */
    function withdrawal_validate_minimum(float $amount, ?string $brand = null, string $channel = 'official'): array
    {
        $brand = $brand ?? withdrawal_detect_app_brand();
        $min = ($channel === 'coin_seller' || $channel === 'agent')
            ? withdrawal_agent_minimum_amount()
            : withdrawal_minimum_amount($brand);
        if ($min <= 0) {
            return ['ok' => true, 'brand' => $brand, 'min' => 0.0];
        }
        if ($amount < $min) {
            $minLabel = number_format($min, 0, '.', ',');
            return [
                'ok' => false,
                'code' => 'withdrawal_below_minimum',
                'brand' => $brand,
                'min' => $min,
                'message' => "Minimum withdrawal is {$minLabel} demand units for this app.",
            ];
        }
        return ['ok' => true, 'brand' => $brand, 'min' => $min];
    }
}

if (!function_exists('withdrawal_seller_credit_supported')) {
    function withdrawal_seller_credit_supported(?string $brand = null): bool
    {
        $brand = $brand ?? withdrawal_detect_app_brand();
        return in_array($brand, ['oniza', 'sukoon'], true);
    }
}

if (!function_exists('withdrawal_seller_credit_calculate')) {
    function withdrawal_seller_credit_calculate(float $withdrawalAmount, ?string $brand = null, ?mysqli $conn = null): float
    {
        if ($withdrawalAmount <= 0) {
            return 0.0;
        }

        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        $brand = $brand ?? withdrawal_detect_app_brand($conn);
        $percent = withdrawal_configured_seller_percent($conn) / 100.0;

        if ($brand === 'oniza') {
            return round(($withdrawalAmount / 180000.0) * 96000.0, 2);
        }

        return round($withdrawalAmount * $percent, 2);
    }
}

if (!function_exists('withdrawal_seller_credit_api_fields')) {
    /**
     * Fields for withdrawal APIs.
     *
     * @return array{expected_seller_credit:float,seller_credit_amount:float,seller_credit_rate:float,seller_credit_brand:string,host_deduction:float,company_cut:float}
     */
    function withdrawal_seller_credit_api_fields(float $amount, ?mysqli $conn = null): array
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        $brand = withdrawal_detect_app_brand($conn);
        $credit = withdrawal_seller_credit_calculate($amount, $brand, $conn);
        $rate = withdrawal_configured_seller_percent($conn) / 100.0;
        if ($brand === 'oniza') {
            $rate = round(96000 / 180000, 6);
        }

        return [
            'expected_seller_credit' => $credit,
            'seller_credit_amount' => $credit,
            'seller_credit_rate' => $rate,
            'seller_credit_brand' => $brand,
            'host_deduction' => $amount,
            'company_cut' => round(max(0, ($amount * $rate) - $credit), 2),
        ];
    }
}

if (!function_exists('withdrawal_resolve_seller_id')) {
    /**
     * Resolve coin seller to credit on withdrawal approval.
     * Priority: POST merchant_id → request.merchant_id → host's seller_parent_id → host if active seller.
     */
    function withdrawal_resolve_seller_id(mysqli $conn, array $withdrawalRow, int $postedMerchantId = 0): int
    {
        if ($postedMerchantId > 0) {
            return $postedMerchantId;
        }
        if (!empty($withdrawalRow['merchant_id']) && (int) $withdrawalRow['merchant_id'] > 0) {
            return (int) $withdrawalRow['merchant_id'];
        }

        $hostId = (int) ($withdrawalRow['resolved_user_id'] ?? $withdrawalRow['user_id'] ?? 0);
        if ($hostId <= 0) {
            return 0;
        }

        if (!function_exists('coin_seller_fetch')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
        }

        $stmt = $conn->prepare('SELECT seller_parent_id FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $hostId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $parentId = (int) ($row['seller_parent_id'] ?? 0);
            if ($parentId > 0) {
                $parent = coin_seller_fetch($conn, $parentId);
                if ($parent && coin_seller_is_active($parent)) {
                    $pType = coin_seller_normalize_type($parent['seller_type'] ?? 'normal');
                    if (in_array($pType, ['super', 'global'], true)) {
                        return $parentId;
                    }
                }
            }
        }

        $self = coin_seller_fetch($conn, $hostId);
        if ($self && coin_seller_is_active($self)) {
            $sType = coin_seller_normalize_type($self['seller_type'] ?? 'normal');
            if (in_array($sType, ['super', 'global'], true)) {
                return $hostId;
            }
        }

        return 0;
    }
}

if (!function_exists('withdrawal_seller_credit_note')) {
    function withdrawal_seller_credit_note(int $requestId): string
    {
        return 'withdrawal_id:' . $requestId;
    }
}

if (!function_exists('withdrawal_seller_credit_already_applied')) {
    function withdrawal_seller_credit_already_applied(mysqli $conn, int $requestId): bool
    {
        if (!function_exists('coin_seller_ensure_schema')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
        }
        coin_seller_ensure_schema($conn);

        $note = withdrawal_seller_credit_note($requestId);
        $stmt = $conn->prepare(
            "SELECT id FROM coin_seller_transfers
             WHERE transfer_type = 'withdrawal_seller_credit' AND note = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $note);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}

if (!function_exists('withdrawal_deduct_user_balance_on_approve')) {
    /**
     * HARD NO-OP — never deduct diamonds on approve.
     *
     * Diamonds are reserved (deducted) exactly once at request time in:
     *   - withdrawal_system.php (requestWithdrawal / create_pending / official create)
     *   - withdrawal_coin_seller_helper.php (seller-channel create)
     *
     * Call sites still invoke this on approve for API compatibility
     * (withdrawal_system, payment_manager_admin). Those calls MUST remain no-ops.
     * Re-adding an UPDATE here will double-deduct (withdrawal #793 class of bug).
     *
     * Same fix as King Star. Do not "restore" deduct logic without an intentional
     * migration that removes the request-time reserve.
     */
    function withdrawal_deduct_user_balance_on_approve(mysqli $conn, int $userId, float $amount): void
    {
        // Intentionally empty. Balance already reduced at pending-request creation.
        // $conn / $userId / $amount unused — kept for call-site signature stability.
        return;
    }
}

if (!function_exists('withdrawal_refund_user_balance_on_reject')) {
    function withdrawal_refund_user_balance_on_reject(mysqli $conn, int $userId, float $amount): void
    {
        if ($userId <= 0 || $amount <= 0) {
            return;
        }

        $stmt = $conn->prepare(
            'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
             VALUES (?, 0, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = updated_at'
        );
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }

        $upd = $conn->prepare(
            'UPDATE user_coins SET diamond_coins = diamond_coins + ?, updated_at = NOW() WHERE user_id = ?'
        );
        if (!$upd) {
            throw new RuntimeException('Failed to refund user balance');
        }
        $upd->bind_param('di', $amount, $userId);
        $upd->execute();
        $upd->close();
    }
}

if (!function_exists('withdrawal_credit_seller_on_approve')) {
    /**
     * Credit processing coin seller when withdrawal is approved.
     *
     * Super, Global, and Merchant sellers: credited to exchange_balance (exchange pool).
     * Normal sellers: credited straight to merchant_coins (spendable wallet).
     *
     * @return array{credit: float, seller_credit_amount: float, credited_to: string, brand: string, seller_new_balance: float, coins_wallet_balance: float, exchange_balance: float, withdrawal_amount: float, host_deduction: float, company_cut: float, is_exchange_pool: bool, already_applied?: bool, skipped?: bool}
     */
    function withdrawal_credit_seller_on_approve(
        mysqli $conn,
        int $requestId,
        int $sellerId,
        float $withdrawalAmount,
        int $hostUserId,
        array $seller
    ): array {
        if (!function_exists('coin_seller_ensure_schema')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
        }
        coin_seller_ensure_schema($conn);

        $sType = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $isEligibleExchange = in_array($sType, ['super', 'global', 'merchant'], true);
        $brand = withdrawal_detect_app_brand($conn);

        if (withdrawal_seller_credit_already_applied($conn, $requestId)) {
            $fresh = coin_seller_fetch($conn, $sellerId);
            $rawExBal = (float) ($fresh['exchange_balance'] ?? 0);
            $cleanExBal = (floor($rawExBal) == $rawExBal) ? (int) $rawExBal : $rawExBal;
            $rawWalletBal = (float) ($fresh['merchant_coins'] ?? 0);
            $cleanWalletBal = (floor($rawWalletBal) == $rawWalletBal) ? (int) $rawWalletBal : $rawWalletBal;
            return [
                'credit' => 0.0,
                'seller_credit_amount' => 0.0,
                'credited_to' => $isEligibleExchange ? 'exchange_pool' : 'seller_coins_wallet',
                'brand' => $brand,
                'seller_new_balance' => $cleanWalletBal,
                'coins_wallet_balance' => $cleanWalletBal,
                'exchange_balance' => $cleanExBal,
                'already_applied' => true,
                'is_exchange_pool' => $isEligibleExchange,
                'withdrawal_amount' => $withdrawalAmount,
                'host_deduction' => $withdrawalAmount,
                'company_cut' => 0.0,
            ];
        }

        if (!withdrawal_seller_credit_supported($brand)) {
            $rawExBal = (float) ($seller['exchange_balance'] ?? 0);
            $cleanExBal = (floor($rawExBal) == $rawExBal) ? (int) $rawExBal : $rawExBal;
            $rawWalletBal = (float) ($seller['merchant_coins'] ?? 0);
            $cleanWalletBal = (floor($rawWalletBal) == $rawWalletBal) ? (int) $rawWalletBal : $rawWalletBal;
            return [
                'credit' => 0.0,
                'seller_credit_amount' => 0.0,
                'credited_to' => $isEligibleExchange ? 'exchange_pool' : 'seller_coins_wallet',
                'brand' => $brand,
                'seller_new_balance' => $cleanWalletBal,
                'coins_wallet_balance' => $cleanWalletBal,
                'exchange_balance' => $cleanExBal,
                'skipped' => true,
                'is_exchange_pool' => $isEligibleExchange,
                'withdrawal_amount' => $withdrawalAmount,
                'host_deduction' => $withdrawalAmount,
                'company_cut' => 0.0,
            ];
        }

        $credit = withdrawal_seller_credit_calculate($withdrawalAmount, $brand, $conn);
        if ($credit <= 0) {
            $rawExBal = (float) ($seller['exchange_balance'] ?? 0);
            $cleanExBal = (floor($rawExBal) == $rawExBal) ? (int) $rawExBal : $rawExBal;
            $rawWalletBal = (float) ($seller['merchant_coins'] ?? 0);
            $cleanWalletBal = (floor($rawWalletBal) == $rawWalletBal) ? (int) $rawWalletBal : $rawWalletBal;
            return [
                'credit' => 0.0,
                'seller_credit_amount' => 0.0,
                'credited_to' => $isEligibleExchange ? 'exchange_pool' : 'seller_coins_wallet',
                'brand' => $brand,
                'seller_new_balance' => $cleanWalletBal,
                'coins_wallet_balance' => $cleanWalletBal,
                'exchange_balance' => $cleanExBal,
                'is_exchange_pool' => $isEligibleExchange,
                'withdrawal_amount' => $withdrawalAmount,
                'host_deduction' => $withdrawalAmount,
                'company_cut' => 0.0,
            ];
        }

        if ($isEligibleExchange) {
            // Super, Global, Merchant: credit enters exchange_balance (exchange pool)
            $upd = $conn->prepare('UPDATE users SET exchange_balance = COALESCE(exchange_balance, 0) + ?, updated_at = NOW() WHERE id = ?');
            if (!$upd) {
                throw new RuntimeException('Failed to credit seller exchange balance');
            }
            $upd->bind_param('di', $credit, $sellerId);
            $upd->execute();
            $upd->close();
            $creditedTo = 'exchange_pool';
        } else {
            // Normal seller: credit enters spendable wallet (merchant_coins) directly
            $upd = $conn->prepare('UPDATE users SET merchant_coins = merchant_coins + ?, updated_at = NOW() WHERE id = ?');
            if (!$upd) {
                throw new RuntimeException('Failed to credit seller wallet');
            }
            $upd->bind_param('di', $credit, $sellerId);
            $upd->execute();
            $upd->close();
            $creditedTo = 'seller_coins_wallet';
        }

        $txId = null;
        $tx = $conn->prepare(
            'INSERT INTO coin_transactions
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
             VALUES (?, ?, ?, 0, ?, ?)'
        );
        if ($tx) {
            $type = 'withdrawal_seller_credit';
            $desc = sprintf(
                'Withdrawal #%d approved: host %d amount %.2f → seller %d credit %.2f (%s%s)',
                $requestId,
                $hostUserId,
                $withdrawalAmount,
                $sellerId,
                $credit,
                strtoupper($brand),
                $isEligibleExchange ? ' - exchange pool' : ''
            );
            $tx->bind_param('iidss', $hostUserId, $sellerId, $credit, $type, $desc);
            $tx->execute();
            $txId = (int) $tx->insert_id;
            $tx->close();
        }

        $note = withdrawal_seller_credit_note($requestId);
        $ledger = $conn->prepare(
            'INSERT INTO coin_seller_transfers
                (seller_id, user_id, amount, transfer_type, screenshot_path, coin_transaction_id, note, released_at)
             VALUES (?, ?, ?, ?, NULL, ?, ?, NOW())'
        );
        if ($ledger) {
            $transferType = 'withdrawal_seller_credit';
            $ledger->bind_param('iidsis', $sellerId, $hostUserId, $credit, $transferType, $txId, $note);
            $ledger->execute();
            $ledger->close();
        }

        $fresh = coin_seller_fetch($conn, $sellerId);
        $rawExBal = (float) ($fresh['exchange_balance'] ?? 0);
        $cleanExBal = (floor($rawExBal) == $rawExBal) ? (int) $rawExBal : $rawExBal;
        $rawWalletBal = (float) ($fresh['merchant_coins'] ?? 0);
        $cleanWalletBal = (floor($rawWalletBal) == $rawWalletBal) ? (int) $rawWalletBal : $rawWalletBal;
        $cleanCredit = (floor($credit) == $credit) ? (int) $credit : $credit;

        return [
            'credit' => $cleanCredit,
            'seller_credit_amount' => $cleanCredit,
            'credited_to' => $creditedTo,
            'brand' => $brand,
            'seller_new_balance' => $cleanWalletBal,
            'coins_wallet_balance' => $cleanWalletBal,
            'exchange_balance' => $cleanExBal,
            'withdrawal_amount' => $withdrawalAmount,
            'host_deduction' => $withdrawalAmount,
            'company_cut' => round(max(0, $withdrawalAmount - $credit), 2),
            'is_exchange_pool' => $isEligibleExchange,
        ];
    }
}
