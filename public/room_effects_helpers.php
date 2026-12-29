<?php
/**
 * Sukoon room-level special effects (gift + entry/ride).
 * Owner toggles apply to everyone in the room.
 */

if (!function_exists('room_effects_is_sukoon')) {
    function room_effects_is_sukoon(): bool
    {
        if (strpos(__DIR__, 'foorparty-voice') !== false) {
            return false;
        }
        $appCode = strtolower((string) (getenv('APP_CODE') ?: ''));
        if ($appCode === 'foorparty') {
            return false;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && str_contains($host, 'foorparty')) {
            return false;
        }
        return true;
    }
}

if (!function_exists('room_effects_ensure_schema')) {
    function room_effects_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('room_effects_parse_flag')) {
    /**
     * Parse true/false/1/0 from API input. Returns null if the key is absent.
     */
    function room_effects_parse_flag(array $req, string $key): ?bool
    {
        if (!array_key_exists($key, $req)) {
            return null;
        }
        $parsed = filter_var($req[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($parsed === null) {
            return (int) $req[$key] === 1;
        }
        return $parsed;
    }
}

if (!function_exists('room_effects_bool')) {
    function room_effects_bool($value, bool $default = true): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        return (int) $value === 1;
    }
}

if (!function_exists('room_effects_is_room_host')) {
    function room_effects_is_room_host(mysqli $conn, int $roomId, int $userId): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row && (int) $row['creator_id'] === $userId;
    }
}

if (!function_exists('room_effects_flag_names')) {
    /** @return list<string> */
    function room_effects_flag_names(): array
    {
        return [
            'gift_special_effects_enabled',
            'frame_effects_enabled',
            'room_entry_special_effects_enabled',
            'gift_banner_notification_enabled',
            'red_envelope_banner_enabled',
            'game_win_banner_enabled',
            'global_gifts_enabled',
        ];
    }
}

if (!function_exists('room_effects_default_settings')) {
    /** @return array<string,bool> */
    function room_effects_default_settings(): array
    {
        return array_fill_keys(room_effects_flag_names(), true);
    }
}

if (!function_exists('room_effects_get_settings')) {
    /**
     * @return array<string,bool>
     */
    function room_effects_get_settings(mysqli $conn, int $roomId): array
    {
        $defaults = room_effects_default_settings();
        if ($roomId <= 0) {
            return $defaults;
        }
        if (!room_effects_is_sukoon()) {
            return $defaults;
        }

        room_effects_ensure_schema($conn);
        $stmt = $conn->prepare(
            'SELECT ' . implode(', ', room_effects_flag_names()) . ' FROM rooms WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return $defaults;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $defaults;
        }

        $settings = [];
        foreach (room_effects_flag_names() as $name) {
            $settings[$name] = room_effects_bool($row[$name] ?? 1, true);
        }
        return $settings;
    }
}

if (!function_exists('room_effects_attach_to_payload')) {
    function room_effects_attach_to_payload(array $payload, mysqli $conn, int $roomId): array
    {
        if (!room_effects_is_sukoon() || $roomId <= 0) {
            return $payload;
        }
        return array_merge($payload, room_effects_get_settings($conn, $roomId));
    }
}

if (!function_exists('room_effects_public_url')) {
    function room_effects_public_url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        if (is_file(__DIR__ . '/shaheen_public_url.php')) {
            require_once __DIR__ . '/shaheen_public_url.php';
            if (function_exists('shaheen_public_url')) {
                return shaheen_public_url($path);
            }
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
        return $scheme . '://' . $host . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }
}

if (!function_exists('room_effects_vip_is_media_path')) {
    /** Same rules as vip_api_is_media_path — avoid requiring vip_system_api.php (HTTP side effects). */
    function room_effects_vip_is_media_path(?string $path): bool
    {
        $path = trim((string) $path);
        if ($path === '') {
            return false;
        }
        if (preg_match('#^https?://#i', $path)) {
            return true;
        }
        if (strpos($path, '/') !== false || strpos($path, '\\') !== false) {
            return true;
        }
        return (bool) preg_match('/\.(png|jpe?g|gif|webp|svg|svga|mp4|webm)$/i', $path);
    }
}

if (!function_exists('room_effects_vip_find_uploaded_feature')) {
    function room_effects_vip_find_uploaded_feature(int $vipLevel, string $featureKey): ?string
    {
        if ($vipLevel < 1 || $vipLevel > 8 || $featureKey === '') {
            return null;
        }
        $dir = __DIR__ . '/uploads/vip_features/vip' . $vipLevel . '/';
        if (!is_dir($dir)) {
            return null;
        }
        $matches = glob($dir . $featureKey . '_*.*') ?: [];
        if ($matches === []) {
            $matches = glob($dir . $featureKey . '.*') ?: [];
        }
        if ($matches === []) {
            return null;
        }
        usort($matches, static function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        return 'uploads/vip_features/vip' . $vipLevel . '/' . basename($matches[0]);
    }
}

if (!function_exists('room_effects_vip_resolve_media')) {
    /**
     * Resolve VIP config token / relative path / upload to a real media path
     * (mirrors vip_api_resolve_media used by vip_status).
     */
    function room_effects_vip_resolve_media(?string $stored, int $vipLevel, string $featureKey): ?string
    {
        if (function_exists('vip_api_resolve_media')) {
            return vip_api_resolve_media($stored, $vipLevel, $featureKey);
        }
        $stored = trim((string) $stored);
        if (room_effects_vip_is_media_path($stored)) {
            return str_replace('\\', '/', $stored);
        }
        return room_effects_vip_find_uploaded_feature($vipLevel, $featureKey);
    }
}

if (!function_exists('room_effects_is_playable_media_url')) {
    /** True when URL/path looks like SVGA / MP4 / WebM (not a static thumbnail). */
    function room_effects_is_playable_media_url(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: $url);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, ['svga', 'mp4', 'webm'], true);
    }
}

if (!function_exists('room_effects_pick_animation_url')) {
    /**
     * Prefer playable animation (svga_url column may hold .svga/.mp4/.webm).
     * Never treat a plain image thumbnail as the animation.
     */
    function room_effects_pick_animation_url(?string $svgaUrl, ?string $imageUrl): ?string
    {
        $svga = room_effects_public_url($svgaUrl);
        if ($svga !== null && ($svgaUrl !== null && trim((string) $svgaUrl) !== '')) {
            // Column is the animation slot — trust it even if extension is odd/missing.
            return $svga;
        }
        $image = room_effects_public_url($imageUrl);
        if (room_effects_is_playable_media_url($image)) {
            return $image;
        }
        return null;
    }
}

if (!function_exists('room_effects_resolve_backpack_user_id')) {
    /**
     * Map unique_user_id / external id → users.id for backpack lookups.
     */
    function room_effects_resolve_backpack_user_id(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        $uidStr = (string) $userId;
        $stmt2 = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt2) {
            $stmt2->bind_param('s', $uidStr);
            $stmt2->execute();
            $row2 = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            if ($row2) {
                return (int) $row2['id'];
            }
        }
        return $userId;
    }
}

if (!function_exists('room_effects_get_equipped_mall_ride')) {
    /**
     * Equipped mall Car only (source=mall). Does not return VIP banner assets.
     *
     * @return array<string,mixed>|null
     */
    function room_effects_get_equipped_mall_ride(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0 || !room_effects_is_sukoon()) {
            return null;
        }

        room_effects_ensure_schema($conn);
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        cosmetic_expiry_apply_user($conn, $userId);
        $userId = room_effects_resolve_backpack_user_id($conn, $userId);
        if ($userId <= 0) {
            return null;
        }

        // Prefer backpack.item_category=ride; also accept mall_items.category=ride
        // in case older rows have a mismatched backpack category.
        $stmt = $conn->prepare("
            SELECT
                b.id AS backpack_id,
                b.item_id,
                COALESCE(NULLIF(b.item_category, ''), m.category) AS item_category,
                b.is_equipped,
                m.item_name,
                m.image_url,
                m.svga_url
            FROM backpack b
            INNER JOIN mall_items m ON m.id = b.item_id
            WHERE b.user_id = ?
              AND b.is_equipped = 1
              AND " . cosmetic_expiry_still_valid_sql('b.expires_at') . "
              AND (
                    b.item_category IN ('ride', 'car', 'vehicle')
                 OR m.category IN ('ride', 'car', 'vehicle')
              )
            ORDER BY b.id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $ride = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$ride) {
            return null;
        }

        $imageUrl = room_effects_public_url($ride['image_url'] ?? null);
        $svgaUrl = room_effects_public_url($ride['svga_url'] ?? null);
        $animationUrl = room_effects_pick_animation_url(
            $ride['svga_url'] ?? null,
            $ride['image_url'] ?? null
        );

        return [
            'source' => 'mall',
            'backpack_id' => (int) ($ride['backpack_id'] ?? 0),
            'item_id' => (int) ($ride['item_id'] ?? 0),
            'item_name' => (string) ($ride['item_name'] ?? ''),
            'item_category' => 'ride',
            'image_url' => $imageUrl,
            'svga_url' => $svgaUrl ?: $animationUrl,
            'animation_url' => $animationUrl ?: $svgaUrl,
        ];
    }
}

if (!function_exists('room_effects_get_user_entry_effect')) {
    /**
     * Equipped mall ride (Cars) and/or VIP banner assets for room join broadcast.
     * Mall car rides take priority as entry_effect (source=mall). VIP banner ≠ car ride.
     *
     * VIP media is resolved like vip_status (path / upload discovery), not raw DB tokens.
     *
     * @return array<string,mixed>|null
     */
    function room_effects_get_user_entry_effect(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0 || !room_effects_is_sukoon()) {
            return null;
        }

        room_effects_ensure_schema($conn);
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        cosmetic_expiry_apply_user($conn, $userId);

        $vipVehicle = null;
        $vipEntry = null;
        $vipLevel = 0;
        $vipStmt = $conn->prepare("
            SELECT uv.vip_level, vc.vehicle_effect, vc.entry_effect
            FROM user_vips uv
            LEFT JOIN vip_levels_config vc ON vc.vip_level = uv.vip_level
            WHERE uv.user_id = ? AND uv.is_active = 1 AND " . cosmetic_expiry_still_valid_sql('uv.expires_at') . "
            ORDER BY uv.expires_at DESC
            LIMIT 1
        ");
        if ($vipStmt) {
            $vipStmt->bind_param('i', $userId);
            $vipStmt->execute();
            $vip = $vipStmt->get_result()->fetch_assoc();
            $vipStmt->close();
            if ($vip) {
                $vipLevel = (int) ($vip['vip_level'] ?? 0);
                // Resolve legacy tokens (vip3_entry) + on-disk uploads — same as vip_status.
                $vehiclePath = room_effects_vip_resolve_media(
                    $vip['vehicle_effect'] ?? null,
                    $vipLevel,
                    'vehicle_effect'
                );
                $entryPath = room_effects_vip_resolve_media(
                    $vip['entry_effect'] ?? null,
                    $vipLevel,
                    'entry_effect'
                );
                // Prefer dedicated entry_effect; vehicle_effect is a legacy fallback for entry FX.
                if (!$entryPath && $vehiclePath) {
                    $entryPath = $vehiclePath;
                }
                $vipVehicle = room_effects_public_url($vehiclePath);
                $vipEntry = room_effects_public_url($entryPath);

                // Stop fallback if user explicitly turned off VIP entry/ride
                if (is_file(__DIR__ . '/vip_equipment_helper.php')) {
                    require_once __DIR__ . '/vip_equipment_helper.php';
                    if (function_exists('vip_equipment_get')) {
                        $vipEquip = vip_equipment_get($conn, $userId);
                        if (empty($vipEquip['vip_entry']) || empty($vipEquip['vip_ride'])) {
                            $vipVehicle = null;
                            $vipEntry = null;
                        }
                    }
                }
            }
        }

        // Equipped mall car wins — VIP banner must not replace Cars.
        $mall = room_effects_get_equipped_mall_ride($conn, $userId);
        if ($mall) {
            $mall['vehicle_effect_url'] = $vipVehicle;
            $mall['entry_effect_url'] = $vipEntry;
            $mall['vip_level'] = $vipLevel;
            return $mall;
        }

        // No mall car equipped — VIP banner-only entry (not a car ride).
        if (!$vipVehicle && !$vipEntry) {
            return null;
        }

        $vipPlayable = null;
        if (room_effects_is_playable_media_url($vipEntry)) {
            $vipPlayable = $vipEntry;
        } elseif (room_effects_is_playable_media_url($vipVehicle)) {
            $vipPlayable = $vipVehicle;
        } else {
            $vipPlayable = $vipEntry ?: $vipVehicle;
        }

        $itemName = $vipLevel > 0 ? ('VIP' . $vipLevel . ' Entry') : 'VIP Entry';

        return [
            'source' => 'vip',
            'backpack_id' => null,
            'item_id' => null,
            'item_name' => $itemName,
            'item_category' => 'vip_entry',
            'image_url' => null,
            'svga_url' => $vipPlayable,
            'animation_url' => $vipPlayable,
            'vehicle_effect_url' => $vipVehicle,
            'entry_effect_url' => $vipEntry ?: $vipPlayable,
            'vip_level' => $vipLevel,
        ];
    }
}

if (!function_exists('room_effects_fetch_user_info')) {
    /**
     * @return array{username:string,name:string,profile_url:?string}
     */
    function room_effects_fetch_user_info(mysqli $conn, int $userId): array
    {
        $fallback = [
            'username' => 'Guest',
            'name' => 'Guest',
            'profile_url' => null,
        ];
        if ($userId <= 0) {
            return $fallback;
        }
        $stmt = $conn->prepare('SELECT id, username, name, profile_url FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $fallback;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $fallback;
        }
        $username = trim((string) ($row['username'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        if ($username === '') {
            $username = 'Guest';
        }
        if ($name === '') {
            $name = $username;
        }
        $profile = $row['profile_url'] ?? null;
        if (is_string($profile) && $profile !== '') {
            $profile = room_effects_public_url($profile);
        } else {
            $profile = null;
        }
        return [
            'username' => $username,
            'name' => $name,
            'profile_url' => $profile,
        ];
    }
}

if (!function_exists('room_effects_get_user_vip_cosmetics')) {
    /**
     * Active VIP frame/entry URLs for remotes on user:joined (any user_id).
     *
     * @return array<string,mixed>|null
     */
    function room_effects_get_user_vip_cosmetics(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0 || !room_effects_is_sukoon()) {
            return null;
        }
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        cosmetic_expiry_apply_user($conn, $userId);
        $stmt = $conn->prepare("
            SELECT uv.vip_level, uv.expires_at, uv.is_active,
                   vc.profile_frame, vc.frames, vc.mic_outer_frame,
                   vc.entry_effect, vc.vehicle_effect, vc.vip_badge,
                   vc.chat_bubble, vc.profile_card_style, vc.profile_header
            FROM user_vips uv
            LEFT JOIN vip_levels_config vc ON vc.vip_level = uv.vip_level
            WHERE uv.user_id = ?
            ORDER BY uv.is_active DESC, uv.expires_at DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        $level = (int) ($row['vip_level'] ?? 0);
        $expiresAt = $row['expires_at'] ?? null;
        $active = (int) ($row['is_active'] ?? 0) === 1 && !cosmetic_expiry_is_past(is_string($expiresAt) ? $expiresAt : null);
        $url = static function (?string $stored, string $key) use ($level): ?string {
            return room_effects_public_url(room_effects_vip_resolve_media($stored, $level, $key));
        };
        $entryPath = room_effects_vip_resolve_media($row['entry_effect'] ?? null, $level, 'entry_effect');
        if (!$entryPath) {
            $entryPath = room_effects_vip_resolve_media($row['vehicle_effect'] ?? null, $level, 'vehicle_effect');
        }
        $vipEquip = [];
        if (is_file(__DIR__ . '/vip_equipment_helper.php')) {
            require_once __DIR__ . '/vip_equipment_helper.php';
            if (function_exists('vip_equipment_get')) {
                $vipEquip = vip_equipment_get($conn, $userId);
            }
        }
        $slotOn = static function (string $slot) use ($vipEquip): bool {
            return !empty($vipEquip[$slot]);
        };
        $show = static function (bool $allowed) use ($active): bool {
            return $active && $allowed;
        };
        $frameAllowed = $show($slotOn('vip_frame'));
        $entryAllowed = $show($slotOn('vip_entry') && $slotOn('vip_ride'));
        $badgeAllowed = $show($slotOn('vip_badge'));
        $micAllowed = $show($slotOn('vip_mic'));
        $bubbleAllowed = $show($slotOn('vip_bubble'));
        $cardAllowed = $show($slotOn('vip_card') && $slotOn('vip_profile_header'));

        return [
            'has_active_vip' => $active,
            'vip_level' => $active ? $level : 0,
            'expires_at' => $expiresAt,
            'equipped' => $vipEquip,
            'vip_equipped' => $vipEquip,
            'profile_frame_url' => $frameAllowed ? $url($row['profile_frame'] ?? null, 'profile_frame') : null,
            'frames_url' => $frameAllowed ? $url($row['frames'] ?? null, 'frames') : null,
            'mic_outer_frame_url' => $micAllowed ? $url($row['mic_outer_frame'] ?? null, 'mic_outer_frame') : null,
            'vip_badge_url' => $badgeAllowed ? $url($row['vip_badge'] ?? null, 'vip_badge') : null,
            'chat_bubble_url' => $bubbleAllowed ? $url($row['chat_bubble'] ?? null, 'chat_bubble') : null,
            'profile_card_style_url' => $cardAllowed ? $url($row['profile_card_style'] ?? null, 'profile_card_style') : null,
            'profile_header_url' => $cardAllowed ? $url($row['profile_header'] ?? null, 'profile_header') : null,
            'entry_effect_url' => $entryAllowed ? room_effects_public_url($entryPath) : null,
        ];
    }
}

if (!function_exists('room_effects_build_user_join_data')) {
    function room_effects_build_user_join_data(
        mysqli $conn,
        int $roomId,
        int $userId,
        array $userInfo
    ): array {
        $settings = room_effects_get_settings($conn, $roomId);
        $data = array_merge([
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'] ?? 'Guest',
            'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'Guest'),
            'profile_url' => $userInfo['profile_url'] ?? null,
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => ($userInfo['username'] ?? 'Guest') . ' joined the room',
        ], $settings);

        if ($settings['room_entry_special_effects_enabled']) {
            $entry = room_effects_get_user_entry_effect($conn, $userId);
            if ($entry) {
                $data['entry_effect'] = $entry;
            }
        } else {
            $data['entry_effect'] = null;
        }

        // Seat/profile VIP frame for remotes (independent of entry FX toggle).
        $vipCosmetics = room_effects_get_user_vip_cosmetics($conn, $userId);
        if ($vipCosmetics) {
            $data['vip'] = $vipCosmetics;
            $data['vip_level'] = (int) ($vipCosmetics['vip_level'] ?? 0);
        }

        require_once __DIR__ . '/svip_equipment_helper.php';
        $svip = svip_equipment_payload($conn, $userId);
        $data['svip'] = $svip;
        $data['svip_level'] = $svip['svip_level'];
        if ($settings['room_entry_special_effects_enabled'] && !empty($svip['assets']['svip_entry'])) {
            if (empty($data['entry_effect']) || ($data['entry_effect']['source'] ?? '') !== 'mall') {
                $data['entry_effect'] = [
                    'source' => 'svip',
                    'svip_level' => $svip['svip_level'],
                    'animation_url' => $svip['assets']['svip_entry'],
                    'entry_effect_url' => $svip['assets']['svip_entry'],
                ];
            }
        }

        if (is_file(__DIR__ . '/backpack_equip_broadcast_helper.php')) {
            require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
            if (function_exists('backpack_build_live_look')) {
                $data['cosmetics'] = backpack_build_live_look($conn, $userId);
            }
        }

        return $data;
    }
}

if (!function_exists('room_effects_attach_entry_to_join_payload')) {
    /**
     * Attach entry_effect (+ flags) onto HTTP join_room payload and optionally WS-push.
     *
     * @param array<string,mixed> $joinData
     * @return array<string,mixed>
     */
    function room_effects_attach_entry_to_join_payload(
        array $joinData,
        mysqli $conn,
        int $roomId,
        int $userId,
        bool $broadcast = false
    ): array {
        if ($roomId <= 0 || $userId <= 0 || !room_effects_is_sukoon()) {
            return $joinData;
        }
        $userInfo = room_effects_fetch_user_info($conn, $userId);
        $fx = room_effects_build_user_join_data($conn, $roomId, $userId, $userInfo);
        if (array_key_exists('entry_effect', $fx)) {
            $joinData['entry_effect'] = $fx['entry_effect'];
        }
        if (!empty($fx['vip']) && is_array($fx['vip'])) {
            $joinData['vip'] = $fx['vip'];
        }
        if (array_key_exists('vip_level', $fx)) {
            $joinData['vip_level'] = (int) $fx['vip_level'];
        }
        if (!empty($fx['svip'])) {
            $joinData['svip'] = $fx['svip'];
            $joinData['svip_level'] = (int) ($fx['svip_level'] ?? 0);
        }
        foreach (room_effects_flag_names() as $flag) {
            if (array_key_exists($flag, $fx)) {
                $joinData[$flag] = $fx[$flag];
            }
        }
        $joinData['user_name'] = $userInfo['name'];
        $joinData['username'] = $userInfo['username'];
        $joinData['profile_url'] = $userInfo['profile_url'];

        if ($broadcast) {
            room_effects_broadcast_user_entry($conn, $roomId, $userId, $userInfo);
        }

        return $joinData;
    }
}

if (!function_exists('room_effects_broadcast')) {
    function room_effects_broadcast(string $event, array $data, int $roomId): void
    {
        if ($roomId <= 0 || !room_effects_is_sukoon()) {
            return;
        }
        if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
            return;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        if (function_exists('ws_push_seats')) {
            ws_push_seats($event, $data, $roomId);
        }
    }
}

if (!function_exists('room_effects_broadcast_settings_updated')) {
    function room_effects_broadcast_settings_updated(
        mysqli $conn,
        int $roomId,
        int $updatedBy,
        array $settings
    ): void {
        $payload = array_merge([
            'room_id' => $roomId,
            'updated_by' => $updatedBy,
            'timestamp' => date('Y-m-d H:i:s'),
        ], $settings);
        room_effects_broadcast('room:effects_updated', $payload, $roomId);
        // Clients listening on /ws/gifts update global-gift playback live too.
        if (function_exists('ws_push_gifts')) {
            ws_push_gifts('room:effects_updated', $payload, $roomId);
        }
    }
}

if (!function_exists('room_effects_entry_effect_payload')) {
    /**
     * Build room:entry_effect payload (flat fields + nested entry_effect).
     *
     * @return array<string,mixed>|null
     */
    function room_effects_entry_effect_payload(
        mysqli $conn,
        int $roomId,
        int $userId,
        array $userInfo
    ): ?array {
        if (!room_effects_is_sukoon() || $roomId <= 0 || $userId <= 0) {
            return null;
        }

        $settings = room_effects_get_settings($conn, $roomId);
        if (!$settings['room_entry_special_effects_enabled']) {
            return null;
        }

        $entry = room_effects_get_user_entry_effect($conn, $userId);
        if (!$entry) {
            return null;
        }

        return [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'] ?? 'Guest',
            'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'Guest'),
            'profile_url' => $userInfo['profile_url'] ?? null,
            'room_entry_special_effects_enabled' => true,
            'entry_effect' => $entry,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('room_effects_broadcast_user_entry')) {
    function room_effects_broadcast_user_entry(
        mysqli $conn,
        int $roomId,
        int $userId,
        array $userInfo
    ): void {
        $payload = room_effects_entry_effect_payload($conn, $roomId, $userId, $userInfo);
        if ($payload === null) {
            return;
        }
        room_effects_broadcast('room:entry_effect', $payload, $roomId);
    }
}

if (!function_exists('room_effects_update_settings')) {
    /**
     * @param array{gift_special_effects_enabled?:bool|null,room_entry_special_effects_enabled?:bool|null,game_win_banner_enabled?:bool|null} $changes
     * @return array{ok:bool,message?:string,settings?:array}
     */
    function room_effects_update_settings(
        mysqli $conn,
        int $roomId,
        int $userId,
        array $changes
    ): array {
        if (!room_effects_is_sukoon()) {
            return ['ok' => false, 'message' => 'Room effects are only available on Sukoon'];
        }
        if ($roomId <= 0 || $userId <= 0) {
            return ['ok' => false, 'message' => 'Valid room_id and user_id are required'];
        }
        require_once __DIR__ . '/room_moderation_helpers.php';
        if (!isRoomCreatorOrAdmin($conn, $roomId, $userId)) {
            return ['ok' => false, 'message' => 'Only room owner or room admin can update effects settings'];
        }

        room_effects_ensure_schema($conn);
        $current = room_effects_get_settings($conn, $roomId);

        $settings = [];
        $setParts = [];
        $types = '';
        $values = [];
        foreach (room_effects_flag_names() as $flag) {
            $val = array_key_exists($flag, $changes)
                ? (bool) $changes[$flag]
                : (bool) ($current[$flag] ?? true);
            $settings[$flag] = $val;
            $setParts[] = $flag . ' = ?';
            $types .= 'i';
            $values[] = $val ? 1 : 0;
        }
        $types .= 'i';
        $values[] = $roomId;
        $stmt = $conn->prepare(
            'UPDATE rooms SET ' . implode(', ', $setParts) . ', updated_at = NOW() WHERE id = ?'
        );
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Failed to update room effects'];
        }
        $stmt->bind_param($types, ...$values);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return ['ok' => false, 'message' => 'Failed to update room effects'];
        }

        room_effects_broadcast_settings_updated($conn, $roomId, $userId, $settings);

        return ['ok' => true, 'settings' => $settings];
    }
}

if (!function_exists('room_effects_equip_ride')) {
    /**
     * Persist active mall ride for room entry FX.
     * backpack_id > 0 equips that ride (clears other rides first).
     * backpack_id = 0 unequips all rides for the user.
     *
     * @return array{ok:bool,message?:string,backpack_id?:int,equipped?:bool}
     */
    function room_effects_equip_ride(mysqli $conn, int $userId, int $backpackId): array
    {
        if (!room_effects_is_sukoon()) {
            return ['ok' => false, 'message' => 'Ride equip is only available on Sukoon'];
        }
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'Valid user_id is required'];
        }

        room_effects_ensure_schema($conn);
        require_once __DIR__ . '/cosmetic_expiry_helper.php';

        $clearRides = static function (mysqli $conn, int $userId): bool {
            // Clear any equipped mall ride rows (category on backpack or mall_items).
            $sql = "
                UPDATE backpack b
                LEFT JOIN mall_items m ON m.id = b.item_id
                SET b.is_equipped = 0
                WHERE b.user_id = ?
                  AND (
                        b.item_category IN ('ride', 'car', 'vehicle')
                     OR m.category IN ('ride', 'car', 'vehicle')
                  )
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Fallback if JOIN update unsupported
                $fallback = $conn->prepare("UPDATE backpack SET is_equipped = 0 WHERE user_id = ? AND item_category = 'ride'");
                if (!$fallback) {
                    return false;
                }
                $fallback->bind_param('i', $userId);
                $ok = $fallback->execute();
                $fallback->close();
                return $ok;
            }
            $stmt->bind_param('i', $userId);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        };

        // Unequip all rides
        if ($backpackId <= 0) {
            if (!$clearRides($conn, $userId)) {
                return ['ok' => false, 'message' => 'Failed to unequip ride'];
            }
            return ['ok' => true, 'backpack_id' => 0, 'equipped' => false];
        }

        $stmt = $conn->prepare("
            SELECT b.id, b.item_category, m.category AS mall_category
            FROM backpack b
            INNER JOIN mall_items m ON m.id = b.item_id
            WHERE b.id = ? AND b.user_id = ? AND " . cosmetic_expiry_still_valid_sql('b.expires_at') . "
            LIMIT 1
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('ii', $backpackId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $isRide = $row
            && (
                in_array($row['item_category'] ?? '', ['ride', 'car', 'vehicle'], true)
                || in_array($row['mall_category'] ?? '', ['ride', 'car', 'vehicle'], true)
            );
        if (!$isRide) {
            return ['ok' => false, 'message' => 'Ride item not found in backpack'];
        }

        if (!$clearRides($conn, $userId)) {
            return ['ok' => false, 'message' => 'Failed to equip ride'];
        }

        $upd = $conn->prepare("
            UPDATE backpack
            SET is_equipped = 1, item_category = 'ride'
            WHERE id = ? AND user_id = ?
        ");
        if (!$upd) {
            return ['ok' => false, 'message' => 'Failed to equip ride'];
        }
        $upd->bind_param('ii', $backpackId, $userId);
        $upd->execute();
        $upd->close();

        return ['ok' => true, 'backpack_id' => $backpackId, 'equipped' => true];
    }
}

if (!function_exists('room_effects_apply_gift_broadcast')) {
    function room_effects_apply_gift_broadcast(mysqli $conn, int $roomId, array $data): array
    {
        if (!room_effects_is_sukoon() || $roomId <= 0) {
            $data['gift_special_effects_enabled'] = true;
            $data['show_gift_effects'] = true;
        } else {
            $settings = room_effects_get_settings($conn, $roomId);
            $enabled = $settings['gift_special_effects_enabled'];
            $data['gift_special_effects_enabled'] = $enabled;
            $data['show_gift_effects'] = $enabled;

            if (!$enabled) {
                foreach ([
                    'gift_animation',
                    'animation_file',
                    'gift_file',
                    'gift_file_url',
                    'gift_video',
                    'gift_video_url',
                    'gift_image',
                    'gift_svg',
                    'gift_svg_url',
                ] as $field) {
                    unset($data[$field]);
                }
            }
        }

        // Cosmetics belong to the sender and must never block the gift broadcast.
        $senderId = (int) ($data['sender_id'] ?? 0);
        if ($senderId > 0 && is_file(__DIR__ . '/backpack_equip_broadcast_helper.php')) {
            try {
                require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
                if (function_exists('backpack_build_live_look')) {
                    $data['cosmetics'] = backpack_build_live_look($conn, $senderId);
                }
            } catch (Throwable $e) {
                error_log('Gift broadcast cosmetics failed for sender ' . $senderId . ': ' . $e->getMessage());
            }
        }

        return $data;
    }
}
