<?php
/**
 * Persistent SVIP cosmetic equipment preferences.
 *
 * Missing rows remain backward compatible: every slot is treated as equipped.
 */

if (!function_exists('svip_equipment_slots')) {
    function svip_equipment_slots(): array
    {
        return [
            'svip_frame',
            'svip_profile_header',
            'svip_entry',
            'svip_bubble',
            'svip_badge',
            'svip_medal',
            'svip_ring',
            'svip_mic',
        ];
    }

    function svip_equipment_ensure_schema(mysqli $conn): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $sql = "
            CREATE TABLE IF NOT EXISTS user_svip_equipment (
                user_id BIGINT UNSIGNED NOT NULL,
                slot VARCHAR(32) NOT NULL,
                equipped TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, slot),
                INDEX idx_svip_equipment_slot (slot, equipped)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        if (!$conn->query($sql)) {
            throw new RuntimeException($conn->error ?: 'Unable to initialize SVIP equipment storage');
        }
        $ensured = true;
    }

    function svip_equipment_for_level(mysqli $conn, int $userId, int $svipLevel): array
    {
        $equipped = [];
        foreach (svip_equipment_slots() as $slot) {
            $equipped[$slot] = $svipLevel > 0 && ($slot !== 'svip_mic' || $svipLevel >= 4);
        }

        if ($userId <= 0 || $svipLevel <= 0) {
            return $equipped;
        }

        svip_equipment_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT slot, equipped FROM user_svip_equipment WHERE user_id = ?');
        if (!$stmt) {
            throw new RuntimeException($conn->error ?: 'Unable to read SVIP equipment');
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $slot = (string) ($row['slot'] ?? '');
            if (array_key_exists($slot, $equipped)) {
                $equipped[$slot] = (bool) $row['equipped'] && ($slot !== 'svip_mic' || $svipLevel >= 4);
            }
        }
        $stmt->close();
        return $equipped;
    }

    function svip_equipment_initialize_defaults(mysqli $conn, int $userId, int $svipLevel): void
    {
        if ($userId <= 0 || $svipLevel <= 0) {
            return;
        }
        svip_equipment_ensure_schema($conn);
        $stmt = $conn->prepare(
            'INSERT IGNORE INTO user_svip_equipment (user_id, slot, equipped) VALUES (?, ?, 1)'
        );
        if (!$stmt) {
            throw new RuntimeException($conn->error ?: 'Unable to initialize SVIP equipment defaults');
        }
        foreach (svip_equipment_slots() as $slot) {
            if ($slot === 'svip_mic' && $svipLevel < 4) {
                continue;
            }
            $stmt->bind_param('is', $userId, $slot);
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException($error ?: 'Unable to initialize SVIP equipment defaults');
            }
        }
        $stmt->close();
    }

    function svip_equipment_active_svip(mysqli $conn, int $userId): ?array
    {
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        $still = cosmetic_expiry_still_valid_sql('expires_at');
        $stmt = $conn->prepare(
            'SELECT id, svip_level, expires_at FROM user_svips '
            . "WHERE user_id = ? AND is_active = 1 AND {$still} "
            . 'ORDER BY expires_at DESC LIMIT 1'
        );
        if (!$stmt) {
            throw new RuntimeException($conn->error ?: 'Unable to check active SVIP');
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    function svip_equipment_parse_flag($raw, ?bool &$valid = null): bool
    {
        $valid = true;
        if (is_bool($raw)) {
            return $raw;
        }
        if ($raw === 1 || $raw === 0 || $raw === '1' || $raw === '0') {
            return (bool) ((int) $raw);
        }
        if (is_string($raw)) {
            $value = strtolower(trim($raw));
            if ($value === 'true') {
                return true;
            }
            if ($value === 'false') {
                return false;
            }
        }
        $valid = false;
        return false;
    }

    function svip_equipment_set(mysqli $conn, int $userId, string $slot, bool $equipped): void
    {
        svip_equipment_ensure_schema($conn);
        $stmt = $conn->prepare(
            'INSERT INTO user_svip_equipment (user_id, slot, equipped) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE equipped = VALUES(equipped), updated_at = CURRENT_TIMESTAMP'
        );
        if (!$stmt) {
            throw new RuntimeException($conn->error ?: 'Unable to save SVIP equipment');
        }
        $flag = $equipped ? 1 : 0;
        $stmt->bind_param('isi', $userId, $slot, $flag);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error ?: 'Unable to save SVIP equipment');
        }
        $stmt->close();
    }

    /** @return list<int> */
    function svip_equipment_user_room_ids(mysqli $conn, int $userId): array
    {
        $candidateIds = [$userId];
        $lookup = $conn->prepare('SELECT id, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($lookup) {
            $lookup->bind_param('i', $userId);
            $lookup->execute();
            $user = $lookup->get_result()->fetch_assoc();
            $lookup->close();
            if ($user && isset($user['unique_user_id']) && ctype_digit((string) $user['unique_user_id'])) {
                $candidateIds[] = (int) $user['unique_user_id'];
            }
        }
        $candidateIds = array_values(array_unique(array_filter($candidateIds)));
        $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
        $types = str_repeat('i', count($candidateIds) * 2);
        $params = array_merge($candidateIds, $candidateIds);
        $stmt = $conn->prepare(
            "SELECT DISTINCT room_id FROM ("
            . "SELECT room_id FROM room_participants WHERE user_id IN ($placeholders) "
            . "UNION SELECT room_id FROM room_seats WHERE user_id IN ($placeholders) AND COALESCE(is_occupied, 0) <> 0"
            . ') active_rooms WHERE room_id > 0'
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rooms = [];
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $roomId = (int) ($row['room_id'] ?? 0);
            if ($roomId > 0) {
                $rooms[$roomId] = $roomId;
            }
        }
        $stmt->close();
        return array_values($rooms);
    }

    function svip_equipment_broadcast(
        mysqli $conn,
        int $userId,
        string $slot,
        bool $equipped,
        int $eventUserId = 0
    ): void
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $payload = [
            'user_id' => $eventUserId > 0 ? $eventUserId : $userId,
            'slot' => $slot,
            'equipped' => $equipped,
        ];

        // Rooms socket delivers this to the user and profile viewers subscribed to them.
        ws_push_rooms('svip:equipped', $payload);

        // Seat socket fans the same event out inside every room the user currently occupies.
        foreach (svip_equipment_user_room_ids($conn, $userId) as $roomId) {
            $roomPayload = $payload;
            $roomPayload['room_id'] = $roomId;
            ws_push_seats('svip:equipped', $roomPayload, $roomId);
        }
    }
}

if (!function_exists('svip_default_cosmetics_map')) {
    function svip_default_cosmetics_map(int $level): array
    {
        if ($level < 1 || $level > 8) {
            return array_fill_keys(svip_equipment_slots(), null);
        }
        $frameFile = ($level === 3) ? 'svip3.svga' : (($level === 8) ? 'svip8.svga' : "svip{$level}_Quantum_EX.svga");
        return [
            'svip_frame'          => "cosmetics/svip/frames/{$frameFile}",
            'svip_profile_header' => "cosmetics/svip/profile/svip{$level}.svga",
            'svip_entry'          => "cosmetics/svip/entry/svip{$level}.svga",
            'svip_bubble'         => "cosmetics/svip/room/svip{$level}.svga",
            'svip_badge'          => "cosmetics/svip/medals/svip_svga_medal_{$level}.svga",
            'svip_medal'          => "cosmetics/svip/medals/svip_svga_medal_{$level}.svga",
            'svip_ring'           => "cosmetics/svip/rings/svip{$level}.svga",
            'svip_mic'            => ($level >= 4 ? "cosmetics/svip/mic/{$level}.svga" : null),
        ];
    }
}

if (!function_exists('svip_equipment_payload')) {
    /** Read-only profile payload; expired/inactive memberships grant no equipment. */
    function svip_equipment_payload(mysqli $conn, int $userId): array
    {
        if ($userId > 0) {
            require_once __DIR__ . '/cosmetic_expiry_helper.php';
            cosmetic_expiry_apply_user($conn, $userId);
        }
        $active = $userId > 0 ? svip_equipment_active_svip($conn, $userId) : null;
        $level = (int) ($active['svip_level'] ?? 0);
        $flags = svip_equipment_for_level($conn, $userId, $level);
        $assets = array_fill_keys(svip_equipment_slots(), null);
        if ($level > 0) {
            $defaults = svip_default_cosmetics_map($level);
            $config = [];
            $cfgRes = $conn->query('SELECT * FROM svip_levels_config WHERE svip_level=' . $level);
            if ($cfgRes) {
                $config = $cfgRes->fetch_assoc() ?: [];
            }
            $fields = [
                'svip_frame' => 'profile_frame',
                'svip_profile_header' => 'profile_card_style',
                'svip_entry' => 'vehicle_effect',
                'svip_bubble' => 'chat_bubble',
                'svip_badge' => 'svip_badge',
            ];
            foreach ($fields as $slot => $column) {
                $val = $config[$column] ?? null;
                $assets[$slot] = ($val && preg_match('#(?:^https?://|[./])#i', (string)$val)) ? $val : ($defaults[$slot] ?? null);
            }
            foreach (['svip_medal', 'svip_ring', 'svip_mic'] as $extraSlot) {
                if (empty($assets[$extraSlot])) {
                    $assets[$extraSlot] = $defaults[$extraSlot] ?? null;
                }
            }
            $stmt = $conn->prepare("SELECT perk_key,file_path FROM svip_perks WHERE svip_level=? AND is_active=1 AND file_path IS NOT NULL AND file_path != ''");
            if ($stmt) {
                $stmt->bind_param('i', $level);
                $stmt->execute();
                $perks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                $map = [
                    'home_page_frame' => 'svip_frame',
                    'cover_decoration' => 'svip_profile_header',
                    'exclusive_entry' => 'svip_entry',
                    'chat_bubble' => 'svip_bubble',
                    'exclusive_icon' => 'svip_badge',
                    'exclusive_medal' => 'svip_medal',
                    'svip_ring' => 'svip_ring',
                    'svip_mic' => 'svip_mic',
                ];
                foreach ($perks as $perk) {
                    $slot = $map[$perk['perk_key']] ?? null;
                    if ($slot && !empty($perk['file_path'])) {
                        $assets[$slot] = $perk['file_path'];
                    }
                }
            }
        }
        $baseHost = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'swanstarvoice.online';
        $baseScheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'https://';
        $baseUrl = $baseScheme . $baseHost . '/';
        foreach ($assets as $slot => &$path) {
            if (empty($flags[$slot]) || !$path || !preg_match('#(?:^https?://|[./])#i', (string)$path)) {
                $path = null;
                continue;
            }
            if (!preg_match('#^https?://#i', $path)) {
                $path = $baseUrl . ltrim(str_replace('\\', '/', $path), '/');
            }
        }
        unset($path);

        return [
            'has_active_svip' => $level > 0,
            'svip_level' => $level,
            'expires_at' => $active['expires_at'] ?? null,
            'equipped' => $flags,
            'equipment' => $flags,
            'assets' => $assets,
        ];
    }
}
