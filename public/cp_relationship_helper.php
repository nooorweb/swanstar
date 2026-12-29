<?php
/**
 * CP Relationship System — categories, levels, gifts, confirmation, max 6 active/user.
 */

if (!function_exists('cp_rel_max_active')) {
    function cp_rel_max_active(): int
    {
        return 6;
    }
}

if (!function_exists('cp_rel_request_ttl_seconds')) {
    function cp_rel_request_ttl_seconds(): int
    {
        return 3600;
    }
}

if (!function_exists('cp_rel_pending_deadline_ts')) {
    function cp_rel_pending_deadline_ts(array $row): int
    {
        $createdAt = trim((string) ($row['created_at'] ?? ''));
        if ($createdAt !== '') {
            $createdTs = strtotime($createdAt);
            if ($createdTs !== false && $createdTs > 0) {
                return $createdTs + cp_rel_request_ttl_seconds();
            }
        }
        return 0;
    }
}

if (!function_exists('cp_rel_is_pending_expired')) {
    function cp_rel_is_pending_expired(array $row): bool
    {
        if (($row['status'] ?? '') !== 'pending') {
            return false;
        }
        $deadlineTs = cp_rel_pending_deadline_ts($row);
        return $deadlineTs > 0 && $deadlineTs < time();
    }
}

if (!function_exists('cp_rel_pending_timing_fields')) {
    function cp_rel_pending_timing_fields(array $row): array
    {
        $ttl = cp_rel_request_ttl_seconds();
        $createdAt = trim((string) ($row['created_at'] ?? ''));
        $deadlineTs = cp_rel_pending_deadline_ts($row);
        $remaining = $deadlineTs > 0 ? max(0, $deadlineTs - time()) : 0;

        return [
            'created_at' => $createdAt,
            'expires_at' => $deadlineTs > 0 ? date('Y-m-d H:i:s', $deadlineTs) : '',
            'ttl_seconds' => $ttl,
            'seconds_remaining' => $remaining,
            'is_expired' => ($row['status'] ?? '') === 'pending' && $remaining <= 0 && $deadlineTs > 0,
        ];
    }
}

if (!function_exists('cp_rel_format_relationship_row')) {
    function cp_rel_format_relationship_row(array $row, int $viewerUserId, ?mysqli $conn = null): array
    {
        $userAId = (int) ($row['user_a_id'] ?? 0);
        $userBId = (int) ($row['user_b_id'] ?? 0);
        $requesterId = (int) ($row['requester_id'] ?? 0);
        $partnerId = ($viewerUserId === $userAId) ? $userBId : (($viewerUserId === $userBId) ? $userAId : 0);
        $isIncoming = $requesterId > 0 && $viewerUserId !== $requesterId && $partnerId > 0;

        $timing = cp_rel_pending_timing_fields($row);

        $partnerUsername = $partnerId === $userAId
            ? (string) ($row['user_a_username'] ?? '')
            : (string) ($row['user_b_username'] ?? '');
        $partnerName = $partnerId === $userAId
            ? (string) ($row['user_a_name'] ?? '')
            : (string) ($row['user_b_name'] ?? '');
        if ($partnerName === '') {
            $partnerName = $partnerUsername;
        }
        $partnerAvatar = $partnerId === $userAId
            ? ($row['user_a_avatar'] ?? null)
            : ($row['user_b_avatar'] ?? null);
        $partnerProfileUrl = cp_rel_public_media_url(is_string($partnerAvatar) ? $partnerAvatar : null);
        $cpValue = (float) ($row['cp_value'] ?? 0);
        $categoryId = (int) ($row['category_id'] ?? 0);
        $confirmedAt = trim((string) ($row['confirmed_at'] ?? ''));
        $createdRaw = trim((string) ($row['created_at'] ?? $timing['created_at'] ?? ''));
        $updatedRaw = trim((string) ($row['updated_at'] ?? ''));
        $startedAt = cp_rel_bond_started_at($confirmedAt, $createdRaw, $updatedRaw);
        $daysTogether = cp_rel_days_together($startedAt);
        $acceptedAt = $confirmedAt !== '' ? $confirmedAt : $startedAt;
        $nextLevelCp = 0.0;
        if ($conn instanceof mysqli && $categoryId > 0) {
            $nextLevelCp = cp_rel_next_level_cp($conn, $categoryId, $cpValue);
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'relationship_id' => (int) ($row['id'] ?? 0),
            'user_id' => $viewerUserId,
            'user_a_id' => $userAId,
            'user_b_id' => $userBId,
            'requester_id' => $requesterId,
            'partner_id' => $partnerId,
            'is_incoming_request' => $isIncoming,
            'category_id' => $categoryId,
            'category_slug' => (string) ($row['category_slug'] ?? ''),
            'category_name' => (string) ($row['category_name'] ?? ''),
            'category_icon' => $row['category_icon'] ?? null,
            'status' => (string) ($row['status'] ?? ''),
            'cp_value' => $cpValue,
            'current_level' => (int) ($row['current_level'] ?? 0),
            'next_level_cp' => $nextLevelCp,
            'created_at' => $createdRaw !== '' ? $createdRaw : $startedAt,
            'started_at' => $startedAt,
            'cp_since' => $startedAt,
            'accepted_at' => $acceptedAt,
            'days_together' => $daysTogether,
            'days' => $daysTogether,
            'expires_at' => $timing['expires_at'],
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $timing['seconds_remaining'],
            'is_expired' => $timing['is_expired'],
            'confirmed_at' => $confirmedAt !== '' ? $confirmedAt : $startedAt,
            'ended_at' => $row['ended_at'] ?? null,
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'user_a_username' => (string) ($row['user_a_username'] ?? ''),
            'user_a_name' => (string) ($row['user_a_name'] ?? ''),
            'user_a_avatar' => $row['user_a_avatar'] ?? null,
            'user_b_username' => (string) ($row['user_b_username'] ?? ''),
            'user_b_name' => (string) ($row['user_b_name'] ?? ''),
            'user_b_avatar' => $row['user_b_avatar'] ?? null,
            'partner_username' => $partnerUsername,
            'partner_name' => $partnerName,
            'partner_avatar' => $partnerAvatar,
            'partner_profile_url' => $partnerProfileUrl,
        ];
    }
}

if (!function_exists('cp_rel_normalize_datetime')) {
    function cp_rel_normalize_datetime($value): string
    {
        $raw = trim((string) $value);
        if ($raw === '' || strtolower($raw) === 'null' || $raw === '0000-00-00 00:00:00' || $raw === '0000-00-00') {
            return '';
        }
        $ts = strtotime($raw);
        if ($ts === false || $ts <= 0) {
            return '';
        }
        return date('Y-m-d H:i:s', $ts);
    }
}

if (!function_exists('cp_rel_bond_started_at')) {
    function cp_rel_bond_started_at(string ...$candidates): string
    {
        foreach ($candidates as $c) {
            $norm = cp_rel_normalize_datetime($c);
            if ($norm !== '') {
                return $norm;
            }
        }
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('cp_rel_days_together')) {
    function cp_rel_days_together(string $startedAt): int
    {
        $norm = cp_rel_normalize_datetime($startedAt);
        if ($norm === '') {
            return 0;
        }
        $startDay = strtotime(date('Y-m-d', strtotime($norm)));
        $today = strtotime(date('Y-m-d'));
        if ($startDay === false || $today === false) {
            return 0;
        }
        $days = (int) floor(($today - $startDay) / 86400);
        return max(0, $days);
    }
}

if (!function_exists('cp_rel_public_media_url')) {
    function cp_rel_public_media_url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $base = '';
        if (defined('APP_BASE_URL')) {
            $base = rtrim((string) APP_BASE_URL, '/');
        }
        if ($base === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if ($host !== '') {
                $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                $base = ($https ? 'https' : 'http') . '://' . $host;
            }
        }
        if ($base === '') {
            return $path;
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('cp_rel_next_level_cp')) {
    function cp_rel_next_level_cp(mysqli $conn, int $categoryId, float $cpValue): float
    {
        $stmt = $conn->prepare("
            SELECT min_cp_value
            FROM cp_levels
            WHERE category_id = ? AND is_active = 1 AND min_cp_value > ?
            ORDER BY min_cp_value ASC
            LIMIT 1
        ");
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param('id', $categoryId, $cpValue);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $cpValue;
        }
        return (float) $row['min_cp_value'];
    }
}

if (!function_exists('cp_rel_ensure_schema')) {
    function cp_rel_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_categories (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(40) NOT NULL,
                name VARCHAR(120) NOT NULL,
                icon_url VARCHAR(500) DEFAULT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_cp_cat_slug (slug),
                KEY idx_cp_cat_active (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_levels (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                category_id INT UNSIGNED NOT NULL,
                level_number INT UNSIGNED NOT NULL,
                name VARCHAR(120) NOT NULL,
                min_cp_value DECIMAL(15,2) NOT NULL DEFAULT 0,
                reward_type ENUM('none','gold','diamond','gift') NOT NULL DEFAULT 'none',
                reward_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                reward_gift_id INT UNSIGNED DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_cp_level_cat (category_id, level_number),
                KEY idx_cp_level_active (category_id, is_active, min_cp_value)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_category_gifts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                category_id INT UNSIGNED NOT NULL,
                gift_id INT UNSIGNED NOT NULL,
                cp_points_per_coin DECIMAL(10,4) NOT NULL DEFAULT 1.0000,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_cp_cat_gift (category_id, gift_id),
                KEY idx_cp_gift_active (gift_id, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_relationships (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_a_id INT UNSIGNED NOT NULL,
                user_b_id INT UNSIGNED NOT NULL,
                category_id INT UNSIGNED NOT NULL,
                requester_id INT UNSIGNED NOT NULL,
                status ENUM('pending','active','rejected','ended') NOT NULL DEFAULT 'pending',
                cp_value DECIMAL(15,2) NOT NULL DEFAULT 0,
                current_level INT UNSIGNED NOT NULL DEFAULT 0,
                confirmed_at DATETIME DEFAULT NULL,
                ended_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_cp_rel_user_a (user_a_id, status),
                KEY idx_cp_rel_user_b (user_b_id, status),
                KEY idx_cp_rel_status (status),
                KEY idx_cp_rel_pair (user_a_id, user_b_id, category_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Ended/rejected CP must be allowed to start again — unique pair index blocks that.
        $uniq = @$conn->query("SHOW INDEX FROM cp_relationships WHERE Key_name = 'uniq_cp_rel_pair'");
        if ($uniq && $uniq->num_rows > 0) {
            @$conn->query("ALTER TABLE cp_relationships DROP INDEX uniq_cp_rel_pair");
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_relationship_logs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                relationship_id INT UNSIGNED NOT NULL,
                gift_transaction_id INT UNSIGNED DEFAULT NULL,
                sender_id INT UNSIGNED NOT NULL,
                receiver_id INT UNSIGNED NOT NULL,
                cp_points_added DECIMAL(15,2) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cp_log_rel (relationship_id),
                KEY idx_cp_log_tx (gift_transaction_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        cp_rel_seed_defaults($conn);
        $done = true;
    }
}

if (!function_exists('cp_rel_seed_defaults')) {
    function cp_rel_seed_defaults(mysqli $conn): void
    {
        $defaults = [
            ['couple', 'Couple', 1],
            ['love', 'Love', 2],
            ['best_friend', 'Best Friend', 3],
            ['brother', 'Brother', 4],
            ['close_friend', 'Close Friend', 5],
            ['family', 'Family', 6],
            ['sister', 'Sister', 7],
        ];
        $stmt = $conn->prepare('INSERT IGNORE INTO cp_categories (slug, name, sort_order) VALUES (?, ?, ?)');
        if (!$stmt) {
            return;
        }
        foreach ($defaults as [$slug, $name, $sort]) {
            $stmt->bind_param('ssi', $slug, $name, $sort);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('cp_rel_normalize_pair')) {
    function cp_rel_normalize_pair(int $userId, int $partnerId): array
    {
        $a = min($userId, $partnerId);
        $b = max($userId, $partnerId);
        return [$a, $b];
    }
}

if (!function_exists('cp_rel_count_active')) {
    function cp_rel_count_active(mysqli $conn, int $userId): int
    {
        cp_rel_ensure_schema($conn);
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS c FROM cp_relationships
            WHERE status = 'active' AND (user_a_id = ? OR user_b_id = ?)
        ");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $userId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['c'] ?? 0);
    }
}

if (!function_exists('cp_rel_find_between')) {
    function cp_rel_find_between(mysqli $conn, int $userId, int $partnerId, int $categoryId, ?string $status = null): ?array
    {
        cp_rel_ensure_schema($conn);
        [$a, $b] = cp_rel_normalize_pair($userId, $partnerId);
        $sql = "
            SELECT r.*, c.slug AS category_slug, c.name AS category_name
            FROM cp_relationships r
            JOIN cp_categories c ON c.id = r.category_id
            WHERE r.user_a_id = ? AND r.user_b_id = ? AND r.category_id = ?
        ";
        if ($status !== null) {
            $sql .= " AND r.status = ?";
        }
        $sql .= ' ORDER BY r.id DESC LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        if ($status !== null) {
            $stmt->bind_param('iiis', $a, $b, $categoryId, $status);
        } else {
            $stmt->bind_param('iii', $a, $b, $categoryId);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('cp_rel_activate_or_create')) {
    /**
     * Start an active CP. After end/reject, reuse that row so the pair can bond again.
     */
    function cp_rel_activate_or_create(mysqli $conn, int $senderId, int $receiverId, int $categoryId): array
    {
        $existing = cp_rel_find_between($conn, $senderId, $receiverId, $categoryId);
        if ($existing && (string) $existing['status'] === 'active') {
            return ['ok' => false, 'message' => 'You are already CP in this category', 'relationship_id' => (int) $existing['id']];
        }

        [$a, $b] = cp_rel_normalize_pair($senderId, $receiverId);

        if ($existing && in_array((string) $existing['status'], ['ended', 'rejected', 'pending'], true)) {
            $id = (int) $existing['id'];
            $upd = $conn->prepare("
                UPDATE cp_relationships
                SET status = 'active', requester_id = ?, confirmed_at = NOW(), ended_at = NULL, updated_at = NOW()
                WHERE id = ?
            ");
            if (!$upd) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $upd->bind_param('ii', $senderId, $id);
            $upd->execute();
            $upd->close();
            return ['ok' => true, 'relationship_id' => $id];
        }

        $relIns = $conn->prepare("
            INSERT INTO cp_relationships (user_a_id, user_b_id, category_id, requester_id, status, confirmed_at)
            VALUES (?, ?, ?, ?, 'active', NOW())
        ");
        if (!$relIns) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $relIns->bind_param('iiii', $a, $b, $categoryId, $senderId);
        $ok = $relIns->execute();
        $relationshipId = (int) $relIns->insert_id;
        $errNo = (int) $relIns->errno;
        $relIns->close();

        if ($ok && $relationshipId > 0) {
            return ['ok' => true, 'relationship_id' => $relationshipId];
        }

        if ($errNo === 1062) {
            $again = cp_rel_find_between($conn, $senderId, $receiverId, $categoryId);
            if ($again) {
                $id = (int) $again['id'];
                $upd = $conn->prepare("
                    UPDATE cp_relationships
                    SET status = 'active', requester_id = ?, confirmed_at = NOW(), ended_at = NULL, updated_at = NOW()
                    WHERE id = ?
                ");
                if ($upd) {
                    $upd->bind_param('ii', $senderId, $id);
                    $upd->execute();
                    $upd->close();
                }
                return ['ok' => true, 'relationship_id' => $id];
            }
        }

        return ['ok' => false, 'message' => 'Could not create CP relationship'];
    }
}

if (!function_exists('cp_rel_level_for_value')) {
    function cp_rel_level_for_value(mysqli $conn, int $categoryId, float $cpValue): array
    {
        cp_rel_ensure_schema($conn);
        $stmt = $conn->prepare("
            SELECT * FROM cp_levels
            WHERE category_id = ? AND is_active = 1 AND min_cp_value <= ?
            ORDER BY level_number DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return ['level_number' => 0, 'name' => ''];
        }
        $stmt->bind_param('id', $categoryId, $cpValue);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['level_number' => 0, 'name' => ''];
        }
        return [
            'level_number' => (int) $row['level_number'],
            'name' => (string) $row['name'],
            'reward_type' => (string) $row['reward_type'],
            'reward_amount' => (float) $row['reward_amount'],
        ];
    }
}

if (!function_exists('cp_rel_request')) {
    function cp_rel_request(mysqli $conn, int $requesterId, int $partnerId, int $categoryId): array
    {
        cp_rel_ensure_schema($conn);
        if ($requesterId <= 0 || $partnerId <= 0 || $requesterId === $partnerId) {
            return ['ok' => false, 'message' => 'Invalid users'];
        }
        if (cp_rel_count_active($conn, $requesterId) >= cp_rel_max_active()) {
            return ['ok' => false, 'message' => 'Maximum ' . cp_rel_max_active() . ' active CP relationships reached'];
        }

        $existing = cp_rel_find_between($conn, $requesterId, $partnerId, $categoryId);
        if ($existing && in_array($existing['status'], ['pending', 'active'], true)) {
            return ['ok' => false, 'message' => 'Relationship already exists or pending'];
        }

        [$a, $b] = cp_rel_normalize_pair($requesterId, $partnerId);
        $id = 0;
        if ($existing && in_array((string) $existing['status'], ['ended', 'rejected'], true)) {
            $id = (int) $existing['id'];
            $reuse = $conn->prepare("
                UPDATE cp_relationships
                SET status = 'pending', requester_id = ?, confirmed_at = NULL, ended_at = NULL, updated_at = NOW()
                WHERE id = ?
            ");
            if (!$reuse) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $reuse->bind_param('ii', $requesterId, $id);
            $reuse->execute();
            $reuse->close();
        } else {
            $stmt = $conn->prepare("
                INSERT INTO cp_relationships (user_a_id, user_b_id, category_id, requester_id, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");
            if (!$stmt) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $stmt->bind_param('iiii', $a, $b, $categoryId, $requesterId);
            $ok = $stmt->execute();
            $id = (int) $stmt->insert_id;
            $errNo = (int) $stmt->errno;
            $stmt->close();
            if ((!$ok || $id <= 0) && $errNo === 1062) {
                $again = cp_rel_find_between($conn, $requesterId, $partnerId, $categoryId);
                if ($again && in_array((string) $again['status'], ['ended', 'rejected'], true)) {
                    $id = (int) $again['id'];
                    $reuse = $conn->prepare("
                        UPDATE cp_relationships
                        SET status = 'pending', requester_id = ?, confirmed_at = NULL, ended_at = NULL, updated_at = NOW()
                        WHERE id = ?
                    ");
                    if ($reuse) {
                        $reuse->bind_param('ii', $requesterId, $id);
                        $reuse->execute();
                        $reuse->close();
                    }
                }
            }
        }
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Could not create CP request'];
        }

        $createdAt = '';
        $fetch = $conn->prepare('SELECT created_at FROM cp_relationships WHERE id = ? LIMIT 1');
        if ($fetch) {
            $fetch->bind_param('i', $id);
            $fetch->execute();
            $fetchRow = $fetch->get_result()->fetch_assoc();
            $fetch->close();
            $createdAt = (string) ($fetchRow['created_at'] ?? '');
        }
        if ($createdAt === '') {
            $createdAt = date('Y-m-d H:i:s');
        }
        $timing = cp_rel_pending_timing_fields(['status' => 'pending', 'created_at' => $createdAt]);

        return [
            'ok' => true,
            'relationship_id' => $id,
            'message' => 'CP request sent',
            'created_at' => $timing['created_at'],
            'expires_at' => $timing['expires_at'],
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $timing['seconds_remaining'],
        ];
    }
}

if (!function_exists('cp_rel_respond')) {
    function cp_rel_respond(mysqli $conn, int $relationshipId, int $userId, bool $accept): array
    {
        cp_rel_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT * FROM cp_relationships WHERE id = ? LIMIT 1 FOR UPDATE');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $relationshipId);
        $stmt->execute();
        $rel = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$rel || $rel['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'Request not found or already handled'];
        }
        if (cp_rel_is_pending_expired($rel)) {
            $exp = $conn->prepare("UPDATE cp_relationships SET status = 'rejected', updated_at = NOW() WHERE id = ? AND status = 'pending'");
            if ($exp) {
                $exp->bind_param('i', $relationshipId);
                $exp->execute();
                $exp->close();
            }
            return ['ok' => false, 'message' => 'Request expired'];
        }
        $requesterId = (int) $rel['requester_id'];
        if ($userId === $requesterId) {
            return ['ok' => false, 'message' => 'Cannot respond to your own request'];
        }
        if ($userId !== (int) $rel['user_a_id'] && $userId !== (int) $rel['user_b_id']) {
            return ['ok' => false, 'message' => 'Not authorized'];
        }
        if ($accept && cp_rel_count_active($conn, $userId) >= cp_rel_max_active()) {
            return ['ok' => false, 'message' => 'Maximum ' . cp_rel_max_active() . ' active CP relationships reached'];
        }

        $status = $accept ? 'active' : 'rejected';
        $upd = $conn->prepare("
            UPDATE cp_relationships
            SET status = ?, confirmed_at = IF(? = 'active', NOW(), NULL), updated_at = NOW()
            WHERE id = ?
        ");
        if (!$upd) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $upd->bind_param('ssi', $status, $status, $relationshipId);
        $upd->execute();
        $upd->close();
        return ['ok' => true, 'status' => $status, 'message' => $accept ? 'Relationship confirmed' : 'Request rejected'];
    }
}

if (!function_exists('cp_rel_end')) {
    function cp_rel_end(mysqli $conn, int $relationshipId, int $userId): array
    {
        cp_rel_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT * FROM cp_relationships WHERE id = ? AND status = \'active\' LIMIT 1');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $relationshipId);
        $stmt->execute();
        $rel = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$rel) {
            return ['ok' => false, 'message' => 'Active relationship not found'];
        }
        if ($userId !== (int) $rel['user_a_id'] && $userId !== (int) $rel['user_b_id']) {
            return ['ok' => false, 'message' => 'Not authorized'];
        }
        $upd = $conn->prepare("UPDATE cp_relationships SET status = 'ended', ended_at = NOW(), updated_at = NOW() WHERE id = ?");
        $upd->bind_param('i', $relationshipId);
        $upd->execute();
        $upd->close();

        $otherId = $userId === (int) $rel['user_a_id'] ? (int) $rel['user_b_id'] : (int) $rel['user_a_id'];
        $categoryName = '';
        $catId = (int) ($rel['category_id'] ?? 0);
        if ($catId > 0) {
            $catStmt = $conn->prepare('SELECT name FROM cp_categories WHERE id = ? LIMIT 1');
            if ($catStmt) {
                $catStmt->bind_param('i', $catId);
                $catStmt->execute();
                $catRow = $catStmt->get_result()->fetch_assoc();
                $catStmt->close();
                $categoryName = trim((string) ($catRow['name'] ?? ''));
            }
        }

        return [
            'ok' => true,
            'message' => 'Relationship ended',
            'relationship_id' => $relationshipId,
            'ended_by' => $userId,
            'other_user_id' => $otherId,
            'category_id' => $catId,
            'category_name' => $categoryName,
        ];
    }
}

if (!function_exists('cp_rel_gift_cp_points')) {
    function cp_rel_gift_cp_points(mysqli $conn, int $giftId, int $categoryId, float $giftPrice): float
    {
        cp_rel_ensure_schema($conn);
        $stmt = $conn->prepare('
            SELECT cp_points_per_coin FROM cp_category_gifts
            WHERE category_id = ? AND gift_id = ? AND is_active = 1 LIMIT 1
        ');
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param('ii', $categoryId, $giftId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return 0.0;
        }
        return round($giftPrice * (float) $row['cp_points_per_coin'], 2);
    }
}

if (!function_exists('cp_rel_apply_gift')) {
    /** Only assigned CP gifts increase value — called from gift send path. */
    function cp_rel_apply_gift(mysqli $conn, int $senderId, int $receiverId, int $giftId, float $giftPrice, ?int $giftTransactionId = null): array
    {
        cp_rel_ensure_schema($conn);
        $applied = [];
        $stmt = $conn->prepare("
            SELECT r.*, c.slug AS category_slug
            FROM cp_relationships r
            JOIN cp_categories c ON c.id = r.category_id AND c.is_active = 1
            WHERE r.status = 'active'
              AND ((r.user_a_id = ? AND r.user_b_id = ?) OR (r.user_a_id = ? AND r.user_b_id = ?))
        ");
        if (!$stmt) {
            return $applied;
        }
        $stmt->bind_param('iiii', $senderId, $receiverId, $receiverId, $senderId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($rel = $res->fetch_assoc()) {
            $relId = (int) $rel['id'];
            $catId = (int) $rel['category_id'];
            $points = cp_rel_gift_cp_points($conn, $giftId, $catId, $giftPrice);
            if ($points <= 0) {
                continue;
            }
            $newValue = (float) $rel['cp_value'] + $points;
            $level = cp_rel_level_for_value($conn, $catId, $newValue);
            $upd = $conn->prepare('
                UPDATE cp_relationships
                SET cp_value = ?, current_level = ?, updated_at = NOW()
                WHERE id = ?
            ');
            if ($upd) {
                $lvlNum = (int) $level['level_number'];
                $upd->bind_param('dii', $newValue, $lvlNum, $relId);
                $upd->execute();
                $upd->close();
            }
            $log = $conn->prepare('
                INSERT INTO cp_relationship_logs (relationship_id, gift_transaction_id, sender_id, receiver_id, cp_points_added)
                VALUES (?, ?, ?, ?, ?)
            ');
            if ($log) {
                $txId = $giftTransactionId ?? 0;
                $log->bind_param('iiiid', $relId, $txId, $senderId, $receiverId, $points);
                $log->execute();
                $log->close();
            }
            $applied[] = [
                'relationship_id' => $relId,
                'category_slug' => $rel['category_slug'],
                'cp_points_added' => $points,
                'cp_value' => $newValue,
                'current_level' => $level,
            ];
        }
        $stmt->close();
        return $applied;
    }
}

if (!function_exists('cp_rel_expire_pending_due')) {
    function cp_rel_expire_pending_due(mysqli $conn): int
    {
        cp_rel_ensure_schema($conn);
        $ttl = cp_rel_request_ttl_seconds();
        $res = $conn->query("
            SELECT id FROM cp_relationships
            WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL {$ttl} SECOND)
            ORDER BY id ASC
            LIMIT 500
        ");
        if (!$res) {
            return 0;
        }
        $count = 0;
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $upd = $conn->prepare("UPDATE cp_relationships SET status = 'rejected', updated_at = NOW() WHERE id = ? AND status = 'pending'");
            if ($upd) {
                $upd->bind_param('i', $id);
                $upd->execute();
                if ($upd->affected_rows > 0) {
                    $count++;
                }
                $upd->close();
            }
        }
        return $count;
    }
}

if (!function_exists('cp_rel_list_for_user')) {
    function cp_rel_list_for_user(mysqli $conn, int $userId, ?string $status = 'active', bool $formatted = true): array
    {
        cp_rel_ensure_schema($conn);
        if ($status === 'pending') {
            cp_rel_expire_pending_due($conn);
        }
        $sql = "
            SELECT r.*, c.slug AS category_slug, c.name AS category_name, c.icon_url AS category_icon,
                   ua.username AS user_a_username, ua.name AS user_a_name, ua.profile_url AS user_a_avatar,
                   ub.username AS user_b_username, ub.name AS user_b_name, ub.profile_url AS user_b_avatar
            FROM cp_relationships r
            JOIN cp_categories c ON c.id = r.category_id
            JOIN users ua ON ua.id = r.user_a_id
            JOIN users ub ON ub.id = r.user_b_id
            WHERE (r.user_a_id = ? OR r.user_b_id = ?)
        ";
        if ($status !== null) {
            $sql .= ' AND r.status = ?';
        }
        $sql .= ' ORDER BY r.updated_at DESC';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($status !== null) {
            $stmt->bind_param('iis', $userId, $userId, $status);
        } else {
            $stmt->bind_param('ii', $userId, $userId);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$formatted) {
            return $rows ?: [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = cp_rel_format_relationship_row($row, $userId, $conn);
        }
        return $out;
    }
}

if (!function_exists('cp_rel_json')) {
    function cp_rel_json(int $code, array $payload): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
