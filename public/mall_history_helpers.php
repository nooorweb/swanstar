<?php

if (!function_exists('mall_history_ensure_schema')) {
    function mall_history_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $conn->query("CREATE TABLE IF NOT EXISTS mall_send_history (
            id INT NOT NULL AUTO_INCREMENT,
            source_type ENUM('user_purchase','admin_send','sub_admin_send') NOT NULL,
            user_id INT NOT NULL,
            item_id INT NOT NULL,
            backpack_id INT DEFAULT NULL,
            sent_by_admin_id INT DEFAULT NULL,
            days INT DEFAULT NULL,
            price_paid DECIMAL(15,2) DEFAULT NULL,
            expires_at DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            deleted_at DATETIME DEFAULT NULL,
            is_legacy TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_msh_user (user_id),
            KEY idx_msh_source (source_type),
            KEY idx_msh_backpack (backpack_id),
            KEY idx_msh_created (created_at),
            UNIQUE KEY uq_msh_backpack (backpack_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $col = $conn->query("SHOW COLUMNS FROM mall_send_history LIKE 'is_legacy'");
        if ($col && $col->num_rows === 0) {
            @$conn->query('ALTER TABLE mall_send_history ADD COLUMN is_legacy TINYINT(1) NOT NULL DEFAULT 0 AFTER deleted_at');
        }

        $idx = $conn->query("SHOW INDEX FROM mall_send_history WHERE Key_name = 'uq_msh_backpack'");
        if ($idx && $idx->num_rows === 0) {
            @$conn->query('ALTER TABLE mall_send_history ADD UNIQUE KEY uq_msh_backpack (backpack_id)');
        }
    }
}

if (!function_exists('mall_history_backfill')) {
    function mall_history_backfill(mysqli $conn): array
    {
        mall_history_ensure_schema($conn);

        $sql = "INSERT IGNORE INTO mall_send_history
            (source_type, user_id, item_id, backpack_id, days, price_paid, expires_at, created_at, is_legacy)
            SELECT
                'user_purchase',
                b.user_id,
                b.item_id,
                b.id,
                b.purchased_days,
                CASE
                    WHEN b.purchased_days = 30 THEN mi.price_30_days
                    WHEN b.purchased_days = 7 THEN mi.price_7_days
                    ELSE NULL
                END,
                b.expires_at,
                COALESCE(b.created_at, NOW()),
                1
            FROM backpack b
            LEFT JOIN mall_items mi ON mi.id = b.item_id
            WHERE b.id > 0";

        if (!$conn->query($sql)) {
            return ['status' => 'error', 'message' => $conn->error, 'inserted' => 0];
        }

        return [
            'status' => 'success',
            'inserted' => (int) $conn->affected_rows,
        ];
    }
}

if (!function_exists('mall_history_resolve_source_type')) {
    function mall_history_resolve_source_type(?int $adminId, ?string $role): string
    {
        if ($adminId > 0 && strtolower(trim((string) $role)) === 'sub_admin') {
            return 'sub_admin_send';
        }
        if ($adminId > 0) {
            return 'admin_send';
        }
        return 'admin_send';
    }
}

if (!function_exists('mall_history_log')) {
    function mall_history_log(mysqli $conn, array $data): int
    {
        mall_history_ensure_schema($conn);

        $sourceType = (string) ($data['source_type'] ?? 'admin_send');
        $userId = (int) ($data['user_id'] ?? 0);
        $itemId = (int) ($data['item_id'] ?? 0);
        $backpackId = isset($data['backpack_id']) ? (int) $data['backpack_id'] : 0;
        $adminId = isset($data['sent_by_admin_id']) ? (int) $data['sent_by_admin_id'] : 0;
        $days = isset($data['days']) ? (int) $data['days'] : 0;
        $pricePaid = isset($data['price_paid']) ? (float) $data['price_paid'] : 0.0;
        $expiresAt = (string) ($data['expires_at'] ?? '');

        if ($userId <= 0 || $itemId <= 0) {
            return 0;
        }

        $stmt = $conn->prepare(
            'INSERT INTO mall_send_history
            (source_type, user_id, item_id, backpack_id, sent_by_admin_id, days, price_paid, expires_at)
            VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), NULLIF(?, 0), NULLIF(?, 0), NULLIF(?, \'\'))'
        );
        if (!$stmt) {
            return 0;
        }

        $stmt->bind_param(
            'siiiiids',
            $sourceType,
            $userId,
            $itemId,
            $backpackId,
            $adminId,
            $days,
            $pricePaid,
            $expiresAt
        );
        if (!$stmt->execute()) {
            return 0;
        }

        return (int) $conn->insert_id;
    }
}

if (!function_exists('mall_history_list')) {
    function mall_history_list(mysqli $conn, ?string $sourceType = null, int $page = 1, int $limit = 50): array
    {
        mall_history_ensure_schema($conn);

        $page = max(1, $page);
        $limit = max(1, min(200, $limit));
        $offset = ($page - 1) * $limit;

        $where = 'h.deleted_at IS NULL';
        $types = '';
        $params = [];

        if ($sourceType !== null && $sourceType !== '') {
            if ($sourceType === 'user_purchase') {
                $where .= " AND (h.source_type = 'user_purchase' OR h.is_legacy = 1)";
            } elseif ($sourceType === 'admin_send') {
                $where .= " AND (h.source_type = 'admin_send' OR h.is_legacy = 1)";
            } else {
                $where .= ' AND h.source_type = ?';
                $types .= 's';
                $params[] = $sourceType;
            }
        }

        $countSql = "SELECT COUNT(*) AS total FROM mall_send_history h WHERE $where";
        $countStmt = $conn->prepare($countSql);
        if ($types !== '') {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);

        $sql = "SELECT h.*,
                       u.name AS user_name,
                       u.unique_user_id,
                       mi.item_name,
                       mi.category AS item_category,
                       a.username AS admin_username
                FROM mall_send_history h
                LEFT JOIN users u ON u.id = h.user_id
                LEFT JOIN mall_items mi ON mi.id = h.item_id
                LEFT JOIN admins a ON a.id = h.sent_by_admin_id
                WHERE $where
                ORDER BY h.id DESC
                LIMIT ? OFFSET ?";

        $stmt = $conn->prepare($sql);
        $types .= 'ii';
        $params[] = $limit;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
        ];
    }
}

if (!function_exists('mall_history_delete')) {
    function mall_history_delete(mysqli $conn, int $historyId): array
    {
        mall_history_ensure_schema($conn);

        if ($historyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid history ID'];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                'SELECT id, backpack_id, deleted_at FROM mall_send_history WHERE id = ? FOR UPDATE'
            );
            $stmt->bind_param('i', $historyId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if (!$row) {
                throw new Exception('History record not found');
            }
            if (!empty($row['deleted_at'])) {
                throw new Exception('This record was already revoked');
            }

            $backpackId = (int) ($row['backpack_id'] ?? 0);
            if ($backpackId > 0) {
                $ownerStmt = $conn->prepare('SELECT user_id, item_id FROM backpack WHERE id = ? LIMIT 1');
                $ownerStmt->bind_param('i', $backpackId);
                $ownerStmt->execute();
                $owned = $ownerStmt->get_result()->fetch_assoc();
                $ownerStmt->close();
                $slotBackpackId = 0;
                if ($owned && is_file(__DIR__ . '/room_headwear_helper.php')) {
                    require_once __DIR__ . '/room_headwear_helper.php';
                    $slotBackpackId = room_headwear_equipped_backpack_id($conn, (int) $owned['user_id']);
                }
                $del = $conn->prepare('DELETE FROM backpack WHERE id = ?');
                $del->bind_param('i', $backpackId);
                $del->execute();
                if ($owned && is_file(__DIR__ . '/room_headwear_helper.php')) {
                    $uid = (int) $owned['user_id'];
                    if ($slotBackpackId === $backpackId) {
                        room_headwear_clear_slot($conn, $uid);
                    }
                    mall_log_grant_revoke($conn, 'revoke', 0, $uid, (int) $owned['item_id'], $backpackId, null, 'history revoke');
                }
            }

            $upd = $conn->prepare('UPDATE mall_send_history SET deleted_at = NOW() WHERE id = ?');
            $upd->bind_param('i', $historyId);
            $upd->execute();

            $conn->commit();
            return [
                'status' => 'success',
                'message' => 'Item revoked from user backpack',
                'backpack_removed' => $backpackId > 0,
            ];
        } catch (Exception $e) {
            $conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
