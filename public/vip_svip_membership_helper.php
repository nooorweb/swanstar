<?php
/** Membership changes share the users row lock. No schema changes in this library. */
if (!function_exists('vip_svip_lock_user')) {
    function vip_svip_lock_user(mysqli $conn, int $userId): void
    {
        $stmt = $conn->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if (!$found) { throw new InvalidArgumentException('User not found'); }
    }
}

if (!function_exists('vip_svip_deactivate_other_locked')) {
    function vip_svip_deactivate_other_locked(mysqli $conn, int $userId, string $activated): void
    {
        vip_svip_lock_user($conn, $userId);
        $other = $activated === 'svip' ? 'vip' : 'svip';
        $conn->query("UPDATE user_{$other}s SET is_active=0 WHERE user_id=" . $userId . ' AND is_active=1');
        $conn->query("UPDATE users SET {$other}_level=0 WHERE id=" . $userId);
        if ($other === 'vip') {
            // Expire compatibility membership grants while preserving separately purchased cosmetics.
            foreach (['user_vip_assignments', 'user_vip_items'] as $table) {
                try {
                    $conn->query("UPDATE {$table} a JOIN vip_items i ON i.id=a.vip_item_id SET a.expires_at=NOW() WHERE a.user_id=" . $userId
                        . " AND (i.category='vip_level' OR i.item_name REGEXP '^VIP[[:space:]]*[1-8]$') AND a.expires_at>NOW()");
                } catch (mysqli_sql_exception $e) {
                    // Compatibility tables are absent on installations that never used the legacy catalog.
                    if ($e->getCode() !== 1146) { throw $e; }
                }
            }
        }
    }
}

if (!function_exists('vip_svip_bust_cache')) {
    function vip_svip_bust_cache(int $userId): void
    {
        require_once __DIR__ . '/api_cache_helper.php';
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('user_info:' . $userId);
            api_cache_bust_prefix('backpack:' . $userId);
        }
        $original = $_SERVER['HTTP_HOST'] ?? null;
        $hosts = array_unique(array_filter([$original, 'swanstarvoice.online', 'www.swanstarvoice.online', 'default']));
        try {
            foreach ($hosts as $host) {
                $_SERVER['HTTP_HOST'] = $host;
                foreach (["svip_status_{$userId}", "user_profile_{$userId}", "vip_status_{$userId}"] as $key) {
                    if (function_exists('api_cache_delete')) {
                        api_cache_delete($key);
                    }
                }
                if (function_exists('api_cache_key') && function_exists('api_cache_delete')) {
                    api_cache_delete(api_cache_key('vip_status', ['host' => $host, 'user_id' => $userId, 'v' => 'media_paths2']));
                    api_cache_delete(api_cache_key('backpack', ['u' => $userId]));
                }
            }
        } finally {
            if ($original === null) { unset($_SERVER['HTTP_HOST']); } else { $_SERVER['HTTP_HOST'] = $original; }
        }
    }
}

if (!function_exists('svip_realtime_broadcast')) {
    function svip_realtime_broadcast(mysqli $conn, int $userId, int $level, ?string $expiresAt = null): void
    {
        if ($userId <= 0) {
            return;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        require_once __DIR__ . '/svip_equipment_helper.php';

        $svipPayload = svip_equipment_payload($conn, $userId);
        $payload = [
            'user_id' => $userId,
            'svip_level' => $level,
            'has_active_svip' => $level > 0,
            'expires_at' => $expiresAt,
            'svip' => $svipPayload,
        ];

        try {
            if (function_exists('ws_push_rooms_to_users')) {
                ws_push_rooms_to_users('svip:updated', $payload, [$userId]);
                ws_push_rooms_to_users('user:profile_updated', ['user_id' => $userId, 'svip' => $svipPayload, 'svip_level' => $level], [$userId]);
            }
        } catch (Throwable $e) {
            error_log('SVIP realtime user push error: ' . $e->getMessage());
        }

        try {
            if (function_exists('svip_equipment_user_room_ids') && function_exists('ws_push_seats')) {
                $roomIds = svip_equipment_user_room_ids($conn, $userId);
                foreach ($roomIds as $roomId) {
                    ws_push_seats('seats:update', ['room_id' => $roomId, 'user_id' => $userId], $roomId);
                }
            }
        } catch (Throwable $e) {
            error_log('SVIP realtime seats push error: ' . $e->getMessage());
        }
    }
}
