<?php
/**
 * Enrich gift:sent payloads with sender/receiver names and avatars.
 * Flutter reads nested data (falls back to "User" + app logo when missing).
 */

if (!function_exists('gift_broadcast_absolutize_url')) {
    function gift_broadcast_absolutize_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (is_file(__DIR__ . '/shaheen_public_url.php')) {
            require_once __DIR__ . '/shaheen_public_url.php';
            if (function_exists('shaheen_public_url')) {
                $abs = shaheen_public_url($path);
                return $abs !== null ? (string) $abs : $path;
            }
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
            require_once __DIR__ . '/mobile_api_compat_helper.php';
            if (function_exists('mobile_absolutize_url')) {
                return (string) mobile_absolutize_url($path);
            }
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') {
            $host = 'swanstarvoice.online';
        }
        return 'https://' . $host . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }
}

if (!function_exists('gift_broadcast_animation_fields')) {
    /** Media comes from the server gift row, never from the sending client. */
    function gift_broadcast_animation_fields(array $gift): array
    {
        $fields = [
            'gift_id' => (int) ($gift['id'] ?? 0),
            'gift_name' => (string) ($gift['gift_name'] ?? ''),
            'gift_image' => gift_broadcast_absolutize_url($gift['gift_image'] ?? ''),
            'file_type' => (string) ($gift['file_type'] ?? ''),
        ];
        foreach (['gift_svg', 'gift_file', 'gift_video'] as $key) {
            $fields[$key] = gift_broadcast_absolutize_url($gift[$key] ?? '');
            $fields[$key . '_url'] = $fields[$key];
        }
        $animation = '';
        foreach (['gift_svg', 'gift_file', 'gift_video', 'gift_animation', 'animation_file'] as $key) {
            $animation = gift_broadcast_absolutize_url($gift[$key] ?? '');
            if ($animation !== '') {
                break;
            }
        }
        $fields['gift_animation'] = $animation;
        $fields['animation_file'] = $animation;
        return $fields;
    }
}

if (!function_exists('gift_broadcast_enrich_animation')) {
    function gift_broadcast_enrich_animation(mysqli $conn, array $data): array
    {
        $giftId = (int) ($data['gift_id'] ?? 0);
        if ($giftId <= 0) {
            return $data;
        }
        $stmt = $conn->prepare('SELECT * FROM gifts WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $data;
        }
        $stmt->bind_param('i', $giftId);
        $stmt->execute();
        $gift = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $gift ? array_replace($data, gift_broadcast_animation_fields($gift)) : $data;
    }
}

if (!function_exists('gift_broadcast_display_name')) {
    function gift_broadcast_display_name(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        $username = trim((string) ($row['username'] ?? ''));
        if ($username !== '') {
            return $username;
        }
        $uid = trim((string) ($row['unique_user_id'] ?? ''));
        if ($uid !== '') {
            return $uid;
        }
        $id = (int) ($row['id'] ?? 0);
        return $id > 0 ? (string) $id : '';
    }
}

if (!function_exists('gift_broadcast_fetch_users')) {
    /**
     * @return array<int, array{id:int,name:string,avatar:string}>
     */
    function gift_broadcast_fetch_users(mysqli $conn, int $senderId, int $receiverId): array
    {
        $out = [];
        $ids = array_values(array_unique(array_filter([$senderId, $receiverId], static function ($id) {
            return (int) $id > 0;
        })));
        if ($ids === []) {
            return $out;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = $conn->prepare("
            SELECT id, unique_user_id, username, name, profile_url
            FROM users
            WHERE id IN ({$placeholders})
        ");
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $avatar = gift_broadcast_absolutize_url($row['profile_url'] ?? '');
            $out[$id] = [
                'id' => $id,
                'name' => gift_broadcast_display_name($row),
                'avatar' => $avatar,
            ];
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('gift_broadcast_enrich_payload')) {
    /**
     * Put sender/receiver profile fields inside the nested gift event data.
     */
    function gift_broadcast_enrich_payload(mysqli $conn, array $data, int $senderId = 0, int $receiverId = 0): array
    {
        $data = gift_broadcast_enrich_animation($conn, $data);
        $senderId = $senderId > 0 ? $senderId : (int) ($data['sender_id'] ?? 0);
        $receiverId = $receiverId > 0 ? $receiverId : (int) ($data['receiver_id'] ?? 0);
        $users = gift_broadcast_fetch_users($conn, $senderId, $receiverId);

        $sender = $users[$senderId] ?? ['id' => $senderId, 'name' => '', 'avatar' => ''];
        $receiver = $users[$receiverId] ?? ['id' => $receiverId, 'name' => '', 'avatar' => ''];
        if (empty($sender['name'])) {
            $sender['name'] = trim((string) ($data['sender_name'] ?? $data['sender_username'] ?? $data['user_name'] ?? $data['name'] ?? 'User'));
        }
        if (empty($sender['avatar'])) {
            $sender['avatar'] = gift_broadcast_absolutize_url((string) ($data['sender_avatar'] ?? $data['sender_profile_url'] ?? $data['profile_url'] ?? ''));
        }
        if (empty($receiver['name'])) {
            $receiver['name'] = trim((string) ($data['receiver_name'] ?? $data['receiver_username'] ?? $data['to_user_name'] ?? 'User'));
        }
        if (empty($receiver['avatar'])) {
            $receiver['avatar'] = gift_broadcast_absolutize_url((string) ($data['receiver_avatar'] ?? $data['receiver_profile_url'] ?? ''));
        }

        $giftImage = gift_broadcast_absolutize_url(
            (string) ($data['gift_image'] ?? $data['gift_file'] ?? $data['image'] ?? '')
        );
        $quantity = (int) ($data['quantity'] ?? 1);
        if ($quantity < 1) {
            $quantity = 1;
        }

        // Shared gift animation URL (not generated per sender). Alias gift_svg for Flutter.
        $giftSvgRaw = (string) (
            $data['gift_svg']
            ?? $data['gift_animation']
            ?? $data['animation_file']
            ?? $data['gift_file']
            ?? $data['gift_video']
            ?? ''
        );
        $giftSvg = gift_broadcast_absolutize_url($giftSvgRaw);

        $data['room_id'] = (int) ($data['room_id'] ?? 0);
        $data['gift_id'] = (int) ($data['gift_id'] ?? 0);
        $data['gift_name'] = (string) ($data['gift_name'] ?? $data['name'] ?? 'Lucky Gift');
        $data['gift_image'] = $giftImage;
        $data['quantity'] = $quantity;
        if ($giftSvg !== '') {
            $data['gift_svg'] = $giftSvg;
            $data['gift_animation'] = $giftSvg;
            $data['animation_file'] = $giftSvg;
        }

        // Sender / receiver must stay distinct — never copy sender onto receiver fields.
        $data['sender_id'] = $senderId;
        $data['sender_name'] = $sender['name'];
        $data['sender_avatar'] = $sender['avatar'];
        $data['sender_profile_url'] = $sender['avatar'];

        $data['receiver_id'] = $receiverId;
        $data['receiver_name'] = $receiver['name'];
        $data['receiver_avatar'] = $receiver['avatar'];
        $data['receiver_profile_url'] = $receiver['avatar'];
        $data['receiver_user_id'] = $receiverId;
        $data['to_user_id'] = $receiverId;
        $category = strtolower(trim((string) ($data['category'] ?? $data['gift_category'] ?? '')));
        $isLucky = ($category === 'lucky') || !empty($data['is_lucky']);

        if (!$isLucky) {
            $unitPrice = (float) ($data['unit_price'] ?? $data['gift_price'] ?? 0);
            $giftValue = (float) ($data['gift_value'] ?? $data['total_price'] ?? 0);
            if ($giftValue <= 0 && $unitPrice > 0) {
                $giftValue = $unitPrice * $quantity;
            }
            if ($giftValue > 0) {
                $data['gift_value'] = $giftValue;
                if ((float) ($data['total_price'] ?? 0) <= 0) {
                    $data['total_price'] = $giftValue;
                }
            }
            $data['combo_count'] = max($quantity, (int) ($data['combo_count'] ?? 0));
            $data['is_lucky'] = false;
            $data['is_win'] = false;
            $data['is_win_int'] = 0;
            $data['multiplier'] = 0;
            $data['win_coins'] = 0;
            $data['lucky_num_points'] = 0;
            $credit = (float) ($data['diamonds_received'] ?? 0);
            if ($credit <= 0) {
                $credit = (float) ($data['receiver_coins'] ?? 0);
            }
            if ($credit <= 0) {
                $credit = $giftValue;
            }
            $creditInt = (int) round($credit);
            $data['diamonds_received'] = $creditInt;
            $data['receiver_coins'] = $creditInt;
            $data['receiver_received_coins'] = $creditInt;
            $data['reward_amount'] = 0;
        } else {
            $data['is_lucky'] = true;
            if (!isset($data['win_coins']) && isset($data['diamonds_received'])) {
                $data['win_coins'] = (int) round((float) $data['diamonds_received']);
            }
            if (!isset($data['diamonds_received']) && isset($data['win_coins'])) {
                $data['diamonds_received'] = (int) round((float) $data['win_coins']);
            }
            if (!isset($data['receiver_coins']) && isset($data['win_coins'])) {
                $data['receiver_coins'] = (int) round((float) $data['win_coins']);
            }
            if (!isset($data['receiver_received_coins']) && isset($data['win_coins'])) {
                $data['receiver_received_coins'] = (int) round((float) $data['win_coins']);
            }
            if (!isset($data['reward_amount']) && isset($data['win_coins'])) {
                $data['reward_amount'] = (int) round((float) $data['win_coins']);
            }
            $isWin = !empty($data['is_win']) && ((int) ($data['multiplier'] ?? 0) > 0 || (int) ($data['win_coins'] ?? 0) > 0);
            $data['is_win'] = (bool) $isWin;
            $data['is_win_int'] = $isWin ? 1 : 0;
            $winCoins = $isWin ? (int) round((float) ($data['win_coins'] ?? 0)) : 0;
            $data['win_coins'] = $winCoins;
            $data['multiplier'] = $isWin ? (int) ($data['multiplier'] ?? 0) : 0;
            $data['lucky_num_points'] = $winCoins;
        }
        if (isset($data['sending_value'])) {
            $data['sending_value'] = (int) round((float) $data['sending_value']);
        } elseif (isset($data['receiving_value'])) {
            $data['sending_value'] = (int) round((float) $data['receiving_value']);
        }

        // Pathan / Flutter seat targeting
        $seatNumber = isset($data['seat_number']) && $data['seat_number'] !== null && $data['seat_number'] !== ''
            ? (int) $data['seat_number']
            : null;
        if ($seatNumber !== null && $seatNumber > 0) {
            $data['seat_number'] = $seatNumber;
            if (empty($data['receiver_seat_numbers']) || !is_array($data['receiver_seat_numbers'])) {
                $data['receiver_seat_numbers'] = [$seatNumber];
            }
        }
        if (empty($data['receiver_ids']) || !is_array($data['receiver_ids'])) {
            if ($receiverId > 0) {
                $data['receiver_ids'] = [$receiverId];
            }
        }

        $seats = [];
        foreach ((array) ($data['receiver_seat_numbers'] ?? []) as $s) {
            $s = (int) $s;
            if ($s >= 1 && $s <= 20) {
                $seats[] = $s;
            }
        }
        $seatNumber = isset($data['seat_number']) && $data['seat_number'] !== null && $data['seat_number'] !== ''
            ? (int) $data['seat_number']
            : 0;
        if ($seatNumber >= 1 && $seatNumber <= 20) {
            $seats[] = $seatNumber;
        }
        $seats = array_values(array_unique($seats));
        // HTTP send often omits seat_number — resolve so room FX shows for others
        $roomId = (int) ($data['room_id'] ?? 0);
        if ($roomId > 0 && $seats === [] && $receiverId > 0) {
            $resolved = gift_broadcast_resolve_receiver_seats($conn, $roomId, [$receiverId], []);
            $seats = array_values(array_unique(array_map('intval', $resolved['receiver_seat_numbers'] ?? [])));
            if (!empty($resolved['seat_number'])) {
                $data['seat_number'] = (int) $resolved['seat_number'];
            }
        }
        $data['receiver_seat_numbers'] = $seats;
        $data['seat_number'] = $seats[0] ?? ($data['seat_number'] ?? null);
        $data['seats'] = $seats;

        // Global gifts: stamp is_global / origin_room_id / country / gift_send_id from the catalog.
        try {
            require_once __DIR__ . '/global_gift_helper.php';
            $data = global_gift_enrich($conn, $data);
        } catch (Throwable $e) {
            error_log('Global gift enrich failed: ' . $e->getMessage());
        }

        return $data;
    }
}

if (!function_exists('gift_broadcast_ws_envelope')) {
    /**
     * Canonical room FX frame for Pathan/Flutter:
     * { "event": "gift:sent"|"lucky_gift:result", "data": { room_id: int, ... } }
     * Drops lucky_gift:spin / spin_result acks so they cannot race an empty payload.
     *
     * @return array{event:string,data:array}|null
     */
    function gift_broadcast_ws_envelope(string $event, array $data): ?array
    {
        $event = trim($event);
        // Empty spin/ack frames race the real FX — drop those only.
        // Flutter room clients listen for lucky_gift:spin (full payload).
        if ($event === 'lucky_gift:spin_result') {
            return null;
        }
        if ($event === 'lucky_gift_result') {
            $event = 'lucky_gift:result';
        }
        if ($event === 'lucky_gift:spin') {
            $hasBody = (int) ($data['gift_id'] ?? 0) > 0
                || !empty($data['spin_id'])
                || array_key_exists('is_win', $data)
                || array_key_exists('win_coins', $data);
            if (!$hasBody) {
                return null;
            }
        }
        if ($event === 'gift_sent') {
            $event = 'gift:sent';
        }
        if ($event !== 'gift:sent' && $event !== 'lucky_gift:result' && $event !== 'lucky_gift:spin') {
            $data['room_id'] = (int) ($data['room_id'] ?? 0);
            return ['event' => $event, 'data' => $data];
        }

        $data['room_id'] = (int) ($data['room_id'] ?? 0);
        $data['gift_image'] = gift_broadcast_absolutize_url(
            (string) ($data['gift_image'] ?? $data['gift_file'] ?? $data['image'] ?? '')
        );
        $seats = [];
        foreach ((array) ($data['receiver_seat_numbers'] ?? $data['seats'] ?? []) as $s) {
            $s = (int) $s;
            if ($s >= 1 && $s <= 20) {
                $seats[] = $s;
            }
        }
        $seatNumber = isset($data['seat_number']) && $data['seat_number'] !== null && $data['seat_number'] !== ''
            ? (int) $data['seat_number']
            : 0;
        if ($seatNumber >= 1 && $seatNumber <= 20) {
            $seats[] = $seatNumber;
        }
        $seats = array_values(array_unique($seats));
        $data['receiver_seat_numbers'] = $seats;
        $data['seat_number'] = $seats[0] ?? null;
        $data['seats'] = $seats;

        if ($event === 'lucky_gift:result' || $event === 'lucky_gift:spin') {
            $isWin = !empty($data['is_win']) && ((int) ($data['multiplier'] ?? 0) > 0 || (int) ($data['win_coins'] ?? 0) > 0);
            $winCoins = $isWin ? (int) round((float) ($data['win_coins'] ?? 0)) : 0;
            $multiplier = $isWin ? (int) ($data['multiplier'] ?? 0) : 0;

            $spinId = (string) ($data['spin_id'] ?? '');
            if ($spinId === '' || $spinId === '0') {
                $senderId = (int) ($data['sender_id'] ?? 0);
                $spinId = 'lucky_' . time() . '_' . $senderId . '_' . mt_rand(1000, 9999);
            }

            $data['is_win'] = (bool) $isWin;
            $data['is_win_int'] = $isWin ? 1 : 0;
            $data['win_coins'] = $winCoins;
            $data['multiplier'] = $multiplier;
            $data['lucky_num_points'] = $winCoins;
            $data['spin_id'] = $spinId;
            $data['is_lucky'] = true;

            $roomId = (int) ($data['room_id'] ?? 0);
            $senderId = (int) ($data['sender_id'] ?? 0);
            $receiverId = (int) ($data['receiver_id'] ?? 0);
            $giftImage = (string) ($data['gift_image'] ?? '');
            $giftName = (string) ($data['gift_name'] ?? 'Lucky Gift');
            $senderName = (string) ($data['sender_name'] ?? '');
            $senderAvatar = (string) ($data['sender_avatar'] ?? '');

            return array_merge($data, [
                'event' => $event,
                'room_id' => $roomId,
                'spin_id' => $spinId,
                'is_win' => (bool) $isWin,
                'win_coins' => $winCoins,
                'multiplier' => $multiplier,
                'sender_id' => $senderId,
                'receiver_id' => $receiverId,
                'gift_image' => $giftImage,
                'gift_name' => $giftName,
                'sender_name' => $senderName,
                'sender_avatar' => $senderAvatar,
                'lucky_num_points' => $winCoins,
                'data' => $data,
            ]);
        }

        if ($event === 'gift:sent') {
            if (!empty($data['is_lucky'])) {
                $isWin = !empty($data['is_win']) && ((int) ($data['multiplier'] ?? 0) > 0 || (int) ($data['win_coins'] ?? 0) > 0);
                $winCoins = $isWin ? (int) round((float) ($data['win_coins'] ?? 0)) : 0;
                $multiplier = $isWin ? (int) ($data['multiplier'] ?? 0) : 0;
                $spinId = (string) ($data['spin_id'] ?? '');
                if ($spinId === '' || $spinId === '0') {
                    $senderId = (int) ($data['sender_id'] ?? 0);
                    $spinId = 'lucky_' . time() . '_' . $senderId . '_' . mt_rand(1000, 9999);
                }
                $data['is_win'] = (bool) $isWin;
                $data['is_win_int'] = $isWin ? 1 : 0;
                $data['win_coins'] = $winCoins;
                $data['multiplier'] = $multiplier;
                $data['lucky_num_points'] = $winCoins;
                $data['spin_id'] = $spinId;
            }
            return array_merge($data, [
                'event' => 'gift:sent',
                'data' => $data,
            ]);
        }

        return [
            'event' => $event,
            'data' => $data,
        ];
    }
}

if (!function_exists('gift_broadcast_resolve_receiver_seats')) {
    /**
     * @param array<int,int> $receiverIds
     * @param array<int,int> $seatNumbersHint
     * @return array{seat_number:?int,receiver_seat_numbers:array<int,int>,receiver_ids:array<int,int>}
     */
    function gift_broadcast_resolve_receiver_seats(
        mysqli $conn,
        int $roomId,
        array $receiverIds,
        array $seatNumbersHint = []
    ): array {
        $receiverIds = array_values(array_unique(array_filter(array_map('intval', $receiverIds))));
        $seats = [];
        foreach ($seatNumbersHint as $s) {
            $s = (int) $s;
            if ($s >= 1 && $s <= 20) {
                $seats[] = $s;
            }
        }
        $seats = array_values(array_unique($seats));

        if ($roomId > 0 && $receiverIds !== [] && $seats === []) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            $allCandidates = [];
            foreach ($receiverIds as $rid) {
                $cands = function_exists('room_seat_user_id_candidates')
                    ? room_seat_user_id_candidates($conn, $rid)
                    : [$rid];
                foreach ($cands as $c) {
                    $allCandidates[] = (int) $c;
                }
            }
            $allCandidates = array_values(array_unique(array_filter($allCandidates)));
            if ($allCandidates !== []) {
                $ph = implode(',', array_fill(0, count($allCandidates), '?'));
                $sql = "SELECT DISTINCT seat_number FROM room_seats
                        WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0
                          AND user_id IN ({$ph})
                          AND seat_number IS NOT NULL
                        ORDER BY seat_number ASC";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $types = 'i' . str_repeat('i', count($allCandidates));
                    $params = array_merge([$roomId], $allCandidates);
                    $stmt->bind_param($types, ...$params);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $sn = (int) ($row['seat_number'] ?? 0);
                        if ($sn >= 1 && $sn <= 20) {
                            $seats[] = $sn;
                        }
                    }
                    $stmt->close();
                }
            }
        }

        $seats = array_values(array_unique($seats));
        return [
            'seat_number' => $seats[0] ?? null,
            'receiver_seat_numbers' => $seats,
            'receiver_ids' => $receiverIds,
        ];
    }
}

if (!function_exists('gift_broadcast_update_seat_receiving')) {
    /**
     * Increment room_seats.receiving_value for receiver and return [sending_value, seat_number].
     *
     * @return array{0:int,1:?int}
     */
    function gift_broadcast_update_seat_receiving(mysqli $conn, int $roomId, int $receiverId, float $creditAmount): array
    {
        $sendingValue = 0;
        $seatNumber = null;
        if ($roomId <= 0 || $receiverId <= 0 || $creditAmount == 0.0) {
            return [$sendingValue, $seatNumber];
        }

        require_once __DIR__ . '/room_seat_switch_helper.php';
        $recvIds = function_exists('room_seat_user_id_candidates')
            ? room_seat_user_id_candidates($conn, $receiverId)
            : [];
        if ($recvIds === []) {
            $recvIds = [$receiverId];
        }
        $placeholders = implode(',', array_fill(0, count($recvIds), '?'));

        $upSql = "UPDATE room_seats
                  SET receiving_value = COALESCE(receiving_value, 0) + ?
                  WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)";
        $up = $conn->prepare($upSql);
        if ($up) {
            $types = 'di' . str_repeat('i', count($recvIds));
            if (function_exists('mysqli_stmt_bind')) {
                mysqli_stmt_bind($up, $types, array_merge([(float) $creditAmount, $roomId], $recvIds));
            } else {
                $params = array_merge([(float) $creditAmount, $roomId], $recvIds);
                $up->bind_param($types, ...$params);
            }
            $up->execute();
            $up->close();
        }

        $getSql = "SELECT COALESCE(receiving_value, 0) AS receiving_value, seat_number
                   FROM room_seats
                   WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)
                   LIMIT 1";
        $get = $conn->prepare($getSql);
        if ($get) {
            $types = 'i' . str_repeat('i', count($recvIds));
            $params = array_merge([$roomId], $recvIds);
            if (function_exists('mysqli_stmt_bind')) {
                mysqli_stmt_bind($get, $types, $params);
            } else {
                $get->bind_param($types, ...$params);
            }
            $get->execute();
            $row = $get->get_result()->fetch_assoc();
            if ($row) {
                $sendingValue = (int) round((float) ($row['receiving_value'] ?? 0));
                if (isset($row['seat_number']) && $row['seat_number'] !== null && $row['seat_number'] !== '') {
                    $seatNumber = (int) $row['seat_number'];
                }
            }
            $get->close();
        }

        return [$sendingValue, $seatNumber];
    }
}
