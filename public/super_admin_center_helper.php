<?php
/**
 * Flutter Super Admin Center helpers (app user with Super Admin role).
 */

function sa_center_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $wa = $conn->query("SHOW COLUMNS FROM users LIKE 'sa_whatsapp'");
        if (!$wa || $wa->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN sa_whatsapp VARCHAR(32) NULL DEFAULT NULL");
        }

        $inv = $conn->query("SHOW COLUMNS FROM bd_developers LIKE 'invited_by_user_id'");
        if (!$inv || $inv->num_rows === 0) {
            $conn->query("ALTER TABLE bd_developers ADD COLUMN invited_by_user_id BIGINT NULL DEFAULT NULL");
            try {
                $conn->query("ALTER TABLE bd_developers ADD INDEX idx_bd_invited_by (invited_by_user_id)");
            } catch (Throwable $e) {
                // index may already exist
            }
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS super_admin_salary_wallet (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS super_admin_salary_history (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                period CHAR(7) NOT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'in_progress',
                bd_count INT UNSIGNED NOT NULL DEFAULT 0,
                agency_count INT UNSIGNED NOT NULL DEFAULT 0,
                team_salary DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_sa_salary_period (user_id, period),
                INDEX idx_sa_salary_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // Non-fatal — Center APIs still return profile/role/salary when possible
    }
}

function sa_center_bd_agencies_has_bd_id(mysqli $conn): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $q = $conn->query("SHOW COLUMNS FROM bd_agencies LIKE 'bd_id'");
        $cached = ($q && $q->num_rows > 0);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

function sa_center_normalize_role_name(string $name): string
{
    // strtolower FIRST — preg '/[^a-z0-9]/' is case-sensitive and was wiping "S"/"A" from "Super Admin" → "uperdmin"
    $name = strtolower(trim($name));
    return preg_replace('/[^a-z0-9]+/', '', $name) ?? '';
}

function sa_center_user_is_super_admin(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("
        SELECT r.name
        FROM user_roles ur
        INNER JOIN roles r ON r.id = ur.role_id
        WHERE ur.user_id = ?
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = false;
    while ($row = $res->fetch_assoc()) {
        $n = sa_center_normalize_role_name((string) ($row['name'] ?? ''));
        if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
            $ok = true;
            break;
        }
    }
    $stmt->close();
    return $ok;
}

function sa_center_load_user(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare("
        SELECT id, name, username, unique_user_id, profile_url, country, phone, sa_whatsapp
        FROM users
        WHERE id = ? OR unique_user_id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return null;
    }
    $refInt = $userId;
    $refStr = (string) $userId;
    $stmt->bind_param('is', $refInt, $refStr);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function sa_center_normalize_whatsapp(string $raw): string
{
    $clean = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
    return $clean;
}

function sa_center_salary_balance(mysqli $conn, int $userId): float
{
    $stmt = $conn->prepare('SELECT balance FROM super_admin_salary_wallet WHERE user_id = ? LIMIT 1');
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (float) $row['balance'] : 0.0;
}

function sa_center_bd_agency_counts(mysqli $conn, int $saUserId, string $country): array
{
    $types = 'i';
    $params = [$saUserId];
    $countrySql = '';
    if ($country !== '' && strcasecmp($country, 'Global') !== 0) {
        $countrySql = ' AND u.country = ?';
        $types .= 's';
        $params[] = $country;
    }

    $agencyExpr = sa_center_bd_agencies_has_bd_id($conn)
        ? 'COALESCE(SUM((SELECT COUNT(*) FROM bd_agencies ba WHERE ba.bd_id = bd.id)), 0)'
        : '0';

    $sql = "
        SELECT
            COUNT(*) AS bd_count,
            {$agencyExpr} AS agency_count
        FROM bd_developers bd
        INNER JOIN users u ON u.id = bd.user_id
        WHERE bd.is_bd = 1
          AND bd.invited_by_user_id = ?
          {$countrySql}
    ";
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['bd_count' => 0, 'agency_count' => 0];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return [
            'bd_count' => (int) ($row['bd_count'] ?? 0),
            'agency_count' => (int) ($row['agency_count'] ?? 0),
        ];
    } catch (Throwable $e) {
        return ['bd_count' => 0, 'agency_count' => 0];
    }
}

function sa_center_upsert_current_month(mysqli $conn, int $saUserId, string $country): void
{
    $period = date('Y-m');
    $counts = sa_center_bd_agency_counts($conn, $saUserId, $country);
    $stmt = $conn->prepare("
        INSERT INTO super_admin_salary_history (user_id, period, status, bd_count, agency_count, team_salary)
        VALUES (?, ?, 'in_progress', ?, ?, 0.00)
        ON DUPLICATE KEY UPDATE
            status = IF(status = 'paid', status, 'in_progress'),
            bd_count = VALUES(bd_count),
            agency_count = VALUES(agency_count)
    ");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('isii', $saUserId, $period, $counts['bd_count'], $counts['agency_count']);
    $stmt->execute();
    $stmt->close();
}

function sa_center_list_bds(mysqli $conn, int $saUserId, string $country): array
{
    $types = 'i';
    $params = [$saUserId];
    $countrySql = '';
    if ($country !== '' && strcasecmp($country, 'Global') !== 0) {
        $countrySql = ' AND u.country = ?';
        $types .= 's';
        $params[] = $country;
    }
    $agencyExpr = sa_center_bd_agencies_has_bd_id($conn)
        ? '(SELECT COUNT(*) FROM bd_agencies ba WHERE ba.bd_id = bd.id)'
        : '0';

    $sql = "
        SELECT
            bd.id AS bd_id,
            u.id AS user_id,
            u.name,
            u.username,
            u.unique_user_id,
            u.profile_url,
            u.country,
            {$agencyExpr} AS agency_count
        FROM bd_developers bd
        INNER JOIN users u ON u.id = bd.user_id
        WHERE bd.is_bd = 1
          AND bd.invited_by_user_id = ?
          {$countrySql}
        ORDER BY bd.id DESC
        LIMIT 200
    ";
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = [
                'bd_id' => (int) $row['bd_id'],
                'user_id' => (int) $row['user_id'],
                'name' => (string) ($row['name'] ?: $row['username']),
                'username' => (string) ($row['username'] ?? ''),
                'uid' => (string) ($row['unique_user_id'] ?: $row['user_id']),
                'unique_user_id' => $row['unique_user_id'],
                'profile_url' => $row['profile_url'],
                'country' => $row['country'],
                'agency_count' => (int) $row['agency_count'],
            ];
        }
        $stmt->close();
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}
