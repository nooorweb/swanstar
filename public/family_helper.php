<?php

function family_column_exists(mysqli $conn, string $table, string $column): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function family_add_column_if_missing(mysqli $conn, string $table, string $column, string $definition): void
{
    if (!family_column_exists($conn, $table, $column)) {
        $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function family_index_exists(mysqli $conn, string $table, string $indexName): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeIndex = $conn->real_escape_string($indexName);
    $result = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function family_auto_approve_pending(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    try {
        // Leaders of pending families must be members before the family goes live.
        $conn->query("
            INSERT IGNORE INTO family_members (family_id, user_id, role)
            SELECT family_id, leader_id, 'leader'
            FROM families
            WHERE approval_status = 'pending' AND leader_id > 0
        ");
        $conn->query("
            UPDATE families
            SET approval_status = 'approved',
                approved_at = COALESCE(approved_at, NOW()),
                rejected_at = NULL,
                rejected_by = NULL,
                rejection_reason = NULL,
                updated_at = NOW()
            WHERE approval_status = 'pending'
        ");
        if (family_column_exists($conn, 'users', 'is_family')) {
            $conn->query("
                UPDATE users u
                INNER JOIN family_members fm ON fm.user_id = u.id
                INNER JOIN families f ON f.family_id = fm.family_id
                SET u.is_family = 1
                WHERE f.approval_status = 'approved'
            ");
        }
        $done = true;
    } catch (Throwable $e) {
        error_log('family_auto_approve_pending: ' . $e->getMessage());
    }
}

function family_ensure_schema(mysqli $conn): void
{
    family_auto_approve_pending($conn);
    return; // Bypass dynamic schema updates in production
    $conn->query("
        CREATE TABLE IF NOT EXISTS families (
            id INT AUTO_INCREMENT PRIMARY KEY,
            family_id VARCHAR(5) UNIQUE NOT NULL,
            leader_id INT NOT NULL,
            name VARCHAR(255) NOT NULL,
            logo TEXT,
            level INT DEFAULT 0,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_family_id (family_id),
            INDEX idx_leader_id (leader_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            family_id VARCHAR(5) NOT NULL,
            user_id INT NOT NULL,
            role ENUM('leader', 'member', 'admin') DEFAULT 'member',
            joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_family (user_id, family_id),
            INDEX idx_family_id (family_id),
            INDEX idx_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            family_id VARCHAR(5) NOT NULL,
            user_id INT NOT NULL,
            status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            responded_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE KEY unique_user_family_request (user_id, family_id, status),
            INDEX idx_family_id (family_id),
            INDEX idx_user_id (user_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_sending_stats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            family_id VARCHAR(5) UNIQUE NOT NULL,
            total_sending DECIMAL(15,2) DEFAULT 0.00,
            monthly_sending DECIMAL(15,2) DEFAULT 0.00,
            current_month VARCHAR(7) NOT NULL,
            last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_family_id (family_id),
            INDEX idx_current_month (current_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_levels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level_number INT NOT NULL UNIQUE,
            name VARCHAR(255) NOT NULL,
            min_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            max_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT DEFAULT NULL,
            updated_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_family_levels_active (is_active),
            INDEX idx_family_levels_bounds (min_coins, max_coins)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_gift_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            family_id VARCHAR(5) NOT NULL,
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            gift_id INT NOT NULL,
            gift_transaction_id INT NOT NULL,
            room_id INT DEFAULT NULL,
            coins_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_family_gift_tx (gift_transaction_id),
            INDEX idx_family_gift_family (family_id),
            INDEX idx_family_gift_sender (sender_id),
            INDEX idx_family_gift_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS family_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT NOT NULL,
            updated_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_family_settings_key (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    family_add_column_if_missing($conn, 'families', 'approval_status', "VARCHAR(20) NOT NULL DEFAULT 'pending'");
    family_add_column_if_missing($conn, 'families', 'approved_at', "DATETIME DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'approved_by', "INT DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'rejected_at', "DATETIME DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'rejected_by', "INT DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'rejection_reason', "TEXT DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'deducted_coins', "DECIMAL(15,2) NOT NULL DEFAULT 0.00");
    family_add_column_if_missing($conn, 'families', 'deduction_refunded_at', "DATETIME DEFAULT NULL");
    family_add_column_if_missing($conn, 'families', 'deduction_refunded_by', "INT DEFAULT NULL");

    // Avoid running unconditional ALTER TABLE in production on every request.
    // This causes metadata locking and blocks the database, bringing down the server.
    /*
    try {
        @$conn->query("ALTER TABLE families ALTER COLUMN level SET DEFAULT 0");
    } catch (Throwable $e) {
    }
    try {
        @$conn->query("ALTER TABLE families DROP CHECK families_chk_1");
    } catch (Throwable $e) {
    }
    try {
        @$conn->query("ALTER TABLE families ADD CONSTRAINT families_chk_1 CHECK (level >= 0 AND level <= 20)");
    } catch (Throwable $e) {
    }
    */

    if (!family_column_exists($conn, 'users', 'is_family')) {
        $conn->query("ALTER TABLE users ADD COLUMN is_family TINYINT(1) DEFAULT 0");
    }

    if (!family_index_exists($conn, 'families', 'idx_families_approval_status')) {
        $conn->query("CREATE INDEX idx_families_approval_status ON families (approval_status)");
    }

    $defaultExists = false;
    $defaultCheck = $conn->prepare("SELECT id FROM family_settings WHERE setting_key = 'family_creation_deduction' LIMIT 1");
    if ($defaultCheck) {
        $defaultCheck->execute();
        $defaultResult = $defaultCheck->get_result();
        $defaultExists = $defaultResult->num_rows > 0;
        $defaultCheck->close();
    }
    if (!$defaultExists) {
        $defaultInsert = $conn->prepare("
            INSERT INTO family_settings (setting_key, setting_value, updated_by)
            VALUES ('family_creation_deduction', '150000', NULL)
        ");
        if ($defaultInsert) {
            $defaultInsert->execute();
            $defaultInsert->close();
        }
    }
    // family_repair_orphan_families($conn); // Removed to avoid slow query on every request
}

function family_format_logo_url(?string $logo): ?string
{
    $logo = trim((string) $logo);
    if ($logo === '') {
        return null;
    }

    if (preg_match('/^https?:\/\//i', $logo)) {
        return $logo;
    }

    if (str_starts_with($logo, '//')) {
        return 'https:' . $logo;
    }

    // Use the public origin even behind an HTTP reverse proxy or in CLI callers.
    return 'https://swanstarvoice.online/' . ltrim($logo, '/');
}

function family_get_active_levels(mysqli $conn): array
{
    family_ensure_schema($conn);

    $rows = [];
    $result = $conn->query("
        SELECT id, level_number, name, min_coins, max_coins
        FROM family_levels
        WHERE is_active = 1
        ORDER BY level_number ASC, min_coins ASC, id ASC
    ");

    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'level_number' => (int) $row['level_number'],
                'name' => (string) ($row['name'] ?? ''),
                'min_coins' => (float) ($row['min_coins'] ?? 0),
                'max_coins' => (float) ($row['max_coins'] ?? 0),
            ];
        }
    }

    return $rows;
}

function family_get_creation_deduction(mysqli $conn): float
{
    family_ensure_schema($conn);

    $stmt = $conn->prepare("
        SELECT setting_value
        FROM family_settings
        WHERE setting_key = 'family_creation_deduction'
        LIMIT 1
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $value = 150000.0;
    if ($result instanceof mysqli_result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $value = max(0, (float) ($row['setting_value'] ?? 150000));
    }
    $stmt->close();

    return $value;
}

function family_set_creation_deduction(mysqli $conn, float $amount, ?int $updatedBy = null): void
{
    family_ensure_schema($conn);

    $normalizedAmount = max(0, $amount);
    $stmt = $conn->prepare("
        INSERT INTO family_settings (setting_key, setting_value, updated_by)
        VALUES ('family_creation_deduction', ?, ?)
        ON DUPLICATE KEY UPDATE
            setting_value = VALUES(setting_value),
            updated_by = VALUES(updated_by),
            updated_at = NOW()
    ");
    $stringAmount = number_format($normalizedAmount, 2, '.', '');
    $stmt->bind_param('si', $stringAmount, $updatedBy);
    $stmt->execute();
    $stmt->close();
}

function family_resolve_level(array $levels, float $coins): ?array
{
    if (empty($levels)) {
        return null;
    }

    $matched = null;
    foreach ($levels as $level) {
        $min = (float) ($level['min_coins'] ?? 0);
        $max = (float) ($level['max_coins'] ?? 0);
        if ($coins >= $min && $coins <= $max) {
            $matched = $level;
            break;
        }
    }

    if ($matched !== null) {
        return $matched;
    }

    $last = end($levels);
    if ($last !== false && $coins >= (float) ($last['min_coins'] ?? 0)) {
        return $last;
    }

    return null;
}

function family_get_stats(mysqli $conn, string $familyId): array
{
    family_ensure_schema($conn);

    $stmt = $conn->prepare("
        SELECT total_sending, monthly_sending, current_month, last_updated
        FROM family_sending_stats
        WHERE family_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('s', $familyId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
    $stmt->close();

    if (!$row) {
        return [
            'total_sending' => 0.0,
            'monthly_sending' => 0.0,
            'current_month' => (new DateTime('now', new DateTimeZone('Asia/Karachi')))->format('Y-m'),
            'last_updated' => null,
        ];
    }

    return [
        'total_sending' => (float) ($row['total_sending'] ?? 0),
        'monthly_sending' => (float) ($row['monthly_sending'] ?? 0),
        'current_month' => (string) ($row['current_month'] ?? date('Y-m')),
        'last_updated' => $row['last_updated'] ?? null,
    ];
}

function family_sync_level(mysqli $conn, string $familyId): array
{
    family_ensure_schema($conn);

    $stats = family_get_stats($conn, $familyId);
    $levels = family_get_active_levels($conn);
    $resolvedLevel = family_resolve_level($levels, (float) $stats['total_sending']);
    $levelNumber = $resolvedLevel['level_number'] ?? 0;

    $update = $conn->prepare("UPDATE families SET level = ? WHERE family_id = ?");
    $update->bind_param('is', $levelNumber, $familyId);
    $update->execute();
    $update->close();

    return [
        'current_level' => $resolvedLevel ? [
            'id' => (int) $resolvedLevel['id'],
            'level_number' => (int) $resolvedLevel['level_number'],
            'name' => (string) $resolvedLevel['name'],
            'min_coins' => (float) $resolvedLevel['min_coins'],
            'max_coins' => (float) $resolvedLevel['max_coins'],
        ] : null,
        'stats' => $stats,
        'levels' => $levels,
    ];
}

/**
 * Recalculate a family's total and monthly sending based strictly on currently active members.
 * Updates family_sending_stats and syncs family level.
 */
function family_recalculate_stats(mysqli $conn, string $familyId): array
{
    family_ensure_schema($conn);
    $currentMonth = family_karachi_month();

    // Sum all-time sending by current active members in this family
    $totalStmt = $conn->prepare("
        SELECT COALESCE(SUM(fgt.coins_amount), 0.00) AS total
        FROM family_members fm
        JOIN family_gift_transactions fgt 
          ON fgt.sender_id = fm.user_id AND fgt.family_id = fm.family_id
        WHERE fm.family_id = ?
    ");
    $totalStmt->bind_param('s', $familyId);
    $totalStmt->execute();
    $totalSending = (float) ($totalStmt->get_result()->fetch_assoc()['total'] ?? 0.0);
    $totalStmt->close();

    // Sum current month sending by current active members in this family
    $monthlyStmt = $conn->prepare("
        SELECT COALESCE(SUM(fgt.coins_amount), 0.00) AS monthly
        FROM family_members fm
        JOIN family_gift_transactions fgt 
          ON fgt.sender_id = fm.user_id AND fgt.family_id = fm.family_id
        WHERE fm.family_id = ?
          AND DATE_FORMAT(fgt.created_at, '%Y-%m') = ?
    ");
    $monthlyStmt->bind_param('ss', $familyId, $currentMonth);
    $monthlyStmt->execute();
    $monthlySending = (float) ($monthlyStmt->get_result()->fetch_assoc()['monthly'] ?? 0.0);
    $monthlyStmt->close();

    // Update family_sending_stats
    $upsert = $conn->prepare("
        INSERT INTO family_sending_stats (family_id, total_sending, monthly_sending, current_month, last_updated)
        VALUES (?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            total_sending = VALUES(total_sending),
            monthly_sending = VALUES(monthly_sending),
            current_month = VALUES(current_month),
            last_updated = NOW()
    ");
    $upsert->bind_param('sdds', $familyId, $totalSending, $monthlySending, $currentMonth);
    $upsert->execute();
    $upsert->close();

    // Sync level to match new total_sending
    $sync = family_sync_level($conn, $familyId);

    return [
        'family_id' => $familyId,
        'total_sending' => $totalSending,
        'monthly_sending' => $monthlySending,
        'current_month' => $currentMonth,
        'current_level' => $sync['current_level'] ?? null,
    ];
}

function family_get_next_level(array $levels, ?array $currentLevel): ?array
{
    if (empty($levels)) {
        return null;
    }

    if ($currentLevel === null) {
        return $levels[0];
    }

    foreach ($levels as $level) {
        if ((int) $level['level_number'] > (int) $currentLevel['level_number']) {
            return $level;
        }
    }

    return null;
}

function family_get_user_family_row(mysqli $conn, int $userId, bool $approvedOnly = true): ?array
{
    // Schema check removed for performance on login

    $statusSql = $approvedOnly ? "AND f.approval_status = 'approved'" : '';

    $stmt = $conn->prepare("
        SELECT
            f.*,
            fm.role,
            fm.joined_at,
            u.username AS leader_username,
            u.name AS leader_name,
            u.profile_url AS leader_profile_url
        FROM family_members fm
        JOIN families f ON f.family_id = fm.family_id
        LEFT JOIN users u ON u.id = f.leader_id
        WHERE fm.user_id = ?
        {$statusSql}
        ORDER BY
            CASE f.approval_status
                WHEN 'approved' THEN 1
                WHEN 'pending' THEN 2
                ELSE 3
            END,
            f.id DESC
        LIMIT 1
    ");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
    $stmt->close();

    return $row ?: null;
}

function family_get_pending_led_family(mysqli $conn, int $userId): ?array
{
    family_ensure_schema($conn);

    $stmt = $conn->prepare("
        SELECT *
        FROM families
        WHERE leader_id = ? AND approval_status IN ('pending', 'rejected')
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
    $stmt->close();

    return $row ?: null;
}

function family_get_member_count(mysqli $conn, string $familyId): int
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM family_members WHERE family_id = ?");
    $stmt->bind_param('s', $familyId);
    $stmt->execute();
    $result = $stmt->get_result();
    $count = (int) (($result->fetch_assoc()['total'] ?? 0));
    $stmt->close();
    return $count;
}

function family_build_response(mysqli $conn, array $familyRow, ?int $viewerUserId = null): array
{
    $familyId = (string) ($familyRow['family_id'] ?? '');
    $sync = family_sync_level($conn, $familyId);
    $currentLevel = $sync['current_level'];
    $nextLevel = family_get_next_level($sync['levels'], $currentLevel);

    $viewerRole = null;
    $viewerRequestStatus = null;
    if ($viewerUserId !== null && $viewerUserId > 0) {
        $memberStmt = $conn->prepare("SELECT role FROM family_members WHERE family_id = ? AND user_id = ? LIMIT 1");
        $memberStmt->bind_param('si', $familyId, $viewerUserId);
        $memberStmt->execute();
        $memberResult = $memberStmt->get_result();
        if ($memberResult->num_rows > 0) {
            $viewerRole = (string) (($memberResult->fetch_assoc()['role'] ?? 'member'));
        }
        $memberStmt->close();

        if ($viewerRole === null) {
            $requestStmt = $conn->prepare("
                SELECT status
                FROM family_requests
                WHERE family_id = ? AND user_id = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $requestStmt->bind_param('si', $familyId, $viewerUserId);
            $requestStmt->execute();
            $requestResult = $requestStmt->get_result();
            if ($requestResult->num_rows > 0) {
                $viewerRequestStatus = (string) (($requestResult->fetch_assoc()['status'] ?? 'pending'));
            }
            $requestStmt->close();
        }
    }

    return [
        'id' => (int) ($familyRow['id'] ?? 0),
        'family_id' => $familyId,
        'name' => (string) ($familyRow['name'] ?? ''),
        'logo' => family_format_logo_url($familyRow['logo'] ?? null),
        'description' => (string) ($familyRow['description'] ?? ''),
        'approval_status' => (string) ($familyRow['approval_status'] ?? 'pending'),
        'rejection_reason' => $familyRow['rejection_reason'] ?? null,
        'leader' => [
            'user_id' => (int) ($familyRow['leader_id'] ?? 0),
            'username' => (string) ($familyRow['leader_username'] ?? ''),
            'name' => (string) ($familyRow['leader_name'] ?? ''),
            'profile_url' => family_format_logo_url($familyRow['leader_profile_url'] ?? null) ?? '',
            'role' => 'leader',
        ],
        'member_count' => family_get_member_count($conn, $familyId),
        // Keep the banner usable before staff configure the progression tiers.
        // This is a display fallback; it does not change stored levels or thresholds.
        'level' => $currentLevel ?? ['name' => 'Iron', 'level_number' => 1],
        'next_level' => $nextLevel,
        'total_sending' => (float) ($sync['stats']['total_sending'] ?? 0),
        'monthly_sending' => (float) ($sync['stats']['monthly_sending'] ?? 0),
        'viewer_role' => $viewerRole,
        'viewer_request_status' => $viewerRequestStatus,
        'created_at' => $familyRow['created_at'] ?? null,
        'updated_at' => $familyRow['updated_at'] ?? null,
        'approved_at' => $familyRow['approved_at'] ?? null,
        'joined_at' => $familyRow['joined_at'] ?? null,
    ];
}

function family_record_gift_progress(
    mysqli $conn,
    int $senderId,
    int $receiverId,
    int $giftId,
    float $coinsAmount,
    int $giftTransactionId,
    ?int $roomId = null
): array {
    family_ensure_schema($conn);

    $familyStmt = $conn->prepare("
        SELECT fm.family_id
        FROM family_members fm
        JOIN families f ON f.family_id = fm.family_id
        WHERE fm.user_id = ? AND f.approval_status = 'approved'
        LIMIT 1
    ");
    $familyStmt->bind_param('i', $senderId);
    $familyStmt->execute();
    $familyResult = $familyStmt->get_result();

    if ($familyResult->num_rows === 0) {
        $familyStmt->close();
        return ['recorded' => false, 'reason' => 'sender_not_in_approved_family'];
    }

    $familyId = (string) (($familyResult->fetch_assoc()['family_id'] ?? ''));
    $familyStmt->close();

    $insertTx = $conn->prepare("
        INSERT IGNORE INTO family_gift_transactions (
            family_id,
            sender_id,
            receiver_id,
            gift_id,
            gift_transaction_id,
            room_id,
            coins_amount,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $insertTx->bind_param(
        'siiiiid',
        $familyId,
        $senderId,
        $receiverId,
        $giftId,
        $giftTransactionId,
        $roomId,
        $coinsAmount
    );
    $insertTx->execute();
    $inserted = $insertTx->affected_rows > 0;
    $insertTx->close();

    if (!$inserted) {
        return ['recorded' => false, 'reason' => 'already_recorded', 'family_id' => $familyId];
    }

    $currentMonth = (new DateTime('now', new DateTimeZone('Asia/Karachi')))->format('Y-m');
    $existingStats = family_get_stats($conn, $familyId);

    if ($existingStats['current_month'] !== $currentMonth && $existingStats['last_updated'] !== null) {
        $updateStats = $conn->prepare("
            INSERT INTO family_sending_stats (family_id, total_sending, monthly_sending, current_month, last_updated)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                total_sending = total_sending + VALUES(total_sending),
                monthly_sending = VALUES(monthly_sending),
                current_month = VALUES(current_month),
                last_updated = NOW()
        ");
        $updateStats->bind_param('sdds', $familyId, $coinsAmount, $coinsAmount, $currentMonth);
    } else {
        $updateStats = $conn->prepare("
            INSERT INTO family_sending_stats (family_id, total_sending, monthly_sending, current_month, last_updated)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                total_sending = total_sending + VALUES(total_sending),
                monthly_sending = monthly_sending + VALUES(monthly_sending),
                current_month = VALUES(current_month),
                last_updated = NOW()
        ");
        $updateStats->bind_param('sdds', $familyId, $coinsAmount, $coinsAmount, $currentMonth);
    }
    $updateStats->execute();
    $updateStats->close();

    $sync = family_sync_level($conn, $familyId);

    return [
        'recorded' => true,
        'family_id' => $familyId,
        'stats' => $sync['stats'],
        'current_level' => $sync['current_level'],
    ];
}

function family_karachi_month(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Karachi')))->format('Y-m');
}

/**
 * Members exist but families rows were deleted — restore so Top Family APIs return data.
 */
function family_repair_orphan_families(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $orphan = $conn->query("
        SELECT DISTINCT fm.family_id
        FROM family_members fm
        LEFT JOIN families f ON f.family_id = fm.family_id
        WHERE f.family_id IS NULL
          AND fm.family_id IS NOT NULL
          AND fm.family_id <> ''
        LIMIT 50
    ");
    if ($orphan instanceof mysqli_result) {
        while ($row = $orphan->fetch_assoc()) {
            $fid = (string) ($row['family_id'] ?? '');
            if ($fid === '') {
                continue;
            }

            $leaderId = 0;
            $st = $conn->prepare("SELECT user_id FROM family_members WHERE family_id = ? AND role = 'leader' LIMIT 1");
            if ($st) {
                $st->bind_param('s', $fid);
                $st->execute();
                $r = $st->get_result()->fetch_assoc();
                $st->close();
                $leaderId = (int) ($r['user_id'] ?? 0);
            }
            if ($leaderId <= 0) {
                $st = $conn->prepare("SELECT user_id FROM family_members WHERE family_id = ? ORDER BY joined_at ASC, id ASC LIMIT 1");
                if ($st) {
                    $st->bind_param('s', $fid);
                    $st->execute();
                    $r = $st->get_result()->fetch_assoc();
                    $st->close();
                    $leaderId = (int) ($r['user_id'] ?? 0);
                }
                if ($leaderId > 0) {
                    $up = $conn->prepare("UPDATE family_members SET role = 'leader' WHERE family_id = ? AND user_id = ?");
                    if ($up) {
                        $up->bind_param('si', $fid, $leaderId);
                        $up->execute();
                        $up->close();
                    }
                }
            }
            if ($leaderId <= 0) {
                continue;
            }

            $name = $fid;
            $ust = $conn->prepare("SELECT COALESCE(NULLIF(TRIM(name), ''), NULLIF(TRIM(username), ''), ?) AS n FROM users WHERE id = ? LIMIT 1");
            if ($ust) {
                $ust->bind_param('si', $fid, $leaderId);
                $ust->execute();
                $ur = $ust->get_result()->fetch_assoc();
                $ust->close();
                if (!empty($ur['n'])) {
                    $name = (string) $ur['n'];
                }
            }

            $ins = $conn->prepare("
                INSERT INTO families (family_id, leader_id, name, approval_status, approved_at, level)
                VALUES (?, ?, ?, 'approved', NOW(), 1)
            ");
            if ($ins) {
                $ins->bind_param('sis', $fid, $leaderId, $name);
                $ins->execute();
                $ins->close();
            }

            $flag = $conn->prepare("
                UPDATE users u
                INNER JOIN family_members fm ON fm.user_id = u.id
                SET u.is_family = 1
                WHERE fm.family_id = ?
            ");
            if ($flag) {
                $flag->bind_param('s', $fid);
                $flag->execute();
                $flag->close();
            }
        }
    }

    family_refresh_sending_stats($conn);
}

function family_refresh_sending_stats(mysqli $conn): void
{
    $lock = sys_get_temp_dir() . '/shaheen_family_stats_refresh.lock';
    if (is_file($lock) && (time() - (int) filemtime($lock)) < 45) {
        return;
    }
    @touch($lock);

    $month = family_karachi_month();
    $monthEsc = $conn->real_escape_string($month);

    $conn->query("
        INSERT INTO family_sending_stats (family_id, total_sending, monthly_sending, current_month, last_updated)
        SELECT
            fm.family_id,
            COALESCE(SUM(gt.gift_price), 0),
            COALESCE(SUM(CASE
                WHEN DATE_FORMAT(DATE_ADD(gt.created_at, INTERVAL 5 HOUR), '%Y-%m') = '{$monthEsc}'
                THEN gt.gift_price ELSE 0 END), 0),
            '{$monthEsc}',
            NOW()
        FROM family_members fm
        INNER JOIN families f ON f.family_id = fm.family_id AND f.approval_status = 'approved'
        LEFT JOIN gift_transactions gt ON gt.sender_id = fm.user_id
        GROUP BY fm.family_id
        ON DUPLICATE KEY UPDATE
            total_sending = VALUES(total_sending),
            monthly_sending = VALUES(monthly_sending),
            current_month = VALUES(current_month),
            last_updated = NOW()
    ");
}
