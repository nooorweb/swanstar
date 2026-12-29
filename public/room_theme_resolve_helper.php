<?php
/**
 * Room theme priority (do not use from seat join/switch):
 * 1) Room-specific active theme
 * 2) Admin global / default theme
 * Join/seat/VIP files must stay unchanged except join_room.php JSON attach.
 */

if (!function_exists('room_theme_public_base_url')) {
    function room_theme_public_base_url(): string
    {
        if (strpos(__DIR__, 'oniza-voice') !== false
            || strtolower((string) (getenv('APP_CODE') ?: '')) === 'oniza') {
            return 'https://swanstarvoice.online/';
        }
        if (strpos(__DIR__, 'foorparty-voice') !== false
            || strtolower((string) (getenv('APP_CODE') ?: '')) === 'foorparty') {
            return 'https://foorparty.online/';
        }
        return 'https://swanstarvoice.online/';
    }

    function room_theme_full_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (stripos($path, 'http://') === 0 || stripos($path, 'https://') === 0) {
            return $path;
        }
        return rtrim(room_theme_public_base_url(), '/') . '/' . ltrim($path, '/');
    }

    function room_theme_media_type_from_path(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return $ext === 'gif' ? 'gif' : 'image';
    }

    function room_theme_ensure_schema($conn): void
    {
        static $done = false;
        if ($done || !($conn instanceof mysqli)) {
            return;
        }
        $cols = [];
        $res = @$conn->query("SHOW COLUMNS FROM custom_room_themes");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[strtolower($row['Field'])] = true;
            }
        }
        if (!isset($cols['is_global_default'])) {
            @$conn->query("ALTER TABLE custom_room_themes ADD COLUMN is_global_default TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active");
        }
        if (!isset($cols['room_id'])) {
            @$conn->query("ALTER TABLE custom_room_themes ADD COLUMN room_id INT NULL DEFAULT NULL COMMENT 'Set for room-only custom theme' AFTER user_id");
        }
        if (!isset($cols['media_type'])) {
            @$conn->query("ALTER TABLE custom_room_themes ADD COLUMN media_type VARCHAR(16) NOT NULL DEFAULT 'image' AFTER theme_image");
        }
        $done = true;
        room_theme_repair_legacy($conn);
    }

    function room_theme_infer_owner_room($conn, int $user_id): int
    {
        if (!($conn instanceof mysqli) || $user_id <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM rooms WHERE creator_id = ? ORDER BY id ASC');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $stmt->close();
        return count($ids) === 1 ? $ids[0] : 0;
    }

    function room_theme_bind_custom_room($conn, int $theme_id, int $room_id): void
    {
        if (!($conn instanceof mysqli) || $theme_id <= 0 || $room_id <= 0) {
            return;
        }
        $stmt = $conn->prepare("
            UPDATE custom_room_themes
            SET room_id = ?
            WHERE id = ?
              AND theme_type = 'user_upload'
              AND (room_id IS NULL OR room_id = 0)
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ii', $room_id, $theme_id);
        $stmt->execute();
        $stmt->close();
    }

    function room_theme_repair_legacy($conn): void
    {
        static $repaired = false;
        if ($repaired || !($conn instanceof mysqli)) {
            return;
        }
        $repaired = true;
        @$conn->query("
            UPDATE custom_room_themes crt
            INNER JOIN (
                SELECT creator_id, MIN(id) AS rid
                FROM rooms
                GROUP BY creator_id
                HAVING COUNT(*) = 1
            ) r ON r.creator_id = crt.user_id
            SET crt.room_id = r.rid
            WHERE crt.theme_type = 'user_upload'
              AND crt.user_id IS NOT NULL AND crt.user_id > 0
              AND (crt.room_id IS NULL OR crt.room_id = 0)
        ");
        @$conn->query("
            INSERT INTO room_theme_purchases
            (user_id, theme_id, room_id, purchase_type, coins_paid, validity_days, purchased_at, expires_at, is_active)
            SELECT
                crt.user_id,
                crt.id,
                crt.room_id,
                'user_upload',
                crt.price_coins,
                IF(crt.validity_days > 0, crt.validity_days, 7),
                crt.created_at,
                DATE_ADD(
                    COALESCE(crt.approved_at, crt.created_at),
                    INTERVAL IF(crt.validity_days > 0, crt.validity_days, 7) DAY
                ),
                1
            FROM custom_room_themes crt
            LEFT JOIN room_theme_purchases rtp
              ON rtp.user_id = crt.user_id
             AND rtp.theme_id = crt.id
             AND rtp.room_id = crt.room_id
            WHERE crt.theme_type = 'user_upload'
              AND crt.status IN ('pending', 'approved')
              AND crt.user_id > 0
              AND crt.room_id > 0
              AND rtp.id IS NULL
        ");
    }

    function room_theme_can_manage($conn, int $room_id, int $user_id): bool
    {
        if ($room_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (!function_exists('isRoomCreatorOrAdmin')) {
            $mod = __DIR__ . '/room_moderation_helpers.php';
            if (is_file($mod)) {
                require_once $mod;
            }
        }
        if (function_exists('isRoomCreatorOrAdmin')) {
            return isRoomCreatorOrAdmin($conn, $room_id, $user_id);
        }
        $stmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? AND creator_id = ? LIMIT 1');
        $stmt->bind_param('ii', $room_id, $user_id);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    /**
     * Active room-applied theme only (no global fallback). Null after clear_room_theme.
     * @return array<string,mixed>|null
     */
    function room_theme_resolve_room_only($conn, int $room_id): ?array
    {
        if (!($conn instanceof mysqli) || $room_id <= 0) {
            return null;
        }
        try {
            room_theme_ensure_schema($conn);
            $sqlRoom = "
                SELECT
                    crt.id AS theme_id,
                    crt.name AS theme_name,
                    crt.description,
                    crt.theme_image,
                    crt.media_type,
                    crt.theme_type,
                    crt.price_coins,
                    rat.purchase_id,
                    rat.applied_at,
                    rat.expires_at,
                    DATEDIFF(rat.expires_at, NOW()) AS days_remaining
                FROM room_active_themes rat
                INNER JOIN custom_room_themes crt ON crt.id = rat.theme_id
                WHERE rat.room_id = ?
                  AND rat.is_active = 1
                  AND rat.expires_at > NOW()
                  AND crt.is_active = 1
                  AND crt.status = 'approved'
                ORDER BY rat.applied_at DESC
                LIMIT 1
            ";
            $stmt = $conn->prepare($sqlRoom);
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('i', $room_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) {
                return null;
            }
            $payload = room_theme_format_row($row, 'room');
            if (isset($row['purchase_id'])) {
                $payload['purchase_id'] = (int) $row['purchase_id'];
            }
            return $payload;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Admin global default theme (used when room has no active applied theme).
     * @return array<string,mixed>|null
     */
    function room_theme_resolve_global_default($conn): ?array
    {
        if (!($conn instanceof mysqli)) {
            return null;
        }
        try {
            room_theme_ensure_schema($conn);
            $sqlGlobal = "
                SELECT
                    id AS theme_id,
                    name AS theme_name,
                    description,
                    theme_image,
                    media_type,
                    theme_type,
                    price_coins,
                    NULL AS applied_at,
                    NULL AS expires_at,
                    NULL AS days_remaining
                FROM custom_room_themes
                WHERE theme_type = 'admin_official'
                  AND status = 'approved'
                  AND is_active = 1
                  AND is_global_default = 1
                  AND (room_id IS NULL OR room_id = 0)
                ORDER BY updated_at DESC, id DESC
                LIMIT 1
            ";
            $g = $conn->query($sqlGlobal);
            if ($g && ($row = $g->fetch_assoc())) {
                return room_theme_format_row($row, 'global');
            }
            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Display priority: room-applied theme, else admin global default.
     * @return array<string,mixed>|null
     */
    function room_theme_resolve($conn, int $room_id): ?array
    {
        if (!($conn instanceof mysqli) || $room_id <= 0) {
            return null;
        }
        try {
            $room = room_theme_resolve_room_only($conn, $room_id);
            if ($room) {
                return $room;
            }
            return room_theme_resolve_global_default($conn);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function room_theme_format_row(array $row, string $source): array
    {
        $image = (string) ($row['theme_image'] ?? '');
        $media = trim((string) ($row['media_type'] ?? ''));
        if ($media === '') {
            $media = room_theme_media_type_from_path($image);
        }
        $payload = [
            'theme_id' => (int) ($row['theme_id'] ?? 0),
            'theme_name' => $row['theme_name'] ?? '',
            'description' => $row['description'] ?? '',
            'theme_image' => room_theme_full_url($image),
            'media_type' => $media,
            'theme_type' => $row['theme_type'] ?? '',
            'is_free' => room_theme_is_free_flag($row),
            'source' => $source,
            'is_room_theme' => $source === 'room',
            'is_global_theme' => $source === 'global',
        ];
        if (!empty($row['applied_at'])) {
            $payload['applied_at'] = $row['applied_at'];
        }
        if (!empty($row['expires_at'])) {
            $payload['expires_at'] = $row['expires_at'];
        }
        $daysLeft = $row['days_remaining'] ?? $row['remaining_days'] ?? null;
        if ($daysLeft !== null) {
            $payload['days_remaining'] = (int) $daysLeft;
            $payload['remaining_days'] = (int) $daysLeft;
        }
        return $payload;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function room_theme_attach_to_payload(array $payload, $conn, int $room_id): array
    {
        try {
            $theme = room_theme_resolve($conn, $room_id);
            $payload['room_theme'] = $theme;
            if ($theme) {
                $payload['theme_id'] = $theme['theme_id'];
                $payload['theme_image'] = $theme['theme_image'];
                $payload['theme_name'] = $theme['theme_name'];
                $payload['theme_source'] = $theme['source'];
            }
        } catch (Throwable $e) {
            $payload['room_theme'] = null;
        }
        return $payload;
    }

    function room_theme_apply($conn, int $room_id, int $theme_id, int $purchase_id, string $expires_at): bool
    {
        $deactivate = $conn->prepare('UPDATE room_active_themes SET is_active = 0 WHERE room_id = ? AND is_active = 1');
        if (!$deactivate) {
            return false;
        }
        $deactivate->bind_param('i', $room_id);
        $deactivate->execute();
        $deactivate->close();

        $set = $conn->prepare('
            INSERT INTO room_active_themes
            (room_id, purchase_id, theme_id, applied_at, expires_at, is_active)
            VALUES (?, ?, ?, NOW(), ?, 1)
        ');
        if (!$set) {
            return false;
        }
        $set->bind_param('iiis', $room_id, $purchase_id, $theme_id, $expires_at);
        $ok = $set->execute();
        $set->close();
        return $ok;
    }

    function room_theme_clear_room($conn, int $room_id): void
    {
        $stmt = $conn->prepare('UPDATE room_active_themes SET is_active = 0 WHERE room_id = ? AND is_active = 1');
        if ($stmt) {
            $stmt->bind_param('i', $room_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    function room_theme_set_global_default($conn, int $theme_id): bool
    {
        room_theme_ensure_schema($conn);
        $conn->query('UPDATE custom_room_themes SET is_global_default = 0 WHERE is_global_default = 1');
        $stmt = $conn->prepare("
            UPDATE custom_room_themes
            SET is_global_default = 1, is_active = 1, status = 'approved', updated_at = NOW()
            WHERE id = ? AND theme_type = 'admin_official'
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $theme_id);
        $ok = $stmt->execute() && $stmt->affected_rows >= 0;
        $stmt->close();
        return $ok;
    }

    function room_theme_broadcast(int $room_id, ?array $theme): void
    {
        $push = __DIR__ . '/websocket_push_helper.php';
        if (!is_file($push)) {
            return;
        }
        require_once $push;
        $data = [
            'room_id' => $room_id,
            'theme' => $theme,
        ];
        if ($theme) {
            $data['theme_id'] = $theme['theme_id'];
            $data['theme_image'] = $theme['theme_image'];
            $data['expires_at'] = $theme['expires_at'] ?? null;
        }
        if (function_exists('ws_push_seats')) {
            @ws_push_seats('room_theme_changed', $data, $room_id);
        }
        if (function_exists('ws_push_rooms')) {
            @ws_push_rooms('room_theme_changed', $data);
        }
    }

    function room_theme_is_global_official(array $row): bool
    {
        return (($row['theme_type'] ?? '') === 'admin_official')
            && (int) ($row['room_id'] ?? 0) <= 0
            && (int) ($row['user_id'] ?? 0) <= 0;
    }

    function room_theme_is_free_flag(array $row): bool
    {
        return room_theme_is_global_official($row) && floatval($row['price_coins'] ?? 0) == 0.0;
    }

    function room_theme_is_custom_for_room(array $row, int $room_id, int $user_id = 0): bool
    {
        if (($row['theme_type'] ?? '') !== 'user_upload') {
            return false;
        }
        $themeRoom = (int) ($row['room_id'] ?? 0);
        if ($room_id > 0 && $themeRoom === $room_id) {
            return true;
        }
        // Legacy uploads stored room_id as 0/NULL: only the paying owner may see/apply them.
        if ($user_id > 0 && (int) ($row['user_id'] ?? 0) === $user_id && $themeRoom <= 0) {
            return true;
        }
        return false;
    }

    /**
     * Active, non-expired ownership only. Expired rows are not "owned".
     * @return array<string,mixed>|null
     */
    function room_theme_find_purchase($conn, int $user_id, int $theme_id, int $room_id): ?array
    {
        if (!($conn instanceof mysqli) || $user_id <= 0 || $theme_id <= 0) {
            return null;
        }
        if ($room_id > 0) {
            $stmt = $conn->prepare("
                SELECT * FROM room_theme_purchases
                WHERE user_id = ? AND theme_id = ? AND room_id = ?
                  AND is_active = 1
                  AND expires_at > NOW()
                ORDER BY id DESC
                LIMIT 1
            ");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('iii', $user_id, $theme_id, $room_id);
        } else {
            $stmt = $conn->prepare("
                SELECT * FROM room_theme_purchases
                WHERE user_id = ? AND theme_id = ?
                  AND is_active = 1
                  AND expires_at > NOW()
                ORDER BY id DESC
                LIMIT 1
            ");
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('ii', $user_id, $theme_id);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    /**
     * No-op for valid purchases. Never extends or revives expired ownership
     * (re-buy via purchase_theme is required after expires_at).
     * @param array<string,mixed> $purchase
     * @return array<string,mixed>
     */
    function room_theme_touch_purchase($conn, array $purchase, int $validity_days = 0): array
    {
        unset($conn, $validity_days);
        $exp = strtotime((string) ($purchase['expires_at'] ?? ''));
        if ($exp === false || $exp <= time()) {
            $purchase['is_active'] = 0;
        }
        return $purchase;
    }

    /**
     * Insert a purchase row if this user/room/theme is not already owned. Does not debit coins.
     * @return array<string,mixed>|null
     */
    function room_theme_ensure_purchase($conn, int $user_id, int $theme_id, int $room_id, string $purchase_type, float $coins_paid, int $validity_days, $transaction_id = null): ?array
    {
        if (!($conn instanceof mysqli) || $user_id <= 0 || $theme_id <= 0 || $room_id <= 0) {
            return null;
        }
        $existing = room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
        if ($existing) {
            return room_theme_touch_purchase($conn, $existing, $validity_days);
        }
        $days = max(1, $validity_days);
        $expires_at = date('Y-m-d H:i:s', strtotime("+{$days} days"));
        $type = $purchase_type === 'user_upload' ? 'user_upload' : 'admin_official';
        $txn = $transaction_id !== null && $transaction_id !== '' ? (int) $transaction_id : 0;
        $stmt = $conn->prepare("
            INSERT INTO room_theme_purchases
            (user_id, theme_id, room_id, purchase_type, coins_paid, validity_days, purchased_at, expires_at, is_active, transaction_id)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, 1, ?)
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iiisdisi', $user_id, $theme_id, $room_id, $type, $coins_paid, $days, $expires_at, $txn);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
        }
        $hist = $conn->prepare("
            INSERT INTO theme_purchase_history
            (user_id, theme_id, room_id, purchase_type, coins_paid, validity_days, purchased_at, transaction_id)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
        ");
        if ($hist) {
            $hist->bind_param('iiisdii', $user_id, $theme_id, $room_id, $type, $coins_paid, $days, $txn);
            $hist->execute();
            $hist->close();
        }
        return room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
    }
}
