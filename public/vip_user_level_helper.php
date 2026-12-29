<?php
/**
 * Live VIP level from user_vips (source of truth).
 * users.vip_level is a denormalized cache and can lag after grants.
 */

require_once __DIR__ . '/cosmetic_expiry_helper.php';

if (!function_exists('vip_user_active_level')) {
    function vip_user_active_level(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = $conn->prepare("
            SELECT vip_level
            FROM user_vips
            WHERE user_id = ? AND is_active = 1 AND " . cosmetic_expiry_still_valid_sql('expires_at') . "
            ORDER BY expires_at DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) ($row['vip_level'] ?? 0) : 0;
    }
}

if (!function_exists('vip_user_levels_map')) {
    /**
     * @param array<int,int> $userIds
     * @return array<int,int> user_id => vip_level
     */
    function vip_user_levels_map(mysqli $conn, array $userIds): array
    {
        $out = [];
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds === []) {
            return $out;
        }
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $sql = "
            SELECT uv.user_id, uv.vip_level
            FROM user_vips uv
            INNER JOIN (
                SELECT user_id, MAX(expires_at) AS max_exp
                FROM user_vips
                WHERE user_id IN ($placeholders)
                  AND is_active = 1
                  AND " . cosmetic_expiry_still_valid_sql('expires_at') . "
                GROUP BY user_id
            ) latest ON latest.user_id = uv.user_id AND latest.max_exp = uv.expires_at
            WHERE uv.is_active = 1 AND " . cosmetic_expiry_still_valid_sql('uv.expires_at') . "
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            foreach ($userIds as $uid) {
                $out[$uid] = vip_user_active_level($conn, $uid);
            }
            return $out;
        }
        $types = str_repeat('i', count($userIds));
        $stmt->bind_param($types, ...$userIds);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $out[(int) $row['user_id']] = (int) ($row['vip_level'] ?? 0);
        }
        $stmt->close();
        foreach ($userIds as $uid) {
            if (!isset($out[$uid])) {
                $out[$uid] = 0;
            }
        }
        return $out;
    }
}

if (!function_exists('vip_user_heal_users_column')) {
    function vip_user_heal_users_column(mysqli $conn, int $userId, int $liveLevel): void
    {
        if ($userId <= 0) {
            return;
        }
        $stmt = $conn->prepare('UPDATE users SET vip_level = ? WHERE id = ? AND IFNULL(vip_level, 0) <> ?');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iii', $liveLevel, $userId, $liveLevel);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('vip_user_attach_to_user')) {
    /**
     * Overwrite vip_level from user_vips; optionally heal users.vip_level when stale.
     *
     * @param array<string,mixed> $user
     */
    function vip_user_attach_to_user(mysqli $conn, array &$user, bool $healUsersColumn = true): void
    {
        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            $user['vip_level'] = 0;
            return;
        }
        $live = vip_user_active_level($conn, $userId);
        $user['vip_level'] = $live;
        if ($healUsersColumn) {
            vip_user_heal_users_column($conn, $userId, $live);
        }
    }
}
