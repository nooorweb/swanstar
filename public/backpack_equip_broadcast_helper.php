<?php
/**
 * Unified backpack & cosmetic equip real-time broadcaster.
 *
 * Broadcasts `backpack:equipped` with `live_look: true` to the user's active room
 * whenever an equip switch is saved via HTTP, so any viewer whose client missed
 * the direct WebSocket relay updates immediately without refresh.
 */

require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/svip_equipment_helper.php';
require_once __DIR__ . '/vip_equipment_helper.php';
if (is_file(__DIR__ . '/room_effects_helpers.php')) {
    require_once __DIR__ . '/room_effects_helpers.php';
}
if (is_file(__DIR__ . '/shaheen_public_url.php')) {
    require_once __DIR__ . '/shaheen_public_url.php';
}

if (!function_exists('backpack_build_live_look')) {
    /**
     * Compute current equipped state for frame, entry/ride, bubble, and ring.
     * Respects explicit OFF flags: do not fill back in from VIP level if disabled.
     *
     * @return array{
     *   has_frame: bool,
     *   frame: ?string,
     *   has_entry: bool,
     *   entry_svga: ?string,
     *   has_bubble: bool,
     *   bubble_image: ?string,
     *   has_ring: bool,
     *   ring_svga: ?string
     * }
     */
    function backpack_build_live_look(mysqli $conn, int $userId): array
    {
        $look = [
            'has_frame'    => false,
            'frame'        => null,
            'has_entry'    => false,
            'entry_svga'   => null,
            'has_bubble'   => false,
            'bubble_image' => null,
            'has_ring'     => false,
            'ring_svga'    => null,
            'mic_frame' => null,
            'badge' => null,
            'profile_card' => null,
            'profile_header' => null,
        ];

        if ($userId <= 0) {
            return $look;
        }
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        cosmetic_expiry_apply_user($conn, $userId);

        $urlFn = static function (?string $path): ?string {
            if ($path === null || trim($path) === '') {
                return null;
            }
            if (function_exists('shaheen_public_url')) {
                return shaheen_public_url($path);
            }
            if (preg_match('#^https?://#i', $path)) {
                return $path;
            }
            $base = 'https://swanstarvoice.online/';
            return $base . ltrim(str_replace('\\', '/', $path), '/');
        };

        // 1. Mall equipped items
        $stmt = $conn->prepare("
            SELECT b.id, b.item_category, b.is_equipped, m.category AS mall_category, m.image_url, m.svga_url
            FROM backpack b
            INNER JOIN mall_items m ON m.id = b.item_id
            WHERE b.user_id = ? AND b.is_equipped = 1 AND " . cosmetic_expiry_still_valid_sql('b.expires_at') . "
        ");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $cat = strtolower(trim((string) ($row['item_category'] ?: $row['mall_category'])));
                    if ($cat === 'room_headwear') {
                        continue;
                    }
                    $media = $urlFn($row['svga_url'] ?: $row['image_url']);
                    if (in_array($cat, ['headwear', 'frame'], true) && !$look['has_frame'] && $media) {
                        $look['has_frame'] = true;
                        $look['frame'] = $media;
                    } elseif (in_array($cat, ['ride', 'car', 'vehicle'], true) && !$look['has_entry'] && $media) {
                        $look['has_entry'] = true;
                        $look['entry_svga'] = $media;
                    } elseif (in_array($cat, ['bubble', 'chat_bubble'], true) && !$look['has_bubble'] && $media) {
                        $look['has_bubble'] = true;
                        $look['bubble_image'] = $media;
                    } elseif (in_array($cat, ['mic', 'mic_frame', 'mic_outer_frame'], true)) {
                        $look['mic_frame'] = $media;
                    } elseif (in_array($cat, ['badge', 'medal', 'profile_card', 'profile_header', 'ring'], true)) {
                        if ($cat === 'ring') {
                            $look['has_ring'] = (bool)$media;
                            $look['ring_svga'] = $media;
                        } else {
                            $look[$cat === 'medal' ? 'badge' : $cat] = $media;
                        }
                    }
                }
            }
            $stmt->close();
        }

        // 2. SVIP equipment
        $svip = svip_equipment_payload($conn, $userId);
        $svipEquipped = $svip['equipped'] ?? [];
        $svipAssets = $svip['assets'] ?? [];

        if (!empty($svip['has_active_svip'])) {
            if (!$look['has_frame'] && !empty($svipEquipped['svip_frame']) && !empty($svipAssets['svip_frame'])) {
                $look['has_frame'] = true;
                $look['frame'] = $urlFn($svipAssets['svip_frame']);
            }
            if (!$look['has_entry'] && !empty($svipEquipped['svip_entry']) && !empty($svipAssets['svip_entry'])) {
                $look['has_entry'] = true;
                $look['entry_svga'] = $urlFn($svipAssets['svip_entry']);
            }
            if (!$look['has_bubble'] && !empty($svipEquipped['svip_bubble']) && !empty($svipAssets['svip_bubble'])) {
                $look['has_bubble'] = true;
                $look['bubble_image'] = $urlFn($svipAssets['svip_bubble']);
            }
            if (!empty($svipEquipped['svip_ring']) && !empty($svipAssets['svip_ring'])) {
                $look['has_ring'] = true;
                $look['ring_svga'] = $urlFn($svipAssets['svip_ring']);
            }
        }

        foreach (['svip_mic' => 'mic_frame', 'svip_badge' => 'badge', 'svip_profile_header' => 'profile_header'] as $slot => $key) {
            $look[$key] = $look[$key] ?? ($svipAssets[$slot] ?? null);
        }

        // 3. VIP equipment (only if not already satisfied and VIP flag is not explicitly false)
        $vipEquipped = vip_equipment_get($conn, $userId);
        if (function_exists('room_effects_get_user_vip_cosmetics')) {
            $vipCosmetics = room_effects_get_user_vip_cosmetics($conn, $userId);
            if ($vipCosmetics && !empty($vipCosmetics['has_active_vip'])) {
                foreach (['mic_outer_frame_url' => 'mic_frame', 'vip_badge_url' => 'badge', 'profile_card_style_url' => 'profile_card', 'profile_header_url' => 'profile_header'] as $field => $key) {
                    $look[$key] = $look[$key] ?? ($vipCosmetics[$field] ?? null);
                }
                if (!$look['has_bubble'] && !empty($vipCosmetics['chat_bubble_url'])) {
                    $look['has_bubble'] = true;
                    $look['bubble_image'] = $vipCosmetics['chat_bubble_url'];
                }
                if (!$look['has_frame'] && !empty($vipEquipped['vip_frame'])) {
                    $frameUrl = $vipCosmetics['profile_frame_url'] ?? ($vipCosmetics['frames_url'] ?? null);
                    if ($frameUrl) {
                        $look['has_frame'] = true;
                        $look['frame'] = $urlFn($frameUrl);
                    }
                }
                if (!$look['has_entry'] && !empty($vipEquipped['vip_entry']) && !empty($vipEquipped['vip_ride'])) {
                    $entryUrl = $vipCosmetics['entry_effect_url'] ?? null;
                    if ($entryUrl) {
                        $look['has_entry'] = true;
                        $look['entry_svga'] = $urlFn($entryUrl);
                    }
                }
            }
        }

        return $look;
    }
}

if (!function_exists('backpack_equip_broadcast_after_save')) {
    /**
     * Broadcast `backpack:equipped` (and optionally `room:entry_effect`)
     * to all active rooms of this user after saving equip status.
     *
     * @param mysqli $conn
     * @param int $userId
     * @param array<string, mixed> $params
     */
    function backpack_equip_broadcast_after_save(mysqli $conn, int $userId, array $params = []): void
    {
        if ($userId <= 0) {
            return;
        }

        $slot = (string) ($params['slot'] ?? 'frame');
        $equipped = !empty($params['equipped']);
        $itemId = (int) ($params['item_id'] ?? 0);
        $backpackId = (int) ($params['backpack_id'] ?? 0);
        $itemCategory = (string) ($params['item_category'] ?? '');
        $playMallRide = !empty($params['play_mall_ride']) || ($equipped && in_array(strtolower($slot), ['ride', 'vip_ride', 'svip_entry'], true));

        // Compute current live look
        $look = backpack_build_live_look($conn, $userId);

        // Apply explicit cosmetic override if client provided explicit false
        if (array_key_exists('has_frame', $params)) {
            $look['has_frame'] = (bool) $params['has_frame'];
            if (!$look['has_frame']) {
                $look['frame'] = null;
            }
        } elseif (in_array(strtolower($slot), ['frame', 'headwear', 'vip_frame', 'svip_frame'], true) && !$equipped) {
            $look['has_frame'] = false;
            $look['frame'] = null;
        }

        if (array_key_exists('has_entry', $params)) {
            $look['has_entry'] = (bool) $params['has_entry'];
            if (!$look['has_entry']) {
                $look['entry_svga'] = null;
            }
        } elseif (in_array(strtolower($slot), ['ride', 'vip_entry', 'vip_ride', 'svip_entry'], true) && !$equipped) {
            $look['has_entry'] = false;
            $look['entry_svga'] = null;
        }

        if (array_key_exists('has_bubble', $params)) {
            $look['has_bubble'] = (bool) $params['has_bubble'];
            if (!$look['has_bubble']) {
                $look['bubble_image'] = null;
            }
        } elseif (in_array(strtolower($slot), ['bubble', 'vip_bubble', 'svip_bubble'], true) && !$equipped) {
            $look['has_bubble'] = false;
            $look['bubble_image'] = null;
        }

        if (array_key_exists('has_ring', $params)) {
            $look['has_ring'] = (bool) $params['has_ring'];
            if (!$look['has_ring']) {
                $look['ring_svga'] = null;
            }
        } elseif (in_array(strtolower($slot), ['ring', 'svip_ring'], true) && !$equipped) {
            $look['has_ring'] = false;
            $look['ring_svga'] = null;
        }

        $itemData = is_array($params['item'] ?? null) ? $params['item'] : [
            'backpack_id'   => $backpackId,
            'item_id'       => $itemId,
            'item_category' => $itemCategory ?: $slot,
            'item_name'     => (string) ($params['item_name'] ?? ''),
            'image_url'     => (string) ($params['image_url'] ?? ''),
            'svga_url'      => (string) ($params['svga_url'] ?? ''),
        ];

        // Locate active rooms
        $targetRooms = [];
        $explicitRoom = (int) ($params['room_id'] ?? 0);
        if ($explicitRoom > 0) {
            $targetRooms[$explicitRoom] = $explicitRoom;
        }
        foreach (svip_equipment_user_room_ids($conn, $userId) as $rId) {
            $targetRooms[$rId] = $rId;
        }

        $basePayload = [
            'user_id'       => $userId,
            'slot'          => $slot,
            'equipped'      => $equipped,
            'item_id'       => $itemId,
            'item_category' => $itemCategory ?: $slot,
            'live_look'     => is_array($params['live_look'] ?? null) ? $params['live_look'] : true,
            'has_frame'     => $look['has_frame'],
            'frame'         => $look['frame'],
            'has_entry'     => $look['has_entry'],
            'entry_svga'    => $look['entry_svga'],
            'has_bubble'    => $look['has_bubble'],
            'bubble_image'  => $look['bubble_image'],
            'has_ring'      => $look['has_ring'],
            'ring_svga'     => $look['ring_svga'],
            'play_mall_ride'=> $playMallRide,
            'item'          => $itemData,
            'mic_frame' => $look['mic_frame'],
            'badge' => $look['badge'],
            'profile_card' => $look['profile_card'],
            'profile_header' => $look['profile_header'],
        ];

        // Push to rooms WebSocket (for profile viewers & home listeners)
        ws_push_rooms('backpack:equipped', $basePayload);

        // Fan out to each active room on seats WebSocket
        foreach ($targetRooms as $roomId) {
            $roomPayload = $basePayload;
            $roomPayload['room_id'] = $roomId;
            ws_push_seats('backpack:equipped', $roomPayload, $roomId);

            if ($playMallRide && function_exists('room_effects_get_user_entry_effect')) {
                $entry = room_effects_get_user_entry_effect($conn, $userId);
                if ($entry) {
                    $entryPayload = [
                        'room_id'                            => $roomId,
                        'user_id'                            => $userId,
                        'room_entry_special_effects_enabled' => true,
                        'entry_effect'                       => $entry,
                        'timestamp'                          => date('Y-m-d H:i:s'),
                    ];
                    ws_push_seats('room:entry_effect', $entryPayload, $roomId);
                }
            }
        }
    }
}
