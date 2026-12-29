<?php
/**
 * Master Mind — anonymous identity subscription helpers.
 * Active users show display name only (default "Master Mind") + country.
 */

if (!function_exists('unique_id_resolve_user_id') && is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

function mastermindJson(int $code, array $payload): void
{
    http_response_code($code);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function mastermindSuccess(string $message, array $data = []): void
{
    mastermindJson(200, ['status' => 'success', 'message' => $message, 'data' => $data]);
}

function mastermindError(string $message, int $code = 400, array $extra = []): void
{
    mastermindJson($code, array_merge(['status' => 'error', 'message' => $message], $extra));
}

function ensureMastermindSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS user_mastermind (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            coins_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            granted_by_admin INT DEFAULT NULL,
            grant_note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mm_user_active (user_id, is_active, expires_at),
            INDEX idx_mm_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $col = $conn->query("SHOW COLUMNS FROM users LIKE 'mastermind_active'");
    if ($col && $col->num_rows === 0) {
        if (!$conn->query('ALTER TABLE users ADD COLUMN mastermind_active TINYINT(1) NOT NULL DEFAULT 0 AFTER svip_level')) {
            @$conn->query('ALTER TABLE users ADD COLUMN mastermind_active TINYINT(1) NOT NULL DEFAULT 0');
        }
    }

    seedMastermindDefaults($conn);
    $done = true;
}

function seedMastermindDefaults(mysqli $conn): void
{
    $defaults = [
        'coins_per_usd' => '1000',
        'mastermind_price_usd_7' => '2.99',
        'mastermind_price_usd_30' => '9.99',
        'mastermind_display_name' => 'Master Mind',
        'mastermind_is_enabled' => '1',
    ];

    $stmt = $conn->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_key = setting_key
    ');
    foreach ($defaults as $key => $value) {
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
    }
    $stmt->close();
}

function getAppSetting(mysqli $conn, string $key, string $default = ''): string
{
    ensureMastermindSchema($conn);
    $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (string) ($row['setting_value'] ?? $default) : $default;
}

function setAppSetting(mysqli $conn, string $key, string $value): void
{
    ensureMastermindSchema($conn);
    $stmt = $conn->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ');
    $stmt->bind_param('ss', $key, $value);
    $stmt->execute();
    $stmt->close();
}

function mastermindAllowedDays(): array
{
    return [7, 30];
}

function mastermindUsdToCoins(mysqli $conn, float $usd): float
{
    return round($usd * (float) getAppSetting($conn, 'coins_per_usd', '1000'), 2);
}

function getMastermindSettings(mysqli $conn): array
{
    $usd7 = (float) getAppSetting($conn, 'mastermind_price_usd_7', '2.99');
    $usd30 = (float) getAppSetting($conn, 'mastermind_price_usd_30', '9.99');
    $rate = (float) getAppSetting($conn, 'coins_per_usd', '1000');

    return [
        'coins_per_usd' => $rate,
        'display_name' => getAppSetting($conn, 'mastermind_display_name', 'Master Mind'),
        'is_enabled' => (int) getAppSetting($conn, 'mastermind_is_enabled', '1') === 1,
        'allowed_days' => mastermindAllowedDays(),
        'packages' => [
            [
                'days' => 7,
                'price_usd' => $usd7,
                'price_coins' => mastermindUsdToCoins($conn, $usd7),
                'label' => '7 Days',
            ],
            [
                'days' => 30,
                'price_usd' => $usd30,
                'price_coins' => mastermindUsdToCoins($conn, $usd30),
                'label' => '30 Days',
            ],
        ],
        'price_usd_7' => $usd7,
        'price_usd_30' => $usd30,
        'note' => 'Flutter app adds profile image/URL locally. Admin only sets USD prices and display name.',
    ];
}

function getMastermindPackagePrice(mysqli $conn, int $days): array
{
    $settings = getMastermindSettings($conn);
    foreach ($settings['packages'] as $pkg) {
        if ((int) $pkg['days'] === $days) {
            return $pkg;
        }
    }
    mastermindError('Invalid package. Use days 7 or 30 only', 400);
}

function resolveMastermindUserId(mysqli $conn, $userRef): int
{
    // App sends unique_user_id (e.g. 90039510). Prefer shared resolver so PK + unique + history all match.
    if (function_exists('unique_id_resolve_user_id')) {
        $resolved = unique_id_resolve_user_id($conn, $userRef);
        if ($resolved > 0) {
            return $resolved;
        }
    }

    $raw = trim((string) $userRef);
    if ($raw === '' || $raw === '0') {
        return 0;
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR CAST(unique_user_id AS CHAR) = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('ss', $raw, $raw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

function getValidMastermindSubscription(mysqli $conn, int $userId): ?array
{
    ensureMastermindSchema($conn);
    if ($userId <= 0) {
        return null;
    }

    // Latest unexpired package — includes soft-disabled (is_active=0) rows
    $stmt = $conn->prepare('
        SELECT *
        FROM user_mastermind
        WHERE user_id = ?
          AND expires_at > NOW()
        ORDER BY expires_at DESC
        LIMIT 1
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function getActiveMastermindRow(mysqli $conn, int $userId): ?array
{
    $row = getValidMastermindSubscription($conn, $userId);
    if (!$row || (int) ($row['is_active'] ?? 0) !== 1) {
        return null;
    }
    return $row;
}

function isMastermindActive(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }

    ensureMastermindSchema($conn);
    $stmt = $conn->prepare('SELECT mastermind_active FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || (int) ($row['mastermind_active'] ?? 0) !== 1) {
        return false;
    }

    return getActiveMastermindRow($conn, $userId) !== null;
}

function syncMastermindActiveFlag(mysqli $conn, int $userId): void
{
    $active = getActiveMastermindRow($conn, $userId) !== null;
    $flag = $active ? 1 : 0;
    $stmt = $conn->prepare('UPDATE users SET mastermind_active = ? WHERE id = ?');
    $stmt->bind_param('ii', $flag, $userId);
    $stmt->execute();
    $stmt->close();
}

function getMastermindDisplayName(mysqli $conn): string
{
    $name = trim(getAppSetting($conn, 'mastermind_display_name', 'Master Mind'));
    return $name !== '' ? $name : 'Master Mind';
}

function getMastermindAvatarUrl(mysqli $conn): ?string
{
    return null;
}

function applyMastermindMask(mysqli $conn, array $userRow, bool $forPublic = true): array
{
    $userId = (int) ($userRow['id'] ?? $userRow['user_id'] ?? 0);
    if ($userId <= 0 || !isMastermindActive($conn, $userId)) {
        return $userRow;
    }

    $displayName = getMastermindDisplayName($conn);
    $country = $userRow['country'] ?? null;

    $masked = $userRow;
    $masked['username'] = $displayName;
    $masked['name'] = $displayName;
    $masked['user_name'] = $displayName;
    $masked['display_name'] = $displayName;
    $masked['profile_url'] = null;
    $masked['country'] = $country;
    $masked['is_mastermind'] = true;

    if ($forPublic) {
        unset($masked['id'], $masked['user_id'], $masked['email'], $masked['phone'], $masked['unique_user_id']);
        $masked['user_id'] = null;
    }

    return $masked;
}

/**
 * Apply Master Mind mask to a seat list row (room_seats API).
 */
function mastermindMaskSeatRow(mysqli $conn, array $row): array
{
    $uid = (int) ($row['user_id'] ?? 0);
    if ($uid <= 0) {
        return $row;
    }

    $masked = applyMastermindMask($conn, [
        'id' => $uid,
        'user_id' => $uid,
        'username' => $row['username'] ?? '',
        'name' => $row['user_name'] ?? $row['username'] ?? '',
        'user_name' => $row['user_name'] ?? $row['username'] ?? '',
        'country' => $row['country'] ?? null,
        'profile_url' => $row['profile_url'] ?? null,
    ], true);

    if (empty($masked['is_mastermind'])) {
        return $row;
    }

    $row['username'] = $masked['username'] ?? $row['username'];
    $row['user_name'] = $masked['user_name'] ?? $masked['username'] ?? $row['user_name'];
    $row['user_id'] = null;
    if (array_key_exists('unique_user_id', $row)) {
        $row['unique_user_id'] = null;
    }
    if (array_key_exists('profile_url', $row)) {
        $row['profile_url'] = null;
    }
    $row['country'] = $masked['country'] ?? $row['country'] ?? null;
    $row['is_mastermind'] = true;

    return $row;
}

/**
 * Apply Master Mind mask to websocket/API user payload.
 */
function mastermindMaskUserInfo(mysqli $conn, array $userInfo): array
{
    $uid = (int) ($userInfo['id'] ?? $userInfo['user_id'] ?? 0);
    if ($uid <= 0) {
        return $userInfo;
    }

    $masked = applyMastermindMask($conn, array_merge($userInfo, [
        'user_id' => $uid,
        'user_name' => $userInfo['user_name'] ?? $userInfo['name'] ?? $userInfo['username'] ?? '',
    ]), true);

    if (empty($masked['is_mastermind'])) {
        return $userInfo;
    }

    $userInfo['username'] = $masked['username'] ?? $userInfo['username'];
    $userInfo['name'] = $masked['name'] ?? $masked['username'] ?? $userInfo['name'];
    $userInfo['profile_url'] = null;
    $userInfo['email'] = null;
    $userInfo['country'] = $masked['country'] ?? $userInfo['country'] ?? null;
    $userInfo['is_mastermind'] = true;
    $userInfo['id'] = null;

    return $userInfo;
}

function buildMastermindStatus(mysqli $conn, int $userId): array
{
    $settings = getMastermindSettings($conn);
    $row = getValidMastermindSubscription($conn, $userId);
    $toggledOn = $row !== null && (int) ($row['is_active'] ?? 0) === 1;

    // Keep users.mastermind_active in sync with live (toggled ON + unexpired) state
    syncMastermindActiveFlag($conn, $userId);

    return [
        'user_id' => $userId,
        'feature_enabled' => $settings['is_enabled'],
        'has_subscription' => $row !== null,
        'is_active' => $toggledOn,
        'display_name' => $settings['display_name'],
        'starts_at' => $row['starts_at'] ?? null,
        'expires_at' => $row['expires_at'] ?? null,
        'coins_paid' => isset($row['coins_paid']) ? (float) $row['coins_paid'] : 0,
        'is_free' => $row && (float) ($row['coins_paid'] ?? 0) <= 0 && !empty($row['granted_by_admin']),
        'packages' => $settings['packages'],
        'coins_per_usd' => $settings['coins_per_usd'],
    ];
}

function grantMastermindSubscription(
    mysqli $conn,
    int $userId,
    int $durationDays,
    float $coinsPaid,
    ?int $grantedByAdmin,
    string $grantNote = ''
): array {
    ensureMastermindSchema($conn);
    if ($userId <= 0) {
        mastermindError('Valid user_id is required');
    }
    if ($durationDays <= 0 || !in_array($durationDays, mastermindAllowedDays(), true)) {
        mastermindError('duration_days must be 7 or 30');
    }

    $check = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $check->bind_param('i', $userId);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        $check->close();
        mastermindError('User not found', 404);
    }
    $check->close();

    $existing = getValidMastermindSubscription($conn, $userId);
    $base = $existing ? $existing['expires_at'] : date('Y-m-d H:i:s');
    $startsAt = $existing ? $existing['starts_at'] : date('Y-m-d H:i:s');
    $expiresAt = date('Y-m-d H:i:s', strtotime($base . " +{$durationDays} days"));

    if ($existing) {
        $upd = $conn->prepare('
            UPDATE user_mastermind
            SET expires_at = ?, is_active = 1, coins_paid = coins_paid + ?,
                granted_by_admin = COALESCE(granted_by_admin, ?),
                grant_note = CASE WHEN ? != "" THEN ? ELSE grant_note END
            WHERE id = ?
        ');
        $upd->bind_param('sdissi', $expiresAt, $coinsPaid, $grantedByAdmin, $grantNote, $grantNote, $existing['id']);
        $upd->execute();
        $upd->close();
        $subId = (int) $existing['id'];
    } else {
        $ins = $conn->prepare('
            INSERT INTO user_mastermind
                (user_id, starts_at, expires_at, is_active, coins_paid, granted_by_admin, grant_note)
            VALUES (?, ?, ?, 1, ?, ?, ?)
        ');
        $ins->bind_param('issdis', $userId, $startsAt, $expiresAt, $coinsPaid, $grantedByAdmin, $grantNote);
        $ins->execute();
        $subId = (int) $conn->insert_id;
        $ins->close();
    }

    $flag = $conn->prepare('UPDATE users SET mastermind_active = 1 WHERE id = ?');
    $flag->bind_param('i', $userId);
    $flag->execute();
    $flag->close();

    return [
        'subscription_id' => $subId,
        'user_id' => $userId,
        'starts_at' => $startsAt,
        'expires_at' => $expiresAt,
        'coins_paid' => $coinsPaid,
        'granted_by_admin' => $grantedByAdmin,
        'grant_note' => $grantNote,
        'is_active' => true,
    ];
}

function buyMastermindSubscription(mysqli $conn, int $userId, int $days = 0): array
{
    $settings = getMastermindSettings($conn);
    if (!$settings['is_enabled']) {
        mastermindError('Master Mind feature is currently disabled', 403);
    }

    if ($days <= 0) {
        mastermindError('days is required (7 or 30)', 400);
    }
    if (!in_array($days, mastermindAllowedDays(), true)) {
        mastermindError('Only 7 or 30 day packages are available', 400);
    }

    $pkg = getMastermindPackagePrice($conn, $days);
    $price = (float) $pkg['price_coins'];
    $durationDays = (int) $pkg['days'];
    if ($price <= 0) {
        mastermindError('Master Mind package is not configured');
    }

    if (is_file(__DIR__ . '/user_exchange_helper.php')) {
        require_once __DIR__ . '/user_exchange_helper.php';
        $deny = user_feature_block_deny($conn, $userId, 'wallet');
        if ($deny !== null) {
            mastermindError($deny['message'], 403);
        }
    }

    $conn->begin_transaction();
    try {
        $wallet = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
        $wallet->bind_param('i', $userId);
        $wallet->execute();
        $walletRow = $wallet->get_result()->fetch_assoc();
        $wallet->close();

        if (!$walletRow) {
            $conn->query("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES ({$userId}, 0, 0)");
            $balance = 0.0;
        } else {
            $balance = (float) $walletRow['gold_coins'];
        }

        if ($balance < $price) {
            $conn->rollback();
            mastermindError('Insufficient gold coins', 400, [
                'required_coins' => $price,
                'current_balance' => $balance,
            ]);
        }

        $newBalance = $balance - $price;
        $upd = $conn->prepare('UPDATE user_coins SET gold_coins = ? WHERE user_id = ?');
        $upd->bind_param('di', $newBalance, $userId);
        $upd->execute();
        $upd->close();

        $existing = getValidMastermindSubscription($conn, $userId);
        $base = $existing ? $existing['expires_at'] : date('Y-m-d H:i:s');
        $startsAt = $existing ? $existing['starts_at'] : date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime($base . " +{$durationDays} days"));

        if ($existing) {
            $subUpd = $conn->prepare('
                UPDATE user_mastermind
                SET expires_at = ?, is_active = 1, coins_paid = coins_paid + ?
                WHERE id = ?
            ');
            $subUpd->bind_param('sdi', $expiresAt, $price, $existing['id']);
            $subUpd->execute();
            $subId = (int) $existing['id'];
            $subUpd->close();
        } else {
            $grantNote = '';
            $adminNull = null;
            $ins = $conn->prepare('
                INSERT INTO user_mastermind
                    (user_id, starts_at, expires_at, is_active, coins_paid, granted_by_admin, grant_note)
                VALUES (?, ?, ?, 1, ?, ?, ?)
            ');
            $ins->bind_param('issdis', $userId, $startsAt, $expiresAt, $price, $adminNull, $grantNote);
            $ins->execute();
            $subId = (int) $conn->insert_id;
            $ins->close();
        }

        $flag = $conn->prepare('UPDATE users SET mastermind_active = 1 WHERE id = ?');
        $flag->bind_param('i', $userId);
        $flag->execute();
        $flag->close();

        $conn->commit();

        return [
            'subscription_id' => $subId,
            'user_id' => $userId,
            'coins_deducted' => $price,
            'price_usd' => (float) $pkg['price_usd'],
            'days' => $durationDays,
            'new_balance' => $newBalance,
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'is_active' => true,
            'display_name' => $settings['display_name'],
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        mastermindError('Purchase failed: ' . $e->getMessage(), 500);
    }
}

function toggleMastermind(mysqli $conn, int $userId, int $active): array
{
    // Soft switch only — do not require is_active=1, and never clear expires_at
    $row = getValidMastermindSubscription($conn, $userId);
    if (!$row) {
        mastermindError('No Master Mind subscription found (buy a package first, or subscription expired)', 404);
    }

    $flag = $active ? 1 : 0;
    $upd = $conn->prepare('UPDATE user_mastermind SET is_active = ? WHERE id = ?');
    $upd->bind_param('ii', $flag, $row['id']);
    $upd->execute();
    $upd->close();

    $userUpd = $conn->prepare('UPDATE users SET mastermind_active = ? WHERE id = ?');
    $userUpd->bind_param('ii', $flag, $userId);
    $userUpd->execute();
    $userUpd->close();

    return [
        'user_id' => $userId,
        'has_subscription' => true,
        'is_active' => $flag === 1,
        'starts_at' => $row['starts_at'] ?? null,
        'expires_at' => $row['expires_at'] ?? null,
        'display_name' => getMastermindDisplayName($conn),
    ];
}

function deactivateMastermindSubscription(mysqli $conn, int $userId): array
{
    // Soft off (same as toggle is_active=0) — keep package dates
    return toggleMastermind($conn, $userId, 0);
}

function fetchMastermindSubscribers(mysqli $conn, string $filter = 'active', int $limit = 50, int $offset = 0): array
{
    ensureMastermindSchema($conn);
    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);

    $where = '1=1';
    if ($filter === 'active') {
        $where = 'um.is_active = 1 AND um.expires_at > NOW()';
    } elseif ($filter === 'expired') {
        $where = 'um.expires_at <= NOW()';
    }

    $sql = "
        SELECT um.*, u.username, u.name, u.country, u.unique_user_id, u.mastermind_active
        FROM user_mastermind um
        JOIN users u ON u.id = um.user_id
        WHERE {$where}
        ORDER BY um.expires_at DESC
        LIMIT ? OFFSET ?
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as &$row) {
        $row['is_free'] = (float) ($row['coins_paid'] ?? 0) <= 0 && !empty($row['granted_by_admin']);
    }
    unset($row);

    return ['subscribers' => $rows, 'limit' => $limit, 'offset' => $offset, 'filter' => $filter];
}

function verifyMastermindAdmin(mysqli $conn, int $adminId): bool
{
    if ($adminId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT role FROM admins WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $adminId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return false;
    }
    if (($row['role'] ?? '') === 'admin') {
        return true;
    }
    $perm = $conn->prepare("SELECT 1 FROM admin_permissions WHERE admin_id = ? AND permission_key = 'mastermind' LIMIT 1");
    $perm->bind_param('i', $adminId);
    $perm->execute();
    $ok = $perm->get_result()->num_rows > 0;
    $perm->close();
    return $ok;
}
