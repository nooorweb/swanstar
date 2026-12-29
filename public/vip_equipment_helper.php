<?php
/**
 * Persistent VIP cosmetic equipment preferences.
 *
 * Missing rows remain backward compatible: every slot is treated as equipped (true).
 * An explicit false (0) persists across all viewers and prevents VIP fallback cosmetics.
 */

if (!function_exists('vip_equipment_slots')) {
    /**
     * Supported VIP equipment slots.
     *
     * @return list<string>
     */
    function vip_equipment_slots(): array
    {
        return [
            'vip_frame',
            'vip_entry',
            'vip_ride',
            'vip_card',
            'vip_bubble',
            'vip_badge',
            'vip_mic',
            'vip_profile_header',
        ];
    }

    /**
     * Map common client aliases to canonical vip_* slot names.
     */
    function vip_equipment_normalize_slot(string $slot): string
    {
        $slot = strtolower(trim($slot));
        $aliasMap = [
            'frame'          => 'vip_frame',
            'headwear'       => 'vip_frame',
            'entry'          => 'vip_entry',
            'entry_effect'   => 'vip_entry',
            'ride'           => 'vip_ride',
            'vehicle'        => 'vip_ride',
            'vehicle_effect' => 'vip_ride',
            'card'           => 'vip_card',
            'bubble'         => 'vip_bubble',
            'chat_bubble'    => 'vip_bubble',
            'badge'          => 'vip_badge',
            'vip_badge'      => 'vip_badge',
            'mic'            => 'vip_mic',
            'mic_outer'      => 'vip_mic',
            'mic_outer_frame'=> 'vip_mic',
            'profile_header' => 'vip_profile_header',
            'header'         => 'vip_profile_header',
        ];
        return $aliasMap[$slot] ?? $slot;
    }

    /**
     * Ensure storage table exists (idempotent).
     */
    function vip_equipment_ensure_schema(mysqli $conn): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $sql = "
            CREATE TABLE IF NOT EXISTS user_vip_equipment (
                user_id BIGINT UNSIGNED NOT NULL,
                slot VARCHAR(32) NOT NULL,
                equipped TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, slot),
                INDEX idx_vip_equipment_slot (slot, equipped)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        if (!$conn->query($sql)) {
            throw new RuntimeException($conn->error ?: 'Unable to initialize VIP equipment storage');
        }
        $ensured = true;
    }

    /**
     * Get equipped state for all VIP slots.
     * Missing keys default to true. An explicit 0 in DB returns false.
     *
     * @return array<string, bool>
     */
    function vip_equipment_get(mysqli $conn, int $userId): array
    {
        $equipped = [];
        foreach (vip_equipment_slots() as $slot) {
            $equipped[$slot] = true;
        }

        if ($userId <= 0) {
            return $equipped;
        }

        vip_equipment_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT slot, equipped FROM user_vip_equipment WHERE user_id = ?');
        if (!$stmt) {
            return $equipped;
        }
        $stmt->bind_param('i', $userId);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $slot = (string) ($row['slot'] ?? '');
                if (array_key_exists($slot, $equipped)) {
                    $equipped[$slot] = (int) ($row['equipped'] ?? 1) === 1;
                }
            }
        }
        $stmt->close();
        return vip_equipment_active_vip($conn, $userId) ? $equipped : array_fill_keys(vip_equipment_slots(), false);
    }

    /**
     * Set a specific VIP slot's equipped state.
     */
    function vip_equipment_set(mysqli $conn, int $userId, string $slot, bool $equipped): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Valid user_id required');
        }
        $canonicalSlot = vip_equipment_normalize_slot($slot);
        if (!in_array($canonicalSlot, vip_equipment_slots(), true)) {
            throw new InvalidArgumentException('Unknown VIP equipment slot: ' . $slot);
        }

        vip_equipment_ensure_schema($conn);
        $stmt = $conn->prepare(
            'INSERT INTO user_vip_equipment (user_id, slot, equipped) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE equipped = VALUES(equipped), updated_at = CURRENT_TIMESTAMP'
        );
        if (!$stmt) {
            throw new RuntimeException($conn->error ?: 'Unable to prepare VIP equipment save');
        }
        $flag = $equipped ? 1 : 0;
        $stmt->bind_param('isi', $userId, $canonicalSlot, $flag);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException($err ?: 'Unable to save VIP equipment');
        }
        $stmt->close();
    }

    /**
     * Parse client truthy/falsy flag.
     */
    function vip_equipment_parse_flag($raw, ?bool &$valid = null): bool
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

    /**
     * Read active VIP subscription row if present.
     */
    function vip_equipment_active_vip(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        $still = cosmetic_expiry_still_valid_sql('uv.expires_at');
        $stmt = $conn->prepare(
            'SELECT uv.id, uv.vip_level, uv.starts_at, uv.expires_at, uv.is_active '
            . 'FROM user_vips uv '
            . "WHERE uv.user_id = ? AND uv.is_active = 1 AND {$still} "
            . 'ORDER BY uv.expires_at DESC LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
