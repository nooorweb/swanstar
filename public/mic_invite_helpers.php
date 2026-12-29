<?php
/**
 * Audience mic invite: owner/admin invites a user who is in the room but not on mic.
 * Seat is assigned only on accept (lowest empty unlocked seat). TTL = 15s.
 */

if (!defined('MIC_INVITE_TTL_SECONDS')) {
    define('MIC_INVITE_TTL_SECONDS', 15);
}

if (!function_exists('mic_invite_ensure_schema')) {
    function mic_invite_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS room_mic_invites (
                id BIGINT NOT NULL AUTO_INCREMENT,
                invite_id VARCHAR(64) NOT NULL,
                room_id INT NOT NULL,
                inviter_user_id INT NOT NULL,
                invited_user_id INT NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'pending',
                resolve_reason VARCHAR(64) NULL DEFAULT NULL,
                seat_number INT NULL DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                resolved_at DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mic_invite_id (invite_id),
                KEY idx_mic_invite_pending (room_id, invited_user_id, status),
                KEY idx_mic_invite_expires (status, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('mic_invite_resolve_user')) {
    function mic_invite_resolve_user(mysqli $conn, $userRef): int
    {
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $userRef);
        }
        if (function_exists('gift_resolve_user_id')) {
            return gift_resolve_user_id($conn, $userRef);
        }
        $raw = trim((string) $userRef);
        return ctype_digit($raw) ? (int) $raw : 0;
    }
}

if (!function_exists('mic_invite_app_user_id')) {
    function mic_invite_app_user_id(mysqli $conn, int $internalId): int
    {
        if ($internalId <= 0) {
            return 0;
        }
        if (!function_exists('room_seat_get_user_row')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $row = room_seat_get_user_row($conn, $internalId);
        if (!$row) {
            return $internalId;
        }
        if (function_exists('room_seat_app_user_id')) {
            return room_seat_app_user_id(
                (int) ($row['id'] ?? 0),
                $row['unique_user_id'] ?? 0,
                $internalId
            );
        }
        $uq = trim((string) ($row['unique_user_id'] ?? ''));
        if ($uq !== '' && ctype_digit($uq) && (int) $uq > 0) {
            return (int) $uq;
        }
        return $internalId;
    }
}

if (!function_exists('mic_invite_user_in_room')) {
    function mic_invite_user_in_room(mysqli $conn, int $roomId, int $userRef): bool
    {
        if ($roomId <= 0 || $userRef <= 0) {
            return false;
        }
        if (!function_exists('room_seat_user_id_candidates')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $ids = room_seat_user_id_candidates($conn, $userRef);
        if ($ids === []) {
            $ids = [$userRef];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT id FROM room_participants WHERE room_id = ? AND user_id IN ($ph) LIMIT 1";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $types = 'i' . str_repeat('i', count($ids));
        $params = array_merge([$roomId], $ids);
        if (function_exists('mysqli_stmt_bind')) {
            mysqli_stmt_bind($stmt, $types, $params);
        } else {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('mic_invite_user_on_mic')) {
    function mic_invite_user_on_mic(mysqli $conn, int $roomId, int $userRef): ?int
    {
        if (!function_exists('room_seat_find_user_seat')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        return room_seat_find_user_seat($conn, $roomId, $userRef);
    }
}

if (!function_exists('mic_invite_lowest_free_seat')) {
    function mic_invite_lowest_free_seat(mysqli $conn, int $roomId): ?int
    {
        if (!function_exists('room_mic_get_room_max_seats')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        $max = function_exists('room_mic_get_room_max_seats')
            ? (int) room_mic_get_room_max_seats($conn, $roomId)
            : 20;
        if ($max < 1) {
            $max = 20;
        }
        $stmt = $conn->prepare("
            SELECT seat_number
            FROM room_seats
            WHERE room_id = ?
              AND seat_number BETWEEN 1 AND ?
              AND COALESCE(is_occupied, 0) = 0
              AND COALESCE(is_reserved, 0) = 0
            ORDER BY seat_number ASC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $roomId, $max);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $n = (int) ($row['seat_number'] ?? 0);
        return $n > 0 ? $n : null;
    }
}

if (!function_exists('mic_invite_display_user')) {
    /**
     * @return array{id:int,app_id:int,username:string,profile_url:string}
     */
    function mic_invite_display_user(mysqli $conn, int $internalId): array
    {
        if (!function_exists('room_seat_get_user_row')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $row = room_seat_get_user_row($conn, $internalId) ?: [];
        $name = trim((string) ($row['username'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($row['name'] ?? ''));
        }
        $url = trim((string) ($row['profile_url'] ?? ''));
        if ($url !== '') {
            if (is_file(__DIR__ . '/shaheen_public_url.php')) {
                require_once __DIR__ . '/shaheen_public_url.php';
            }
            if (function_exists('shaheen_public_url')) {
                $abs = shaheen_public_url($url);
                if (is_string($abs) && $abs !== '') {
                    $url = $abs;
                }
            }
        }
        return [
            'id' => (int) ($row['id'] ?? $internalId),
            'app_id' => mic_invite_app_user_id($conn, $internalId),
            'username' => $name,
            'profile_url' => $url,
        ];
    }
}

if (!function_exists('mic_invite_push')) {
    function mic_invite_push(string $event, array $data, int $roomId): void
    {
        if ($roomId <= 0 || $event === '') {
            return;
        }
        $data['action'] = $event;
        $data['room_id'] = $roomId;
        if (!function_exists('ws_push_seats')) {
            require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (function_exists('ws_push_seats')) {
            ws_push_seats($event, $data, $roomId);
        }
    }
}

if (!function_exists('mic_invite_ws_payload')) {
    function mic_invite_ws_payload(array $row, string $event, mysqli $conn = null): array
    {
        $roomId = (int) ($row['room_id'] ?? 0);
        $inviterId = (int) ($row['inviter_user_id'] ?? 0);
        $invitedId = (int) ($row['invited_user_id'] ?? 0);
        $expiresAt = isset($row['expires_at_unix'])
            ? (int) $row['expires_at_unix']
            : (int) strtotime((string) ($row['expires_at'] ?? '')) ;
        if ($expiresAt <= 0) {
            $expiresAt = time();
        }
        $inviter = [
            'app_id' => $inviterId,
            'username' => (string) ($row['inviter_username'] ?? ''),
            'profile_url' => (string) ($row['inviter_profile_url'] ?? ''),
        ];
        if ($conn instanceof mysqli) {
            $disp = mic_invite_display_user($conn, $inviterId);
            $inviter = $disp;
            $invitedId = mic_invite_app_user_id($conn, $invitedId) ?: $invitedId;
        }
        $name = $inviter['username'] !== '' ? $inviter['username'] : 'Host';
        $payload = [
            'action' => $event,
            'invite_id' => (string) ($row['invite_id'] ?? ''),
            'room_id' => $roomId,
            'inviter_user_id' => (int) ($inviter['app_id'] ?? $inviterId),
            'inviter_username' => $name,
            'inviter_profile_url' => (string) ($inviter['profile_url'] ?? ''),
            'invited_user_id' => $invitedId,
            'message' => $name . ' invites you to use the mic.',
            'expires_in' => max(0, $expiresAt - time()),
            'expires_at' => $expiresAt,
        ];
        if (isset($row['seat_number']) && $row['seat_number'] !== null && (int) $row['seat_number'] > 0) {
            $payload['seat_number'] = (int) $row['seat_number'];
        }
        return $payload;
    }
}

if (!function_exists('mic_invite_expire_due')) {
    /**
     * Mark pending invites past TTL as expired. Returns newly expired rows.
     *
     * @return array<int,array>
     */
    function mic_invite_expire_due(mysqli $conn, ?string $inviteId = null): array
    {
        mic_invite_ensure_schema($conn);
        if ($inviteId !== null && $inviteId !== '') {
            $sel = $conn->prepare("
                SELECT * FROM room_mic_invites
                WHERE invite_id = ? AND status = 'pending' AND expires_at <= NOW()
                LIMIT 1
            ");
            if (!$sel) {
                return [];
            }
            $sel->bind_param('s', $inviteId);
        } else {
            $sel = $conn->prepare("
                SELECT * FROM room_mic_invites
                WHERE status = 'pending' AND expires_at <= NOW()
                ORDER BY id ASC
                LIMIT 50
            ");
            if (!$sel) {
                return [];
            }
        }
        $sel->execute();
        $res = $sel->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $sel->close();

        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $upd = $conn->prepare("
                UPDATE room_mic_invites
                SET status = 'expired', resolve_reason = 'timeout', resolved_at = NOW()
                WHERE id = ? AND status = 'pending'
            ");
            if (!$upd) {
                continue;
            }
            $upd->bind_param('i', $id);
            $upd->execute();
            $ok = $upd->affected_rows > 0;
            $upd->close();
            if ($ok) {
                $row['status'] = 'expired';
                $row['resolve_reason'] = 'timeout';
                $out[] = $row;
            }
        }
        return $out;
    }
}

if (!function_exists('mic_invite_expire_and_notify')) {
    function mic_invite_expire_and_notify(mysqli $conn, ?string $inviteId = null): int
    {
        $expired = mic_invite_expire_due($conn, $inviteId);
        foreach ($expired as $row) {
            $payload = mic_invite_ws_payload($row, 'mic_invite_expired', $conn);
            mic_invite_push('mic_invite_expired', $payload, (int) $row['room_id']);
        }
        return count($expired);
    }
}

if (!function_exists('mic_invite_cancel_for_user')) {
    function mic_invite_cancel_for_user(mysqli $conn, int $roomId, int $userRef, string $reason = 'left_room'): int
    {
        if ($roomId <= 0 || $userRef <= 0) {
            return 0;
        }
        mic_invite_ensure_schema($conn);
        if (!function_exists('room_seat_user_id_candidates')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $ids = room_seat_user_id_candidates($conn, $userRef);
        if ($ids === []) {
            $ids = [$userRef];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT * FROM room_mic_invites
            WHERE room_id = ? AND status = 'pending' AND invited_user_id IN ($ph)
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        $types = 'i' . str_repeat('i', count($ids));
        $params = array_merge([$roomId], $ids);
        if (function_exists('mysqli_stmt_bind')) {
            mysqli_stmt_bind($stmt, $types, $params);
        } else {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();

        $n = 0;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $upd = $conn->prepare("
                UPDATE room_mic_invites
                SET status = 'expired', resolve_reason = ?, resolved_at = NOW()
                WHERE id = ? AND status = 'pending'
            ");
            if (!$upd) {
                continue;
            }
            $upd->bind_param('si', $reason, $id);
            $upd->execute();
            if ($upd->affected_rows > 0) {
                $n++;
                $row['status'] = 'expired';
                $row['resolve_reason'] = $reason;
                $payload = mic_invite_ws_payload($row, 'mic_invite_expired', $conn);
                mic_invite_push('mic_invite_expired', $payload, $roomId);
            }
            $upd->close();
        }
        return $n;
    }
}

if (!function_exists('mic_invite_spawn_expire_worker')) {
    function mic_invite_spawn_expire_worker(string $inviteId, int $delaySec = 16): void
    {
        $script = __DIR__ . '/mic_invite_expire_worker.php';
        if ($inviteId === '' || !is_file($script)) {
            return;
        }
        $delaySec = max(MIC_INVITE_TTL_SECONDS, min(30, $delaySec));
        if (stripos(PHP_OS, 'WIN') === 0) {
            return;
        }
        $php = 'php8.3';
        if (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY)) {
            $php = PHP_BINARY;
        }
        $cmd = sprintf(
            'nohup %s %s %s %d >/dev/null 2>&1 &',
            escapeshellarg($php),
            escapeshellarg($script),
            escapeshellarg($inviteId),
            $delaySec
        );
        @exec($cmd);
    }
}

if (!function_exists('mic_invite_close_pending')) {
    function mic_invite_close_pending(mysqli $conn, string $inviteId, string $status, string $reason, ?int $seatNumber = null): bool
    {
        $allowed = ['accepted', 'declined', 'expired'];
        if (!in_array($status, $allowed, true)) {
            return false;
        }
        $sql = "
            UPDATE room_mic_invites
            SET status = ?, resolve_reason = ?, resolved_at = NOW()
        ";
        if ($seatNumber !== null) {
            $sql .= ', seat_number = ?';
        }
        $sql .= " WHERE invite_id = ? AND status = 'pending'";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false;
        }
        if ($seatNumber !== null) {
            $stmt->bind_param('ssis', $status, $reason, $seatNumber, $inviteId);
        } else {
            $stmt->bind_param('sss', $status, $reason, $inviteId);
        }
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('mic_invite_send')) {
    /**
     * @return array{ok:bool,code?:string,message?:string,data?:array}
     */
    function mic_invite_send(mysqli $conn, int $roomId, $inviterRef, $invitedRef): array
    {
        mic_invite_ensure_schema($conn);
        mic_invite_expire_and_notify($conn);

        $inviterId = mic_invite_resolve_user($conn, $inviterRef);
        $invitedId = mic_invite_resolve_user($conn, $invitedRef);
        if ($inviterId <= 0 || $invitedId <= 0) {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'Invalid inviter_user_id or invited_user_id'];
        }
        if ($inviterId === $invitedId) {
            return ['ok' => false, 'code' => 'cannot_invite_self', 'message' => 'Cannot invite yourself'];
        }

        if (!function_exists('isRoomCreatorOrAdmin')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if (!isRoomCreatorOrAdmin($conn, $roomId, $inviterId)) {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'Only room owner or admin can invite to mic'];
        }

        if (!mic_invite_user_in_room($conn, $roomId, $invitedId)) {
            return ['ok' => false, 'code' => 'target_not_in_room', 'message' => 'Invited user is not in this room'];
        }

        $onMic = mic_invite_user_on_mic($conn, $roomId, $invitedId);
        if ($onMic !== null) {
            return ['ok' => false, 'code' => 'target_already_on_mic', 'message' => 'Invited user is already on mic'];
        }

        if (mic_invite_lowest_free_seat($conn, $roomId) === null) {
            return ['ok' => false, 'code' => 'no_available_seat', 'message' => 'No empty unlocked seat available'];
        }

        $pending = $conn->prepare("
            SELECT invite_id, created_at, expires_at FROM room_mic_invites
            WHERE room_id = ? AND invited_user_id = ? AND status = 'pending'
            LIMIT 1
        ");
        if ($pending) {
            $pending->bind_param('ii', $roomId, $invitedId);
            $pending->execute();
            $exist = $pending->get_result()->fetch_assoc();
            $pending->close();
            if ($exist) {
                return ['ok' => false, 'code' => 'invite_already_pending', 'message' => 'Invite already pending for this user'];
            }
        }

        $recent = $conn->prepare("
            SELECT id FROM room_mic_invites
            WHERE room_id = ? AND invited_user_id = ? AND created_at >= (NOW() - INTERVAL ? SECOND)
            LIMIT 1
        ");
        if ($recent) {
            $ttl = MIC_INVITE_TTL_SECONDS;
            $recent->bind_param('iii', $roomId, $invitedId, $ttl);
            $recent->execute();
            $hit = $recent->get_result()->fetch_assoc();
            $recent->close();
            if ($hit) {
                return ['ok' => false, 'code' => 'invite_already_pending', 'message' => 'Please wait before inviting this user again'];
            }
        }

        $inviteId = 'inv_' . bin2hex(random_bytes(8));
        $expiresUnix = time() + MIC_INVITE_TTL_SECONDS;
        $expiresAt = date('Y-m-d H:i:s', $expiresUnix);

        $ins = $conn->prepare("
            INSERT INTO room_mic_invites
                (invite_id, room_id, inviter_user_id, invited_user_id, status, expires_at, created_at)
            VALUES (?, ?, ?, ?, 'pending', ?, NOW())
        ");
        if (!$ins) {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'Failed to create invite'];
        }
        $ins->bind_param('siiis', $inviteId, $roomId, $inviterId, $invitedId, $expiresAt);
        if (!$ins->execute()) {
            $ins->close();
            return ['ok' => false, 'code' => 'invite_already_pending', 'message' => 'Invite already pending for this user'];
        }
        $ins->close();

        $inviter = mic_invite_display_user($conn, $inviterId);
        $invitedApp = mic_invite_app_user_id($conn, $invitedId);
        $row = [
            'invite_id' => $inviteId,
            'room_id' => $roomId,
            'inviter_user_id' => $inviterId,
            'invited_user_id' => $invitedId,
            'expires_at' => $expiresAt,
            'expires_at_unix' => $expiresUnix,
        ];
        $ws = mic_invite_ws_payload($row, 'mic_invite', $conn);
        mic_invite_push('mic_invite', $ws, $roomId);
        mic_invite_spawn_expire_worker($inviteId, MIC_INVITE_TTL_SECONDS + 1);

        return [
            'ok' => true,
            'data' => [
                'invite_id' => $inviteId,
                'room_id' => $roomId,
                'inviter_user_id' => (int) $inviter['app_id'],
                'inviter_username' => $inviter['username'],
                'invited_user_id' => $invitedApp,
                'expires_in' => MIC_INVITE_TTL_SECONDS,
                'expires_at' => $expiresUnix,
            ],
        ];
    }
}

if (!function_exists('mic_invite_load')) {
    function mic_invite_load(mysqli $conn, string $inviteId, int $roomId = 0): ?array
    {
        mic_invite_ensure_schema($conn);
        $sql = 'SELECT * FROM room_mic_invites WHERE invite_id = ?';
        if ($roomId > 0) {
            $sql .= ' AND room_id = ?';
        }
        $sql .= ' LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        if ($roomId > 0) {
            $stmt->bind_param('si', $inviteId, $roomId);
        } else {
            $stmt->bind_param('s', $inviteId);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('mic_invite_accept')) {
    /**
     * @return array{ok:bool,code?:string,message?:string,data?:array}
     */
    function mic_invite_accept(mysqli $conn, int $roomId, $userRef, string $inviteId): array
    {
        mic_invite_ensure_schema($conn);
        mic_invite_expire_and_notify($conn, $inviteId);

        $userId = mic_invite_resolve_user($conn, $userRef);
        if ($userId <= 0 || $inviteId === '') {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'user_id and invite_id are required'];
        }

        $row = mic_invite_load($conn, $inviteId, $roomId);
        if (!$row) {
            return ['ok' => false, 'code' => 'invite_not_found', 'message' => 'Invite not found'];
        }

        $status = (string) ($row['status'] ?? '');
        if ($status === 'expired') {
            return ['ok' => false, 'code' => 'invite_expired', 'message' => 'Invite expired'];
        }
        if ($status !== 'pending') {
            return ['ok' => false, 'code' => 'invite_already_resolved', 'message' => 'Invite already resolved'];
        }

        $expiresAt = strtotime((string) $row['expires_at']);
        if ($expiresAt !== false && $expiresAt <= time()) {
            mic_invite_close_pending($conn, $inviteId, 'expired', 'timeout');
            $payload = mic_invite_ws_payload($row, 'mic_invite_expired', $conn);
            mic_invite_push('mic_invite_expired', $payload, $roomId);
            return ['ok' => false, 'code' => 'invite_expired', 'message' => 'Invite expired'];
        }

        if ((int) $row['invited_user_id'] !== $userId) {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'Only the invited user can accept'];
        }

        if (!mic_invite_user_in_room($conn, $roomId, $userId)) {
            mic_invite_close_pending($conn, $inviteId, 'expired', 'left_room');
            return ['ok' => false, 'code' => 'target_not_in_room', 'message' => 'User is not in this room'];
        }

        $already = mic_invite_user_on_mic($conn, $roomId, $userId);
        if ($already !== null) {
            mic_invite_close_pending($conn, $inviteId, 'accepted', 'already_on_mic', $already);
            return ['ok' => false, 'code' => 'already_on_mic', 'message' => 'User is already on mic'];
        }

        if (!function_exists('room_seat_occupy')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }

        $occupiedSeat = null;
        $occupyResult = null;
        for ($i = 0; $i < 20; $i++) {
            $seat = mic_invite_lowest_free_seat($conn, $roomId);
            if ($seat === null) {
                break;
            }
            $occupyResult = room_seat_occupy($conn, $roomId, $userId, $seat);
            if (!empty($occupyResult['ok']) && empty($occupyResult['superseded'])) {
                $occupiedSeat = (int) ($occupyResult['seat_number'] ?? $seat);
                break;
            }
            $msg = strtolower((string) ($occupyResult['message'] ?? ''));
            if (strpos($msg, 'occupied') !== false || strpos($msg, 'locked') !== false) {
                continue;
            }
            break;
        }

        if ($occupiedSeat === null) {
            mic_invite_close_pending($conn, $inviteId, 'expired', 'no_available_seat');
            return ['ok' => false, 'code' => 'no_available_seat', 'message' => 'No empty unlocked seat available'];
        }

        mic_invite_close_pending($conn, $inviteId, 'accepted', 'accepted', $occupiedSeat);

        $user = mic_invite_display_user($conn, $userId);
        $appId = (int) $user['app_id'];
        $seatPayload = [
            'room_id' => $roomId,
            'seat_number' => $occupiedSeat,
            'user_id' => $appId,
            'username' => $user['username'],
            'user_name' => $user['username'],
            'profile_url' => $user['profile_url'],
            'reason' => 'mic_invite',
            'invite_id' => $inviteId,
        ];
        mic_invite_push('seat:occupied', $seatPayload, $roomId);
        mic_invite_push('seat_occupied', $seatPayload, $roomId);
        if (!function_exists('room_seat_notify_seats_refresh')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (function_exists('room_seat_notify_seats_refresh')) {
            room_seat_notify_seats_refresh($roomId);
        } else {
            mic_invite_push('seats:update', ['room_id' => $roomId], $roomId);
        }

        $row['seat_number'] = $occupiedSeat;
        $accepted = mic_invite_ws_payload($row, 'mic_invite_accepted', $conn);
        $accepted['seat_number'] = $occupiedSeat;
        $accepted['user_id'] = $appId;
        mic_invite_push('mic_invite_accepted', $accepted, $roomId);

        if (is_file(__DIR__ . '/user_room_presence_helper.php')) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            if (function_exists('user_room_presence_set')) {
                user_room_presence_set($conn, $userId, $roomId, true, true, $occupiedSeat, true);
            }
        }

        return [
            'ok' => true,
            'data' => [
                'invite_id' => $inviteId,
                'seat_number' => $occupiedSeat,
                'user_id' => $appId,
            ],
        ];
    }
}

if (!function_exists('mic_invite_decline')) {
    /**
     * @return array{ok:bool,code?:string,message?:string,data?:array}
     */
    function mic_invite_decline(mysqli $conn, int $roomId, $userRef, string $inviteId): array
    {
        mic_invite_ensure_schema($conn);
        mic_invite_expire_and_notify($conn, $inviteId);

        $userId = mic_invite_resolve_user($conn, $userRef);
        if ($userId <= 0 || $inviteId === '') {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'user_id and invite_id are required'];
        }

        $row = mic_invite_load($conn, $inviteId, $roomId);
        if (!$row) {
            return ['ok' => false, 'code' => 'invite_not_found', 'message' => 'Invite not found'];
        }
        $status = (string) ($row['status'] ?? '');
        if ($status === 'expired') {
            return ['ok' => false, 'code' => 'invite_expired', 'message' => 'Invite expired'];
        }
        if ($status !== 'pending') {
            return ['ok' => false, 'code' => 'invite_already_resolved', 'message' => 'Invite already resolved'];
        }
        if ((int) $row['invited_user_id'] !== $userId) {
            return ['ok' => false, 'code' => 'forbidden', 'message' => 'Only the invited user can decline'];
        }

        if (!mic_invite_close_pending($conn, $inviteId, 'declined', 'declined')) {
            return ['ok' => false, 'code' => 'invite_already_resolved', 'message' => 'Invite already resolved'];
        }

        $payload = mic_invite_ws_payload($row, 'mic_invite_declined', $conn);
        mic_invite_push('mic_invite_declined', $payload, $roomId);

        return [
            'ok' => true,
            'data' => [
                'invite_id' => $inviteId,
                'room_id' => $roomId,
                'user_id' => mic_invite_app_user_id($conn, $userId),
            ],
        ];
    }
}
