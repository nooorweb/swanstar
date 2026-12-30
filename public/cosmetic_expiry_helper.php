<?php
/**
 * Backpack, VIP, and SVIP expiry.
 *
 * A date-only value (or midnight stored from a date) stays valid through
 * the end of that day. Any other timestamp expires at that moment.
 * NULL and far-future sentinels do not expire.
 */

function cosmetic_expiry_is_past(?string $expiresAt, ?int $nowTs = null): bool
{
    if ($expiresAt === null || trim($expiresAt) === '' || str_starts_with($expiresAt, '0000-00-00')) {
        return false;
    }
    $value = trim($expiresAt);
    // MySQL converts date-only grants to midnight; retain end-of-day validity.
    if (preg_match('/^\d{4}-\d{2}-\d{2}(?: 00:00:00)?$/D', $value)) {
        $value = substr($value, 0, 10) . ' +1 day';
    }
    $expiry = strtotime($value);
    return $expiry === false || $expiry <= ($nowTs ?? time());
}

function cosmetic_is_expired(?string $expiresAt, ?int $now = null): bool
{
    return cosmetic_expiry_is_past($expiresAt, $now);
}

if (!function_exists('cosmetic_expiry_still_valid_sql')) {
    /** SQL expression: this column has not expired. */
    function cosmetic_expiry_still_valid_sql(string $column): string
    {
        return '('
            . "{$column} IS NULL"
            . " OR YEAR({$column}) = 0"
            . " OR (TIME({$column}) = '00:00:00' AND DATE({$column}) >= CURDATE())"
            . " OR (TIME({$column}) <> '00:00:00' AND {$column} > NOW())"
            . ')';
    }
}

if (!function_exists('cosmetic_expiry_past_sql')) {
    /** SQL expression: this column is a real timestamp in the past. */
    function cosmetic_expiry_past_sql(string $column): string
    {
        return '('
            . "{$column} IS NOT NULL"
            . " AND YEAR({$column}) <> 0"
            . " AND ("
            . "(TIME({$column}) = '00:00:00' AND DATE({$column}) < CURDATE())"
            . " OR (TIME({$column}) <> '00:00:00' AND {$column} <= NOW())"
            . '))';
    }
}

if (!function_exists('cosmetic_expiry_apply_user')) {
    /**
     * Clear equipped cosmetics whose time has passed for one user.
     * Returns true when a row changed.
     */
    function cosmetic_expiry_apply_user(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $changed = 0;
        $pastBackpack = cosmetic_expiry_past_sql('expires_at');
        $changed += cosmetic_expiry_exec(
            $conn,
            "UPDATE backpack SET is_equipped = 0 WHERE user_id = {$userId} AND is_equipped = 1 AND {$pastBackpack}"
        );
        if (is_file(__DIR__ . '/room_headwear_helper.php')) {
            require_once __DIR__ . '/room_headwear_helper.php';
            mall_schema_ensure($conn);
            $still = cosmetic_expiry_still_valid_sql('b.expires_at');
            $changed += cosmetic_expiry_exec(
                $conn,
                "DELETE s FROM user_equipped_slots s
                 LEFT JOIN backpack b ON b.id = s.backpack_id
                 WHERE s.user_id = {$userId} AND s.slot = 'room_headwear'
                   AND (b.id IS NULL OR NOT {$still})"
            );
        }
        $pastVip = cosmetic_expiry_past_sql('expires_at');
        $changed += cosmetic_expiry_exec(
            $conn,
            "UPDATE user_vips SET is_active = 0 WHERE user_id = {$userId} AND is_active = 1 AND {$pastVip}"
        );
        $changed += cosmetic_expiry_exec(
            $conn,
            "UPDATE user_svips SET is_active = 0 WHERE user_id = {$userId} AND is_active = 1 AND {$pastVip}"
        );
        $stillVip = cosmetic_expiry_still_valid_sql('uv.expires_at');
        $changed += cosmetic_expiry_exec(
            $conn,
            "UPDATE users u
             SET vip_level = 0
             WHERE u.id = {$userId}
               AND IFNULL(u.vip_level, 0) <> 0
               AND NOT EXISTS (
                    SELECT 1 FROM user_vips uv
                    WHERE uv.user_id = u.id AND uv.is_active = 1 AND {$stillVip}
               )"
        );
        {
            $stillSvip = cosmetic_expiry_still_valid_sql('us.expires_at');
            $changed += cosmetic_expiry_exec(
                $conn,
                "UPDATE users u
                 SET svip_level = 0
                 WHERE u.id = {$userId}
                   AND IFNULL(u.svip_level, 0) <> 0
                   AND NOT EXISTS (
                        SELECT 1 FROM user_svips us
                        WHERE us.user_id = u.id AND us.is_active = 1 AND {$stillSvip}
                   )"
            );
        }
        return $changed > 0;
    }
}

function cosmetic_expiry_apply_all(mysqli $conn): array
{
    $users = cosmetic_expire_due($conn);
    if ($users) {
        require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
        foreach ($users as $userId) {
            backpack_equip_broadcast_after_save($conn, $userId, ['slot' => 'expiry', 'equipped' => false]);
        }
    }
    return ['expired_users' => count($users)];
}

if (!function_exists('cosmetic_expiry_exec')) {
    function cosmetic_expiry_exec(mysqli $conn, string $sql): int
    {
        if (!$conn->query($sql)) {
            return 0;
        }
        return max(0, (int) $conn->affected_rows);
    }
}

/** Clear stored equipment even when its owner makes no requests. */
function cosmetic_expire_due(mysqli $conn): array
{
    $users = [];
    $conn->begin_transaction();
    try {
        $past = cosmetic_expiry_past_sql('expires_at');
        foreach (['backpack' => 'is_equipped', 'user_vips' => 'is_active', 'user_svips' => 'is_active'] as $table => $flag) {
            $rows = $conn->query("SELECT id, user_id FROM $table WHERE $flag = 1 AND {$past} ORDER BY id LIMIT 500 FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
            if (!$rows) {
                continue;
            }
            $ids = implode(',', array_map('intval', array_column($rows, 'id')));
            $conn->query("UPDATE $table SET $flag = 0 WHERE id IN ($ids) AND {$past}");
            foreach ($rows as $row) {
                $users[(int)$row['user_id']] = (int)$row['user_id'];
            }
        }
        // Other membership endpoints may already have deactivated the expired row.
        $valid = cosmetic_expiry_still_valid_sql('s.expires_at');
        $stale = $conn->query("SELECT u.id FROM users u WHERE
            (u.vip_level > 0 AND NOT EXISTS (SELECT 1 FROM user_vips s WHERE s.user_id=u.id AND s.is_active=1 AND {$valid}))
            OR (u.svip_level > 0 AND NOT EXISTS (SELECT 1 FROM user_svips s WHERE s.user_id=u.id AND s.is_active=1 AND {$valid}))
            LIMIT 500 FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
        foreach ($stale as $row) {
            $users[(int)$row['id']] = (int)$row['id'];
        }
        if ($users) {
            $ids = implode(',', $users);
            foreach (['vip' => 'user_vips', 'svip' => 'user_svips'] as $type => $table) {
                $conn->query("UPDATE users u SET {$type}_level = COALESCE((SELECT {$type}_level FROM $table s WHERE s.user_id = u.id AND s.is_active = 1 AND {$valid} ORDER BY s.expires_at DESC LIMIT 1), 0) WHERE u.id IN ($ids)");
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return array_values($users);
}
