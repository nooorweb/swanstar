<?php
/**
 * Room Headwear + mall visibility helpers.
 * Category matches must use the exact value "room_headwear".
 */

require_once __DIR__ . '/cosmetic_expiry_helper.php';
if (is_file(__DIR__ . '/shaheen_public_url.php')) {
    require_once __DIR__ . '/shaheen_public_url.php';
}
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}
if (is_file(__DIR__ . '/schema_runtime_gate.php')) {
    require_once __DIR__ . '/schema_runtime_gate.php';
}

if (!function_exists('mall_schema_ensure')) {
    function mall_schema_ensure(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        if (function_exists('schema_runtime_flag') && schema_runtime_flag('mall_visibility_v1', 3600) === true) {
            return;
        }

        $vis = $conn->query("SHOW COLUMNS FROM mall_items LIKE 'is_visible'");
        if ($vis && $vis->num_rows === 0) {
            @$conn->query('ALTER TABLE mall_items ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER status');
        }
        $free = $conn->query("SHOW COLUMNS FROM mall_items LIKE 'is_free'");
        if ($free && $free->num_rows === 0) {
            @$conn->query('ALTER TABLE mall_items ADD COLUMN is_free TINYINT(1) NOT NULL DEFAULT 0 AFTER is_visible');
        }

        $conn->query("CREATE TABLE IF NOT EXISTS user_equipped_slots (
            user_id INT NOT NULL,
            slot VARCHAR(32) NOT NULL,
            backpack_id INT NOT NULL,
            item_id INT NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, slot),
            KEY idx_ues_backpack (backpack_id),
            KEY idx_ues_item (item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $conn->query("CREATE TABLE IF NOT EXISTS mall_grant_revoke_log (
            id INT NOT NULL AUTO_INCREMENT,
            action VARCHAR(16) NOT NULL,
            admin_id INT NOT NULL DEFAULT 0,
            user_id INT NOT NULL,
            item_id INT NOT NULL,
            backpack_id INT DEFAULT NULL,
            days INT DEFAULT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_mgrl_user (user_id),
            KEY idx_mgrl_admin (admin_id),
            KEY idx_mgrl_item (item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        if (function_exists('schema_runtime_flag_set')) {
            schema_runtime_flag_set('mall_visibility_v1', true);
        }
    }
}

if (!function_exists('mall_is_room_headwear')) {
    function mall_is_room_headwear(?string $category): bool
    {
        return strtolower(trim((string) $category)) === 'room_headwear';
    }
}

if (!function_exists('mall_public_media_url')) {
    function mall_public_media_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (function_exists('shaheen_public_url')) {
            return (string) shaheen_public_url($path);
        }
        if (function_exists('mobile_absolutize_url')) {
            return (string) mobile_absolutize_url($path);
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
        return 'https://' . $host . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }
}

if (!function_exists('mall_iso_expires')) {
    function mall_iso_expires(?string $expiresAt): ?string
    {
        if ($expiresAt === null || trim($expiresAt) === '' || str_starts_with(trim($expiresAt), '0000-00-00')) {
            return null;
        }
        $ts = strtotime($expiresAt);
        if ($ts === false) {
            return $expiresAt;
        }
        return date('c', $ts);
    }
}

if (!function_exists('mall_path_ext')) {
    function mall_path_ext(?string $url): string
    {
        $path = (string) (parse_url((string) $url, PHP_URL_PATH) ?: $url);
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }
}

if (!function_exists('mall_item_media_fields')) {
    /** @return array{frame_url:string,image_url:string,svga_url:string,animation_url:string} */
    function mall_item_media_fields(array $row): array
    {
        $image = mall_public_media_url($row['image_url'] ?? '');
        $svgaRaw = mall_public_media_url($row['svga_url'] ?? '');
        $svga = mall_path_ext($svgaRaw) === 'svga' ? $svgaRaw : '';
        $frame = '';
        foreach ([$svgaRaw, $image] as $candidate) {
            $ext = mall_path_ext($candidate);
            if (in_array($ext, ['svga', 'webp', 'gif', 'png'], true)) {
                $frame = $candidate;
                break;
            }
        }
        if ($frame === '') {
            $frame = $svgaRaw !== '' ? $svgaRaw : $image;
        }
        return [
            'frame_url' => $frame,
            'image_url' => $image,
            'svga_url' => $svga,
            'animation_url' => $svga !== '' ? $svga : $svgaRaw,
        ];
    }
}

if (!function_exists('mall_price_is_set')) {
    function mall_price_is_set($value): bool
    {
        return $value !== null && $value !== '';
    }
}

if (!function_exists('mall_item_has_tiers')) {
    function mall_item_has_tiers(array $item): bool
    {
        return mall_price_is_set($item['price_7_days'] ?? null) || mall_price_is_set($item['price_30_days'] ?? null);
    }
}

if (!function_exists('mall_item_is_free')) {
    function mall_item_is_free(array $item, ?float $resolvedCost = null): bool
    {
        if ((int) ($item['is_free'] ?? 0) === 1) {
            return true;
        }
        if (!mall_is_room_headwear($item['category'] ?? '')) {
            return false;
        }
        if ($resolvedCost !== null) {
            return $resolvedCost <= 0;
        }
        $price = (float) ($item['price'] ?? 0);
        $p7 = mall_price_is_set($item['price_7_days'] ?? null) ? (float) $item['price_7_days'] : null;
        $p30 = mall_price_is_set($item['price_30_days'] ?? null) ? (float) $item['price_30_days'] : null;
        if ($p7 !== null || $p30 !== null) {
            return (($p7 === null || $p7 <= 0) && ($p30 === null || $p30 <= 0));
        }
        return $price <= 0;
    }
}

if (!function_exists('mall_resolve_purchase')) {
    /**
     * @return array{ok:bool,days:int,cost:float,free:bool,message:?string}
     */
    function mall_resolve_purchase(array $item, int $days): array
    {
        $fail = static function (string $message) use ($days): array {
            return ['ok' => false, 'days' => $days, 'cost' => 0.0, 'free' => false, 'message' => $message];
        };

        $cost = 0.0;
        $resolvedDays = $days;
        if (mall_item_has_tiers($item)) {
            if ($days === 7 && mall_price_is_set($item['price_7_days'] ?? null)) {
                $cost = (float) $item['price_7_days'];
            } elseif ($days === 30 && mall_price_is_set($item['price_30_days'] ?? null)) {
                $cost = (float) $item['price_30_days'];
            } else {
                return $fail('This duration is not available for this item');
            }
        } else {
            $validity = (int) ($item['validity_days'] ?? 0);
            if ($validity <= 0) {
                return $fail('This duration is not available for this item');
            }
            if ($days !== $validity) {
                return $fail('This duration is not available for this item');
            }
            $cost = (float) ($item['price'] ?? 0);
            $resolvedDays = $validity;
        }

        $free = mall_item_is_free($item, $cost);
        if ($free) {
            $cost = 0.0;
        } elseif ($cost <= 0) {
            return $fail('This item cannot be purchased.');
        }

        return ['ok' => true, 'days' => $resolvedDays, 'cost' => $cost, 'free' => $free, 'message' => null];
    }
}

if (!function_exists('mall_bust_catalog_cache')) {
    function mall_bust_catalog_cache(): void
    {
        if (!function_exists('api_cache_key') || !function_exists('api_cache_delete')) {
            if (is_file(__DIR__ . '/api_cache_helper.php')) {
                require_once __DIR__ . '/api_cache_helper.php';
            }
        }
        if (!function_exists('api_cache_key') || !function_exists('api_cache_delete')) {
            return;
        }
        api_cache_delete(api_cache_key('mall_items', ['host' => $_SERVER['HTTP_HOST'] ?? '']));
        api_cache_delete(api_cache_key('mall_items', ['host' => 'swanstarvoice.online']));
        api_cache_delete(api_cache_key('mall_items', ['host' => $_SERVER['HTTP_HOST'] ?? '', 'v' => 'vis_rh_v1']));
        api_cache_delete(api_cache_key('mall_items', ['host' => 'swanstarvoice.online', 'v' => 'vis_rh_v1']));
    }
}

if (!function_exists('mall_owned_valid_backpack')) {
    function mall_owned_valid_backpack(mysqli $conn, int $userId, int $itemId): ?array
    {
        $still = cosmetic_expiry_still_valid_sql('expires_at');
        $stmt = $conn->prepare("SELECT * FROM backpack WHERE user_id = ? AND item_id = ? AND {$still} ORDER BY expires_at DESC, id DESC LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $userId, $itemId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }
}

if (!function_exists('room_headwear_clear_slot')) {
    function room_headwear_clear_slot(mysqli $conn, int $userId): void
    {
        mall_schema_ensure($conn);
        $stmt = $conn->prepare("DELETE FROM user_equipped_slots WHERE user_id = ? AND slot = 'room_headwear'");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }
        $off = $conn->prepare("UPDATE backpack SET is_equipped = 0 WHERE user_id = ? AND item_category = 'room_headwear'");
        if ($off) {
            $off->bind_param('i', $userId);
            $off->execute();
            $off->close();
        }
    }
}

if (!function_exists('room_headwear_equip_backpack')) {
    /** @return array{ok:bool,message:string,backpack_id:int,item_id:int} */
    function room_headwear_equip_backpack(mysqli $conn, int $userId, int $backpackId): array
    {
        mall_schema_ensure($conn);
        $still = cosmetic_expiry_still_valid_sql('b.expires_at');
        $stmt = $conn->prepare("
            SELECT b.id, b.item_id, b.item_category, b.expires_at, m.category AS mall_category
            FROM backpack b
            LEFT JOIN mall_items m ON m.id = b.item_id
            WHERE b.id = ? AND b.user_id = ? AND {$still}
            LIMIT 1
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Could not load backpack item', 'backpack_id' => 0, 'item_id' => 0];
        }
        $stmt->bind_param('ii', $backpackId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['ok' => false, 'message' => 'Active backpack item required', 'backpack_id' => 0, 'item_id' => 0];
        }
        $cat = (string) (($row['item_category'] ?? '') !== '' ? $row['item_category'] : ($row['mall_category'] ?? ''));
        if (!mall_is_room_headwear($cat) && !mall_is_room_headwear($row['mall_category'] ?? '')) {
            return ['ok' => false, 'message' => 'Item is not room headwear', 'backpack_id' => 0, 'item_id' => 0];
        }

        room_headwear_clear_slot($conn, $userId);
        $itemId = (int) $row['item_id'];
        $bpId = (int) $row['id'];
        $ins = $conn->prepare("INSERT INTO user_equipped_slots (user_id, slot, backpack_id, item_id) VALUES (?, 'room_headwear', ?, ?)");
        if (!$ins) {
            return ['ok' => false, 'message' => 'Could not equip item', 'backpack_id' => 0, 'item_id' => 0];
        }
        $ins->bind_param('iii', $userId, $bpId, $itemId);
        $ok = $ins->execute();
        $ins->close();
        if (!$ok) {
            return ['ok' => false, 'message' => 'Could not equip item', 'backpack_id' => 0, 'item_id' => 0];
        }
        $on = $conn->prepare("UPDATE backpack SET is_equipped = 1, item_category = 'room_headwear' WHERE id = ? AND user_id = ?");
        if ($on) {
            $on->bind_param('ii', $bpId, $userId);
            $on->execute();
            $on->close();
        }
        return ['ok' => true, 'message' => 'Room headwear equipped', 'backpack_id' => $bpId, 'item_id' => $itemId];
    }
}

if (!function_exists('room_headwear_equipped_backpack_id')) {
    function room_headwear_equipped_backpack_id(mysqli $conn, int $userId): int
    {
        mall_schema_ensure($conn);
        $still = cosmetic_expiry_still_valid_sql('b.expires_at');
        $stmt = $conn->prepare("
            SELECT s.backpack_id
            FROM user_equipped_slots s
            INNER JOIN backpack b ON b.id = s.backpack_id AND b.user_id = s.user_id
            WHERE s.user_id = ? AND s.slot = 'room_headwear' AND {$still}
            LIMIT 1
        ");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['backpack_id'] ?? 0);
    }
}

if (!function_exists('room_headwear_for_users')) {
    /**
     * @param int[] $userIds
     * @return array<int, array{item_id:int,frame_url:string,expires_at:?string}|null>
     */
    function room_headwear_for_users(mysqli $conn, array $userIds): array
    {
        mall_schema_ensure($conn);
        $ids = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = null;
        }
        if ($ids === []) {
            return $out;
        }
        $still = cosmetic_expiry_still_valid_sql('b.expires_at');
        $sql = "
            SELECT s.user_id, s.item_id, b.expires_at, m.image_url, m.svga_url
            FROM user_equipped_slots s
            INNER JOIN backpack b ON b.id = s.backpack_id AND b.user_id = s.user_id
            INNER JOIN mall_items m ON m.id = s.item_id
            WHERE s.slot = 'room_headwear'
              AND s.user_id IN (" . implode(',', $ids) . ")
              AND {$still}
              AND (b.item_category = 'room_headwear' OR m.category = 'room_headwear')
        ";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $media = mall_item_media_fields($row);
                $out[(int) $row['user_id']] = [
                    'item_id' => (int) $row['item_id'],
                    'frame_url' => $media['frame_url'],
                    'expires_at' => mall_iso_expires($row['expires_at'] ?? null),
                ];
            }
            $res->free();
        }
        return $out;
    }
}

if (!function_exists('room_headwear_attach_to_rooms')) {
    /**
     * @param array<int,array<string,mixed>> $rooms
     * @return array<int,array<string,mixed>>
     */
    function room_headwear_attach_to_rooms(mysqli $conn, array $rooms): array
    {
        $ownerIds = [];
        foreach ($rooms as $room) {
            $oid = (int) ($room['creator_id'] ?? $room['created_by'] ?? 0);
            if ($oid > 0) {
                $ownerIds[] = $oid;
            }
        }
        $map = room_headwear_for_users($conn, $ownerIds);
        foreach ($rooms as $i => $room) {
            $oid = (int) ($room['creator_id'] ?? $room['created_by'] ?? 0);
            $rooms[$i]['room_headwear'] = $map[$oid] ?? null;
        }
        return $rooms;
    }
}

if (!function_exists('room_headwear_attach_to_room')) {
    function room_headwear_attach_to_room(mysqli $conn, array $room): array
    {
        $attached = room_headwear_attach_to_rooms($conn, [$room]);
        return $attached[0];
    }
}

if (!function_exists('mall_log_grant_revoke')) {
    function mall_log_grant_revoke(mysqli $conn, string $action, int $adminId, int $userId, int $itemId, ?int $backpackId, ?int $days, ?string $reason): void
    {
        mall_schema_ensure($conn);
        $stmt = $conn->prepare('INSERT INTO mall_grant_revoke_log (action, admin_id, user_id, item_id, backpack_id, days, reason) VALUES (?, ?, ?, ?, ?, ?, ?)');
        if (!$stmt) {
            return;
        }
        $reason = $reason !== null ? substr($reason, 0, 255) : null;
        $bp = $backpackId ?? 0;
        $d = $days ?? 0;
        $stmt->bind_param('siiiiis', $action, $adminId, $userId, $itemId, $bp, $d, $reason);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('mall_grant_item_to_user')) {
    /**
     * @return array{ok:bool,message:string,backpack_id:int,expires_at:?string,item_name:string,category:string}
     */
    function mall_grant_item_to_user(mysqli $conn, int $userId, int $itemId, int $days, bool $equipNow, int $adminId, ?string $reason): array
    {
        mall_schema_ensure($conn);
        $itemStmt = $conn->prepare('SELECT * FROM mall_items WHERE id = ? LIMIT 1');
        $itemStmt->bind_param('i', $itemId);
        $itemStmt->execute();
        $item = $itemStmt->get_result()->fetch_assoc();
        $itemStmt->close();
        if (!$item) {
            return ['ok' => false, 'message' => 'Mall item not found', 'backpack_id' => 0, 'expires_at' => null, 'item_name' => '', 'category' => ''];
        }
        if ($days <= 0) {
            $days = (int) ($item['validity_days'] ?? 0);
            if ($days <= 0) {
                $days = 7;
            }
        }
        $expires = date('Y-m-d H:i:s', strtotime("+{$days} days"));
        $category = (string) ($item['category'] ?? '');
        $owned = mall_owned_valid_backpack($conn, $userId, $itemId);
        if ($owned) {
            $bpId = (int) $owned['id'];
            $upd = $conn->prepare('UPDATE backpack SET expires_at = ?, purchased_days = ?, item_category = ? WHERE id = ? AND user_id = ?');
            $upd->bind_param('sisii', $expires, $days, $category, $bpId, $userId);
            $upd->execute();
            $upd->close();
        } else {
            $ins = $conn->prepare('INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) VALUES (?, ?, ?, ?, ?)');
            $ins->bind_param('iisis', $userId, $itemId, $category, $days, $expires);
            if (!$ins->execute()) {
                $ins->close();
                return ['ok' => false, 'message' => 'Failed to add item to backpack', 'backpack_id' => 0, 'expires_at' => null, 'item_name' => '', 'category' => $category];
            }
            $bpId = (int) $conn->insert_id;
            $ins->close();
        }
        if ($equipNow && mall_is_room_headwear($category)) {
            room_headwear_equip_backpack($conn, $userId, $bpId);
        }
        mall_log_grant_revoke($conn, 'grant', $adminId, $userId, $itemId, $bpId, $days, $reason);
        return [
            'ok' => true,
            'message' => 'Item granted',
            'backpack_id' => $bpId,
            'expires_at' => $expires,
            'item_name' => (string) ($item['item_name'] ?? ''),
            'category' => $category,
        ];
    }
}

if (!function_exists('mall_revoke_item_from_user')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function mall_revoke_item_from_user(mysqli $conn, int $userId, int $itemId, int $adminId, ?string $reason, int $backpackId = 0): array
    {
        mall_schema_ensure($conn);
        if ($backpackId > 0) {
            $stmt = $conn->prepare('SELECT id, item_id FROM backpack WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->bind_param('ii', $backpackId, $userId);
        } else {
            $stmt = $conn->prepare('SELECT id, item_id FROM backpack WHERE user_id = ? AND item_id = ? ORDER BY id DESC LIMIT 1');
            $stmt->bind_param('ii', $userId, $itemId);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['ok' => false, 'message' => 'User does not own this item'];
        }
        $bpId = (int) $row['id'];
        $itemId = (int) $row['item_id'];
        $equippedId = room_headwear_equipped_backpack_id($conn, $userId);
        $del = $conn->prepare('DELETE FROM backpack WHERE id = ? AND user_id = ?');
        $del->bind_param('ii', $bpId, $userId);
        $del->execute();
        $del->close();
        if ($equippedId === $bpId) {
            room_headwear_clear_slot($conn, $userId);
        }
        mall_log_grant_revoke($conn, 'revoke', $adminId, $userId, $itemId, $bpId, null, $reason);
        return ['ok' => true, 'message' => 'Item revoked'];
    }
}
