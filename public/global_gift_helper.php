<?php
/**
 * Country-wide global gifts: catalog-driven stamping, same-country room targeting,
 * and playback-only payloads (no wallet / seat / PK / chat effects in other rooms).
 */
require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/gift_broadcast_helper.php';

if (!function_exists('global_gift_enrich')) {
    /** Stamp committed sends from the catalog, never from the client's global flag. */
    function global_gift_enrich(mysqli $db, array $data): array
    {
        $giftId = (int) ($data['gift_id'] ?? 0);
        $gift = null;
        if ($giftId > 0) {
            $stmt = $db->prepare('SELECT gift_name, gift_price, is_global, gift_image, gift_svg, gift_video, gift_file FROM gifts WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $giftId);
                $stmt->execute();
                $gift = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
        }
        $data['is_global'] = (int) ($gift['is_global'] ?? 0);
        if (!$data['is_global']) {
            return $data;
        }

        $roomId = (int) ($data['origin_room_id'] ?? $data['room_id'] ?? 0);
        $senderId = (int) ($data['sender_id'] ?? 0);
        // Same source as room join country rules: host country, else creator country.
        $country = room_normalize_country(room_lookup_room_country_info($db, $roomId)['country'] ?? '') ?: '';
        if ($country === '' && $senderId > 0) {
            $country = room_normalize_country(room_lookup_user_country($db, $senderId) ?? '') ?: '';
        }
        $data['room_id'] = $roomId;
        $data['origin_room_id'] = $roomId;
        $data['country'] = $country;
        $data['country_code'] = room_country_match_key($country);
        $data['gift_send_id'] = (string) ($data['gift_send_id'] ?? $data['transaction_id']
            ?? (!empty($data['spin_id']) ? 'spin_' . $data['spin_id'] : 'global_' . bin2hex(random_bytes(16))));
        $data['gift_name'] = (string) $gift['gift_name'];
        $data['gift_price'] = $data['gift_price'] ?? (float) $gift['gift_price'];
        $animation = $gift['gift_svg'] ?: ($gift['gift_file'] ?: $gift['gift_video']);
        foreach (['gift_image' => $gift['gift_image'], 'gift_svg' => $animation,
                  'gift_animation' => $animation, 'gift_file' => $gift['gift_file'] ?: $animation] as $field => $path) {
            $data[$field] = gift_broadcast_absolutize_url((string) $path);
        }
        foreach (['sender', 'receiver'] as $role) {
            $data[$role . '_name'] = $data[$role . '_name'] ?? $data[$role]['name'] ?? $data[$role]['username'] ?? '';
            $data[$role . '_avatar'] = gift_broadcast_absolutize_url((string) ($data[$role . '_avatar'] ?? $data[$role]['profile_url'] ?? ''));
        }
        return $data;
    }
}

if (!function_exists('global_gift_target_rooms')) {
    /** Only occupied destination rooms are candidates. Missing country fails closed. */
    function global_gift_target_rooms(mysqli $db, array $data, array $roomIds): array
    {
        $origin = (int) ($data['origin_room_id'] ?? $data['room_id'] ?? 0);
        $country = (string) ($data['country_code'] ?? '');
        if (empty($data['is_global']) || $origin <= 0 || $country === '' || $country === 'GLOBAL') {
            return [];
        }
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds), static fn($id) => $id > 0 && $id !== $origin)));
        if ($roomIds === []) {
            return [];
        }
        $res = $db->query('SELECT r.id, r.global_gifts_enabled,
                COALESCE(NULLIF(TRIM(hu.country), \'\'), NULLIF(TRIM(cu.country), \'\'), \'\') AS country
            FROM rooms r
            LEFT JOIN users hu ON hu.id = NULLIF(r.host_user_id, 0)
            LEFT JOIN users cu ON cu.id = r.creator_id
            WHERE r.id IN (' . implode(',', $roomIds) . ')');
        $targets = [];
        while ($res && ($room = $res->fetch_assoc())) {
            if ((int) $room['global_gifts_enabled'] === 1 && room_same_country($country, $room['country'])) {
                $targets[] = (int) $room['id'];
            }
        }
        sort($targets);
        return $targets;
    }
}

if (!function_exists('global_gift_playback_payload')) {
    /** Playback carries no seat, wallet, PK, or chat updates from the origin room. */
    function global_gift_playback_payload(array $data): array
    {
        $fields = ['is_global', 'gift_id', 'gift_name', 'gift_price', 'quantity', 'coin_type',
            'gift_image', 'gift_svg', 'gift_animation', 'gift_file', 'sender_id', 'sender_name',
            'sender_avatar', 'receiver_id', 'receiver_name', 'receiver_avatar', 'room_id',
            'origin_room_id', 'country', 'country_code', 'gift_send_id', 'transaction_id'];
        return array_intersect_key($data, array_flip($fields)) + ['playback_only' => true];
    }
}

if (!function_exists('global_gift_frame')) {
    /** Flat + nested envelope (same shape as gift:sent) for Flutter. */
    function global_gift_frame(array $playback): array
    {
        return array_merge($playback, ['event' => 'gift:global', 'data' => $playback]);
    }
}
