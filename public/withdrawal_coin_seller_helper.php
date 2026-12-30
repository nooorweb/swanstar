<?php
/**
 * Coin-seller withdrawal: pending request, 24h seller SLA, reserve/refund.
 */

require_once __DIR__ . '/crypto_wallet_validator_helper.php';

if (!function_exists('withdrawal_cs_ttl_seconds')) {
    function withdrawal_cs_ttl_seconds(): int
    {
        return 24 * 3600;
    }
}

if (!function_exists('withdrawal_cs_proof_ttl_seconds')) {
    function withdrawal_cs_proof_ttl_seconds(): int
    {
        return 48 * 3600;
    }
}

if (!function_exists('withdrawal_cs_proof_url')) {
    function withdrawal_cs_proof_url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $base = ($host !== '') ? ('https://' . $host) : 'https://swanstarvoice.online';
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('withdrawal_cs_proof_remaining_seconds')) {
    function withdrawal_cs_proof_remaining_seconds(?string $expiresAt, string $proofStatus): int
    {
        if (strtolower(trim($proofStatus)) !== 'required') {
            return 0;
        }
        $expiresAt = trim((string) $expiresAt);
        if ($expiresAt === '' || $expiresAt === '0000-00-00 00:00:00') {
            return 0;
        }
        $ts = strtotime($expiresAt);
        if ($ts === false) {
            return 0;
        }
        return max(0, $ts - time());
    }
}

if (!function_exists('withdrawal_cs_ensure_schema')) {
    function withdrawal_cs_ensure_schema(?mysqli $conn = null): void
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

        $cols = [];
        $res = @$conn->query('SHOW COLUMNS FROM withdrawal_requests');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[strtolower((string) ($row['Field'] ?? ''))] = $row;
            }
        }

        if (!isset($cols['expires_at'])) {
            @$conn->query('ALTER TABLE withdrawal_requests ADD COLUMN expires_at DATETIME NULL DEFAULT NULL AFTER created_at');
        }
        if (!isset($cols['request_type'])) {
            @$conn->query("ALTER TABLE withdrawal_requests ADD COLUMN request_type VARCHAR(32) NOT NULL DEFAULT 'official' AFTER merchant_id");
        }
        if (!isset($cols['payout_method_name'])) {
            @$conn->query('ALTER TABLE withdrawal_requests ADD COLUMN payout_method_name VARCHAR(150) NULL DEFAULT NULL AFTER account_holder_name');
        }
        if (!isset($cols['payout_country'])) {
            @$conn->query('ALTER TABLE withdrawal_requests ADD COLUMN payout_country VARCHAR(100) NULL DEFAULT NULL AFTER payout_method_name');
        }
        if (!isset($cols['message'])) {
            @$conn->query('ALTER TABLE withdrawal_requests ADD COLUMN message TEXT NULL DEFAULT NULL');
        }

        // Crypto & fee columns on withdrawal_requests
        $reqCryptoCols = [
            'network' => "ALTER TABLE withdrawal_requests ADD COLUMN network VARCHAR(32) NULL DEFAULT NULL AFTER user_account",
            'currency' => "ALTER TABLE withdrawal_requests ADD COLUMN currency VARCHAR(16) NOT NULL DEFAULT 'USDT' AFTER network",
            'wallet_address' => "ALTER TABLE withdrawal_requests ADD COLUMN wallet_address VARCHAR(255) NULL DEFAULT NULL AFTER currency",
            'gross_amount_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN gross_amount_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER amount",
            'net_amount_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN net_amount_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER gross_amount_usd",
            'payout_to_user_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN payout_to_user_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER net_amount_usd",
            'fee_percent' => "ALTER TABLE withdrawal_requests ADD COLUMN fee_percent DECIMAL(5,2) NULL DEFAULT 5.00 AFTER payout_to_user_usd",
            'fee_amount_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN fee_amount_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER fee_percent",
            'company_fee_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN company_fee_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER fee_amount_usd",
            'payout_to_company_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN payout_to_company_usd DECIMAL(15,2) NULL DEFAULT 0.00 AFTER company_fee_usd",
            'min_amount_usd' => "ALTER TABLE withdrawal_requests ADD COLUMN min_amount_usd DECIMAL(15,2) NULL DEFAULT 100.00 AFTER payout_to_company_usd",
            'payment_method_detail' => "ALTER TABLE withdrawal_requests ADD COLUMN payment_method_detail TEXT NULL DEFAULT NULL AFTER message",
            'tx_hash' => "ALTER TABLE withdrawal_requests ADD COLUMN tx_hash VARCHAR(255) NULL DEFAULT NULL AFTER merchant_txn_id",
            'confirmed_at' => "ALTER TABLE withdrawal_requests ADD COLUMN confirmed_at DATETIME NULL DEFAULT NULL AFTER merchant_processed_at",
            'proof_status' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_status VARCHAR(20) NOT NULL DEFAULT 'none' AFTER confirmed_at",
            'proof_required' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_required TINYINT(1) NOT NULL DEFAULT 0 AFTER proof_status",
            'payment_proof_path' => "ALTER TABLE withdrawal_requests ADD COLUMN payment_proof_path VARCHAR(500) NULL DEFAULT NULL AFTER proof_required",
            'payment_proof_url' => "ALTER TABLE withdrawal_requests ADD COLUMN payment_proof_url VARCHAR(1000) NULL DEFAULT NULL AFTER payment_proof_path",
            'proof_expires_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_expires_at DATETIME NULL DEFAULT NULL AFTER payment_proof_path",
            'proof_uploaded_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_uploaded_at DATETIME NULL DEFAULT NULL AFTER proof_expires_at",
            'proof_overdue_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_overdue_at DATETIME NULL DEFAULT NULL AFTER proof_uploaded_at",
            'proof_reminder_12h_sent_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_reminder_12h_sent_at DATETIME NULL DEFAULT NULL AFTER proof_overdue_at",
            'proof_reminder_24h_sent_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_reminder_24h_sent_at DATETIME NULL DEFAULT NULL AFTER proof_reminder_12h_sent_at",
            'proof_reminder_36h_sent_at' => "ALTER TABLE withdrawal_requests ADD COLUMN proof_reminder_36h_sent_at DATETIME NULL DEFAULT NULL AFTER proof_reminder_24h_sent_at",
        ];
        foreach ($reqCryptoCols as $col => $sql) {
            if (!isset($cols[$col])) {
                @$conn->query($sql);
            }
        }

        $statusCol = strtolower((string) ($cols['status']['Type'] ?? ''));
        if (str_contains($statusCol, 'enum') && !str_contains($statusCol, 'expired')) {
            @$conn->query("ALTER TABLE withdrawal_requests MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending'");
        }

        $bankCols = [];
        $bres = @$conn->query('SHOW COLUMNS FROM banks');
        if ($bres) {
            while ($row = $bres->fetch_assoc()) {
                $bankCols[strtolower((string) ($row['Field'] ?? ''))] = true;
            }
        }
        if ($bankCols && empty($bankCols['is_active'])) {
            @$conn->query('ALTER TABLE banks ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1');
        }

        $pmCols = [];
        $pres = @$conn->query('SHOW COLUMNS FROM payment_methods');
        if ($pres) {
            while ($row = $pres->fetch_assoc()) {
                $pmCols[strtolower((string) ($row['Field'] ?? ''))] = true;
            }
        }
        if ($pmCols && empty($pmCols['country'])) {
            @$conn->query('ALTER TABLE payment_methods ADD COLUMN country VARCHAR(100) NULL DEFAULT NULL');
        }

        // Crypto catalog columns on payment_methods
        $pmCryptoCols = [
            'type' => "ALTER TABLE payment_methods ADD COLUMN type VARCHAR(50) NOT NULL DEFAULT 'fiat'",
            'min_amount_usd' => "ALTER TABLE payment_methods ADD COLUMN min_amount_usd DECIMAL(15,2) NOT NULL DEFAULT 100.00",
            'fee_percent' => "ALTER TABLE payment_methods ADD COLUMN fee_percent DECIMAL(5,2) NOT NULL DEFAULT 5.00",
            'networks' => "ALTER TABLE payment_methods ADD COLUMN networks TEXT NULL DEFAULT NULL",
        ];
        foreach ($pmCryptoCols as $col => $sql) {
            if ($pmCols && empty($pmCols[$col])) {
                @$conn->query($sql);
            }
        }

        // Ensure USDT method exists in payment_methods
        $defaultNetworksJson = json_encode([
            [
                'code' => 'TRC20',
                'address_hint' => 'T + 33 Base58 characters',
                'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$'
            ],
            [
                'code' => 'BEP20',
                'address_hint' => '0x + 40 hexadecimal characters',
                'address_regex' => '^0x[0-9a-fA-F]{40}$'
            ]
        ], JSON_UNESCAPED_SLASHES);

        $checkUsdt = @$conn->query("SELECT id FROM payment_methods WHERE UPPER(name) = 'USDT' LIMIT 1");
        if ($checkUsdt && $checkUsdt->num_rows > 0) {
            $uRow = $checkUsdt->fetch_assoc();
            $uid = (int) $uRow['id'];
            @$conn->query("UPDATE payment_methods SET is_active = 1, type = 'crypto', min_amount_usd = 100.00, fee_percent = 5.00, networks = '" . $conn->real_escape_string($defaultNetworksJson) . "' WHERE id = {$uid} AND (networks IS NULL OR networks = '')");
        } else {
            @$conn->query("INSERT INTO payment_methods (id, name, type, is_active, min_amount_usd, fee_percent, networks, image_path, country, created_at) VALUES (12, 'USDT', 'crypto', 1, 100.00, 5.00, '" . $conn->real_escape_string($defaultNetworksJson) . "', 'uploads/payment_methods/usdt.png', 'Global', NOW()) ON DUPLICATE KEY UPDATE is_active = 1, type = 'crypto', min_amount_usd = 100.00, fee_percent = 5.00");
        }

        $amCols = [];
        $ares = @$conn->query('SHOW COLUMNS FROM admin_messages');
        if ($ares) {
            while ($row = $ares->fetch_assoc()) {
                $amCols[strtolower((string) ($row['Field'] ?? ''))] = $row;
            }
        }
        if ($amCols && empty($amCols['metadata'])) {
            @$conn->query('ALTER TABLE admin_messages ADD COLUMN metadata LONGTEXT NULL DEFAULT NULL');
        }
        if ($amCols && empty($amCols['content'])) {
            @$conn->query('ALTER TABLE admin_messages ADD COLUMN content TEXT NULL DEFAULT NULL AFTER title');
        }
        if (!empty($amCols['message'])) {
            $msgNull = strtolower((string) ($amCols['message']['Null'] ?? ''));
            $msgDefault = $amCols['message']['Default'] ?? null;
            if ($msgNull === 'no' && $msgDefault === null) {
                @$conn->query('ALTER TABLE admin_messages MODIFY COLUMN message TEXT NULL DEFAULT NULL');
            }
        }

        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS withdrawal_records (
                    id INT NOT NULL AUTO_INCREMENT,
                    user_id INT NOT NULL,
                    amount DECIMAL(15,2) NOT NULL,
                    bank_name VARCHAR(100) NULL DEFAULT NULL,
                    account_number VARCHAR(100) NULL DEFAULT NULL,
                    processed_by INT NULL DEFAULT NULL,
                    status VARCHAR(30) DEFAULT 'completed',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
        }

        $recCols = [];
        try {
            $rres = $conn->query('SHOW COLUMNS FROM withdrawal_records');
            if ($rres) {
                while ($row = $rres->fetch_assoc()) {
                    $recCols[strtolower((string) ($row['Field'] ?? ''))] = true;
                }
            }
        } catch (Throwable $e) {
            $recCols = [];
        }
        $recordAlters = [
            'bank_name' => 'ALTER TABLE withdrawal_records ADD COLUMN bank_name VARCHAR(100) NULL DEFAULT NULL',
            'account_number' => 'ALTER TABLE withdrawal_records ADD COLUMN account_number VARCHAR(100) NULL DEFAULT NULL',
            'processed_by' => 'ALTER TABLE withdrawal_records ADD COLUMN processed_by INT NULL DEFAULT NULL',
        ];
        foreach ($recordAlters as $col => $sql) {
            if ($recCols && empty($recCols[$col])) {
                try {
                    $conn->query($sql);
                } catch (Throwable $e) {
                }
            }
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS user_withdrawal_accounts (
                id INT NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                bank_id INT NULL DEFAULT NULL,
                payment_method_id INT NULL DEFAULT NULL,
                payment_method_name VARCHAR(150) NULL DEFAULT NULL,
                user_account VARCHAR(255) NOT NULL,
                account_holder_name VARCHAR(255) NULL DEFAULT NULL,
                country VARCHAR(100) NULL DEFAULT NULL,
                network VARCHAR(32) NULL DEFAULT NULL,
                currency VARCHAR(16) NOT NULL DEFAULT 'USDT',
                wallet_address VARCHAR(255) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_uwa_user (user_id),
                KEY idx_uwa_bank (bank_id),
                KEY idx_uwa_pm (payment_method_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $uwaCols = [];
        try {
            $ures = $conn->query('SHOW COLUMNS FROM user_withdrawal_accounts');
            if ($ures) {
                while ($row = $ures->fetch_assoc()) {
                    $uwaCols[strtolower((string) ($row['Field'] ?? ''))] = true;
                }
            }
        } catch (Throwable $e) {
            $uwaCols = [];
        }
        $uwaCryptoCols = [
            'network' => 'ALTER TABLE user_withdrawal_accounts ADD COLUMN network VARCHAR(32) NULL DEFAULT NULL AFTER account_holder_name',
            'currency' => "ALTER TABLE user_withdrawal_accounts ADD COLUMN currency VARCHAR(16) NOT NULL DEFAULT 'USDT' AFTER network",
            'wallet_address' => 'ALTER TABLE user_withdrawal_accounts ADD COLUMN wallet_address VARCHAR(255) NULL DEFAULT NULL AFTER currency',
        ];
        foreach ($uwaCryptoCols as $col => $sql) {
            if ($uwaCols && empty($uwaCols[$col])) {
                try {
                    $conn->query($sql);
                } catch (Throwable $e) {
                }
            }
        }
        try {
            $idxRes = $conn->query("SHOW INDEX FROM user_withdrawal_accounts WHERE Key_name = 'unique_user_method'");
            if ($idxRes && $idxRes->num_rows === 0) {
                @$conn->query("ALTER TABLE user_withdrawal_accounts ADD UNIQUE KEY unique_user_method (user_id, payment_method_id)");
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('withdrawal_insert_history_record')) {
    /**
     * Log an approved withdrawal. Never throws — missing columns must not block approve.
     */
    function withdrawal_insert_history_record(mysqli $conn, int $requestId, int $adminId): void
    {
        if ($requestId <= 0) {
            return;
        }

        $cols = [];
        try {
            $res = $conn->query('SHOW COLUMNS FROM withdrawal_records');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $cols[strtolower((string) ($row['Field'] ?? ''))] = true;
                }
            }
        } catch (Throwable $e) {
            return;
        }
        if (empty($cols['user_id']) || empty($cols['amount'])) {
            return;
        }

        $fields = ['user_id', 'amount'];
        $select = ['wr.user_id', 'wr.amount'];
        if (!empty($cols['bank_name'])) {
            $fields[] = 'bank_name';
            $select[] = 'COALESCE(pm.name, b.name)';
        }
        if (!empty($cols['account_number'])) {
            $fields[] = 'account_number';
            $select[] = 'wr.user_account';
        }
        if (!empty($cols['processed_by'])) {
            $fields[] = 'processed_by';
            $select[] = (string) max(0, $adminId);
        }
        if (!empty($cols['created_at'])) {
            $fields[] = 'created_at';
            $select[] = 'NOW()';
        }

        $sql = 'INSERT INTO withdrawal_records (' . implode(', ', $fields) . ')
                SELECT ' . implode(', ', $select) . '
                FROM withdrawal_requests wr
                LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
                LEFT JOIN banks b ON wr.bank_id = b.id
                WHERE wr.id = ' . (int) $requestId;

        $hasSavepoint = false;
        try {
            $conn->query('SAVEPOINT wr_hist');
            $hasSavepoint = true;
        } catch (Throwable $e) {
        }
        try {
            $conn->query($sql);
        } catch (Throwable $e) {
            if ($hasSavepoint) {
                try {
                    $conn->query('ROLLBACK TO SAVEPOINT wr_hist');
                } catch (Throwable $ignored) {
                }
            }
        }
    }
}

if (!function_exists('withdrawal_cs_remaining_seconds')) {
    function withdrawal_cs_remaining_seconds(?string $expiresAt, string $status = 'pending', ?string $createdAt = null): int
    {
        if (strtolower(trim($status)) !== 'pending') {
            return 0;
        }
        $expiresAt = withdrawal_cs_resolve_expires_at($expiresAt, $createdAt, $status);
        if ($expiresAt === null || trim($expiresAt) === '') {
            return withdrawal_cs_ttl_seconds();
        }
        $ts = strtotime($expiresAt);
        if ($ts === false) {
            return withdrawal_cs_ttl_seconds();
        }
        return max(0, $ts - time());
    }
}

if (!function_exists('withdrawal_cs_resolve_expires_at')) {
    function withdrawal_cs_resolve_expires_at($expiresAt, $createdAt = null, string $status = 'pending'): ?string
    {
        $expiresAt = is_string($expiresAt) ? trim($expiresAt) : '';
        if ($expiresAt === '0000-00-00 00:00:00') {
            $expiresAt = '';
        }
        if ($expiresAt !== '' && strtotime($expiresAt) !== false && strtotime($expiresAt) > 0) {
            return $expiresAt;
        }
        if (strtolower(trim($status)) !== 'pending') {
            return $expiresAt !== '' ? $expiresAt : null;
        }
        $createdAt = is_string($createdAt) ? trim($createdAt) : '';
        $base = ($createdAt !== '' && strtotime($createdAt) !== false) ? strtotime($createdAt) : time();
        return date('Y-m-d H:i:s', $base + withdrawal_cs_ttl_seconds());
    }
}

if (!function_exists('withdrawal_cs_bill_metadata')) {
    function withdrawal_cs_bill_metadata(array $row): array
    {
        $status = strtolower(trim((string) ($row['status'] ?? 'pending')));
        $createdAt = (string) ($row['created_at'] ?? date('Y-m-d H:i:s'));
        $expiresAt = withdrawal_cs_resolve_expires_at($row['expires_at'] ?? null, $createdAt, $status);
        $requestId = (int) ($row['request_id'] ?? $row['id'] ?? 0);
        $amount = (float) ($row['amount'] ?? $row['reserved_amount'] ?? 0);
        $method = (string) ($row['payment_method_name'] ?? $row['payout_method_name'] ?? $row['bank_name'] ?? '');
        $holder = (string) ($row['account_holder_name'] ?? $row['payee_name'] ?? '');
        $account = (string) ($row['user_account'] ?? $row['account_number'] ?? '');
        $meta = [
            'type' => (string) ($row['notice_type'] ?? ''),
            'request_id' => $requestId,
            'bill_number' => (string) ($row['bill_number'] ?? withdrawal_cs_bill_number($requestId)),
            'amount' => $amount,
            'reserved_amount' => $amount,
            'payment_method_name' => $method,
            'account_holder_name' => $holder,
            'payee_name' => $holder,
            'user_account' => $account,
            'merchant_id' => (int) ($row['merchant_id'] ?? $row['seller_id'] ?? 0),
            'merchant_name' => (string) ($row['merchant_name'] ?? ''),
            'seller_id' => (int) ($row['merchant_id'] ?? $row['seller_id'] ?? 0),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'user_name' => (string) ($row['user_name'] ?? ''),
            'status' => $status !== '' ? $status : 'pending',
            'status_label' => (string) ($row['status_label'] ?? ''),
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'remaining_seconds' => withdrawal_cs_remaining_seconds($expiresAt, $status, $createdAt),
            'country' => (string) ($row['country'] ?? $row['payout_country'] ?? ''),
        ];
        if (!empty($row['reject_reason']) || !empty($row['rejection_reason'])) {
            $meta['reject_reason'] = (string) ($row['reject_reason'] ?? $row['rejection_reason']);
        }
        if (isset($row['seller_credit_amount'])) {
            $meta['seller_credit_amount'] = $row['seller_credit_amount'];
        }
        $meta['type'] = (string) ($row['notice_type'] ?? $meta['type'] ?? '');
        return $meta;
    }
}

if (!function_exists('withdrawal_cs_fcm_data')) {
    /**
     * FCM data values must be strings. Also send metadata JSON for Bill details.
     *
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    function withdrawal_cs_fcm_data(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($v === null) {
                $out[(string) $k] = '';
                continue;
            }
            if (is_bool($v)) {
                $out[(string) $k] = $v ? '1' : '0';
                continue;
            }
            if (is_array($v) || is_object($v)) {
                $out[(string) $k] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                continue;
            }
            $out[(string) $k] = (string) $v;
        }
        if (!isset($out['metadata'])) {
            $out['metadata'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        // FCM rejects reserved / invalid data keys such as message_type.
        if (isset($out['message_type'])) {
            if (!isset($out['msg_type'])) {
                $out['msg_type'] = $out['message_type'];
            }
            unset($out['message_type']);
        }
        return $out;
    }
}

if (!function_exists('withdrawal_cs_bill_number')) {
    function withdrawal_cs_bill_number($id): string
    {
        return 'WD-' . (int) $id;
    }
}

if (!function_exists('withdrawal_cs_reserved_amount')) {
    function withdrawal_cs_reserved_amount(mysqli $conn, int $userId): float
    {
        if ($userId <= 0) {
            return 0.0;
        }
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(amount), 0) AS reserved
             FROM withdrawal_requests
             WHERE status = 'pending' AND (user_id = ? OR user_id = (SELECT unique_user_id FROM users WHERE id = ? LIMIT 1))"
        );
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param('ii', $userId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (float) ($row['reserved'] ?? 0);
    }
}

if (!function_exists('withdrawal_cs_balance_fields')) {
    /**
     * Diamonds are deducted at request time, so diamond_coins is already available.
     *
     * @return array{diamond_coins:float,available_balance:float,reserved_amount:float,wallet_balance:float,minimum_amount:float,seller_percent:float}
     */
    function withdrawal_cs_balance_fields(mysqli $conn, int $userId, float $diamondCoins): array
    {
        $reserved = withdrawal_cs_reserved_amount($conn, $userId);
        $available = max(0.0, $diamondCoins);
        return [
            'diamond_coins' => $available,
            'available_balance' => $available,
            'reserved_amount' => $reserved,
            'wallet_balance' => $available + $reserved,
            'minimum_amount' => withdrawal_agent_minimum_amount(),
            'seller_percent' => withdrawal_configured_seller_percent(),
        ];
    }
}

if (!function_exists('merchant_withdrawal_normalize_status_filter')) {
    /** @return 'pending'|'all'|'approved'|'rejected'|'expired' */
    function merchant_withdrawal_normalize_status_filter($status): string
    {
        $status = strtolower(trim((string) $status));
        if ($status === 'completed') {
            $status = 'approved';
        }
        $allowed = ['pending', 'all', 'approved', 'rejected', 'expired'];
        return in_array($status, $allowed, true) ? $status : 'pending';
    }
}

if (!function_exists('merchant_withdrawal_status_sql')) {
    /**
     * Status filter for merchant list — approved tab includes approved + completed rows.
     *
     * @return array{clause:string,types:string,params:array<int|string>}
     */
    function merchant_withdrawal_status_sql(string $statusFilter): array
    {
        switch ($statusFilter) {
            case 'pending':
                return ['clause' => 'wr.status = ?', 'types' => 's', 'params' => ['pending']];
            case 'rejected':
                return ['clause' => 'wr.status = ?', 'types' => 's', 'params' => ['rejected']];
            case 'expired':
                return ['clause' => 'wr.status = ?', 'types' => 's', 'params' => ['expired']];
            case 'approved':
                return ['clause' => "wr.status IN ('approved', 'completed')", 'types' => '', 'params' => []];
            case 'all':
            default:
                return ['clause' => '1=1', 'types' => '', 'params' => []];
        }
    }
}

if (!function_exists('withdrawal_cs_enrich_row')) {
    function withdrawal_cs_enrich_row(array $row): array
    {
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        $createdAt = (string) ($row['created_at'] ?? '');
        $expiresAt = withdrawal_cs_resolve_expires_at($row['expires_at'] ?? null, $createdAt, $status);
        $row['bill_number'] = withdrawal_cs_bill_number($row['id'] ?? $row['request_id'] ?? 0);
        if (!isset($row['request_id']) && isset($row['id'])) {
            $row['request_id'] = (int) $row['id'];
        }
        $row['expires_at'] = $expiresAt;
        $row['remaining_seconds'] = withdrawal_cs_remaining_seconds($expiresAt, $status, $createdAt);
        if (!isset($row['amount']) || $row['amount'] === '' || $row['amount'] === null) {
            $row['amount'] = (float) ($row['reserved_amount'] ?? 0);
        } elseif (is_numeric($row['amount'])) {
            $amt = (float) $row['amount'];
            $row['amount'] = (floor($amt) == $amt) ? (int) $amt : $amt;
        }
        $row['reject_reason'] = (string) ($row['rejection_reason'] ?? $row['merchant_notes'] ?? $row['admin_notes'] ?? '');
        // Prefer stored payout / bank labels. payment_methods.id and banks.id are separate
        // sequences, so JOIN on payment_method_id can attach an India method (e.g. Gpay #1)
        // onto a Pakistan bank request (Jazz Cash #1).
        if (!empty($row['payout_method_name'])) {
            $row['payment_method_name'] = (string) $row['payout_method_name'];
        } elseif (!empty($row['bank_name'])) {
            $row['payment_method_name'] = (string) $row['bank_name'];
        }
        $row['payee_name'] = (string) ($row['account_holder_name'] ?? '');
        if (!empty($row['payout_country'])) {
            $row['country'] = (string) $row['payout_country'];
        } elseif (!empty($row['bank_country'])) {
            $row['country'] = (string) $row['bank_country'];
        } else {
            $row['country'] = (string) ($row['user_country'] ?? $row['country'] ?? '');
        }
        $ui = 'Pending';
        if ($status === 'approved' || $status === 'completed') {
            $ui = 'Completed';
        } elseif ($status === 'rejected') {
            $ui = 'Rejected';
        } elseif ($status === 'expired') {
            $ui = 'Expired';
        }
        $row['status_label'] = $ui;

        // Coin-seller withdrawal payment proof fields (48h window after Confirm)
        $proofStatus = strtolower(trim((string) ($row['proof_status'] ?? 'none')));
        if (!in_array($proofStatus, ['none', 'required', 'uploaded', 'overdue'], true)) {
            $proofStatus = 'none';
        }
        $proofPath = isset($row['payment_proof_path']) ? trim((string) $row['payment_proof_path']) : '';
        $storedProofUrl = isset($row['payment_proof_url']) ? trim((string) $row['payment_proof_url']) : '';
        $proofExpiresAt = isset($row['proof_expires_at']) && $row['proof_expires_at'] !== '' && $row['proof_expires_at'] !== '0000-00-00 00:00:00'
            ? (string) $row['proof_expires_at']
            : null;
        $proofUploadedAt = isset($row['proof_uploaded_at']) && $row['proof_uploaded_at'] !== '' && $row['proof_uploaded_at'] !== '0000-00-00 00:00:00'
            ? (string) $row['proof_uploaded_at']
            : null;
        $confirmedAt = isset($row['confirmed_at']) && $row['confirmed_at'] !== '' && $row['confirmed_at'] !== '0000-00-00 00:00:00'
            ? (string) $row['confirmed_at']
            : null;

        $row['proof_status'] = $proofStatus;
        $row['proof_required'] = intval($row['proof_required'] ?? 0);
        $row['payment_proof_url'] = $storedProofUrl !== ''
            ? $storedProofUrl
            : withdrawal_cs_proof_url($proofPath);
        $row['proof_expires_at'] = $proofExpiresAt;
        $row['proof_remaining_seconds'] = withdrawal_cs_proof_remaining_seconds($proofExpiresAt, $proofStatus);
        $row['proof_uploaded_at'] = $proofUploadedAt;
        $row['confirmed_at'] = $confirmedAt;
        $row['diamonds_locked'] = intval($row['diamonds_locked'] ?? 0);
        $row['withdraw_suspended'] = intval($row['withdraw_suspended'] ?? 0);
        $sellerStatusRaw = strtolower(trim((string) ($row['seller_status'] ?? 'active')));
        $row['seller_status'] = ($sellerStatusRaw === 'suspended') ? 'suspended' : 'active';

        // Crypto & fee normalization for USDT / cryptocurrency withdrawals
        $isCrypto = (!empty($row['network']) || !empty($row['wallet_address']) || (isset($row['gross_amount_usd']) && (float)$row['gross_amount_usd'] > 0)
            || (!empty($row['payout_method_name']) && stripos($row['payout_method_name'], 'USDT') !== false)
            || (!empty($row['payment_method_name']) && stripos($row['payment_method_name'], 'USDT') !== false));
        if ($isCrypto) {
            $network = (string) ($row['network'] ?? '');
            if ($network === '') {
                $checkStr = (string) ($row['payout_method_name'] ?? $row['payment_method_name'] ?? '');
                if (stripos($checkStr, 'BEP20') !== false) {
                    $network = 'BEP20';
                } elseif (stripos($checkStr, 'TRC20') !== false) {
                    $network = 'TRC20';
                } else {
                    $acc = (string) ($row['user_account'] ?? '');
                    $network = (str_starts_with($acc, '0x')) ? 'BEP20' : 'TRC20';
                }
            }
            $wallet = (string) (!empty($row['wallet_address']) ? $row['wallet_address'] : ($row['user_account'] ?? ''));
            $row['network'] = $network;
            $row['crypto_network'] = $network;
            $row['wallet_address'] = $wallet;
            $row['user_account'] = $wallet;
            $row['currency'] = (string) (!empty($row['currency']) ? $row['currency'] : 'USDT');
            $row['asset'] = (string) (!empty($row['currency']) ? $row['currency'] : 'USDT');

            $amountDiamonds = (float) ($row['amount'] ?? 0);
            $grossUsd = isset($row['gross_amount_usd']) && is_numeric($row['gross_amount_usd']) && (float) $row['gross_amount_usd'] > 0
                ? (float) $row['gross_amount_usd']
                : crypto_diamonds_to_usd($amountDiamonds);
            $feePct = isset($row['fee_percent']) && is_numeric($row['fee_percent']) && (float) $row['fee_percent'] >= 0
                ? (float) $row['fee_percent']
                : 3.0;
            $minUsd = isset($row['min_amount_usd']) && is_numeric($row['min_amount_usd']) && (float) $row['min_amount_usd'] > 0
                ? (float) $row['min_amount_usd']
                : 100.0;

            $split = crypto_calculate_withdrawal_split($grossUsd, $amountDiamonds, $feePct, $minUsd, $network, $wallet);
            $row['gross_amount_usd'] = $split['gross_amount_usd'];
            $row['net_amount_usd'] = $split['net_amount_usd'];
            $row['payout_to_user_usd'] = $split['payout_to_user_usd'];
            $row['fee_percent'] = $split['fee_percent'];
            $row['fee_amount_usd'] = $split['fee_amount_usd'];
            $row['company_fee_usd'] = $split['company_fee_usd'];
            $row['payout_to_company_usd'] = $split['payout_to_company_usd'];
            $row['min_amount_usd'] = $split['min_amount_usd'];
            $row['notify_coin_seller'] = 1;
            $row['notify_company_admin'] = 1;
            if (empty($row['payment_method_detail'])) {
                $row['payment_method_detail'] = $split['payment_method_detail'];
            }
        }

        return $row;
    }
}

if (!function_exists('withdrawal_cs_terminal_copy')) {
    /**
     * @return array{type:string,title:string,content:string,status:string,status_label:string}
     */
    function withdrawal_cs_terminal_copy(string $status, array $meta = []): array
    {
        $status = strtolower(trim($status));
        if ($status === 'completed') {
            $status = 'approved';
        }
        $amount = (float) ($meta['amount'] ?? 0);
        $amtTxt = number_format($amount, 0, '.', ',');
        $bill = (string) ($meta['bill_number'] ?? withdrawal_cs_bill_number($meta['request_id'] ?? 0));
        $userName = trim((string) ($meta['user_name'] ?? 'User'));
        if ($status === 'approved') {
            return [
                'type' => 'withdrawal_completed',
                'title' => 'Withdrawal Completed',
                'content' => 'Withdrawal ' . $bill . ' for ' . $userName . ' (' . $amtTxt . ' diamonds) is completed.',
                'status' => 'approved',
                'status_label' => 'Completed',
            ];
        }
        if ($status === 'rejected') {
            $reason = trim((string) ($meta['reject_reason'] ?? $meta['rejection_reason'] ?? ''));
            return [
                'type' => 'withdrawal_rejected',
                'title' => 'Withdrawal Rejected',
                'content' => 'Withdrawal ' . $bill . ' for ' . $userName . ' was rejected.'
                    . ($reason !== '' ? ' Reason: ' . $reason : ''),
                'status' => 'rejected',
                'status_label' => 'Rejected',
            ];
        }
        return [
            'type' => 'withdrawal_expired',
            'title' => 'Withdrawal Expired',
            'content' => 'Withdrawal ' . $bill . ' for ' . $userName . ' expired (not confirmed within 24 hours).',
            'status' => 'expired',
            'status_label' => 'Expired',
        ];
    }
}

if (!function_exists('withdrawal_cs_update_seller_notices')) {
    /**
     * Retire seller withdrawal_seller_request metadata so Confirm/Reject disappear
     * without overwriting its message_type/title/content.
     * On Confirm (approved), sends a separate withdrawal_completed Assistant message.
     *
     * @param array<string,mixed> $meta
     * @return array{updated:int,message_id?:int,fcm?:mixed}
     */
    function withdrawal_cs_update_seller_notices(
        mysqli $conn,
        int $sellerId,
        int $requestId,
        string $status,
        array $meta = []
    ): array {
        if ($sellerId <= 0 || $requestId <= 0) {
            return ['updated' => 0];
        }
        withdrawal_cs_ensure_schema($conn);
        $copy = withdrawal_cs_terminal_copy($status, $meta);
        $billNumber = (string) ($meta['bill_number'] ?? withdrawal_cs_bill_number($requestId));
        $metaPatch = [
            'request_id' => $requestId,
            'bill_number' => $billNumber,
            'status' => $copy['status'],
            'status_label' => $copy['status_label'],
            'remaining_seconds' => 0,
        ];
        if (!empty($meta['reject_reason'])) {
            $metaPatch['reject_reason'] = (string) $meta['reject_reason'];
        }

        $like1 = '%"request_id":' . (int) $requestId . '%';
        $like2 = '%"request_id":"' . (int) $requestId . '"%';
        $sql = "
            SELECT am.id, am.metadata
            FROM user_messages um
            INNER JOIN admin_messages am ON um.message_id = am.id
            WHERE um.user_id = " . (int) $sellerId . "
              AND am.message_type = 'withdrawal_seller_request'
              AND (
                  IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like1) . "'
                  OR IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like2) . "'
              )
        ";
        $res = @$conn->query($sql);
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }

        // Legacy notices (no metadata): match seller + created_at near the withdrawal request.
        if (empty($rows)) {
            $createdAt = (string) ($meta['created_at'] ?? '');
            $createdEsc = $conn->real_escape_string($createdAt);
            $timeSql = "
                SELECT am.id, am.metadata
                FROM user_messages um
                INNER JOIN admin_messages am ON um.message_id = am.id
                WHERE um.user_id = " . (int) $sellerId . "
                  AND am.message_type = 'withdrawal_seller_request'
            ";
            if ($createdAt !== '' && strtotime($createdAt) !== false) {
                $timeSql .= "
                  AND am.created_at BETWEEN DATE_SUB('{$createdEsc}', INTERVAL 5 MINUTE)
                                       AND DATE_ADD('{$createdEsc}', INTERVAL 5 MINUTE)
                ";
            }
            $timeSql .= " ORDER BY am.id DESC LIMIT 5";
            $tres = @$conn->query($timeSql);
            if ($tres) {
                while ($row = $tres->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        }

        $updated = 0;
        foreach ($rows as $row) {
            $mid = (int) ($row['id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $existingMeta = json_decode((string) ($row['metadata'] ?? ''), true);
            if (!is_array($existingMeta)) {
                $existingMeta = [];
            }
            $mergedMeta = array_merge($existingMeta, $metaPatch);
            $mergedMeta['type'] = 'withdrawal_seller_request';
            $mergedMeta['notice_type'] = 'withdrawal_seller_request';
            $mergedJson = json_encode($mergedMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $stmt = $conn->prepare("UPDATE admin_messages SET metadata = ? WHERE id = ?");
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('si', $mergedJson, $mid);
            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $updated++;
            }
            $stmt->close();
        }

        // Step 2 (Confirm): send a separate withdrawal_completed Assistant message for the seller.
        if ($copy['type'] === 'withdrawal_completed') {
            $existsSql = "
                SELECT am.id
                FROM user_messages um
                INNER JOIN admin_messages am ON um.message_id = am.id
                WHERE um.user_id = " . (int) $sellerId . "
                  AND am.message_type = 'withdrawal_completed'
                  AND (
                      IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like1) . "'
                      OR IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like2) . "'
                  )
                LIMIT 1
            ";
            $existsRes = @$conn->query($existsSql);
            $alreadySent = $existsRes && $existsRes->num_rows > 0;
            if (!$alreadySent) {
                $completedMeta = array_merge($meta, $metaPatch, [
                    'type' => 'withdrawal_completed',
                    'notice_type' => 'withdrawal_completed',
                ]);
                $notify = withdrawal_cs_notify(
                    $conn,
                    $sellerId,
                    'withdrawal_completed',
                    $copy['title'],
                    $copy['content'],
                    $completedMeta
                );
                return [
                    'updated' => $updated,
                    'message_id' => (int) ($notify['message_id'] ?? 0),
                    'fcm' => $notify['fcm'] ?? null,
                    'inserted' => !empty($notify['ok']),
                ];
            }
        }

        return ['updated' => $updated, 'message_id' => (int) ($rows[0]['id'] ?? 0)];
    }
}

if (!function_exists('withdrawal_cs_mark_proof_required_uploaded')) {
    /**
     * Update the original seller withdrawal_proof_required notice metadata after proof upload.
     * Does not create a second upload-required notice.
     */
    function withdrawal_cs_mark_proof_required_uploaded(
        mysqli $conn,
        int $sellerId,
        int $requestId,
        string $proofUrl,
        string $uploadedAt
    ): int {
        if ($sellerId <= 0 || $requestId <= 0) {
            return 0;
        }
        $like1 = '%"request_id":' . (int) $requestId . '%';
        $like2 = '%"request_id":"' . (int) $requestId . '"%';
        $sql = "
            SELECT am.id, am.metadata
            FROM user_messages um
            INNER JOIN admin_messages am ON um.message_id = am.id
            WHERE um.user_id = " . (int) $sellerId . "
              AND am.message_type = 'withdrawal_proof_required'
              AND (
                  IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like1) . "'
                  OR IFNULL(am.metadata, '') LIKE '" . $conn->real_escape_string($like2) . "'
              )
        ";
        $res = @$conn->query($sql);
        if (!$res) {
            return 0;
        }
        $updated = 0;
        while ($row = $res->fetch_assoc()) {
            $mid = (int) ($row['id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $existingMeta = json_decode((string) ($row['metadata'] ?? ''), true);
            if (!is_array($existingMeta)) {
                $existingMeta = [];
            }
            $mergedMeta = array_merge($existingMeta, [
                'type' => 'withdrawal_proof_required',
                'notice_type' => 'withdrawal_proof_required',
                'request_id' => $requestId,
                'proof_status' => 'uploaded',
                'proof_required' => 0,
                'proof_remaining_seconds' => 0,
                'payment_proof_url' => $proofUrl,
                'proof_uploaded_at' => $uploadedAt,
            ]);
            $mergedJson = json_encode($mergedMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $stmt = $conn->prepare("UPDATE admin_messages SET metadata = ? WHERE id = ?");
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('si', $mergedJson, $mid);
            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $updated++;
            }
            $stmt->close();
        }
        return $updated;
    }
}

if (!function_exists('withdrawal_cs_notify')) {
    /**
     * Private assistant + FCM. Does not appear in public admin feed.
     *
     * @param array<string,string> $data
     * @return array{ok:bool,message_id?:int,fcm?:mixed,error?:string}
     */
    function withdrawal_cs_notify(mysqli $conn, int $userId, string $messageType, string $title, string $content, array $data = []): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user'];
        }
        withdrawal_cs_ensure_schema($conn);

        $imagePath = trim((string) ($data['image_path'] ?? ''));
        $country = '';
        $isGlobal = 0;
        $metaJson = !empty($data) ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

        try {
            $hasMeta = false;
            $metaCheck = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
            if ($metaCheck && $metaCheck->num_rows > 0) {
                $hasMeta = true;
            }

            $msg = null;
            if ($hasMeta) {
                $msg = $conn->prepare("
                    INSERT INTO admin_messages
                        (message_type, title, content, message, image_path, country, is_global, metadata, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                if ($msg) {
                    $msg->bind_param('ssssssis', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal, $metaJson);
                }
            }

            if (!$msg) {
                $msg = $conn->prepare("
                    INSERT INTO admin_messages
                        (message_type, title, content, message, image_path, country, is_global, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                if ($msg) {
                    $msg->bind_param('ssssssi', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal);
                }
            }

            if (!$msg) {
                return ['ok' => false, 'error' => $conn->error];
            }

            if (!$msg->execute()) {
                $err = $msg->error;
                $msg->close();
                return ['ok' => false, 'error' => $err];
            }
            $mid = (int) $msg->insert_id;
            $msg->close();

            @$conn->query(
                "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
                 target_type = 'user',
                 metadata = '" . $conn->real_escape_string((string) $metaJson) . "'
                 WHERE id = " . (int) $mid
            );

            $um = $conn->prepare('INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())');
            if ($um) {
                $um->bind_param('ii', $userId, $mid);
                $um->execute();
                $um->close();
            }

            $fcm = null;
            $fcmFile = __DIR__ . '/fcm_send_helper.php';
            $cfgFile = __DIR__ . '/fcm_config.php';
            if (is_file($cfgFile)) {
                require_once $cfgFile;
            }
            if (is_file($fcmFile)) {
                require_once $fcmFile;
            }
            if (function_exists('send_fcm_to_user')) {
                $payload = withdrawal_cs_fcm_data(array_merge([
                    'type' => 'assistant',
                    'message_type' => $messageType,
                    'message_id' => (string) $mid,
                    'sender_id' => '0',
                    'sender_name' => 'Swan Star Assistant',
                    'title' => $title,
                    'body' => $content,
                ], $data));
                try {
                    $fcm = send_fcm_to_user($conn, $userId, $title, $content, $payload);
                } catch (Throwable $e) {
                    $fcm = ['ok' => false, 'message' => $e->getMessage()];
                }
            }

            return ['ok' => true, 'message_id' => $mid, 'fcm' => $fcm, 'title' => $title, 'content' => $content];
        } catch (Throwable $e) {
            error_log('withdrawal_cs_notify error: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('withdrawal_cs_expire_due')) {
    /**
     * Auto-reject expired coin-seller pending requests and refund reserved diamonds.
     *
     * @return array{expired:int,refunded:float}
     */
    function withdrawal_cs_expire_due(mysqli $conn, int $limit = 100): array
    {
        withdrawal_cs_ensure_schema($conn);
        $limit = max(1, min(500, $limit));
        $sql = "
            SELECT wr.id, wr.user_id, wr.amount, wr.created_at, wr.expires_at,
                   wr.payout_method_name, wr.account_holder_name, wr.user_account,
                   wr.merchant_id, wr.payout_country, u.id AS resolved_user_id,
                   u.name AS user_name
            FROM withdrawal_requests wr
            LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
            WHERE wr.request_type = 'coin_seller'
              AND wr.status = 'pending'
              AND wr.expires_at IS NOT NULL
              AND wr.expires_at < NOW()
            ORDER BY wr.id ASC
            LIMIT {$limit}
        ";
        $res = $conn->query($sql);
        $expired = 0;
        $refunded = 0.0;
        if (!$res) {
            return ['expired' => 0, 'refunded' => 0.0];
        }

        while ($row = $res->fetch_assoc()) {
            $requestId = (int) ($row['id'] ?? 0);
            $amount = (float) ($row['amount'] ?? 0);
            $hostId = (int) ($row['resolved_user_id'] ?? $row['user_id'] ?? 0);
            if ($requestId <= 0) {
                continue;
            }

            $conn->begin_transaction();
            try {
                $upd = $conn->prepare(
                    "UPDATE withdrawal_requests
                     SET status = 'expired',
                         rejection_reason = IF(rejection_reason IS NULL OR rejection_reason = '', 'Expired: seller did not confirm within 24 hours', rejection_reason),
                         processed_at = NOW()
                     WHERE id = ? AND request_type = 'coin_seller' AND status = 'pending'"
                );
                $upd->bind_param('i', $requestId);
                $upd->execute();
                $changed = $upd->affected_rows > 0;
                $upd->close();
                if (!$changed) {
                    $conn->rollback();
                    continue;
                }
                if ($hostId > 0 && $amount > 0) {
                    withdrawal_refund_user_balance_on_reject($conn, $hostId, $amount);
                    $refunded += $amount;
                }
                $conn->commit();
                $expired++;
                $expiredMeta = withdrawal_cs_bill_metadata([
                    'notice_type' => 'withdrawal_expired',
                    'request_id' => $requestId,
                    'id' => $requestId,
                    'amount' => $amount,
                    'user_id' => $hostId,
                    'user_name' => (string) ($row['user_name'] ?? ''),
                    'merchant_id' => (int) ($row['merchant_id'] ?? 0),
                    'payment_method_name' => (string) ($row['payout_method_name'] ?? ''),
                    'account_holder_name' => (string) ($row['account_holder_name'] ?? ''),
                    'user_account' => (string) ($row['user_account'] ?? ''),
                    'status' => 'expired',
                    'status_label' => 'Expired',
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'expires_at' => (string) ($row['expires_at'] ?? ''),
                    'country' => (string) ($row['payout_country'] ?? ''),
                ]);
                withdrawal_cs_notify(
                    $conn,
                    $hostId,
                    'withdrawal_expired',
                    'Withdrawal Expired',
                    'Your withdrawal request #' . $requestId . ' expired because the seller did not confirm within 24 hours. Diamonds have been refunded.',
                    $expiredMeta
                );
                $sellerId = (int) ($row['merchant_id'] ?? 0);
                if ($sellerId > 0) {
                    withdrawal_cs_update_seller_notices($conn, $sellerId, $requestId, 'expired', $expiredMeta);
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('withdrawal_cs_expire_due #' . $requestId . ': ' . $e->getMessage());
            }
        }

        return ['expired' => $expired, 'refunded' => $refunded];
    }
}

if (!function_exists('withdrawal_cs_save_payment_proof')) {
    /**
     * Validate and save uploaded coin-seller withdrawal payment proof image.
     *
     * @return array{ok:bool,path?:string,url?:string,error?:string}
     */
    function withdrawal_cs_save_payment_proof(string $fileKey = 'payment_proof'): array
    {
        if (empty($_FILES[$fileKey]) || !is_array($_FILES[$fileKey])) {
            return ['ok' => false, 'error' => 'payment_proof image file is required'];
        }
        $file = $_FILES[$fileKey];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed (code ' . intval($file['error'] ?? -1) . ')'];
        }
        $size = intval($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Image file must be between 1 byte and 5 MB'];
        }
        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['ok' => false, 'error' => 'Invalid uploaded file'];
        }
        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'Only JPG, JPEG, PNG, and WEBP images are allowed'];
        }
        $imgInfo = @getimagesize($tmpName);
        if ($imgInfo === false) {
            return ['ok' => false, 'error' => 'Uploaded file is not a valid image'];
        }
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array(strtolower((string) ($imgInfo['mime'] ?? '')), $allowedMime, true)) {
            return ['ok' => false, 'error' => 'Unsupported image MIME type'];
        }

        $dir = __DIR__ . '/uploads/withdrawal_proofs';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Failed to create upload directory'];
        }
        $filename = 'proof_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $filename;
        if (!@move_uploaded_file($tmpName, $dest)) {
            return ['ok' => false, 'error' => 'Failed to save uploaded image'];
        }
        $relPath = 'uploads/withdrawal_proofs/' . $filename;
        return [
            'ok' => true,
            'path' => $relPath,
            'url' => withdrawal_cs_proof_url($relPath),
        ];
    }
}

if (!function_exists('withdrawal_cs_expire_due_proofs')) {
    /**
     * Mark overdue coin-seller withdrawal proofs (>48h after Confirm) and immediately
     * lock the seller's diamonds/coins, suspend withdrawals, and suspend the seller.
     *
     * @return array{overdue:int,suspended:int}
     */
    function withdrawal_cs_expire_due_proofs(mysqli $conn, int $limit = 100): array
    {
        withdrawal_cs_ensure_schema($conn);
        if (function_exists('coin_seller_ensure_schema')) {
            coin_seller_ensure_schema($conn);
        }
        $limit = max(1, min(500, $limit));
        $sql = "
            SELECT wr.id, wr.merchant_id, wr.user_id, wr.amount, wr.confirmed_at, wr.proof_expires_at,
                   wr.payout_method_name, wr.account_holder_name, wr.user_account, wr.payout_country,
                   u.name AS user_name
            FROM withdrawal_requests wr
            LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
            WHERE wr.request_type = 'coin_seller'
              AND wr.status IN ('approved', 'completed')
              AND wr.proof_status = 'required'
              AND wr.proof_expires_at IS NOT NULL
              AND wr.proof_expires_at < NOW()
            ORDER BY wr.id ASC
            LIMIT {$limit}
        ";
        $res = @$conn->query($sql);
        if (!$res) {
            return ['overdue' => 0, 'suspended' => 0];
        }

        $overdue = 0;
        $suspended = 0;
        while ($row = $res->fetch_assoc()) {
            $requestId = (int) ($row['id'] ?? 0);
            $sellerId = (int) ($row['merchant_id'] ?? 0);
            if ($requestId <= 0 || $sellerId <= 0) {
                continue;
            }

            $conn->begin_transaction();
            try {
                $upd = $conn->prepare(
                    "UPDATE withdrawal_requests
                     SET proof_status = 'overdue',
                         proof_overdue_at = NOW()
                     WHERE id = ?
                       AND request_type = 'coin_seller'
                       AND status IN ('approved', 'completed')
                       AND proof_status = 'required'"
                );
                if (!$upd) {
                    $conn->rollback();
                    continue;
                }
                $upd->bind_param('i', $requestId);
                $upd->execute();
                $changed = $upd->affected_rows > 0;
                $upd->close();
                if (!$changed) {
                    $conn->rollback();
                    continue;
                }

                $lock = $conn->prepare(
                    "UPDATE users
                     SET diamonds_locked = 1,
                         coins_locked = 1,
                         withdraw_suspended = 1,
                         seller_status = 'suspended',
                         updated_at = NOW()
                     WHERE id = ?"
                );
                if ($lock) {
                    $lock->bind_param('i', $sellerId);
                    $lock->execute();
                    $lock->close();
                }

                $conn->commit();
                $overdue++;
                $suspended++;

                $billNumber = withdrawal_cs_bill_number($requestId);
                $overdueMeta = [
                    'type' => 'withdrawal_proof_overdue',
                    'notice_type' => 'withdrawal_proof_overdue',
                    'request_id' => $requestId,
                    'bill_number' => $billNumber,
                    'amount' => (float) ($row['amount'] ?? 0),
                    'payment_method_name' => (string) ($row['payout_method_name'] ?? ''),
                    'account_holder_name' => (string) ($row['account_holder_name'] ?? ''),
                    'user_account' => (string) ($row['user_account'] ?? ''),
                    'proof_status' => 'overdue',
                    'proof_expires_at' => (string) ($row['proof_expires_at'] ?? ''),
                    'seller_status' => 'suspended',
                    'diamonds_locked' => 1,
                    'coins_locked' => 1,
                    'withdraw_suspended' => 1,
                ];
                withdrawal_cs_notify(
                    $conn,
                    $sellerId,
                    'withdrawal_proof_overdue',
                    'Payment proof overdue — account suspended',
                    'Payment proof was not uploaded within 48 hours for ' . $billNumber . '. Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.',
                    $overdueMeta
                );
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('withdrawal_cs_expire_due_proofs #' . $requestId . ': ' . $e->getMessage());
            }
        }

        return ['overdue' => $overdue, 'suspended' => $suspended];
    }
}

if (!function_exists('withdrawal_cs_send_due_proof_reminders')) {
    /**
     * Send each seller reminder once while a coin-seller proof is still required.
     *
     * @return array{sent:int}
     */
    function withdrawal_cs_send_due_proof_reminders(mysqli $conn, int $limit = 100): array
    {
        withdrawal_cs_ensure_schema($conn);
        $limit = max(1, min(500, $limit));
        $sent = 0;
        $reminders = [
            12 => 'proof_reminder_12h_sent_at',
            24 => 'proof_reminder_24h_sent_at',
            36 => 'proof_reminder_36h_sent_at',
        ];

        foreach ($reminders as $hours => $sentColumn) {
            $sql = "
                SELECT id, merchant_id, amount, confirmed_at, proof_expires_at
                FROM withdrawal_requests
                WHERE request_type = 'coin_seller'
                  AND status IN ('approved', 'completed')
                  AND proof_status = 'required'
                  AND confirmed_at IS NOT NULL
                  AND proof_expires_at > NOW()
                  AND confirmed_at <= DATE_SUB(NOW(), INTERVAL {$hours} HOUR)
                  AND {$sentColumn} IS NULL
                ORDER BY id ASC
                LIMIT {$limit}
            ";
            $res = $conn->query($sql);
            if (!$res) {
                error_log('withdrawal_cs_send_due_proof_reminders query failed: ' . $conn->error);
                continue;
            }

            while ($row = $res->fetch_assoc()) {
                $requestId = (int) ($row['id'] ?? 0);
                $sellerId = (int) ($row['merchant_id'] ?? 0);
                if ($requestId <= 0 || $sellerId <= 0) {
                    continue;
                }

                $conn->begin_transaction();
                try {
                    $claim = $conn->prepare(
                        "UPDATE withdrawal_requests
                         SET {$sentColumn} = NOW()
                         WHERE id = ?
                           AND request_type = 'coin_seller'
                           AND status IN ('approved', 'completed')
                           AND proof_status = 'required'
                           AND proof_expires_at > NOW()
                           AND confirmed_at <= DATE_SUB(NOW(), INTERVAL {$hours} HOUR)
                           AND {$sentColumn} IS NULL"
                    );
                    if (!$claim) {
                        $conn->rollback();
                        error_log('withdrawal_cs_send_due_proof_reminders prepare failed: ' . $conn->error);
                        continue;
                    }
                    $claim->bind_param('i', $requestId);
                    if (!$claim->execute()) {
                        $error = $claim->error;
                        $claim->close();
                        $conn->rollback();
                        error_log('withdrawal_cs_send_due_proof_reminders claim failed #' . $requestId . ': ' . $error);
                        continue;
                    }
                    $claimed = $claim->affected_rows > 0;
                    $claim->close();
                    if (!$claimed) {
                        $conn->rollback();
                        continue;
                    }

                    $billNumber = withdrawal_cs_bill_number($requestId);
                    $expiresAt = (string) ($row['proof_expires_at'] ?? '');
                    $remaining = withdrawal_cs_proof_remaining_seconds($expiresAt, 'required');
                    $title = 'Payment proof reminder';
                    $body = 'Reminder: upload payment proof for ' . $billNumber
                        . ' within the remaining time. If you do not upload it within 48 hours, your diamonds will be locked and withdrawals will be suspended.';

                    if (!$conn->commit()) {
                        error_log('withdrawal_cs_send_due_proof_reminders commit failed #' . $requestId . ': ' . $conn->error);
                        continue;
                    }

                    // Push-only FCM reminder: do NOT create Assistant reminder messages.
                    $cfgFile = __DIR__ . '/fcm_config.php';
                    $fcmFile = __DIR__ . '/fcm_send_helper.php';
                    if (is_file($cfgFile)) {
                        require_once $cfgFile;
                    }
                    if (is_file($fcmFile)) {
                        require_once $fcmFile;
                    }
                    if (function_exists('send_fcm_to_user')) {
                        $payload = withdrawal_cs_fcm_data([
                            'type' => 'withdrawal_proof_reminder',
                            'title' => $title,
                            'body' => $body,
                            'request_id' => $requestId,
                            'bill_number' => $billNumber,
                            'proof_expires_at' => $expiresAt,
                            'proof_remaining_seconds' => $remaining,
                        ]);
                        try {
                            send_fcm_to_user($conn, $sellerId, $title, $body, $payload);
                        } catch (Throwable $e) {
                            error_log('withdrawal_cs_send_due_proof_reminders FCM error #' . $requestId . ': ' . $e->getMessage());
                        }
                    }
                    $sent++;
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('withdrawal_cs_send_due_proof_reminders #' . $requestId . ': ' . $e->getMessage());
                }
            }
        }

        return ['sent' => $sent];
    }
}

if (!function_exists('withdrawal_cs_normalize_catalog_method')) {
    /**
     * Normalize catalog payment method for USDT and crypto fields.
     * Enforces fallbacks: TRC20 and BEP20 if networks missing, $100 if min missing, 5% if fee missing.
     */
    function withdrawal_cs_normalize_catalog_method(array $method): array
    {
        $type = strtolower(trim((string)($method['type'] ?? '')));
        $name = strtoupper(trim((string)($method['name'] ?? '')));
        $isCrypto = ($type === 'crypto' || $name === 'USDT' || !empty($method['networks']));

        if ($isCrypto) {
            $method['type'] = 'crypto';
            if (!isset($method['min_amount_usd']) || !is_numeric($method['min_amount_usd'])) {
                $method['min_amount_usd'] = 100.0;
            } else {
                $method['min_amount_usd'] = (float) $method['min_amount_usd'];
            }
            if (!isset($method['fee_percent']) || !is_numeric($method['fee_percent'])) {
                $method['fee_percent'] = 3.0;
            } else {
                $method['fee_percent'] = (float) $method['fee_percent'];
            }

            $networks = $method['networks'] ?? null;
            if (is_string($networks)) {
                $decoded = json_decode($networks, true);
                if (is_array($decoded)) {
                    $networks = $decoded;
                } elseif (str_contains($networks, ',')) {
                    $networks = array_map('trim', explode(',', $networks));
                }
            }

            if (empty($networks) || !is_array($networks)) {
                $networks = [
                    [
                        'code' => 'TRC20',
                        'address_hint' => 'T + 33 Base58 characters',
                        'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$',
                    ],
                    [
                        'code' => 'BEP20',
                        'address_hint' => '0x + 40 hexadecimal characters',
                        'address_regex' => '^0x[0-9a-fA-F]{40}$',
                    ],
                ];
            } else {
                $normalizedNets = [];
                foreach ($networks as $net) {
                    if (is_string($net)) {
                        $code = strtoupper(trim($net));
                        $normalizedNets[] = [
                            'code' => $code,
                            'address_hint' => $code === 'TRC20' ? 'T + 33 Base58 characters' : '0x + 40 hexadecimal characters',
                            'address_regex' => $code === 'TRC20' ? '^T[1-9A-HJ-NP-Za-km-z]{33}$' : '^0x[0-9a-fA-F]{40}$',
                        ];
                    } elseif (is_array($net) && !empty($net['code'])) {
                        $code = strtoupper(trim($net['code']));
                        $normalizedNets[] = [
                            'code' => $code,
                            'address_hint' => $net['address_hint'] ?? ($code === 'TRC20' ? 'T + 33 Base58 characters' : '0x + 40 hexadecimal characters'),
                            'address_regex' => $net['address_regex'] ?? ($code === 'TRC20' ? '^T[1-9A-HJ-NP-Za-km-z]{33}$' : '^0x[0-9a-fA-F]{40}$'),
                        ];
                    }
                }
                if (!empty($normalizedNets)) {
                    $networks = $normalizedNets;
                }
            }
            $method['networks'] = $networks;
        }
        return $method;
    }
}

if (!function_exists('withdrawal_cs_load_catalog_method')) {
    function withdrawal_cs_load_catalog_method(?mysqli $conn, int $bankId, int $paymentMethodId = 0): array
    {
        if ($conn !== null && $bankId > 0) {
            $stmt = $conn->prepare('SELECT id, name, logo, country FROM banks WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $bankId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return [
                        'bank_id' => (int) $row['id'],
                        'payment_method_id' => 0,
                        'name' => (string) ($row['name'] ?? ''),
                        'country' => (string) ($row['country'] ?? ''),
                        'logo' => (string) ($row['logo'] ?? ''),
                    ];
                }
            }
        }
        if ($conn !== null && $paymentMethodId > 0) {
            $stmt = $conn->prepare('SELECT * FROM payment_methods WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $paymentMethodId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $networks = null;
                    if (!empty($row['networks'])) {
                        $networks = is_array($row['networks']) ? $row['networks'] : json_decode((string)$row['networks'], true);
                    }
                    return withdrawal_cs_normalize_catalog_method([
                        'bank_id' => 0,
                        'payment_method_id' => (int) $row['id'],
                        'name' => (string) ($row['name'] ?? ''),
                        'country' => (string) ($row['country'] ?? ''),
                        'logo' => (string) ($row['image_path'] ?? ''),
                        'type' => (string) ($row['type'] ?? (strtoupper((string)($row['name'] ?? '')) === 'USDT' ? 'crypto' : 'fiat')),
                        'min_amount_usd' => isset($row['min_amount_usd']) && is_numeric($row['min_amount_usd']) ? (float)$row['min_amount_usd'] : 100.0,
                        'fee_percent' => isset($row['fee_percent']) && is_numeric($row['fee_percent']) ? (float)$row['fee_percent'] : 3.0,
                        'networks' => $networks,
                    ]);
                }
            }
        }
        // Fallback for USDT catalog ID 12 or when requested
        if ($bankId === 12 || $paymentMethodId === 12) {
            if ($conn !== null) {
                $check = @$conn->query("SELECT * FROM payment_methods WHERE id = 12 OR UPPER(name) = 'USDT' LIMIT 1");
                if ($check && $check->num_rows > 0) {
                    $row = $check->fetch_assoc();
                    $networks = null;
                    if (!empty($row['networks'])) {
                        $networks = is_array($row['networks']) ? $row['networks'] : json_decode((string)$row['networks'], true);
                    }
                    return withdrawal_cs_normalize_catalog_method([
                        'id' => (int) $row['id'],
                        'bank_id' => 0,
                        'payment_method_id' => (int) $row['id'],
                        'name' => (string) ($row['name'] ?? 'USDT'),
                        'country' => (string) ($row['country'] ?? 'Global'),
                        'logo' => (string) ($row['image_path'] ?? 'uploads/payment_methods/usdt.png'),
                        'type' => 'crypto',
                        'is_active' => (int) ($row['is_active'] ?? 1),
                        'min_amount_usd' => isset($row['min_amount_usd']) && is_numeric($row['min_amount_usd']) ? (float)$row['min_amount_usd'] : 100.0,
                        'fee_percent' => isset($row['fee_percent']) && is_numeric($row['fee_percent']) ? (float)$row['fee_percent'] : 3.0,
                        'networks' => $networks,
                    ]);
                }
            }
            return withdrawal_cs_normalize_catalog_method([
                'id' => 12,
                'bank_id' => 0,
                'payment_method_id' => 12,
                'name' => 'USDT',
                'country' => 'Global',
                'logo' => 'uploads/payment_methods/usdt.png',
                'type' => 'crypto',
                'is_active' => 1,
                'min_amount_usd' => 100.0,
                'fee_percent' => 3.0,
                'networks' => [
                    [
                        'code' => 'TRC20',
                        'address_hint' => 'T + 33 Base58 characters',
                        'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$'
                    ],
                    [
                        'code' => 'BEP20',
                        'address_hint' => '0x + 40 hexadecimal characters',
                        'address_regex' => '^0x[0-9a-fA-F]{40}$'
                    ]
                ],
            ]);
        }
        return [];
    }
}

if (!function_exists('withdrawal_cs_resolve_catalog_ids')) {
    /**
     * banks.id and payment_methods.id are independent. Apps often send the same
     * numeric id as both bank_id and payment_method_id (Jazz Cash bank #1 + Gpay PM #1).
     *
     * @return array{0:int,1:int}
     */
    function withdrawal_cs_resolve_catalog_ids(mysqli $conn, int $bankId, int $pmId): array
    {
        $bank = $bankId > 0 ? withdrawal_cs_load_catalog_method($conn, $bankId, 0) : [];
        $pm = $pmId > 0 ? withdrawal_cs_load_catalog_method($conn, 0, $pmId) : [];
        if ($bankId > 0 && empty($bank['name'])) {
            $bankId = 0;
        }
        if ($pmId > 0 && empty($pm['name'])) {
            $pmId = 0;
        }
        if ($bankId > 0 && $pmId > 0) {
            $bankName = strtolower(trim((string) ($bank['name'] ?? '')));
            $pmName = strtolower(trim((string) ($pm['name'] ?? '')));
            if ($bankName === '' || $pmName === '' || $bankName !== $pmName) {
                $pmId = 0;
            }
        }
        return [$bankId, $pmId];
    }
}

if (!function_exists('withdrawal_cs_load_saved_account')) {
    function withdrawal_cs_load_saved_account(
        mysqli $conn,
        int $userId,
        int $bankId,
        int $paymentMethodId,
        int $accountId = 0,
        string $userAccount = '',
        string $methodName = ''
    ): ?array {
        if ($userId <= 0) {
            return null;
        }

        // 1. By explicit account row ID
        if ($accountId > 0) {
            $stmt = $conn->prepare('SELECT * FROM user_withdrawal_accounts WHERE id = ? AND user_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('ii', $accountId, $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        // 2. By bankId: check if bankId is either user_withdrawal_accounts.id (from get_banks payload) OR catalog bank_id
        if ($bankId > 0) {
            $stmt = $conn->prepare(
                'SELECT * FROM user_withdrawal_accounts WHERE user_id = ? AND (id = ? OR bank_id = ?) ORDER BY (id = ?) DESC, id DESC LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('iiii', $userId, $bankId, $bankId, $bankId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        // 3. By paymentMethodId: check if paymentMethodId is either row id OR payment_method_id
        if ($paymentMethodId > 0) {
            $stmt = $conn->prepare(
                'SELECT * FROM user_withdrawal_accounts WHERE user_id = ? AND (id = ? OR payment_method_id = ?) ORDER BY (id = ?) DESC, id DESC LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('iiii', $userId, $paymentMethodId, $paymentMethodId, $paymentMethodId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        // 4. By user_account / wallet_address
        $userAccount = trim($userAccount);
        if ($userAccount !== '') {
            $stmt = $conn->prepare(
                'SELECT * FROM user_withdrawal_accounts WHERE user_id = ? AND (user_account = ? OR wallet_address = ?) ORDER BY id DESC LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('iss', $userId, $userAccount, $userAccount);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        // 5. By payment_method_name (normalized without spaces/case)
        $methodName = trim($methodName);
        if ($methodName !== '') {
            $norm = strtolower(str_replace(' ', '', $methodName));
            $stmt = $conn->prepare(
                "SELECT * FROM user_withdrawal_accounts 
                 WHERE user_id = ? AND (
                     LOWER(REPLACE(payment_method_name, ' ', '')) = ?
                     OR (payment_method_name IS NOT NULL AND LOWER(payment_method_name) LIKE CONCAT('%', ?, '%'))
                 ) ORDER BY id DESC LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param('iss', $userId, $norm, $methodName);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        return null;
    }
}

if (!function_exists('withdrawal_cs_get_banks_payload')) {
    function withdrawal_cs_get_banks_payload(mysqli $conn, string $country, int $userId): array
    {
        withdrawal_cs_ensure_schema($conn);
        $country = trim($country);
        $banks = [];
        $sql = 'SELECT id, name, logo, country FROM banks WHERE 1=1';
        $hasActive = false;
        $col = @$conn->query("SHOW COLUMNS FROM banks LIKE 'is_active'");
        if ($col && $col->num_rows > 0) {
            $sql .= ' AND is_active = 1';
            $hasActive = true;
        }
        if ($country !== '') {
            $esc = $conn->real_escape_string($country);
            $sql .= " AND (country IS NULL OR country = '' OR LOWER(country) = LOWER('{$esc}'))";
        }
        $sql .= ' ORDER BY name ASC';
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $banks[] = [
                    'id' => (int) $row['id'],
                    'bank_id' => (int) $row['id'],
                    'payment_method_id' => 0,
                    'name' => (string) ($row['name'] ?? ''),
                    'payment_method_name' => (string) ($row['name'] ?? ''),
                    'logo' => (string) ($row['logo'] ?? ''),
                    'bank_logo' => (string) ($row['logo'] ?? ''),
                    'country' => (string) ($row['country'] ?? ''),
                    'source' => 'banks',
                ];
            }
        }

        $methods = [];
        $pmSql = 'SELECT * FROM payment_methods WHERE is_active = 1';
        $pmCols = @$conn->query("SHOW COLUMNS FROM payment_methods LIKE 'country'");
        if ($country !== '' && $pmCols && $pmCols->num_rows > 0) {
            $esc = $conn->real_escape_string($country);
            $pmSql .= " AND (country IS NULL OR country = '' OR LOWER(country) = 'global' OR LOWER(country) = LOWER('{$esc}'))";
        }
        $pmSql .= ' ORDER BY name ASC';
        $pmRes = @$conn->query($pmSql);
        $hasUsdtMethod = false;
        if ($pmRes) {
            while ($row = $pmRes->fetch_assoc()) {
                $isCrypto = (($row['type'] ?? '') === 'crypto' || strtoupper((string)($row['name'] ?? '')) === 'USDT');
                $methodItem = [
                    'id' => (int) $row['id'],
                    'bank_id' => 0,
                    'payment_method_id' => (int) $row['id'],
                    'name' => (string) ($row['name'] ?? ''),
                    'payment_method_name' => (string) ($row['name'] ?? ''),
                    'logo' => (string) ($row['image_path'] ?? ''),
                    'country' => (string) ($row['country'] ?? ''),
                    'source' => 'payment_methods',
                ];
                if ($isCrypto) {
                    $hasUsdtMethod = true;
                    $methodItem['type'] = 'crypto';
                    $methodItem['is_active'] = 1;
                    $methodItem['min_amount_usd'] = isset($row['min_amount_usd']) && is_numeric($row['min_amount_usd']) ? (float)$row['min_amount_usd'] : 100.0;
                    $methodItem['fee_percent'] = isset($row['fee_percent']) && is_numeric($row['fee_percent']) ? (float)$row['fee_percent'] : 3.0;
                    $networks = null;
                    if (!empty($row['networks'])) {
                        $networks = is_array($row['networks']) ? $row['networks'] : json_decode((string)$row['networks'], true);
                    }
                    if (empty($networks) || !is_array($networks)) {
                        $networks = [
                            [
                                'code' => 'TRC20',
                                'address_hint' => 'T + 33 Base58 characters',
                                'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$'
                            ],
                            [
                                'code' => 'BEP20',
                                'address_hint' => '0x + 40 hexadecimal characters',
                                'address_regex' => '^0x[0-9a-fA-F]{40}$'
                            ]
                        ];
                    }
                    $methodItem['networks'] = $networks;
                    if (empty($methodItem['logo'])) {
                        $methodItem['logo'] = 'https://swanstarvoice.online/uploads/payment_methods/usdt.png';
                    } elseif (!str_starts_with($methodItem['logo'], 'http')) {
                        $methodItem['logo'] = 'https://swanstarvoice.online/' . ltrim($methodItem['logo'], '/');
                    }
                }
                $methods[] = $methodItem;
            }
        }

        // Guaranteed active USDT catalog method if not in database
        if (!$hasUsdtMethod) {
            $defaultUsdt = [
                'id' => 12,
                'bank_id' => 0,
                'payment_method_id' => 12,
                'name' => 'USDT',
                'payment_method_name' => 'USDT',
                'type' => 'crypto',
                'is_active' => 1,
                'logo' => 'https://swanstarvoice.online/uploads/payment_methods/usdt.png',
                'min_amount_usd' => 100.0,
                'fee_percent' => 3.0,
                'networks' => [
                    [
                        'code' => 'TRC20',
                        'address_hint' => 'T + 33 Base58 characters',
                        'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$'
                    ],
                    [
                        'code' => 'BEP20',
                        'address_hint' => '0x + 40 hexadecimal characters',
                        'address_regex' => '^0x[0-9a-fA-F]{40}$'
                    ]
                ],
                'country' => 'Global',
                'source' => 'payment_methods',
            ];
            $methods[] = $defaultUsdt;
        }

        $saved = [];
        if ($userId > 0) {
            $methodLogos = [];
            foreach ($methods as $m) {
                if (!empty($m['logo'])) {
                    $methodLogos['pm_' . $m['id']] = $m['logo'];
                    $methodLogos['name_' . strtolower(trim((string)$m['name']))] = $m['logo'];
                }
            }
            foreach ($banks as $b) {
                if (!empty($b['logo'])) {
                    $methodLogos['bank_' . $b['id']] = $b['logo'];
                    $methodLogos['name_' . strtolower(trim((string)$b['name']))] = $b['logo'];
                }
            }

            $acc = $conn->prepare(
                'SELECT * FROM user_withdrawal_accounts WHERE user_id = ? ORDER BY id DESC'
            );
            if ($acc) {
                $acc->bind_param('i', $userId);
                $acc->execute();
                $ares = $acc->get_result();
                $seenMethodKeys = [];
                while ($row = $ares->fetch_assoc()) {
                    $rowPmId = $row['payment_method_id'] !== null ? (int) $row['payment_method_id'] : null;
                    $rowBankId = $row['bank_id'] !== null ? (int) $row['bank_id'] : null;
                    $rowName = (string) ($row['payment_method_name'] ?? '');
                    $isCrypto = ($rowPmId === 12 || stripos($rowName, 'USDT') !== false || !empty($row['network']));

                    // One row per user + payment method deduplication for clean list
                    $dedupKey = $isCrypto ? 'pm_usdt' : ($rowPmId ? 'pm_' . $rowPmId : ($rowBankId ? 'bank_' . $rowBankId : 'name_' . strtolower($rowName)));
                    if (isset($seenMethodKeys[$dedupKey])) {
                        continue;
                    }
                    $seenMethodKeys[$dedupKey] = true;

                    // Logo resolution
                    $logoUrl = '';
                    if ($rowPmId && isset($methodLogos['pm_' . $rowPmId])) {
                        $logoUrl = $methodLogos['pm_' . $rowPmId];
                    } elseif ($rowBankId && isset($methodLogos['bank_' . $rowBankId])) {
                        $logoUrl = $methodLogos['bank_' . $rowBankId];
                    } elseif ($rowName !== '' && isset($methodLogos['name_' . strtolower(trim($rowName))])) {
                        $logoUrl = $methodLogos['name_' . strtolower(trim($rowName))];
                    } elseif ($isCrypto) {
                        $logoUrl = 'https://swanstarvoice.online/uploads/payment_methods/usdt.png';
                    }
                    if ($logoUrl !== '' && !str_starts_with($logoUrl, 'http')) {
                        $logoUrl = 'https://swanstarvoice.online/' . ltrim($logoUrl, '/');
                    }

                    $pmIdDisplay = $rowPmId ?? ($isCrypto ? 12 : ($rowBankId ?? (int)$row['id']));
                    $holder = (string) ($row['account_holder_name'] ?? '');
                    $wallet = (string) (!empty($row['wallet_address']) ? $row['wallet_address'] : ($row['user_account'] ?? ''));

                    $savedItem = [
                        'id' => (int) $row['id'],
                        'bank_id' => (int) $row['id'], // Satisfies models expecting bank_id to match user account row id
                        'payment_method_id' => $pmIdDisplay,
                        'catalog_bank_id' => $rowBankId,
                        'catalog_payment_method_id' => $rowPmId,
                        'name' => $rowName,
                        'payment_method_name' => $rowName,
                        'user_account' => (string) ($row['user_account'] ?? ''),
                        'account_holder_name' => $holder,
                        'payee_name' => $holder,
                        'payee' => $holder,
                        'logo' => $logoUrl,
                        'country' => (string) ($row['country'] ?? ''),
                        'user_id' => (int) $row['user_id'],
                    ];
                    if ($isCrypto) {
                        $net = (string) ($row['network'] ?? '');
                        if ($net === '') {
                            $net = str_starts_with((string)$row['user_account'], '0x') ? 'BEP20' : 'TRC20';
                        }
                        $savedItem['network'] = $net;
                        $savedItem['crypto_network'] = $net;
                        $savedItem['currency'] = (string) ($row['currency'] ?? 'USDT');
                        $savedItem['asset'] = (string) ($row['currency'] ?? 'USDT');
                        $savedItem['wallet_address'] = $wallet;
                        if ($savedItem['payee'] === '') {
                            $savedItem['payee'] = $net;
                        }
                    }
                    $saved[] = $savedItem;
                }
                $acc->close();
            }
        }

        $catalog = $banks;
        $seen = [];
        foreach ($catalog as $item) {
            $key = strtolower(trim((string) ($item['name'] ?? ''))) . '|' . strtolower(trim((string) ($item['country'] ?? '')));
            if ($key !== '|') {
                $seen[$key] = true;
            }
        }
        foreach ($methods as $method) {
            $key = strtolower(trim((string) ($method['name'] ?? ''))) . '|' . strtolower(trim((string) ($method['country'] ?? '')));
            if ($key === '|' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $catalog[] = $method;
        }

        return [
            'banks' => $catalog,
            'methods' => $methods,
            'saved_accounts' => $saved,
            'user_accounts' => $saved,
            'bank_details_required' => true,
            'country' => $country,
        ];
    }
}

if (!function_exists('withdrawal_cs_add_saved_account')) {
    /**
     * @return array{ok:bool,message:string,data?:array,code?:string}
     */
    function withdrawal_cs_add_saved_account(mysqli $conn, int $userId, array $input): array
    {
        withdrawal_cs_ensure_schema($conn);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Valid user_id is required'];
        }
        $bankId = (int) ($input['bank_id'] ?? 0);
        $pmId = (int) ($input['payment_method_id'] ?? 0);
        [$bankId, $pmId] = withdrawal_cs_resolve_catalog_ids($conn, $bankId, $pmId);
        $userAccount = trim((string) ($input['user_account'] ?? $input['wallet_address'] ?? $input['account_number'] ?? ''));
        $walletAddress = trim((string) ($input['wallet_address'] ?? $userAccount));
        if ($userAccount === '' && $walletAddress !== '') {
            $userAccount = $walletAddress;
        }

        $network = strtoupper(trim((string) ($input['network'] ?? $input['crypto_network'] ?? '')));
        $asset = strtoupper(trim((string) ($input['asset'] ?? $input['currency'] ?? '')));
        $holder = trim((string) ($input['account_holder_name'] ?? $input['payee_name'] ?? $input['payee'] ?? ''));
        $country = trim((string) ($input['country'] ?? ''));
        $methodName = trim((string) ($input['name'] ?? $input['payment_method_name'] ?? $input['bank_name'] ?? ''));

        // If client sends 0 for both ids or method is USDT by name/asset
        if ($bankId <= 0 && $pmId <= 0) {
            if ($asset === 'USDT' || stripos($methodName, 'USDT') !== false || $network !== '') {
                $pmId = 12;
            } else {
                return ['ok' => false, 'message' => 'bank_id or payment_method_id is required', 'code' => 'method_required'];
            }
        }
        if ($userAccount === '') {
            return ['ok' => false, 'message' => 'user_account is required', 'code' => 'account_required'];
        }

        $catalog = withdrawal_cs_load_catalog_method($conn, $bankId, $pmId);
        if (!$catalog && ($bankId === 12 || $pmId === 12 || $asset === 'USDT' || stripos($methodName, 'USDT') !== false)) {
            $catalog = [
                'bank_id' => 0,
                'payment_method_id' => 12,
                'name' => 'USDT',
                'type' => 'crypto',
                'country' => 'Global',
            ];
        }
        if (!$catalog) {
            return ['ok' => false, 'message' => 'Payment method not found', 'code' => 'method_not_found'];
        }

        $isCrypto = (($catalog['type'] ?? '') === 'crypto' || strtoupper((string)($catalog['name'] ?? '')) === 'USDT'
            || $asset === 'USDT' || stripos($methodName, 'USDT') !== false || $network !== '');

        if ($isCrypto) {
            if ($asset === '') {
                $asset = 'USDT';
            }
            if ($network === '') {
                if (str_starts_with($userAccount, '0x')) {
                    $network = 'BEP20';
                } elseif (str_starts_with($userAccount, 'T')) {
                    $network = 'TRC20';
                } else {
                    $network = 'TRC20';
                }
            }
            if ($holder === '') {
                $holder = $network;
            }
            if ($methodName === '' || $methodName === 'USDT') {
                $methodName = 'USDT ' . $network;
            }

            // Server-side address validation
            $val = crypto_validate_wallet_address($network, $userAccount);
            if (!$val['ok']) {
                return [
                    'ok' => false,
                    'message' => $val['message'],
                    'code' => 'invalid_wallet_address',
                ];
            }
        }

        if ($methodName === '') {
            $methodName = $catalog['name'];
        }
        if ($country === '') {
            $country = (string) ($catalog['country'] ?? '');
        }
        $bankId = (int) (($catalog['bank_id'] ?? 0) ?: $bankId);
        $pmId = (int) (($catalog['payment_method_id'] ?? 0) ?: $pmId);

        $savedAccountId = (int) ($input['saved_account_id'] ?? $input['account_id'] ?? 0);
        $existingRowId = 0;

        if ($savedAccountId > 0) {
            $chk = $conn->prepare("SELECT id FROM user_withdrawal_accounts WHERE id = ? AND user_id = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("ii", $savedAccountId, $userId);
                $chk->execute();
                $cres = $chk->get_result();
                if ($crow = $cres->fetch_assoc()) {
                    $existingRowId = (int)$crow['id'];
                }
                $chk->close();
            }
        }

        // If no explicit saved_account_id was passed, check if the user already has a row for this payment method
        if ($existingRowId <= 0) {
            if ($isCrypto) {
                $findStmt = $conn->prepare("
                    SELECT id FROM user_withdrawal_accounts 
                    WHERE user_id = ? AND (payment_method_id = 12 OR UPPER(payment_method_name) LIKE '%USDT%' OR currency = 'USDT')
                    ORDER BY id DESC LIMIT 1
                ");
                if ($findStmt) {
                    $findStmt->bind_param("i", $userId);
                }
            } elseif ($pmId > 0) {
                $findStmt = $conn->prepare("
                    SELECT id FROM user_withdrawal_accounts 
                    WHERE user_id = ? AND payment_method_id = ?
                    ORDER BY id DESC LIMIT 1
                ");
                if ($findStmt) {
                    $findStmt->bind_param("ii", $userId, $pmId);
                }
            } elseif ($bankId > 0) {
                $findStmt = $conn->prepare("
                    SELECT id FROM user_withdrawal_accounts 
                    WHERE user_id = ? AND bank_id = ?
                    ORDER BY id DESC LIMIT 1
                ");
                if ($findStmt) {
                    $findStmt->bind_param("ii", $userId, $bankId);
                }
            } else {
                $findStmt = $conn->prepare("
                    SELECT id FROM user_withdrawal_accounts 
                    WHERE user_id = ? AND LOWER(payment_method_name) = LOWER(?)
                    ORDER BY id DESC LIMIT 1
                ");
                if ($findStmt) {
                    $findStmt->bind_param("is", $userId, $methodName);
                }
            }

            if (isset($findStmt) && $findStmt) {
                $findStmt->execute();
                $mRes = $findStmt->get_result();
                if ($mRow = $mRes->fetch_assoc()) {
                    $existingRowId = (int)$mRow['id'];
                }
                $findStmt->close();
            }
        }

        $currencyVal = $asset !== '' ? $asset : ($isCrypto ? 'USDT' : '');
        $savedMessage = 'Payout account saved';

        if ($existingRowId > 0) {
            // Update the existing row for this payment method (does not touch other methods)
            $stmt = $conn->prepare(
                "UPDATE user_withdrawal_accounts
                 SET bank_id = NULLIF(?, 0), payment_method_id = NULLIF(?, 0), payment_method_name = ?,
                     user_account = ?, account_holder_name = ?, country = ?, network = ?, currency = ?, wallet_address = ?,
                     updated_at = NOW()
                 WHERE id = ? AND user_id = ?"
            );
            if ($stmt) {
                $stmt->bind_param('iisssssssii', $bankId, $pmId, $methodName, $userAccount, $holder, $country, $network, $currencyVal, $walletAddress, $existingRowId, $userId);
                if (!$stmt->execute()) {
                    $err = $stmt->error;
                    $stmt->close();
                    return ['ok' => false, 'message' => $err !== '' ? $err : 'Failed to update account'];
                }
                $stmt->close();
            }
            $id = $existingRowId;
            $savedMessage = 'Payout account updated';
        } else {
            // Insert a new row for this payment method
            $stmt = $conn->prepare(
                "INSERT INTO user_withdrawal_accounts
                    (user_id, bank_id, payment_method_id, payment_method_name, user_account, account_holder_name, country, network, currency, wallet_address)
                 VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmt) {
                $stmt = $conn->prepare(
                    "INSERT INTO user_withdrawal_accounts
                        (user_id, bank_id, payment_method_id, payment_method_name, user_account, account_holder_name, country)
                     VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?)"
                );
                if (!$stmt) {
                    return ['ok' => false, 'message' => 'Failed to save account'];
                }
                $stmt->bind_param('iiissss', $userId, $bankId, $pmId, $methodName, $userAccount, $holder, $country);
            } else {
                $stmt->bind_param('iiisssssss', $userId, $bankId, $pmId, $methodName, $userAccount, $holder, $country, $network, $currencyVal, $walletAddress);
            }

            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                return ['ok' => false, 'message' => $err !== '' ? $err : 'Failed to save account'];
            }
            $id = (int) $stmt->insert_id;
            $stmt->close();
        }

        $logoUrl = (string) ($catalog['logo'] ?? $catalog['image_path'] ?? '');
        if ($isCrypto && $logoUrl === '') {
            $logoUrl = 'https://swanstarvoice.online/uploads/payment_methods/usdt.png';
        } elseif ($logoUrl !== '' && !str_starts_with($logoUrl, 'http')) {
            $logoUrl = 'https://swanstarvoice.online/' . ltrim($logoUrl, '/');
        }

        return [
            'ok' => true,
            'message' => $savedMessage,
            'data' => [
                'id' => $id,
                'bank_id' => $id, // Must be user payout row id for Flutter models
                'saved_account_id' => $id,
                'account_id' => $id,
                'user_id' => $userId,
                'payment_method_id' => $pmId > 0 ? $pmId : ($bankId > 0 ? $bankId : 12),
                'catalog_bank_id' => $bankId > 0 ? $bankId : null,
                'catalog_payment_method_id' => $pmId > 0 ? $pmId : null,
                'payment_method_name' => $methodName,
                'name' => $methodName,
                'user_account' => $userAccount,
                'wallet_address' => $walletAddress,
                'account_holder_name' => $holder,
                'payee_name' => $holder,
                'payee' => $holder,
                'country' => $country,
                'network' => $network,
                'crypto_network' => $network,
                'currency' => $currencyVal !== '' ? $currencyVal : 'USDT',
                'asset' => $currencyVal !== '' ? $currencyVal : 'USDT',
                'logo' => $logoUrl,
            ],
        ];
    }
}

if (!function_exists('withdrawal_cs_delete_saved_account')) {
    function withdrawal_cs_delete_saved_account(mysqli $conn, int $userId, int $accountId): array
    {
        withdrawal_cs_ensure_schema($conn);
        if ($userId <= 0 || $accountId <= 0) {
            return ['ok' => false, 'message' => 'user_id and account id are required'];
        }
        $stmt = $conn->prepare('DELETE FROM user_withdrawal_accounts WHERE id = ? AND user_id = ?');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Failed to delete account'];
        }
        $stmt->bind_param('ii', $accountId, $userId);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();
        if (!$ok) {
            return ['ok' => false, 'message' => 'Saved account not found'];
        }
        return ['ok' => true, 'message' => 'Payout account deleted'];
    }
}

if (!function_exists('withdrawal_cs_create_pending')) {
    /**
     * Create a pending coin-seller withdrawal. Does not credit the seller.
     *
     * @return array{ok:bool,message:string,code?:string,http?:int,data?:array}
     */
    function withdrawal_cs_create_pending(mysqli $conn, array $input): array
    {
        withdrawal_cs_ensure_schema($conn);
        if (!function_exists('coin_seller_fetch')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
        }
        coin_seller_ensure_schema($conn);
        withdrawal_cs_expire_due($conn, 50);

        $userId = (int) ($input['user_id'] ?? 0);
        $merchantId = (int) ($input['merchant_id'] ?? $input['seller_id'] ?? 0);
        $amount = (float) str_replace(',', '', (string) ($input['amount'] ?? 0));
        $bankId = (int) ($input['bank_id'] ?? 0);
        $pmId = (int) ($input['payment_method_id'] ?? 0);
        $accountId = (int) ($input['account_id'] ?? $input['saved_account_id'] ?? $input['id'] ?? 0);
        $userAccount = trim((string) ($input['user_account'] ?? $input['account_number'] ?? $input['wallet_address'] ?? $input['account_no'] ?? $input['bank_account'] ?? ''));
        $holder = trim((string) ($input['account_holder_name'] ?? $input['payee_name'] ?? $input['payee'] ?? $input['account_title'] ?? ''));
        $country = trim((string) ($input['country'] ?? ''));
        $methodName = trim((string) ($input['payment_method_name'] ?? $input['name'] ?? $input['bank_name'] ?? $input['payout_method_name'] ?? $input['payment_method'] ?? ''));

        if ($userId <= 0 || $merchantId <= 0 || $amount <= 0) {
            return ['ok' => false, 'message' => 'user_id, merchant_id/seller_id and amount are required'];
        }
        if (function_exists('withdrawal_validate_minimum')) {
            $minCheck = withdrawal_validate_minimum($amount, null, 'coin_seller');
            if (empty($minCheck['ok'])) {
                return [
                    'ok' => false,
                    'message' => $minCheck['message'] ?? 'Withdrawal below minimum',
                    'code' => $minCheck['code'] ?? 'withdrawal_below_minimum',
                    'data' => [
                        'minimum_amount' => $minCheck['min'] ?? withdrawal_agent_minimum_amount(),
                        'requested_amount' => $amount,
                    ],
                ];
            }
        }
        if (is_file(__DIR__ . '/user_exchange_helper.php')) {
            require_once __DIR__ . '/user_exchange_helper.php';
        }
        $wdDeny = function_exists('user_feature_block_deny') ? user_feature_block_deny($conn, $userId, 'withdraw') : null;
        if ($wdDeny !== null) {
            return ['ok' => false, 'message' => $wdDeny['message'], 'code' => 'withdraw_blocked', 'http' => 403, 'data' => $wdDeny];
        }
        if (function_exists('withdrawal_channel_deny')) {
            $chDeny = withdrawal_channel_deny('coin_seller', $conn);
            if ($chDeny !== null) {
                return [
                    'ok' => false,
                    'message' => $chDeny['message'],
                    'code' => $chDeny['code'] ?? 'coin_seller_withdraw_disabled',
                    'http' => (int) ($chDeny['http'] ?? 403),
                    'data' => $chDeny['data'] ?? null,
                ];
            }
        }
        // Self-withdrawal allowed: Super, Global, and Merchant sellers may select themselves.

        $seller = coin_seller_fetch($conn, $merchantId);
        if (!$seller || !coin_seller_is_active($seller)) {
            return ['ok' => false, 'message' => 'Invalid or inactive Super Coins Seller', 'code' => 'invalid_seller'];
        }
        $sellerType = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        if ($sellerType === 'normal') {
            return [
                'ok' => false,
                'message' => 'Select a Super, Global, or Merchant coin seller. Normal sellers cannot process withdrawals.',
                'code' => 'normal_seller_withdrawal_denied',
            ];
        }

        $userStmt = $conn->prepare('SELECT id, name, username, country FROM users WHERE id = ? LIMIT 1');
        $userStmt->bind_param('i', $userId);
        $userStmt->execute();
        $userRow = $userStmt->get_result()->fetch_assoc();
        $userStmt->close();
        if (!$userRow) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        $userName = trim((string) ($userRow['name'] ?? $userRow['username'] ?? 'User'));
        $userCountry = trim((string) ($userRow['country'] ?? ''));
        $gate = coin_seller_can_process_withdrawal($seller, $userCountry, $country);
        if (!$gate['ok']) {
            return ['ok' => false, 'message' => $gate['message'], 'code' => $gate['code'] ?? null];
        }

        // If client sent bank_id matching the user's saved account primary key ID, treat it as accountId
        if ($accountId <= 0 && $bankId > 0) {
            $chkAcc = $conn->prepare('SELECT id FROM user_withdrawal_accounts WHERE id = ? AND user_id = ? LIMIT 1');
            if ($chkAcc) {
                $chkAcc->bind_param('ii', $bankId, $userId);
                $chkAcc->execute();
                if ($chkAcc->get_result()->fetch_assoc()) {
                    $accountId = $bankId;
                }
                $chkAcc->close();
            }
        }

        $saved = withdrawal_cs_load_saved_account($conn, $userId, $bankId, $pmId, $accountId, $userAccount, $methodName);
        if (!$saved && $userAccount === '') {
            return [
                'ok' => false,
                'message' => 'Save a payout account for this method before withdrawing',
                'code' => 'saved_account_required',
            ];
        }
        if ($saved) {
            if ($bankId <= 0 || ($accountId > 0 && $bankId === $accountId)) {
                $bankId = (int) ($saved['bank_id'] ?? 0);
            }
            if ($pmId <= 0 || ($accountId > 0 && $pmId === $accountId)) {
                $pmId = (int) ($saved['payment_method_id'] ?? 0);
            }
            if ($userAccount === '') {
                $userAccount = (string) ($saved['user_account'] ?? '');
            }
            if ($holder === '') {
                $holder = (string) ($saved['account_holder_name'] ?? '');
            }
            if ($methodName === '') {
                $methodName = (string) ($saved['payment_method_name'] ?? '');
            }
            if ($country === '') {
                $country = (string) ($saved['country'] ?? '');
            }
            [$bankId, $pmId] = withdrawal_cs_resolve_catalog_ids($conn, $bankId, $pmId);
        } else {
            [$bankId, $pmId] = withdrawal_cs_resolve_catalog_ids($conn, $bankId, $pmId);
        }

        // If catalog IDs still 0, try to resolve from catalog by method name (e.g. Jazz Cash, Easypaisa)
        if ($bankId <= 0 && $pmId <= 0 && $methodName !== '') {
            $mNorm = strtolower(str_replace(' ', '', $methodName));
            $bStmt = $conn->prepare("SELECT id, name, country FROM banks WHERE LOWER(REPLACE(name, ' ', '')) = ? LIMIT 1");
            if ($bStmt) {
                $bStmt->bind_param('s', $mNorm);
                $bStmt->execute();
                $bRow = $bStmt->get_result()->fetch_assoc();
                $bStmt->close();
                if ($bRow) {
                    $bankId = (int) $bRow['id'];
                    if ($country === '') {
                        $country = (string) ($bRow['country'] ?? '');
                    }
                }
            }
            if ($bankId <= 0) {
                $pStmt = $conn->prepare("SELECT id, name, country FROM payment_methods WHERE LOWER(REPLACE(name, ' ', '')) = ? LIMIT 1");
                if ($pStmt) {
                    $pStmt->bind_param('s', $mNorm);
                    $pStmt->execute();
                    $pRow = $pStmt->get_result()->fetch_assoc();
                    $pStmt->close();
                    if ($pRow) {
                        $pmId = (int) $pRow['id'];
                        if ($country === '') {
                            $country = (string) ($pRow['country'] ?? '');
                        }
                    }
                }
            }
        }

        $catalog = withdrawal_cs_load_catalog_method($conn, $bankId, $pmId);
        if (!$catalog && ($bankId === 12 || $pmId === 12 || (!empty($input['asset']) && strtoupper((string)$input['asset']) === 'USDT') || stripos($methodName, 'USDT') !== false)) {
            $catalog = [
                'bank_id' => 0,
                'payment_method_id' => 12,
                'name' => 'USDT',
                'type' => 'crypto',
                'min_amount_usd' => 100.0,
                'fee_percent' => 5.0,
                'country' => 'Global',
            ];
        }
        if ($methodName === '' && $catalog) {
            $methodName = $catalog['name'];
        }
        if ($country === '' && $catalog) {
            $country = $catalog['country'];
        }
        if ($country === '') {
            $country = $userCountry;
        }
        if ($userAccount === '' || ($bankId <= 0 && $pmId <= 0 && $methodName === '')) {
            return [
                'ok' => false,
                'message' => 'bank_id (or payment_method_id) and a saved payout account are required',
                'code' => 'payout_details_required',
            ];
        }

        // Crypto & USDT Detection
        $isCrypto = (($catalog && (($catalog['type'] ?? '') === 'crypto' || strtoupper((string)($catalog['name'] ?? '')) === 'USDT'))
            || (!empty($saved['network']))
            || (!empty($input['network']) || !empty($input['crypto_network']) || !empty($input['wallet_address']) || !empty($input['gross_amount_usd']))
            || ($methodName !== '' && (stripos($methodName, 'USDT') !== false || stripos($methodName, 'crypto') !== false)));

        $cryptoData = null;
        if ($isCrypto) {
            $network = strtoupper(trim((string)($input['network'] ?? $input['crypto_network'] ?? ($saved['network'] ?? ''))));
            $walletAddress = trim((string)($input['wallet_address'] ?? $userAccount));
            if ($userAccount === '' && $walletAddress !== '') {
                $userAccount = $walletAddress;
            }
            if ($network === '') {
                if (str_starts_with($userAccount, '0x')) {
                    $network = 'BEP20';
                } elseif (str_starts_with($userAccount, 'T')) {
                    $network = 'TRC20';
                } else {
                    $network = 'TRC20';
                }
            }
            if ($holder === '') {
                $holder = $network;
            }
            $minUsd = isset($catalog['min_amount_usd']) && is_numeric($catalog['min_amount_usd'])
                ? (float) $catalog['min_amount_usd']
                : floatval($input['min_amount_usd'] ?? 100.0);
            $storedFeePercent = isset($catalog['fee_percent']) && is_numeric($catalog['fee_percent'])
                ? (float) $catalog['fee_percent']
                : (crypto_extract_fee_percent($input, 3.0) ?? 3.0);

            $split = crypto_calculate_withdrawal_split(0.0, $amount, $storedFeePercent, $minUsd, $network, $userAccount);
            $usdMismatch = crypto_client_usd_mismatch($input, $split);
            if ($usdMismatch !== null) {
                return [
                    'ok' => false,
                    'message' => 'USDT amount does not match the current diamond rate',
                    'code' => 'usdt_rate_mismatch',
                    'data' => [
                        'field' => $usdMismatch,
                        'gross_amount_usd' => $split['gross_amount_usd'],
                        'requested_diamonds' => $amount,
                    ],
                ];
            }
            if (!$split['is_valid_min']) {
                return [
                    'ok' => false,
                    'message' => "Minimum withdrawal amount is " . number_format($minUsd, 2) . " USD (" . number_format($split['min_diamonds'], 2) . " diamonds)",
                    'code' => 'withdrawal_below_minimum',
                    'data' => [
                        'min_amount_usd' => $minUsd,
                        'min_diamonds' => $split['min_diamonds'],
                        'gross_amount_usd' => $split['gross_amount_usd'],
                        'requested_diamonds' => $amount,
                    ]
                ];
            }

            // Server-side address validation
            $val = crypto_validate_wallet_address($network, $userAccount);
            if (!$val['ok']) {
                return [
                    'ok' => false,
                    'message' => $val['message'],
                    'code' => 'invalid_wallet_address',
                ];
            }

            // Client may send custom detail format
            if (!empty($input['payment_method_detail'])) {
                $split['payment_method_detail'] = trim((string)$input['payment_method_detail']);
            }
            $amount = (float)$split['amount_diamonds'];
            $methodName = 'USDT ' . $network;
            $cryptoData = $split;
        }

        $creditFields = withdrawal_seller_credit_api_fields($amount);
        $ttl = withdrawal_cs_ttl_seconds();

        $conn->begin_transaction();
        try {
            $coin = $conn->prepare('SELECT diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
            $coin->bind_param('i', $userId);
            $coin->execute();
            $coinRow = $coin->get_result()->fetch_assoc();
            $coin->close();
            $available = (float) ($coinRow['diamond_coins'] ?? 0);
            if ($available < $amount) {
                $conn->rollback();
                return [
                    'ok' => false,
                    'message' => 'Insufficient available diamonds. Available: ' . $available,
                    'code' => 'insufficient_balance',
                    'data' => ['available_balance' => $available, 'requested' => $amount],
                ];
            }

            $bankIdIns = $bankId > 0 ? $bankId : 0;
            $pmIdIns = $pmId > 0 ? $pmId : 0;
            $requestType = 'coin_seller';
            $status = 'pending';

            if ($cryptoData) {
                $noticeText = $userName . ' requested a withdrawal of ' . number_format($amount, 0, '.', ',') . ' diamonds ($' . number_format($cryptoData['gross_amount_usd'], 2) . ' USD). Send ' . number_format($cryptoData['net_amount_usd'], 2) . ' USDT (' . $cryptoData['network'] . ') to ' . $cryptoData['wallet_address'] . '. Company fee: ' . number_format($cryptoData['company_fee_usd'], 2) . ' USDT.';
                $stmt = $conn->prepare(
                    "INSERT INTO withdrawal_requests
                        (user_id, bank_id, payment_method_id, amount, diamond_amount, user_account, account_number, account_holder_name,
                         merchant_id, request_type, payout_method_name, payout_country, status, message,
                         network, currency, wallet_address, gross_amount_usd, net_amount_usd, payout_to_user_usd,
                         fee_percent, fee_amount_usd, company_fee_usd, payout_to_company_usd, min_amount_usd, payment_method_detail,
                         expires_at, created_at)
                     VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())"
                );
                if ($stmt) {
                    $cNet = $cryptoData['network'];
                    $cCur = $cryptoData['currency'];
                    $cWallet = $cryptoData['wallet_address'];
                    $cGross = $cryptoData['gross_amount_usd'];
                    $cNetUsd = $cryptoData['net_amount_usd'];
                    $cPayoutUser = $cryptoData['payout_to_user_usd'];
                    $cFeePct = $cryptoData['fee_percent'];
                    $cFeeAmt = $cryptoData['fee_amount_usd'];
                    $cCompFee = $cryptoData['company_fee_usd'];
                    $cPayoutComp = $cryptoData['payout_to_company_usd'];
                    $cMinUsd = $cryptoData['min_amount_usd'];
                    $cDetail = $cryptoData['payment_method_detail'];
                    $stmt->bind_param(
                        'iiiddsssissssssssddddddddds',
                        $userId,
                        $bankIdIns,
                        $pmIdIns,
                        $amount,
                        $amount,
                        $userAccount,
                        $userAccount,
                        $holder,
                        $merchantId,
                        $requestType,
                        $methodName,
                        $country,
                        $status,
                        $noticeText,
                        $cNet,
                        $cCur,
                        $cWallet,
                        $cGross,
                        $cNetUsd,
                        $cPayoutUser,
                        $cFeePct,
                        $cFeeAmt,
                        $cCompFee,
                        $cPayoutComp,
                        $cMinUsd,
                        $cDetail
                    );
                } else {
                    $stmt = $conn->prepare(
                        "INSERT INTO withdrawal_requests
                            (user_id, bank_id, payment_method_id, amount, user_account, account_holder_name,
                             merchant_id, request_type, payout_method_name, payout_country, status, message, expires_at, created_at)
                         VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())"
                    );
                    $stmt->bind_param('iiidssisssss', $userId, $bankIdIns, $pmIdIns, $amount, $userAccount, $holder, $merchantId, $requestType, $methodName, $country, $status, $noticeText);
                }
            } else {
                $noticeText = $userName . ' requested a withdrawal of ' . number_format($amount, 0, '.', ',') . ' diamonds. Pay ' . $holder . ' / ' . $userAccount . ' via ' . ($methodName !== '' ? $methodName : 'saved method') . '. Confirm within 24 hours.';
                $stmt = $conn->prepare(
                    "INSERT INTO withdrawal_requests
                        (user_id, bank_id, payment_method_id, amount, diamond_amount, user_account, account_number, account_holder_name,
                         merchant_id, request_type, payout_method_name, payout_country, status, message, expires_at, created_at)
                     VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())"
                );
                if (!$stmt) {
                    $stmt = $conn->prepare(
                        "INSERT INTO withdrawal_requests
                            (user_id, bank_id, payment_method_id, amount, user_account, account_holder_name,
                             merchant_id, request_type, payout_method_name, payout_country, status, message, expires_at, created_at)
                         VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())"
                    );
                    $stmt->bind_param('iiidssisssss', $userId, $bankIdIns, $pmIdIns, $amount, $userAccount, $holder, $merchantId, $requestType, $methodName, $country, $status, $noticeText);
                } else {
                    $stmt->bind_param('iiiddsssisssss', $userId, $bankIdIns, $pmIdIns, $amount, $amount, $userAccount, $userAccount, $holder, $merchantId, $requestType, $methodName, $country, $status, $noticeText);
                }
            }

            if (!$stmt->execute()) {
                throw new RuntimeException('Failed to submit withdrawal request: ' . $stmt->error);
            }
            $requestId = (int) $stmt->insert_id;
            $stmt->close();

            $deduct = $conn->prepare(
                'UPDATE user_coins SET diamond_coins = diamond_coins - ?, updated_at = NOW() WHERE user_id = ?'
            );
            $deduct->bind_param('di', $amount, $userId);
            if (!$deduct->execute()) {
                throw new RuntimeException('Failed to reserve diamond coins');
            }
            $deduct->close();

            $created = $conn->query(
                'SELECT created_at, expires_at,
                        GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS remaining_seconds
                 FROM withdrawal_requests WHERE id = ' . (int) $requestId
            );
            $times = $created ? $created->fetch_assoc() : [];
            $createdAt = (string) ($times['created_at'] ?? date('Y-m-d H:i:s'));
            $expiresAt = (string) ($times['expires_at'] ?? date('Y-m-d H:i:s', time() + $ttl));
            if (empty($expiresAt) || $expiresAt === '0000-00-00 00:00:00') {
                $expiresAt = date('Y-m-d H:i:s', strtotime($createdAt) + $ttl);
                @$conn->query(
                    "UPDATE withdrawal_requests SET expires_at = DATE_ADD(created_at, INTERVAL 24 HOUR)
                     WHERE id = " . (int) $requestId
                );
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $merchantName = trim((string) ($seller['name'] ?? $seller['username'] ?? 'Coin Seller'));
        $userName = trim((string) ($userRow['name'] ?? $userRow['username'] ?? 'User'));
        $remaining = isset($times['remaining_seconds'])
            ? (int) $times['remaining_seconds']
            : withdrawal_cs_remaining_seconds($expiresAt, 'pending', $createdAt);
        if ($remaining <= 0) {
            $remaining = withdrawal_cs_remaining_seconds($expiresAt, 'pending', $createdAt);
        }

        $metaParams = [
            'notice_type' => 'withdrawal_seller_request',
            'request_id' => $requestId,
            'id' => $requestId,
            'amount' => $amount,
            'payment_method_name' => $methodName,
            'account_holder_name' => $holder,
            'user_account' => $userAccount,
            'merchant_id' => $merchantId,
            'merchant_name' => $merchantName,
            'user_id' => $userId,
            'user_name' => $userName,
            'status' => 'pending',
            'status_label' => 'Pending',
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'country' => $country,
            'seller_credit_amount' => $creditFields['seller_credit_amount'] ?? 0,
        ];
        if ($cryptoData) {
            $metaParams = array_merge($metaParams, $cryptoData);
        }

        $billMeta = withdrawal_cs_bill_metadata($metaParams);
        $billMeta['remaining_seconds'] = $remaining;
        $billMeta['type'] = 'withdrawal_seller_request';

        if ($cryptoData) {
            $sellerMsg = $userName . ' requested a withdrawal of ' . number_format($amount, 0, '.', ',') . ' diamonds ($' . number_format($cryptoData['gross_amount_usd'], 2) . ' USD). Send ' . number_format($cryptoData['net_amount_usd'], 2) . ' USDT (' . $cryptoData['network'] . ') to ' . $cryptoData['wallet_address'] . '. Company fee: ' . number_format($cryptoData['company_fee_usd'], 2) . ' USDT.';
        } else {
            $sellerMsg = $userName . ' requested a withdrawal of ' . number_format($amount, 0, '.', ',')
                . ' diamonds. Pay ' . $holder . ' / ' . $userAccount
                . ' via ' . ($methodName !== '' ? $methodName : 'saved method')
                . '. Confirm within 24 hours.';
        }

        withdrawal_cs_notify(
            $conn,
            $merchantId,
            'withdrawal_seller_request',
            'New withdrawal request',
            $sellerMsg,
            $billMeta
        );

        // Notify company admin
        if ($cryptoData) {
            $adminTitle = 'New Crypto Withdrawal #' . $requestId;
            $adminContent = $userName . ' requested $' . number_format($cryptoData['gross_amount_usd'], 2) . ' USD via USDT (' . $cryptoData['network'] . '). Payout to user: ' . number_format($cryptoData['payout_to_user_usd'], 2) . ' USD. Company fee: ' . number_format($cryptoData['company_fee_usd'], 2) . ' USD.';
            $adminMetaJson = json_encode(array_merge($billMeta, [
                'type' => 'withdrawal_crypto_company_fee',
                'request_id' => $requestId,
                'user_id' => $userId,
                'merchant_id' => $merchantId,
                'company_fee_usd' => $cryptoData['company_fee_usd'],
                'gross_amount_usd' => $cryptoData['gross_amount_usd'],
                'net_amount_usd' => $cryptoData['net_amount_usd'],
            ]));
            @$conn->query(
                "INSERT INTO admin_messages (admin_id, message_type, title, content, message, metadata, country, is_global, created_at)
                 VALUES (1, 'withdrawal_crypto', '" . $conn->real_escape_string($adminTitle) . "', '" . $conn->real_escape_string($adminContent) . "', '" . $conn->real_escape_string($adminContent) . "', '" . $conn->real_escape_string($adminMetaJson) . "', 'global', 1, NOW())"
            );
        }

        $userMeta = $billMeta;
        $userMeta['type'] = 'withdrawal_pending';
        $userMeta['notice_type'] = 'withdrawal_pending';
        withdrawal_cs_notify(
            $conn,
            $userId,
            'withdrawal_pending',
            'Withdrawal under confirmation',
            'Your withdrawal of ' . number_format($amount, 0, '.', ',')
                . ' diamonds is under confirmation. Bill ' . $billMeta['bill_number'] . '.',
            $userMeta
        );

        $returnData = array_merge([
            'request_id' => $requestId,
            'id' => $requestId,
            'bill_number' => withdrawal_cs_bill_number($requestId),
            'status' => 'pending',
            'status_label' => 'Pending',
            'amount' => $amount,
            'reserved_amount' => $amount,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'remaining_seconds' => $remaining,
            'merchant_id' => $merchantId,
            'seller_id' => $merchantId,
            'merchant_name' => $merchantName,
            'payment_method_name' => $methodName,
            'user_account' => $userAccount,
            'account_holder_name' => $holder,
            'payee_name' => $holder,
            'country' => $country,
        ], $creditFields);

        if ($cryptoData) {
            $returnData = array_merge($returnData, $cryptoData);
        }

        return [
            'ok' => true,
            'message' => 'Withdrawal request submitted. Waiting for seller confirmation (24 hours).',
            'data' => $returnData,
        ];
    }
}

if (!function_exists('withdrawal_cs_can_act')) {
    /**
     * @return array{ok:bool,message?:string,code?:string,expired?:bool}
     */
    function withdrawal_cs_can_act(mysqli $conn, array $req, array $seller, int $merchantId): array
    {
        $status = strtolower(trim((string) ($req['status'] ?? '')));
        if ($status !== 'pending') {
            return ['ok' => false, 'message' => 'Request already processed', 'code' => 'already_processed'];
        }

        $expiresAt = (string) ($req['expires_at'] ?? '');
        if ($expiresAt !== '' && strtotime($expiresAt) !== false && strtotime($expiresAt) < time()) {
            withdrawal_cs_expire_due($conn, 20);
            return ['ok' => false, 'message' => 'Request expired. Diamonds were refunded to the user.', 'code' => 'expired', 'expired' => true];
        }

        $requestType = strtolower(trim((string) ($req['request_type'] ?? 'official')));
        $assigned = (int) ($req['merchant_id'] ?? 0);
        if ($requestType === 'coin_seller') {
            if ($assigned <= 0 || $assigned !== $merchantId) {
                $sellerType = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
                if ($sellerType !== 'global' || $assigned <= 0) {
                    return [
                        'ok' => false,
                        'message' => 'Only the assigned seller can accept or reject this request',
                        'code' => 'not_assigned_seller',
                    ];
                }
            }
        }

        $gate = coin_seller_can_process_withdrawal(
            $seller,
            $req['user_country'] ?? '',
            $req['bank_country'] ?? ($req['payout_country'] ?? '')
        );
        if (!$gate['ok']) {
            return $gate;
        }
        return ['ok' => true];
    }
}
