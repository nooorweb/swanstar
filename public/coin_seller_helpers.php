<?php
/**
 * Coin Seller System — shared schema + access matrix helpers.
 *
 * Types:
 *  - normal: coins only to normal users (same country); NO withdrawals
 *  - super:  coins to any user/seller (same country); local withdrawals
 *  - global: coins worldwide; withdrawals from all countries
 */

if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    include_once __DIR__ . '/mobile_api_compat_helper.php';
}

if (!function_exists('coin_seller_is_admin_session')) {
    function coin_seller_is_admin_session(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        if (in_array($role, ['admin', 'subadmin', 'super_admin'], true)) {
            return true;
        }
        return !empty($_SESSION['permissions']) || !empty($_SESSION['admin_id']);
    }
}

if (!function_exists('coin_seller_ensure_schema')) {
    function coin_seller_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $cols = [];
        $res = $conn->query("SHOW COLUMNS FROM users");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[strtolower($row['Field'])] = true;
            }
        }

        $addedSellerType = false;
        if (empty($cols['seller_type'])) {
            // Legacy Sukoon merchants processed host withdrawals — default them to super (not normal).
            $conn->query("ALTER TABLE users ADD COLUMN seller_type VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER merchant");
            $addedSellerType = true;
        }
        if (empty($cols['seller_whatsapp'])) {
            $conn->query("ALTER TABLE users ADD COLUMN seller_whatsapp VARCHAR(64) NULL DEFAULT NULL AFTER seller_type");
        }
        if (empty($cols['seller_status'])) {
            $conn->query("ALTER TABLE users ADD COLUMN seller_status VARCHAR(20) NOT NULL DEFAULT 'active' AFTER seller_whatsapp");
        }
        if (empty($cols['seller_parent_id'])) {
            $conn->query("ALTER TABLE users ADD COLUMN seller_parent_id INT NULL DEFAULT NULL AFTER seller_status");
        }
        if (empty($cols['diamonds_locked'])) {
            $conn->query("ALTER TABLE users ADD COLUMN diamonds_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER seller_parent_id");
        }
        if (empty($cols['coins_locked'])) {
            $conn->query("ALTER TABLE users ADD COLUMN coins_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER diamonds_locked");
        }
        if (empty($cols['withdraw_suspended'])) {
            $conn->query("ALTER TABLE users ADD COLUMN withdraw_suspended TINYINT(1) NOT NULL DEFAULT 0 AFTER coins_locked");
        }

        if ($addedSellerType) {
            // First-time migration: old merchant=1 accounts were withdrawal processors.
            $conn->query("UPDATE users SET seller_type = 'super', seller_status = 'active' WHERE merchant = 1");
        } else {
            // Only fill blanks — never downgrade an existing typed seller to normal.
            $conn->query("UPDATE users SET seller_type = 'super' WHERE merchant = 1 AND (seller_type IS NULL OR TRIM(seller_type) = '')");
            $conn->query("UPDATE users SET seller_status = 'active' WHERE merchant = 1 AND (seller_status IS NULL OR TRIM(seller_status) = '')");
        }

        // Transfer ledger with screenshot proof
        $conn->query("
            CREATE TABLE IF NOT EXISTS coin_seller_transfers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                seller_id INT NOT NULL,
                user_id INT NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                transfer_type VARCHAR(40) NOT NULL DEFAULT 'merchant_to_user',
                screenshot_path VARCHAR(500) DEFAULT NULL,
                coin_transaction_id BIGINT DEFAULT NULL,
                note VARCHAR(255) DEFAULT NULL,
                released_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_cst_seller (seller_id),
                KEY idx_cst_user (user_id),
                KEY idx_cst_released (released_at),
                KEY idx_cst_type (transfer_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        if (empty($cols['exchange_balance'])) {
            $conn->query("ALTER TABLE users ADD COLUMN exchange_balance DECIMAL(20,2) NOT NULL DEFAULT 0.00 AFTER merchant_coins");
        }
        if (empty($cols['exchange_pin_hash'])) {
            $conn->query("ALTER TABLE users ADD COLUMN exchange_pin_hash VARCHAR(255) NULL DEFAULT NULL AFTER exchange_balance");
        }
        if (empty($cols['exchange_pin_failed_attempts'])) {
            $conn->query("ALTER TABLE users ADD COLUMN exchange_pin_failed_attempts INT NOT NULL DEFAULT 0 AFTER exchange_pin_hash");
        }
        if (empty($cols['exchange_pin_locked_until'])) {
            $conn->query("ALTER TABLE users ADD COLUMN exchange_pin_locked_until DATETIME NULL DEFAULT NULL AFTER exchange_pin_failed_attempts");
        }

        // Coin seller exchange history & fee ledger
        $conn->query("
            CREATE TABLE IF NOT EXISTS coin_seller_exchanges (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                seller_id INT NOT NULL,
                gross DECIMAL(20,2) NOT NULL DEFAULT 0,
                company_fee DECIMAL(20,2) NOT NULL DEFAULT 0,
                credited DECIMAL(20,2) NOT NULL DEFAULT 0,
                exchange_balance_after DECIMAL(20,2) NOT NULL DEFAULT 0,
                wallet_balance_after DECIMAL(20,2) NOT NULL DEFAULT 0,
                coin_transaction_id BIGINT DEFAULT NULL,
                sender_id VARCHAR(50) DEFAULT NULL,
                sender_name VARCHAR(100) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_cse_seller (seller_id),
                KEY idx_cse_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('coin_seller_public_base_url')) {
    function coin_seller_public_base_url(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            $host = 'swanstarvoice.online';
        }
        return $scheme . '://' . $host;
    }
}

if (!function_exists('coin_seller_screenshot_url')) {
    function coin_seller_screenshot_url(?string $path): ?string
    {
        $path = trim((string)$path);
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return rtrim(coin_seller_public_base_url(), '/') . '/' . ltrim($path, '/');
    }
}

/**
 * Save uploaded screenshot from $_FILES['screenshot'] (or custom key).
 * Returns relative path like uploads/coin_seller_proofs/xxx.jpg or null.
 */
if (!function_exists('coin_seller_save_screenshot')) {
    function coin_seller_save_screenshot(string $fileKey = 'screenshot'): ?string
    {
        if (empty($_FILES[$fileKey]) || !is_array($_FILES[$fileKey])) {
            return null;
        }
        $f = $_FILES[$fileKey];
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }
        $tmp = $f['tmp_name'] ?? '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return null;
        }
        $size = (int)($f['size'] ?? 0);
        if ($size <= 0 || $size > 8 * 1024 * 1024) {
            throw new RuntimeException('Screenshot must be under 8MB');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($map[$mime])) {
            throw new RuntimeException('Screenshot must be jpg/png/webp/gif');
        }
        $ext = $map[$mime];
        $dir = __DIR__ . '/uploads/coin_seller_proofs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = 'proof_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('Failed to save screenshot');
        }
        return 'uploads/coin_seller_proofs/' . $name;
    }
}

if (!function_exists('coin_seller_transfer_row')) {
    function coin_seller_transfer_row(array $row): array
    {
        $released = $row['released_at'] ?? $row['created_at'] ?? null;
        return [
            'id' => (int)($row['id'] ?? 0),
            'seller_id' => (int)($row['seller_id'] ?? 0),
            'user_id' => (int)($row['user_id'] ?? 0),
            'amount' => (float)($row['amount'] ?? 0),
            'transfer_type' => $row['transfer_type'] ?? 'merchant_to_user',
            'screenshot' => coin_seller_screenshot_url($row['screenshot_path'] ?? null),
            'screenshot_path' => $row['screenshot_path'] ?? null,
            'coin_transaction_id' => isset($row['coin_transaction_id']) ? (int)$row['coin_transaction_id'] : null,
            'note' => $row['note'] ?? '',
            'released_at' => $released,
            'date' => $released ? substr((string)$released, 0, 10) : null,
            'time' => $released ? substr((string)$released, 11, 8) : null,
            'created_at' => $row['created_at'] ?? null,
            'seller_name' => $row['seller_name'] ?? ($row['seller_username'] ?? null),
            'seller_username' => $row['seller_username'] ?? null,
            'seller_type' => isset($row['seller_type']) ? coin_seller_normalize_type($row['seller_type']) : null,
            'seller_whatsapp' => $row['seller_whatsapp'] ?? null,
            'user_name' => $row['user_name'] ?? ($row['user_username'] ?? null),
            'user_username' => $row['user_username'] ?? null,
            'user_country' => $row['user_country'] ?? null,
        ];
    }
}

if (!function_exists('coin_seller_normalize_type')) {
    function coin_seller_normalize_type($type): string
    {
        $type = strtolower(trim((string)$type));
        if (in_array($type, ['normal', 'super', 'global', 'merchant'], true)) {
            return $type;
        }
        return 'normal';
    }
}

if (!function_exists('coin_seller_normalize_status')) {
    function coin_seller_normalize_status($status): string
    {
        $status = strtolower(trim((string)$status));
        return $status === 'suspended' ? 'suspended' : 'active';
    }
}

if (!function_exists('coin_seller_normalize_whatsapp')) {
    function coin_seller_normalize_whatsapp($wa): ?string
    {
        $wa = trim((string)$wa);
        if ($wa === '') {
            return null;
        }
        // Keep digits and leading +
        $clean = preg_replace('/[^\d+]/', '', $wa);
        return $clean !== '' ? $clean : null;
    }
}

if (!function_exists('coin_seller_country_key')) {
    /**
     * Map country name / code to uppercase normalized ISO key (e.g. PK, IN, PH, US).
     * Handles aliases like PK / Pakistan / pakistan / pak / Pakistan 🇵🇰.
     */
    function coin_seller_country_key(?string $country): string
    {
        $c = trim((string)$country);
        if ($c === '') {
            return '';
        }
        if (function_exists('room_country_match_key')) {
            $rk = room_country_match_key($c);
            if ($rk !== '') {
                return $rk;
            }
        }
        // Strip trailing flag or emoji noise
        if (preg_match('/^(.+?)\s*[\x{1F1E6}-\x{1F1FF}]{2}\s*$/u', $c, $m)) {
            $c = trim($m[1]);
        }
        $lower = strtolower($c);
        $map = [
            'pk' => 'PK', 'pak' => 'PK', 'pakistan' => 'PK',
            'ph' => 'PH', 'phil' => 'PH', 'philippines' => 'PH',
            'ng' => 'NG', 'nigeria' => 'NG',
            'in' => 'IN', 'ind' => 'IN', 'india' => 'IN',
            'bd' => 'BD', 'bangladesh' => 'BD',
            'ae' => 'AE', 'uae' => 'AE', 'united arab emirates' => 'AE',
            'sa' => 'SA', 'saudi' => 'SA', 'saudi arabia' => 'SA',
            'us' => 'US', 'usa' => 'US', 'united states' => 'US', 'united states of america' => 'US',
            'gb' => 'GB', 'uk' => 'GB', 'united kingdom' => 'GB',
            'eg' => 'EG', 'egypt' => 'EG',
            'id' => 'ID', 'indonesia' => 'ID',
            'my' => 'MY', 'malaysia' => 'MY',
            'tr' => 'TR', 'turkey' => 'TR', 'türkiye' => 'TR',
            'ke' => 'KE', 'kenya' => 'KE',
            'gh' => 'GH', 'ghana' => 'GH',
            'za' => 'ZA', 'south africa' => 'ZA',
            'np' => 'NP', 'nepal' => 'NP',
            'lk' => 'LK', 'sri lanka' => 'LK',
            'iq' => 'IQ', 'iraq' => 'IQ',
            'ir' => 'IR', 'iran' => 'IR',
            'af' => 'AF', 'afghanistan' => 'AF',
            'cn' => 'CN', 'china' => 'CN',
            'ma' => 'MA', 'morocco' => 'MA',
            'dz' => 'DZ', 'algeria' => 'DZ',
            'tn' => 'TN', 'tunisia' => 'TN',
            'sd' => 'SD', 'sudan' => 'SD',
            'ye' => 'YE', 'yemen' => 'YE',
            'jo' => 'JO', 'jordan' => 'JO',
            'lb' => 'LB', 'lebanon' => 'LB',
            'kw' => 'KW', 'kuwait' => 'KW',
            'qa' => 'QA', 'qatar' => 'QA',
            'om' => 'OM', 'oman' => 'OM',
            'bh' => 'BH', 'bahrain' => 'BH',
        ];
        if (isset($map[$lower])) {
            return $map[$lower];
        }
        return strtoupper($lower);
    }
}

if (!function_exists('coin_seller_country_aliases')) {
    /**
     * Get array of search aliases for a country (e.g. ['Pakistan', 'PK', 'pakistan', 'pk']).
     */
    function coin_seller_country_aliases(?string $country): array
    {
        $c = trim((string)$country);
        if ($c === '') {
            return [];
        }
        $key = coin_seller_country_key($c);
        $aliases = [$c];
        if ($key !== '' && $key !== 'GLOBAL') {
            $aliases[] = $key;
            $aliases[] = strtolower($key);
            $labels = [
                'PK' => 'Pakistan',
                'PH' => 'Philippines',
                'NG' => 'Nigeria',
                'IN' => 'India',
                'BD' => 'Bangladesh',
                'AE' => 'United Arab Emirates',
                'SA' => 'Saudi Arabia',
                'US' => 'United States',
                'GB' => 'United Kingdom',
                'EG' => 'Egypt',
                'ID' => 'Indonesia',
                'MY' => 'Malaysia',
                'TR' => 'Turkey',
                'KE' => 'Kenya',
                'GH' => 'Ghana',
                'ZA' => 'South Africa',
                'NP' => 'Nepal',
                'LK' => 'Sri Lanka',
            ];
            if (isset($labels[$key])) {
                $aliases[] = $labels[$key];
                $aliases[] = strtolower($labels[$key]);
            }
        }
        return array_values(array_unique(array_filter($aliases)));
    }
}

if (!function_exists('coin_seller_same_country_strict')) {
    /**
     * Strict country comparison:
     * Neither country may be empty or 'Global'.
     * Normalized keys (PK vs Pakistan vs pakistan) must match.
     */
    function coin_seller_same_country_strict($a, $b): bool
    {
        $a = trim((string)$a);
        $b = trim((string)$b);
        if ($a === '' || $b === '') {
            return false;
        }
        if (strcasecmp($a, 'Global') === 0 || strcasecmp($b, 'Global') === 0) {
            return false;
        }
        $ak = coin_seller_country_key($a);
        $bk = coin_seller_country_key($b);
        if ($ak === '' || $bk === '' || $ak === 'GLOBAL' || $bk === 'GLOBAL') {
            return false;
        }
        return $ak === $bk;
    }
}

if (!function_exists('coin_seller_same_country')) {
    function coin_seller_same_country($a, $b): bool
    {
        $a = trim((string)$a);
        $b = trim((string)$b);
        if ($a === '' || $b === '') {
            return true; // legacy fallback for older normal/super rows without country
        }
        if (strcasecmp($a, 'Global') === 0 || strcasecmp($b, 'Global') === 0) {
            return true;
        }
        $ak = coin_seller_country_key($a);
        $bk = coin_seller_country_key($b);
        return $ak !== '' && $ak === $bk;
    }
}

if (!function_exists('coin_seller_viewer_list_scope')) {
    /**
     * Seller list scope for send/recharge pickers.
     * - global seller: all countries
     * - normal/super: same country + global sellers in list
     */
    function coin_seller_viewer_list_scope(mysqli $conn, int $viewer_id, string $country = ''): array
    {
        $country = trim($country);
        if ($viewer_id > 0) {
            $viewer = coin_seller_fetch($conn, $viewer_id);
            if ($viewer && intval($viewer['merchant']) === 1 && coin_seller_is_active($viewer)) {
                $vtype = coin_seller_normalize_type($viewer['seller_type'] ?? 'normal');
                if ($vtype === 'global') {
                    return ['mode' => 'all', 'country' => ''];
                }
                if ($country === '' && trim((string) ($viewer['country'] ?? '')) !== '') {
                    $country = trim((string) $viewer['country']);
                }
            }
        }
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            return ['mode' => 'all', 'country' => ''];
        }
        return ['mode' => 'country', 'country' => $country];
    }
}

if (!function_exists('coin_seller_fetch')) {
    function coin_seller_fetch(mysqli $conn, int $user_id): ?array
    {
        coin_seller_ensure_schema($conn);
        $stmt = $conn->prepare("
            SELECT id, unique_user_id, username, name, email, phone, country, merchant, merchant_coins,
                   seller_type, seller_whatsapp, seller_status, seller_parent_id, profile_url, created_at,
                   exchange_balance, exchange_pin_hash, exchange_pin_failed_attempts, exchange_pin_locked_until
            FROM users WHERE id = ?
        ");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('coin_seller_resolve_user_id')) {
    /** users.id, unique_user_id, or username → internal users.id */
    function coin_seller_resolve_user_id(mysqli $conn, $ref): int
    {
        require_once __DIR__ . '/unique_id_history_helpers.php';
        $raw = unique_id_normalize($ref);
        if ($raw === '') {
            return 0;
        }

        // A display ID must win over another account with the same username (e.g. CEO).
        $stmt = $conn->prepare(
            'SELECT id FROM users WHERE unique_user_id = ? OR username = ? '
            . 'ORDER BY CASE WHEN unique_user_id = ? THEN 0 ELSE 1 END, id LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('sss', $raw, $raw, $raw);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }

        return unique_id_resolve_user_id($conn, $raw);
    }
}

if (!function_exists('coin_seller_resolve_receiver_id')) {
    function coin_seller_resolve_receiver_id(mysqli $conn, array $in): int
    {
        // Empty mobile form fields must not hide a populated ID alias.
        foreach (['user_id', 'target_id', 'receiver_id', 'seller_user_id', 'target_user_id',
                  'q', 'search', 'unique_user_id', 'unique_id', 'id'] as $key) {
            $ref = $in[$key] ?? null;
            if ($ref === null || $ref === '' || $ref === 0 || $ref === '0') {
                continue;
            }
            if (!is_string($ref) && !is_int($ref) && !is_float($ref)) {
                return 0;
            }
            if (trim((string) $ref) !== '') {
                return coin_seller_resolve_user_id($conn, $ref);
            }
        }
        return 0;
    }
}

if (!function_exists('coin_seller_is_locked')) {
    function coin_seller_is_locked(array $seller): bool
    {
        return intval($seller['diamonds_locked'] ?? 0) === 1
            || intval($seller['coins_locked'] ?? 0) === 1
            || intval($seller['withdraw_suspended'] ?? 0) === 1;
    }
}

if (!function_exists('coin_seller_is_active')) {
    function coin_seller_is_active(array $seller): bool
    {
        return intval($seller['merchant'] ?? 0) === 1
            && coin_seller_normalize_status($seller['seller_status'] ?? 'active') === 'active'
            && !coin_seller_is_locked($seller);
    }
}

if (!function_exists('coin_seller_is_active_dm_party')) {
    /**
     * Active coin seller for Wallet Message / DM bypass.
     * merchant=1 is required: seller_type defaults to 'normal' for every user.
     */
    function coin_seller_is_active_dm_party(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $stmt = $conn->prepare('SELECT merchant, seller_status FROM users WHERE id = ? LIMIT 1');
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) {
                return false;
            }
            return intval($row['merchant'] ?? 0) === 1
                && coin_seller_normalize_status($row['seller_status'] ?? 'active') !== 'suspended';
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('coin_seller_dm_bypass')) {
    /** True when either side of a 1:1 chat is an active coin seller. */
    function coin_seller_dm_bypass(mysqli $conn, int $userA, int $userB): bool
    {
        return coin_seller_is_active_dm_party($conn, $userA)
            || coin_seller_is_active_dm_party($conn, $userB);
    }
}

/**
 * Can seller give coins to target user?
 * Returns ['ok'=>bool, 'message'=>string, 'mode'=>'user'|'seller']
 */
if (!function_exists('coin_seller_can_give')) {
    function coin_seller_can_give(array $seller, array $target): array
    {
        if (!coin_seller_is_active($seller)) {
            $msg = coin_seller_is_locked($seller)
                ? 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.'
                : 'Your coin seller account is suspended. Contact admin to unlock.';
            return ['ok' => false, 'message' => $msg, 'mode' => null, 'code' => 'seller_suspended'];
        }

        $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $target_is_seller = intval($target['merchant'] ?? 0) === 1;
        $target_type = $target_is_seller ? coin_seller_normalize_type($target['seller_type'] ?? 'normal') : '';
        $mode = $target_is_seller ? 'seller' : 'user';

        if ($type === 'merchant') {
            if ($target_is_seller && $target_type === 'global') {
                return [
                    'ok' => false,
                    'message' => 'Merchant sellers cannot send coins to Global coin sellers.',
                    'mode' => null,
                    'code' => 'merchant_to_global_denied',
                ];
            }
            if ($target_is_seller && $target_type === 'merchant') {
                return [
                    'ok' => false,
                    'message' => 'Merchant sellers cannot send coins to other Merchant coin sellers.',
                    'mode' => null,
                    'code' => 'merchant_to_merchant_denied',
                ];
            }

            $seller_country = trim((string)($seller['country'] ?? ''));
            $target_country = trim((string)($target['country'] ?? ''));
            if ($seller_country === '' || strcasecmp($seller_country, 'Global') === 0) {
                return [
                    'ok' => false,
                    'message' => 'Merchant sellers must have a valid country assigned.',
                    'mode' => null,
                    'code' => 'merchant_country_required',
                ];
            }
            if ($target_country === '' || !coin_seller_same_country_strict($seller_country, $target_country)) {
                return [
                    'ok' => false,
                    'message' => "Merchant sellers can only work with users in {$seller_country}.",
                    'mode' => null,
                    'code' => 'merchant_same_country_only',
                ];
            }
            if ($target_is_seller) {
                if (!coin_seller_is_active($target)) {
                    return [
                        'ok' => false,
                        'message' => 'Receiver coin seller is suspended',
                        'mode' => null,
                        'code' => 'receiver_seller_suspended',
                    ];
                }
                return ['ok' => true, 'message' => 'ok', 'mode' => 'seller'];
            }
            return ['ok' => true, 'message' => 'ok', 'mode' => 'user'];
        }

        // Other sellers cannot top up a Merchant seller stock (only Admin creates/adds stock to merchants)
        if ($target_is_seller && $target_type === 'merchant') {
            return [
                'ok' => false,
                'message' => 'Cannot send coins to Merchant sellers. Merchants receive stock from Admin.',
                'mode' => null,
                'code' => 'merchant_receive_from_seller_denied',
            ];
        }

        if ($type === 'normal') {
            if ($target_is_seller) {
                if ($target_type === 'global') {
                    return [
                        'ok' => false,
                        'message' => 'Normal seller cannot send to Global coin sellers',
                        'mode' => null,
                        'code' => 'normal_to_global_denied',
                    ];
                }
                if (!coin_seller_same_country($seller['country'] ?? '', $target['country'] ?? '')) {
                    return ['ok' => false, 'message' => 'Normal seller: same-country access only', 'mode' => null];
                }
                if (!coin_seller_is_active($target)) {
                    return [
                        'ok' => false,
                        'message' => 'Receiver coin seller is suspended',
                        'mode' => null,
                        'code' => 'receiver_seller_suspended',
                    ];
                }
                return ['ok' => true, 'message' => 'ok', 'mode' => 'seller'];
            }
            if (!coin_seller_same_country($seller['country'] ?? '', $target['country'] ?? '')) {
                return ['ok' => false, 'message' => 'Normal seller: same-country access only', 'mode' => null];
            }
            return ['ok' => true, 'message' => 'ok', 'mode' => 'user'];
        }

        if ($type === 'super') {
            if (!coin_seller_same_country($seller['country'] ?? '', $target['country'] ?? '')) {
                return ['ok' => false, 'message' => 'Super seller: same-country access only', 'mode' => null];
            }
            if ($target_is_seller && !coin_seller_is_active($target)) {
                return [
                    'ok' => false,
                    'message' => 'Receiver coin seller is suspended',
                    'mode' => null,
                    'code' => 'receiver_seller_suspended',
                ];
            }
            return ['ok' => true, 'message' => 'ok', 'mode' => $mode];
        }

        // global
        if ($target_is_seller && !coin_seller_is_active($target)) {
            return [
                'ok' => false,
                'message' => 'Receiver coin seller is suspended',
                'mode' => null,
                'code' => 'receiver_seller_suspended',
            ];
        }
        return ['ok' => true, 'message' => 'ok', 'mode' => $mode];
    }
}

/**
 * Seller → seller: app must pick receiver category (normal / super / global).
 * Selected type must match receiver's real seller_type.
 */
if (!function_exists('coin_seller_normalize_category_pick')) {
    /** Map app UI labels to normal|super|global|merchant */
    function coin_seller_normalize_category_pick($selectedType): string
    {
        $picked = strtolower(trim((string) $selectedType));
        $picked = str_replace(['-', '_', ' '], '', $picked);
        if ($picked === '' || $picked === 'user' || $picked === 'normaluser') {
            return '';
        }
        if (in_array($picked, ['normal', 'normalseller', 'normalcoins', 'normalcoinseller', 'normalcoinsseller', 'normalcoinswallet', 'normalcoinwallet'], true)) {
            return 'normal';
        }
        if (in_array($picked, ['super', 'superseller', 'supercoins', 'supercoinseller', 'supercoinsseller', 'supercoinswallet', 'supercoinwallet'], true)) {
            return 'super';
        }
        if (in_array($picked, ['global', 'globalseller', 'globalcoins', 'globalcoinseller', 'globalcoinsseller', 'globalcoinswallet', 'globalcoinwallet'], true)) {
            return 'global';
        }
        if (in_array($picked, ['merchant', 'merchantseller', 'merchantcoins', 'merchantcoinseller', 'merchantcoinsseller', 'merchantcoinswallet', 'merchantcoinwallet'], true)) {
            return 'merchant';
        }
        return coin_seller_normalize_type($selectedType);
    }
}

/**
 * App UI: Simple tab = normal user wallet; Normal/Super/Global = seller category.
 */
if (!function_exists('coin_seller_parse_user_wallet_mode')) {
    function coin_seller_parse_user_wallet_mode(array $in): bool
    {
        $keys = ['coin_mode', 'receiver_mode', 'send_mode', 'target_mode', 'tab', 'send_type', 'transfer_type', 'wallet_mode', 'mode'];
        foreach ($keys as $key) {
            if (!isset($in[$key]) || $in[$key] === '') {
                continue;
            }
            $v = strtolower(trim((string) $in[$key]));
            $v = str_replace(['-', '_', ' '], '', $v);
            if (in_array($v, ['user', 'normaluser', 'appuser', 'player', 'simple', 'simplesend', 'userwallet'], true)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('coin_seller_pick_category_from_input')) {
    function coin_seller_pick_category_from_input(array $in): string
    {
        $keys = [
            'coin_mode', 'target_seller_type', 'receiver_seller_type', 'category', 'receiver_category',
            'selected_category', 'coin_seller_category', 'seller_category',
            'send_type', 'coin_type', 'wallet_type', 'selected_type', 'receiver_type',
            'tab', 'type',
        ];
        $modeKeys = ['receiver_mode', 'send_mode', 'target_mode', 'wallet_mode', 'mode'];
        $skip = ['simple', 'user', 'normaluser', 'appuser', 'player', 'userwallet', 'seller', 'simplesend'];
        foreach (array_merge($keys, $modeKeys) as $key) {
            if (!array_key_exists($key, $in) || $in[$key] === '' || $in[$key] === null) {
                continue;
            }
            $raw = (string) $in[$key];
            $v = strtolower(trim($raw));
            $v = str_replace(['-', '_', ' '], '', $v);
            if (in_array($v, $skip, true)) {
                continue;
            }
            $picked = coin_seller_normalize_category_pick($raw);
            if ($picked === '') {
                continue;
            }
            // mode/tab-style fields only count when they are a real seller category.
            // Unknown values must not fall through to "normal".
            if (in_array($key, $modeKeys, true) && !in_array($v, [
                'normal', 'normalseller', 'normalcoins', 'normalcoinseller', 'normalcoinsseller', 'normalcoinswallet', 'normalcoinwallet',
                'super', 'superseller', 'supercoins', 'supercoinseller', 'supercoinsseller', 'supercoinswallet', 'supercoinwallet',
                'global', 'globalseller', 'globalcoins', 'globalcoinseller', 'globalcoinsseller', 'globalcoinswallet', 'globalcoinwallet',
                'merchant', 'merchantseller', 'merchantcoins', 'merchantcoinseller', 'merchantcoinsseller', 'merchantcoinswallet', 'merchantcoinwallet',
            ], true)) {
                continue;
            }
            return $picked;
        }
        return '';
    }
}

/**
 * Decide User Wallet vs the receiver's coin-seller wallet.
 *
 * Self-send and an explicit Simple/user request credit User Wallet.
 * A send to an activated coin seller credits that seller's coins wallet
 * (Normal / Super / Global stock), including when the app omits the category.
 *
 * @return array{force_user_wallet:bool,picked_category:string}
 */
if (!function_exists('coin_seller_resolve_credit_target')) {
    function coin_seller_resolve_credit_target(int $seller_id, int $target_id, array $target, array $in): array
    {
        $explicitUserWallet = coin_seller_parse_user_wallet_mode($in);
        $pickedCategory = coin_seller_pick_category_from_input($in);
        $targetIsActiveSeller = intval($target['merchant'] ?? 0) === 1 && coin_seller_is_active($target);

        if ($seller_id === $target_id) {
            return ['force_user_wallet' => true, 'picked_category' => $pickedCategory];
        }

        if ($pickedCategory !== '') {
            return ['force_user_wallet' => false, 'picked_category' => $pickedCategory];
        }

        if ($explicitUserWallet || !$targetIsActiveSeller) {
            return ['force_user_wallet' => true, 'picked_category' => ''];
        }

        return [
            'force_user_wallet' => false,
            'picked_category' => coin_seller_normalize_type($target['seller_type'] ?? 'normal'),
        ];
    }
}

if (!function_exists('coin_seller_receiver_suspended_payload')) {
    function coin_seller_receiver_suspended_payload(array $target): array
    {
        return [
            'status' => 'suspended',
            'code' => 'receiver_seller_suspended',
            'message' => 'Receiver coin seller is suspended',
            'message_ur' => 'Receiver seller suspend hai. Admin se rabta karein.',
            'receiver' => coin_seller_public_row($target),
            'seller_status' => 'suspended',
        ];
    }
}

if (!function_exists('coin_seller_suspended_message')) {
    function coin_seller_suspended_message(): array
    {
        return [
            'en' => 'Your account has been suspended. Please contact admin.',
            'ur' => 'Apka account suspend ho chuka hai. Admin se rabta karein.',
        ];
    }
}

if (!function_exists('coin_seller_suspended_response')) {
    function coin_seller_suspended_response(array $seller): array
    {
        $locked = coin_seller_is_locked($seller);
        $msgs = coin_seller_suspended_message();
        $message = $locked
            ? 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.'
            : $msgs['en'];
        $diamondsLocked = intval($seller['diamonds_locked'] ?? 0);
        $coinsLocked = intval($seller['coins_locked'] ?? 0);
        $withdrawSuspended = intval($seller['withdraw_suspended'] ?? 0);
        $sellerStatus = coin_seller_normalize_status($seller['seller_status'] ?? 'active');
        return [
            'status' => 'suspended',
            'seller_status' => $sellerStatus,
            'diamonds_locked' => $diamondsLocked,
            'coins_locked' => $coinsLocked,
            'withdraw_suspended' => $withdrawSuspended,
            'message' => $message,
            'message_ur' => $msgs['ur'],
            'can_use_dashboard' => false,
            'seller' => coin_seller_public_row($seller),
            'permissions' => [
                'seller_type' => coin_seller_normalize_type($seller['seller_type'] ?? 'normal'),
                'can_create_seller' => false,
                'can_create_normal' => false,
                'can_create_super' => false,
                'can_create_global' => false,
                'can_process_withdrawals' => false,
                'can_give_to_sellers' => false,
                'can_give_coins' => false,
            ],
            'wallet' => coin_seller_wallet_fields($seller),
        ];
    }
}

if (!function_exists('coin_seller_validate_receiver_category')) {
    function coin_seller_validate_receiver_category(array $seller, array $target, $selectedType): array
    {
        $picked = coin_seller_normalize_category_pick($selectedType);
        $targetIsSeller = intval($target['merchant'] ?? 0) === 1;

        if (!$targetIsSeller) {
            if ($picked === 'normal') {
                return [
                    'ok' => false,
                    'message' => 'This user is not a Normal coin seller.',
                    'code' => 'not_normal_seller',
                ];
            }
            if ($picked === 'super') {
                return [
                    'ok' => false,
                    'message' => 'This user is not a Super coin seller.',
                    'code' => 'not_super_seller',
                ];
            }
            if ($picked === 'global' || $picked === 'merchant') {
                return [
                    'ok' => false,
                    'message' => 'Category galat hai. User is not a coin seller.',
                    'code' => 'not_coin_seller',
                ];
            }
            return ['ok' => true, 'message' => 'ok'];
        }

        if (!coin_seller_is_active($target)) {
            return [
                'ok' => false,
                'message' => 'Receiver coin seller is suspended',
                'message_ur' => 'Receiver seller suspend hai. Admin se rabta karein.',
                'code' => 'receiver_seller_suspended',
            ];
        }

        $picked = coin_seller_normalize_category_pick($selectedType);
        if ($picked === '' || !in_array($picked, ['normal', 'super', 'global', 'merchant'], true)) {
            return [
                'ok' => false,
                'message' => 'Please select receiver category: Normal or Super coin seller',
                'code' => 'receiver_category_required',
            ];
        }

        $sellerType = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $actual = coin_seller_normalize_type($target['seller_type'] ?? 'normal');

        if ($sellerType === 'merchant') {
            if ($actual === 'global') {
                return [
                    'ok' => false,
                    'message' => 'Merchant sellers cannot send to Global coin sellers',
                    'code' => 'merchant_to_global_denied',
                ];
            }
            if ($actual === 'merchant') {
                return [
                    'ok' => false,
                    'message' => 'Merchant sellers cannot top up another Merchant',
                    'code' => 'merchant_to_merchant_denied',
                ];
            }
            if ($picked === 'normal' && $actual !== 'normal') {
                return [
                    'ok' => false,
                    'message' => 'This user is not a Normal coin seller.',
                    'code' => 'not_normal_seller',
                    'expected_seller_type' => $actual,
                ];
            }
            if ($picked === 'super' && $actual !== 'super') {
                return [
                    'ok' => false,
                    'message' => 'This user is not a Super coin seller.',
                    'code' => 'not_super_seller',
                    'expected_seller_type' => $actual,
                ];
            }
        }

        if ($picked !== $actual) {
            $msg = ($actual === 'normal')
                ? 'This user is not a ' . coin_seller_type_label($picked) . '.'
                : 'Category galat hai. Receiver is ' . coin_seller_type_label($actual) . ' but you selected ' . coin_seller_type_label($picked) . '.';
            return [
                'ok' => false,
                'message' => $msg,
                'code' => 'receiver_category_mismatch',
                'expected_seller_type' => $actual,
                'selected_seller_type' => $picked,
            ];
        }

        return ['ok' => true, 'message' => 'ok'];
    }
}

/**
 * Can seller process a withdrawal for this user/bank country?
 * Normal sellers: not allowed.
 * Super and Merchant: same-country only.
 * Global: all countries.
 */
if (!function_exists('coin_seller_can_process_withdrawal')) {
    function coin_seller_can_process_withdrawal(array $seller, $user_country = '', $bank_country = ''): array
    {
        if (!coin_seller_is_active($seller)) {
            $msg = coin_seller_is_locked($seller)
                ? 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.'
                : 'Your coin seller account is suspended. Contact admin to unlock.';
            return ['ok' => false, 'message' => $msg, 'code' => 'seller_suspended'];
        }

        $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');

        if ($type === 'normal') {
            return [
                'ok' => false,
                'message' => 'Normal coin seller cannot process withdrawals. Only Super, Global, or Merchant sellers can.',
                'code' => 'normal_seller_withdrawal_denied',
            ];
        }

        if ($type === 'global') {
            return ['ok' => true, 'message' => 'ok'];
        }

        // Super and Merchant: same country only
        $seller_country = trim((string)($seller['country'] ?? ''));
        $check = trim((string)$user_country);
        if ($check === '') {
            $check = trim((string)$bank_country);
        }

        if ($seller_country !== '' && $check !== '' && !coin_seller_same_country($seller_country, $check)) {
            $who = $type === 'merchant' ? 'Merchant' : 'Super';
            return [
                'ok' => false,
                'message' => $who . ' seller can only process withdrawals within their own country',
                'code' => $type === 'merchant' ? 'merchant_seller_country_denied' : 'super_seller_country_denied',
            ];
        }
        return ['ok' => true, 'message' => 'ok'];
    }
}

/**
 * Can this seller create another seller of $new_type?
 * Normal: no
 * Super: only normal (same country)
 * Merchant: normal or super (same country only; cannot create Global or Merchant)
 * Global: normal or super (cannot create Global or Merchant)
 */
if (!function_exists('coin_seller_can_create_seller')) {
    function coin_seller_can_create_seller(array $creator, string $new_type, array $target_user = []): array
    {
        if (!coin_seller_is_active($creator)) {
            $msg = coin_seller_is_locked($creator)
                ? 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.'
                : 'Your coin seller account is suspended. Contact admin to unlock.';
            return ['ok' => false, 'message' => $msg, 'code' => 'seller_suspended'];
        }
        $creator_type = coin_seller_normalize_type($creator['seller_type'] ?? 'normal');
        $raw_new_type = strtolower(trim((string)$new_type));
        $new_type = coin_seller_normalize_type($new_type);

        // A seller can NEVER create a Global or a Merchant (Admin only)
        if (in_array($raw_new_type, ['global', 'merchant'], true) || in_array($new_type, ['global', 'merchant'], true)) {
            $code = ($raw_new_type === 'global' || $new_type === 'global')
                ? 'global_cannot_be_created_by_seller'
                : 'merchant_cannot_be_created_by_seller';
            return [
                'ok' => false,
                'message' => 'You cannot create this seller type.',
                'code' => $code,
            ];
        }

        if ($creator_type === 'normal') {
            return [
                'ok' => false,
                'message' => 'Normal coin seller cannot create other coin sellers',
                'code' => 'normal_cannot_create_seller',
            ];
        }

        if ($creator_type === 'super') {
            if ($new_type !== 'normal') {
                return [
                    'ok' => false,
                    'message' => 'Super coin seller can only create Normal coin sellers',
                    'code' => 'super_create_normal_only',
                ];
            }
            if ($target_user && !coin_seller_same_country($creator['country'] ?? '', $target_user['country'] ?? '')) {
                return [
                    'ok' => false,
                    'message' => 'Super seller can only create Normal sellers in the same country',
                    'code' => 'super_create_country_only',
                ];
            }
            return ['ok' => true, 'message' => 'ok'];
        }

        if ($creator_type === 'merchant') {
            if (!in_array($new_type, ['normal', 'super'], true)) {
                return [
                    'ok' => false,
                    'message' => 'You cannot create this seller type.',
                    'code' => 'cannot_create_seller_type',
                ];
            }
            $creator_country = trim((string)($creator['country'] ?? ''));
            if ($creator_country === '' || strcasecmp($creator_country, 'Global') === 0) {
                return [
                    'ok' => false,
                    'message' => 'Merchant seller does not have a registered country',
                    'code' => 'missing_merchant_country',
                ];
            }
            if ($target_user) {
                $target_country = trim((string)($target_user['country'] ?? ''));
                if (!coin_seller_same_country_strict($creator_country, $target_country)) {
                    return [
                        'ok' => false,
                        'message' => "Merchant sellers can only work with users in {$creator_country}.",
                        'code' => 'country_mismatch',
                    ];
                }
            }
            return ['ok' => true, 'message' => 'ok'];
        }

        // global
        if (!in_array($new_type, ['normal', 'super'], true)) {
            return [
                'ok' => false,
                'message' => 'Global coin seller can create Normal or Super sellers only (not Global or Merchant)',
                'code' => 'global_create_normal_super_only',
            ];
        }
        return ['ok' => true, 'message' => 'ok'];
    }
}

if (!function_exists('coin_seller_type_label')) {
    /** Badge on Friend Recharge / seller list screens */
    function coin_seller_type_label($type): string
    {
        $type = coin_seller_normalize_type($type);
        $labels = [
            'normal' => 'Normal Coins Seller',
            'super' => 'Super Coins Seller',
            'global' => 'Global Coins Seller',
            'merchant' => 'Merchant Coins Seller',
        ];
        return $labels[$type] ?? 'Coin Seller';
    }
}

if (!function_exists('coin_seller_wallet_label')) {
    /** Seller dashboard balance section only */
    function coin_seller_wallet_label($type): string
    {
        $type = coin_seller_normalize_type($type);
        $labels = [
            'normal' => 'Normal Coins Wallet',
            'super' => 'Super Coins Wallet',
            'global' => 'Global Coins Wallet',
            'merchant' => 'Merchant Coins Wallet',
        ];
        return $labels[$type] ?? 'Coins Wallet';
    }
}

if (!function_exists('coin_seller_wallet_key')) {
    function coin_seller_wallet_key($type): string
    {
        $type = coin_seller_normalize_type($type);
        return $type . '_coins_wallet';
    }
}

/** Dashboard wallet block (balance screen). */
if (!function_exists('coin_seller_wallet_fields')) {
    function coin_seller_wallet_fields(array $row): array
    {
        $type = coin_seller_normalize_type($row['seller_type'] ?? 'normal');
        $balance = (float)($row['merchant_coins'] ?? 0);
        $label = coin_seller_wallet_label($type);
        $rawExBal = (float)($row['exchange_balance'] ?? 0);
        $exBal = (floor($rawExBal) == $rawExBal) ? (int)$rawExBal : $rawExBal;
        $pinSet = !empty($row['exchange_pin_hash']);
        return [
            'coins_wallet_key' => coin_seller_wallet_key($type),
            'coins_wallet_label' => $label,
            'coins_wallet_name' => $label,
            'coins_wallet_balance' => $balance,
            'merchant_coins' => $balance,
            'stock' => $balance,
            'exchange_balance' => $exBal,
            'exchange_pin_set' => $pinSet,
            'pin_set' => $pinSet,
        ];
    }
}

/** List / Friend Recharge row labels (seller badge — not wallet). */
if (!function_exists('coin_seller_list_fields')) {
    function coin_seller_list_fields(array $row): array
    {
        $type = coin_seller_normalize_type($row['seller_type'] ?? 'normal');
        $balance = (float)($row['merchant_coins'] ?? 0);
        $typeLabel = coin_seller_type_label($type);
        $rawExBal = (float)($row['exchange_balance'] ?? 0);
        $exBal = (floor($rawExBal) == $rawExBal) ? (int)$rawExBal : $rawExBal;
        $pinSet = !empty($row['exchange_pin_hash']);
        return [
            'seller_type_label' => $typeLabel,
            'coins_wallet_key' => coin_seller_wallet_key($type),
            'coins_wallet_label' => $typeLabel,
            'coins_wallet_name' => $typeLabel,
            'coins_wallet_balance' => $balance,
            'merchant_coins' => $balance,
            'seller_coins' => $balance,
            'stock' => $balance,
            'exchange_balance' => $exBal,
            'exchange_pin_set' => $pinSet,
            'pin_set' => $pinSet,
        ];
    }
}

if (!function_exists('coin_seller_dashboard_permissions')) {
    function coin_seller_dashboard_permissions(array $seller): array
    {
        $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $active = coin_seller_is_active($seller);
        return [
            'seller_type' => $type,
            'can_give_coins' => $active,
            'can_give_to_sellers' => $active,
            'can_create_seller' => in_array($type, ['super', 'global', 'merchant'], true) && $active,
            'can_create_normal' => in_array($type, ['super', 'global', 'merchant'], true) && $active,
            'can_create_super' => in_array($type, ['global', 'merchant'], true) && $active,
            'can_create_global' => false,
            'can_process_withdrawals' => in_array($type, ['super', 'global', 'merchant'], true) && $active,
            'country_rule' => $type === 'global'
                ? 'global_all_countries'
                : 'same_country_only',
        ];
    }
}

if (!function_exists('coin_seller_public_row')) {
    function coin_seller_public_row(array $row): array
    {
        $list = coin_seller_list_fields($row);
        $perms = coin_seller_dashboard_permissions($row);
        $type = coin_seller_normalize_type($row['seller_type'] ?? 'normal');
        $wallet = coin_seller_wallet_fields($row);
        $createOptions = array_values(array_filter([
            $perms['can_create_normal'] ? 'normal' : null,
            $perms['can_create_super'] ? 'super' : null,
        ]));

        $rawBal = (float)($row['merchant_coins'] ?? 0);
        $coinsBalance = (floor($rawBal) == $rawBal) ? (int)$rawBal : $rawBal;
        $rawExBal = (float)($row['exchange_balance'] ?? 0);
        $exBal = (floor($rawExBal) == $rawExBal) ? (int)$rawExBal : $rawExBal;
        $pinSet = !empty($row['exchange_pin_hash']);

        $sellerWhatsapp = function_exists('coin_seller_normalize_whatsapp')
            ? coin_seller_normalize_whatsapp($row['seller_whatsapp'] ?? null)
            : ($row['seller_whatsapp'] ?? '');
        if ($sellerWhatsapp === '' && !empty($row['phone'])) {
            $sellerWhatsapp = (string)$row['phone'];
        }

        $uniqueUserId = !empty($row['unique_user_id']) ? (string)$row['unique_user_id'] : (string)$row['id'];
        $isIdChanged = 0;
        if (!function_exists('unique_id_display_fields') && is_file(__DIR__ . '/unique_id_history_helpers.php')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
        }
        if (function_exists('unique_id_display_fields')) {
            $isIdChanged = (int) (unique_id_display_fields((int) $row['id'], $row['unique_user_id'] ?? '')['is_id_changed'] ?? 0);
        } elseif ($uniqueUserId !== '' && $uniqueUserId !== (string) $row['id']) {
            $isIdChanged = 1;
        }
        $displayName = trim((string)($row['name'] ?? '')) !== '' ? (string)$row['name'] : (string)($row['username'] ?? '');
        $typeLabel = coin_seller_type_label($type);

        $rawProfile = (string)($row['profile_url'] ?? '');
        if ($rawProfile !== '' && !preg_match('~^https?://~i', $rawProfile)) {
            if (function_exists('mobile_absolutize_url')) {
                $rawProfile = mobile_absolutize_url($rawProfile);
            } else {
                $rawProfile = 'https://swanstarvoice.online/' . ltrim($rawProfile, '/');
            }
        }

        return array_merge($list, [
            'id' => (int)$row['id'],
            'user_id' => (int)$row['id'],
            'unique_user_id' => $uniqueUserId,
            'is_id_changed' => $isIdChanged,
            'username' => (string)($row['username'] ?? ''),
            'name' => $displayName,
            'email' => (string)($row['email'] ?? ''),
            'phone' => (string)($row['phone'] ?? ''),
            'whatsapp' => $sellerWhatsapp,
            'seller_whatsapp' => $sellerWhatsapp,
            'country' => (string)($row['country'] ?? ''),
            'seller_type' => $type,
            'seller_type_label' => $typeLabel,
            'category_name' => $typeLabel,
            'seller_status' => coin_seller_normalize_status($row['seller_status'] ?? 'active'),
            'diamonds_locked' => intval($row['diamonds_locked'] ?? 0),
            'coins_locked' => intval($row['coins_locked'] ?? 0),
            'withdraw_suspended' => intval($row['withdraw_suspended'] ?? 0),
            'seller_parent_id' => isset($row['seller_parent_id']) && $row['seller_parent_id'] !== null
                ? (int)$row['seller_parent_id'] : null,
            'merchant' => (int)($row['merchant'] ?? 0),
            'profile_image' => $rawProfile,
            'profile_url' => $rawProfile,
            'created_at' => $row['created_at'] ?? null,
            'permissions' => $perms,
            'create_options' => $createOptions,
            'coins_wallet_key' => $wallet['coins_wallet_key'],
            'coins_wallet_label' => $wallet['coins_wallet_label'],
            'coins_wallet_balance' => $coinsBalance,
            'merchant_coins' => $coinsBalance,
            'agency_coins' => $coinsBalance,
            'seller_coins' => $coinsBalance,
            'stock' => $coinsBalance,
            'exchange_balance' => $exBal,
            'exchange_pin_set' => $pinSet,
            'pin_set' => $pinSet,
        ]);
    }
}

if (!defined('COIN_SELLER_COINS_PER_USD')) {
    define('COIN_SELLER_COINS_PER_USD', 1000000);
}

if (!function_exists('coin_seller_coins_to_usd')) {
    function coin_seller_coins_to_usd(float $coins): float
    {
        $per = (float) COIN_SELLER_COINS_PER_USD;
        if ($per <= 0) {
            return 0.0;
        }
        return round($coins / $per, 4);
    }
}

if (!function_exists('coin_seller_admin_recharge_by_country')) {
    /**
     * Admin → seller stock (coin_transactions.admin_to_merchant), grouped by seller country.
     * Rate: 1,000,000 coins = 1 USD.
     *
     * @return array{rate:array,total_coins:float,total_usd:float,countries:array<int,array>}
     */
    function coin_seller_admin_recharge_by_country(mysqli $conn, string $countryFilter = ''): array
    {
        $sql = "
            SELECT
                COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country,
                COUNT(*) AS tx_count,
                COALESCE(SUM(ct.gold_coins_sent), 0) AS coins
            FROM coin_transactions ct
            INNER JOIN users u ON u.id = ct.receiver_id
            WHERE ct.transaction_type = 'admin_to_merchant'
        ";
        $types = '';
        $params = [];
        if ($countryFilter !== '' && strcasecmp($countryFilter, 'Global') !== 0) {
            $sql .= ' AND u.country = ?';
            $types .= 's';
            $params[] = $countryFilter;
        }
        $sql .= ' GROUP BY country ORDER BY coins DESC, country ASC';

        $countries = [];
        $totalCoins = 0.0;
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $coins = (float) ($row['coins'] ?? 0);
                $totalCoins += $coins;
                $countries[] = [
                    'country' => (string) $row['country'],
                    'tx_count' => (int) ($row['tx_count'] ?? 0),
                    'coins' => $coins,
                    'usd' => coin_seller_coins_to_usd($coins),
                ];
            }
            $stmt->close();
        }

        return [
            'rate' => [
                'coins' => (int) COIN_SELLER_COINS_PER_USD,
                'usd' => 1,
                'label' => '1,000,000 coins = $1',
            ],
            'total_coins' => $totalCoins,
            'total_usd' => coin_seller_coins_to_usd($totalCoins),
            'countries' => $countries,
        ];
    }
}

if (!function_exists('coin_seller_private_message_types')) {
    /** Types that must NOT appear in Admin_Message_API / Swan Star Admin feed. */
    function coin_seller_private_message_types(): array
    {
        return [
            'coin_seller_credit',
            'coin_credit',
            'merchant_credit',
            'assistant',
            'room_weekly_reward',
            'withdrawal_seller_request',
            'withdrawal_pending',
            'withdrawal_completed',
            'withdrawal_rejected',
            'withdrawal_expired',
            'agency_created',
            'agency_approval_pending',
            'agency_approval_rejected',
            'agency_invite',
            'unique_id_changed',
            'svip_granted',
            'svip_removed',
            'svip_score_adjusted',
            'vip_granted',
            'vip_removed',
            'verification_granted',
            'verification_revoked',
            'staff_role_assigned',
            'staff_role_unassigned',
            'user_tags_added',
            'badge_awarded',
            'mall_item_granted',
            'wealth_level_granted',
            'agency_join_approved',
            'agency_join_rejected',
            'protection_status_updated',
            'room_theme_approved',
            'room_theme_rejected',
        ];
    }
}

if (!function_exists('coin_seller_format_credit_amount')) {
    function coin_seller_format_credit_amount($amount): string
    {
        $amount = (float) $amount;
        return fmod($amount, 1.0) === 0.0
            ? number_format($amount, 0, '.', ',')
            : number_format($amount, 2, '.', ',');
    }
}

if (!function_exists('coin_seller_notify_receiver_credit')) {
    /**
     * Private Assistant notice for the credited user only (get_user_messages.php).
     * Uses message_type=coin_seller_credit so it does NOT show in Swan Star Admin.
     *
     * @return array{ok:bool,message_id?:int,fcm?:mixed,error?:string}
     */
    function coin_seller_notify_receiver_credit(
        mysqli $conn,
        int $receiverId,
        float $amount,
        string $sellerName,
        int $sellerId = 0,
        string $releasedAt = '',
        string $imagePath = '',
        int $transferId = 0,
        int $transactionId = 0
    ): array {
        if ($receiverId <= 0 || $amount <= 0) {
            return ['ok' => false, 'error' => 'invalid receiver/amount'];
        }

        $sellerName = trim($sellerName);
        if ($sellerName === '') {
            $sellerName = 'Coin Seller';
        }
        if ($releasedAt === '') {
            $releasedAt = date('Y-m-d H:i:s');
        }

        $title = 'Account Credited';
        $content = 'Your account has been credited with ' . coin_seller_format_credit_amount($amount)
            . ' coins by Coin seller ' . $sellerName . ' at ' . $releasedAt;
        $messageType = 'coin_seller_credit';
        $country = '';
        $isGlobal = 0;
        $imagePath = trim($imagePath);

        $msg = $conn->prepare("
            INSERT INTO admin_messages
                (message_type, title, content, message, image_path, country, is_global, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$msg) {
            return ['ok' => false, 'error' => $conn->error];
        }
        $msg->bind_param(
            'ssssssi',
            $messageType,
            $title,
            $content,
            $content,
            $imagePath,
            $country,
            $isGlobal
        );
        if (!$msg->execute()) {
            $err = $msg->error;
            $msg->close();
            return ['ok' => false, 'error' => $err];
        }
        $mid = (int) $msg->insert_id;
        $msg->close();

        // Best-effort: fill optional columns used by some schemas / Assistant clients.
        @$conn->query(
            "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
             target_type = 'user'
             WHERE id = " . (int) $mid
        );

        $um = $conn->prepare('INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())');
        if (!$um) {
            return ['ok' => false, 'error' => $conn->error, 'message_id' => $mid];
        }
        $um->bind_param('ii', $receiverId, $mid);
        if (!$um->execute()) {
            $err = $um->error;
            $um->close();
            return ['ok' => false, 'error' => $err, 'message_id' => $mid];
        }
        $um->close();

        $fcm = null;
        if (function_exists('send_fcm_to_user')) {
            try {
                $fcm = send_fcm_to_user($conn, $receiverId, $title, $content, [
                    'type' => 'assistant',
                    'message_type' => 'coin_seller_credit',
                    'message_id' => (string) $mid,
                    'sender_id' => '0',
                    'sender_name' => 'Swan Star Assistant',
                    'title' => $title,
                    'body' => $content,
                    'seller_id' => (string) $sellerId,
                    'seller_name' => $sellerName,
                    'amount' => (string) $amount,
                    'released_at' => $releasedAt,
                    'screenshot' => $imagePath,
                    'transfer_id' => (string) $transferId,
                    'transaction_id' => (string) $transactionId,
                ]);
            } catch (Throwable $e) {
                $fcm = ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        return [
            'ok' => true,
            'message_id' => $mid,
            'title' => $title,
            'content' => $content,
            'message_type' => $messageType,
            'is_global' => 0,
            'fcm' => $fcm,
        ];
    }
}

if (!function_exists('coin_seller_configured_exchange_fee_per_800k')) {
    function coin_seller_configured_exchange_fee_per_800k(?mysqli $conn = null): float
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        if (function_exists('withdrawal_setting_get')) {
            $raw = withdrawal_setting_get('seller_exchange_fee_per_800k', '175000', $conn);
        } elseif ($conn instanceof mysqli) {
            $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
            if ($stmt) {
                $key = 'seller_exchange_fee_per_800k';
                $stmt->bind_param('s', $key);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $raw = trim((string) ($row['setting_value'] ?? ''));
            } else {
                $raw = '';
            }
        } else {
            $raw = '';
        }

        $val = is_numeric($raw) ? (float) $raw : 175000.0;
        return ($val >= 0) ? $val : 175000.0;
    }
}

if (!function_exists('coin_seller_calc_exchange_fee')) {
    /**
     * Fee formula (dynamic from app_settings with fallback to 175,000 / 800,000 = 21.875%):
     * fee = floor(amount * stored_fee_per_800k / 800000)
     * credited = amount - fee
     * App reads fee_per_800k as the fee per exchange_base_unit (now 1,000,000).
     */
    function coin_seller_calc_exchange_fee(float $amount, ?mysqli $conn = null): array
    {
        $conn = $conn ?? ($GLOBALS['conn'] ?? null);
        $amountInt = (int) floor($amount);
        $feePer800k = coin_seller_configured_exchange_fee_per_800k($conn);
        $rate = $feePer800k / 800000.0;
        $fee = (int) floor($amountInt * $rate);
        $credited = max(0, $amountInt - $fee);
        $feePerMillion = (int) round(1000000.0 * $rate);
        $percent = round($rate * 100, 3);

        return [
            'gross' => $amountInt,
            'company_fee' => $fee,
            'credited' => $credited,
            'fee_percent' => $percent,
            'fee_per_million' => $feePerMillion,
            'fee_per_800k' => $feePerMillion,
            'exchange_unit' => 1000000,
            'exchange_base_unit' => 1000000,
        ];
    }
}

if (!function_exists('coin_seller_is_exchange_eligible')) {
    function coin_seller_is_exchange_eligible(array $seller): bool
    {
        $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
        $isMerchant = intval($seller['merchant'] ?? 0) === 1;
        return $isMerchant && in_array($type, ['super', 'global', 'merchant'], true);
    }
}
