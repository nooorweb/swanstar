<?php
/**
 * PK Room Mode helpers (local-ready).
 * Ranking = sender coins spent during the active PK session only.
 */

if (!function_exists('pk_mode_duration_seconds')) {
    function pk_mode_duration_seconds(): int
    {
        $env = (int) (getenv('PK_MODE_DURATION_SECONDS') ?: 0);
        return $env > 0 ? $env : 300; // 5 minutes default
    }
}

if (!function_exists('pk_mode_invite_timeout_seconds')) {
    function pk_mode_invite_timeout_seconds(): int
    {
        $env = (int) (getenv('PK_MODE_INVITE_TIMEOUT_SECONDS') ?: 0);
        return $env > 0 ? $env : 30;
    }
}

if (!function_exists('pk_mode_duration_options')) {
    /** Admin-managed options (seconds). Default 5 / 10 / 15 minutes. */
    function pk_mode_duration_options(mysqli $conn): array
    {
        $defaults = [300, 600, 900];
        @$conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $stmt = $conn->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'pk_duration_options' LIMIT 1");
        if (!$stmt) {
            return $defaults;
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || trim((string) $row['setting_value']) === '') {
            return $defaults;
        }
        $decoded = json_decode((string) $row['setting_value'], true);
        if (!is_array($decoded) || $decoded === []) {
            return $defaults;
        }
        $out = [];
        foreach ($decoded as $v) {
            $n = (int) $v;
            if ($n >= 60 && $n <= 3600) {
                $out[] = $n;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);
        return $out !== [] ? $out : $defaults;
    }
}

if (!function_exists('pk_mode_set_duration_options')) {
    function pk_mode_set_duration_options(mysqli $conn, array $secondsList): array
    {
        $clean = [];
        foreach ($secondsList as $v) {
            $n = (int) $v;
            if ($n >= 60 && $n <= 3600) {
                $clean[] = $n;
            }
        }
        $clean = array_values(array_unique($clean));
        sort($clean);
        if ($clean === []) {
            $clean = [300, 600, 900];
        }
        @$conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $json = json_encode($clean);
        $stmt = $conn->prepare("
            INSERT INTO app_settings (setting_key, setting_value) VALUES ('pk_duration_options', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        if ($stmt) {
            $stmt->bind_param('s', $json);
            $stmt->execute();
            $stmt->close();
        }
        return $clean;
    }
}

if (!function_exists('pk_mode_ensure_tables')) {
    function pk_mode_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        @$conn->query("
            CREATE TABLE IF NOT EXISTS room_pk_sessions (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                room_id INT NOT NULL,
                started_by INT NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'active',
                duration_seconds INT NOT NULL DEFAULT 300,
                started_at DATETIME NOT NULL,
                ends_at DATETIME NOT NULL,
                ended_at DATETIME NULL,
                ended_by INT NULL,
                end_reason VARCHAR(32) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pk_room_status (room_id, status),
                INDEX idx_pk_ends (ends_at),
                INDEX idx_pk_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @$conn->query("
            CREATE TABLE IF NOT EXISTS room_pk_scores (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                session_id BIGINT UNSIGNED NOT NULL,
                room_id INT NOT NULL,
                sender_id INT NOT NULL,
                coins_sent DECIMAL(14,2) NOT NULL DEFAULT 0,
                gift_count INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pk_session_sender (session_id, sender_id),
                INDEX idx_pk_session_coins (session_id, coins_sent),
                INDEX idx_pk_room_session (room_id, session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        // 2-room invite columns — only ADD if missing (mysqli exception mode breaks bare ALTER)
        try {
            $pkCols = [];
            $colRes = @$conn->query("SHOW COLUMNS FROM room_pk_sessions");
            if ($colRes) {
                while ($c = $colRes->fetch_assoc()) {
                    $pkCols[strtolower((string) $c['Field'])] = true;
                }
            }
            if (empty($pkCols['opponent_room_id'])) {
                @$conn->query("ALTER TABLE room_pk_sessions ADD COLUMN opponent_room_id INT NULL DEFAULT NULL AFTER room_id");
            }
            if (empty($pkCols['invite_expires_at'])) {
                @$conn->query("ALTER TABLE room_pk_sessions ADD COLUMN invite_expires_at DATETIME NULL DEFAULT NULL AFTER ends_at");
            }
            if (empty($pkCols['pk_type'])) {
                @$conn->query("ALTER TABLE room_pk_sessions ADD COLUMN pk_type VARCHAR(32) NULL DEFAULT 'match_invitation' AFTER status");
            }
            $pkIdx = @$conn->query("SHOW INDEX FROM room_pk_sessions WHERE Key_name = 'idx_pk_opponent_status'");
            if (!$pkIdx || $pkIdx->num_rows === 0) {
                @$conn->query("ALTER TABLE room_pk_sessions ADD INDEX idx_pk_opponent_status (opponent_room_id, status)");
            }
        } catch (Throwable $e) {
            // ignore migration races / duplicate column
        }
        // Separate from rooms table — do not ALTER rooms.*
        @$conn->query("
            CREATE TABLE IF NOT EXISTS room_pk_settings (
                room_id INT NOT NULL PRIMARY KEY,
                pk_enabled TINYINT(1) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by INT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        // Per-side scores unique key (ignore if already migrated)
        $idxRes = @$conn->query("SHOW INDEX FROM room_pk_scores WHERE Key_name = 'uq_pk_session_room_sender'");
        if (!$idxRes || $idxRes->num_rows === 0) {
            @$conn->query("ALTER TABLE room_pk_scores DROP INDEX uq_pk_session_sender");
            @$conn->query("ALTER TABLE room_pk_scores ADD UNIQUE KEY uq_pk_session_room_sender (session_id, room_id, sender_id)");
        }
        // Seed duration options once
        @$conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $chk = @$conn->query("SELECT 1 FROM app_settings WHERE setting_key = 'pk_duration_options' LIMIT 1");
        if ($chk && $chk->num_rows === 0) {
            pk_mode_set_duration_options($conn, [300, 600, 900]);
        }
        $done = true;
    }
}

if (!function_exists('pk_mode_can_control')) {
    function pk_mode_can_control(mysqli $conn, int $roomId, int $userId): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        if (!is_file(__DIR__ . '/room_moderation_helpers.php')) {
            return false;
        }
        require_once __DIR__ . '/room_moderation_helpers.php';
        return function_exists('isRoomCreatorOrAdmin')
            ? isRoomCreatorOrAdmin($conn, $roomId, $userId)
            : false;
    }
}

if (!function_exists('pk_mode_push')) {
    /**
     * Fail-open WS push — one canonical path per delivery intent:
     * - deliver_to_user_id / target_user_ids → /ws/rooms (user-targeted only)
     * - in-room fight events with room_id → /ws/seat only
     * - other / no room → /ws/rooms broadcast
     */
    function pk_mode_push(string $event, array $data): void
    {
        try {
            if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
                return;
            }
            require_once __DIR__ . '/websocket_push_helper.php';
            $country = $data['country_code'] ?? $data['country'] ?? null;
            $country = is_string($country) && $country !== '' ? $country : null;
            $roomId = (int) ($data['room_id'] ?? 0);

            $targetIds = [];
            if (!empty($data['target_user_ids']) && is_array($data['target_user_ids'])) {
                foreach ($data['target_user_ids'] as $uid) {
                    $uid = (int) $uid;
                    if ($uid > 0) {
                        $targetIds[$uid] = $uid;
                    }
                }
            }
            $one = (int) ($data['deliver_to_user_id'] ?? 0);
            if ($one > 0) {
                $targetIds[$one] = $one;
            }

            // User-targeted (Home / background) — rooms WS only, never also seats.
            if ($targetIds !== [] && function_exists('ws_push_rooms_to_users')) {
                ws_push_rooms_to_users($event, $data, array_values($targetIds), $country);
                return;
            }

            $inRoomEvents = [
                'pk:updated', 'pk:status', 'pk:ended', 'pk:started',
                'pk:accepted', 'pk:rejected', 'pk:invite_timeout',
            ];
            $isInRoom = in_array($event, $inRoomEvents, true);

            // Active fight / room lifecycle → seat socket only (people in the room).
            if ($isInRoom && $roomId > 0 && function_exists('ws_push_seats')) {
                ws_push_seats($event, $data, $roomId);
                return;
            }

            // Invites / list / no room → rooms WS; optional seat if room_id set for invite in-room UX.
            if (function_exists('ws_push_rooms')) {
                ws_push_rooms($event, $data, $country);
            }
            if ($roomId > 0 && $event === 'pk:invite' && function_exists('ws_push_seats')) {
                ws_push_seats($event, $data, $roomId);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}

if (!function_exists('pk_mode_room_owner_id')) {
    function pk_mode_room_owner_id(mysqli $conn, int $roomId): int
    {
        if ($roomId <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT COALESCE(NULLIF(host_user_id, 0), creator_id) AS oid FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['oid'] ?? 0);
    }
}

if (!function_exists('pk_mode_fcm_invite')) {
    /** Optional FCM when invitee app is killed / background. */
    function pk_mode_fcm_invite(mysqli $conn, int $toUserId, array $payload): void
    {
        if ($toUserId <= 0) {
            return;
        }
        try {
            if (is_file(__DIR__ . '/fcm_config.php')) {
                require_once __DIR__ . '/fcm_config.php';
            }
            if (is_file(__DIR__ . '/fcm_send_helper.php')) {
                require_once __DIR__ . '/fcm_send_helper.php';
            }
            if (!function_exists('send_fcm_to_user')) {
                return;
            }
            $name = (string) ($payload['inviter']['name'] ?? $payload['user_name'] ?? $payload['name'] ?? 'Someone');
            $title = 'PK Invite';
            $body = $name . ' invited you to PK';
            $data = [];
            foreach ($payload as $k => $v) {
                if (is_scalar($v) || $v === null) {
                    $data[(string) $k] = $v === null ? '' : (string) $v;
                }
            }
            $data['type'] = 'pk_invite';
            $data['event'] = 'pk:invite';
            if (!empty($payload['inviter']) && is_array($payload['inviter'])) {
                $data['inviter_name'] = (string) ($payload['inviter']['name'] ?? '');
                $data['inviter_user_id'] = (string) ($payload['inviter']['user_id'] ?? '');
                $data['inviter_display_id'] = (string) ($payload['inviter']['display_id'] ?? '');
                $data['inviter_profile_url'] = (string) ($payload['inviter']['profile_url'] ?? '');
            }
            send_fcm_to_user($conn, $toUserId, $title, $body, $data);
        } catch (Throwable $e) {
            // ignore
        }
    }
}

if (!function_exists('pk_mode_user_brief')) {
    /** @return array{user_id:int,name:string,username:string,profile_url:string,display_id:string} */
    function pk_mode_user_brief(mysqli $conn, int $userId): array
    {
        $out = ['user_id' => $userId, 'name' => '', 'username' => '', 'profile_url' => '', 'display_id' => (string) $userId];
        if ($userId <= 0) {
            return $out;
        }
        $stmt = $conn->prepare('SELECT id, username, name, profile_url, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $out;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $username = trim((string) ($row['username'] ?? ''));
        if ($name === '') {
            $name = $username !== '' ? $username : (string) $userId;
        }
        $avatar = (string) ($row['profile_url'] ?? '');
        if ($avatar !== '' && strpos($avatar, 'http') !== 0 && is_file(__DIR__ . '/shaheen_public_url.php')) {
            require_once __DIR__ . '/shaheen_public_url.php';
            if (function_exists('shaheen_public_url')) {
                $abs = shaheen_public_url($avatar);
                if ($abs) {
                    $avatar = (string) $abs;
                }
            }
        }
        $displayId = trim((string) ($row['unique_user_id'] ?? ''));
        if ($displayId === '') {
            $displayId = (string) ((int) $row['id']);
        }
        return [
            'user_id' => (int) $row['id'],
            'name' => $name,
            'username' => $username,
            'profile_url' => $avatar,
            'display_id' => $displayId,
        ];
    }
}

if (!function_exists('pk_mode_fetch_session')) {
    function pk_mode_fetch_session(mysqli $conn, int $sessionId): ?array
    {
        pk_mode_ensure_tables($conn);
        $stmt = $conn->prepare('SELECT * FROM room_pk_sessions WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('pk_mode_active_session')) {
    /** Active fight OR pending invite involving this room. */
    function pk_mode_active_session(mysqli $conn, int $roomId): ?array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0) {
            return null;
        }
        $stmt = $conn->prepare("
            SELECT * FROM room_pk_sessions
            WHERE status IN ('active', 'invited')
              AND (room_id = ? OR opponent_room_id = ?)
            ORDER BY id DESC LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $roomId, $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('pk_mode_finalize_if_expired')) {
    /** Auto-end when ends_at passed; expire invites when invite_expires_at passed. */
    function pk_mode_finalize_if_expired(mysqli $conn, ?array $session): ?array
    {
        if (!$session) {
            return $session;
        }
        $status = (string) ($session['status'] ?? '');
        if ($status === 'invited') {
            $exp = strtotime((string) ($session['invite_expires_at'] ?? ''));
            if ($exp !== false && $exp <= time()) {
                return pk_mode_expire_invite($conn, (int) $session['id']) ?: $session;
            }
            return $session;
        }
        if ($status !== 'active') {
            return $session;
        }
        $endsAt = strtotime((string) ($session['ends_at'] ?? ''));
        if ($endsAt === false || $endsAt > time()) {
            return $session;
        }
        return pk_mode_end_session($conn, (int) $session['id'], 0, 'timer') ?: $session;
    }
}

if (!function_exists('pk_mode_ranking')) {
    /**
     * @return list<array{rank:int,user_id:int,name:string,username:string,profile_url:string,coins_sent:float,gift_count:int,room_id?:int}>
     */
    function pk_mode_ranking(mysqli $conn, int $sessionId, int $limit = 50, ?int $onlyRoomId = null): array
    {
        pk_mode_ensure_tables($conn);
        $limit = max(1, min(200, $limit));
        if ($onlyRoomId !== null && $onlyRoomId > 0) {
            $sql = "
                SELECT s.sender_id, s.room_id, s.coins_sent, s.gift_count,
                       u.username, u.name, u.profile_url
                FROM room_pk_scores s
                LEFT JOIN users u ON u.id = s.sender_id
                WHERE s.session_id = ? AND s.room_id = ?
                ORDER BY s.coins_sent DESC, s.updated_at ASC, s.sender_id ASC
                LIMIT {$limit}
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('ii', $sessionId, $onlyRoomId);
        } else {
            // Per room_id row (not merged) so Top 3 can split by side
            $sql = "
                SELECT s.sender_id, s.room_id, s.coins_sent, s.gift_count,
                       u.username, u.name, u.profile_url
                FROM room_pk_scores s
                LEFT JOIN users u ON u.id = s.sender_id
                WHERE s.session_id = ?
                ORDER BY s.coins_sent DESC, s.updated_at ASC, s.sender_id ASC
                LIMIT {$limit}
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('i', $sessionId);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        $rank = 0;
        while ($row = $res->fetch_assoc()) {
            $rank++;
            $name = trim((string) ($row['name'] ?? ''));
            $username = trim((string) ($row['username'] ?? ''));
            if ($name === '') {
                $name = $username !== '' ? $username : (string) $row['sender_id'];
            }
            $item = [
                'rank' => $rank,
                'user_id' => (int) $row['sender_id'],
                'name' => $name,
                'username' => $username,
                'profile_url' => (string) ($row['profile_url'] ?? ''),
                'coins_sent' => round((float) $row['coins_sent'], 2),
                'gift_count' => (int) $row['gift_count'],
                'room_id' => (int) ($row['room_id'] ?? 0),
            ];
            $out[] = $item;
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('pk_mode_side_total')) {
    function pk_mode_side_total(mysqli $conn, int $sessionId, int $roomId): float
    {
        if ($sessionId <= 0 || $roomId <= 0) {
            return 0.0;
        }
        $stmt = $conn->prepare('SELECT COALESCE(SUM(coins_sent),0) AS t FROM room_pk_scores WHERE session_id = ? AND room_id = ?');
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param('ii', $sessionId, $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return round((float) ($row['t'] ?? 0), 2);
    }
}

if (!function_exists('pk_mode_occupied_seats')) {
    /**
     * Occupied mics for a room (max $limit, default 12) — for PK side panels.
     * @return list<array>
     */
    function pk_mode_occupied_seats(mysqli $conn, int $roomId, int $limit = 12): array
    {
        if ($roomId <= 0) {
            return [];
        }
        $limit = max(1, min(12, $limit));
        if (is_file(__DIR__ . '/room_seat_switch_helper.php')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (function_exists('room_seat_fetch_room_payload')) {
            $payload = room_seat_fetch_room_payload($conn, $roomId);
            $out = [];
            foreach (($payload['seats'] ?? []) as $seat) {
                if (empty($seat['is_occupied']) || empty($seat['user_id'])) {
                    continue;
                }
                $out[] = [
                    'seat_number' => (int) ($seat['seat_number'] ?? 0),
                    'user_id' => $seat['user_id'],
                    'display_id' => isset($seat['unique_user_id']) && $seat['unique_user_id'] !== null && $seat['unique_user_id'] !== ''
                        ? (string) $seat['unique_user_id']
                        : (string) $seat['user_id'],
                    'name' => (string) ($seat['user_name'] ?? $seat['username'] ?? ''),
                    'username' => (string) ($seat['username'] ?? ''),
                    'profile_url' => (string) ($seat['profile_url'] ?? ''),
                ];
                if (count($out) >= $limit) {
                    break;
                }
            }
            return $out;
        }
        $sql = "
            SELECT rs.seat_number, rs.user_id,
                   u.name, u.username, u.profile_url, u.unique_user_id
            FROM room_seats rs
            LEFT JOIN users u ON u.id = rs.user_id
            WHERE rs.room_id = ? AND rs.is_occupied = 1 AND rs.user_id IS NOT NULL AND rs.user_id > 0
            ORDER BY rs.seat_number ASC
            LIMIT {$limit}
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['user_id'] ?? 0);
            $display = trim((string) ($row['unique_user_id'] ?? ''));
            $out[] = [
                'seat_number' => (int) ($row['seat_number'] ?? 0),
                'user_id' => $uid,
                'display_id' => $display !== '' ? $display : (string) $uid,
                'name' => (string) ($row['name'] ?: $row['username'] ?: $uid),
                'username' => (string) ($row['username'] ?? ''),
                'profile_url' => (string) ($row['profile_url'] ?? ''),
            ];
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('pk_mode_build_side')) {
    function pk_mode_build_side(mysqli $conn, int $roomId, float $score, array $ranking): array
    {
        $ownerId = function_exists('pk_mode_room_owner_id') ? pk_mode_room_owner_id($conn, $roomId) : 0;
        $owner = $ownerId > 0 ? pk_mode_user_brief($conn, $ownerId) : [
            'user_id' => 0, 'name' => '', 'username' => '', 'profile_url' => '', 'display_id' => '',
        ];
        $country = function_exists('pk_mode_room_country') ? pk_mode_room_country($conn, $roomId) : '';
        $roomName = '';
        if ($roomId > 0) {
            $rs = @$conn->query('SELECT id FROM rooms WHERE id = ' . (int) $roomId . ' LIMIT 1');
            if ($rs && $rs->num_rows > 0) {
                // Prefer room_name, then name (schemas differ across portals)
                $cols = [];
                $cr = @$conn->query('SHOW COLUMNS FROM rooms');
                if ($cr) {
                    while ($c = $cr->fetch_assoc()) {
                        $cols[strtolower((string) $c['Field'])] = true;
                    }
                }
                $pick = [];
                if (!empty($cols['room_name'])) {
                    $pick[] = 'NULLIF(room_name, \'\')';
                }
                if (!empty($cols['name'])) {
                    $pick[] = 'NULLIF(name, \'\')';
                }
                if ($pick !== []) {
                    $sql = 'SELECT COALESCE(' . implode(', ', $pick) . ', \'\') AS rn FROM rooms WHERE id = ' . (int) $roomId . ' LIMIT 1';
                    $rr = @$conn->query($sql);
                    if ($rr && ($row = $rr->fetch_assoc())) {
                        $roomName = (string) ($row['rn'] ?? '');
                    }
                }
            }
        }
        $name = (string) ($owner['name'] ?? '');
        if ($name === '' && $roomName !== '') {
            $name = $roomName;
        }
        return [
            'room_id' => $roomId,
            'score' => round($score, 2),
            'total_coins' => round($score, 2),
            'name' => $name,
            'user_name' => $name,
            'profile_url' => (string) ($owner['profile_url'] ?? ''),
            'display_id' => (string) ($owner['display_id'] ?? ''),
            'user_id' => (string) ($owner['user_id'] ?? ''),
            'country' => $country,
            'top3' => array_slice($ranking, 0, 3),
            'ranking' => $ranking,
            'seats' => pk_mode_occupied_seats($conn, $roomId, 12),
        ];
    }
}

if (!function_exists('pk_mode_attach_score_fields')) {
    /**
     * Pathan gift-bar fields: absolute side_a/side_b scores (never viewer-relative).
     * side_a = inviter/from_room; side_b = invitee/target_room.
     */
    function pk_mode_attach_score_fields(array $payload, array $session): array
    {
        $fromRoom = (int) ($session['room_id'] ?? $payload['room_id'] ?? $payload['from_room_id'] ?? 0);
        $targetRoom = (int) ($session['opponent_room_id'] ?? $payload['opponent_room_id'] ?? $payload['target_room_id'] ?? 0);
        $scoreA = (float) ($payload['side_a']['score'] ?? $payload['side_a']['total_coins'] ?? $payload['side_a_score'] ?? 0);
        $scoreB = (float) ($payload['side_b']['score'] ?? $payload['side_b']['total_coins'] ?? $payload['side_b_score'] ?? 0);
        $sessionId = (int) ($payload['session_id'] ?? $session['id'] ?? 0);

        $payload['session_id'] = $sessionId > 0 ? (string) $sessionId : (string) ($payload['session_id'] ?? '');
        $payload['from_room_id'] = $fromRoom;
        $payload['target_room_id'] = $targetRoom > 0 ? $targetRoom : null;
        $payload['side_a_score'] = round($scoreA, 2);
        $payload['side_b_score'] = round($scoreB, 2);
        $payload['scores'] = [
            'side_a' => round($scoreA, 2),
            'side_b' => round($scoreB, 2),
        ];
        // Aliases used by some clients
        $payload['host_score'] = round($scoreA, 2);
        $payload['opponent_score'] = round($scoreB, 2);
        if (!empty($payload['side_b']['seats']) && is_array($payload['side_b']['seats'])) {
            $payload['opponent_seats'] = $payload['side_b']['seats'];
        } elseif (!isset($payload['opponent_seats'])) {
            $payload['opponent_seats'] = [];
        }
        if (!empty($payload['side_a']['seats']) && is_array($payload['side_a']['seats'])) {
            $payload['from_seats'] = $payload['side_a']['seats'];
        }
        return $payload;
    }
}

if (!function_exists('pk_mode_apply_viewer_scores')) {
    /**
     * my_room_score / opponent_room_score relative to the receiving room.
     * side_a = session host room; side_b = opponent room (stable ids).
     */
    function pk_mode_apply_viewer_scores(array $payload, array $session, int $viewerRoomId): array
    {
        $host = (int) ($session['room_id'] ?? $payload['room_id'] ?? 0);
        $opp = (int) ($session['opponent_room_id'] ?? $payload['opponent_room_id'] ?? 0);
        $scoreHost = (float) ($payload['side_a']['score'] ?? $payload['side_a']['total_coins'] ?? 0);
        $scoreOpp = (float) ($payload['side_b']['score'] ?? $payload['side_b']['total_coins'] ?? 0);

        if ($viewerRoomId > 0 && $opp > 0 && $viewerRoomId === $opp) {
            $payload['my_room_score'] = $scoreOpp;
            $payload['opponent_room_score'] = $scoreHost;
            $payload['room_id'] = $viewerRoomId;
            $payload['viewing_room_id'] = $viewerRoomId;
        } elseif ($viewerRoomId > 0 && $host > 0 && $viewerRoomId === $host) {
            $payload['my_room_score'] = $scoreHost;
            $payload['opponent_room_score'] = $scoreOpp;
            $payload['room_id'] = $viewerRoomId;
            $payload['viewing_room_id'] = $viewerRoomId;
        } else {
            $payload['my_room_score'] = $scoreHost;
            $payload['opponent_room_score'] = $scoreOpp;
            if ($viewerRoomId > 0) {
                $payload['viewing_room_id'] = $viewerRoomId;
            }
        }
        return $payload;
    }
}

if (!function_exists('pk_mode_invite_perspective')) {
    /**
     * Inviter vs invitee get different invited payloads (never the same waiting object).
     * session.room_id = from (inviter); opponent_room_id = target (invitee).
     */
    function pk_mode_invite_perspective(mysqli $conn, array $basePayload, array $session, int $viewerRoomId): array
    {
        $fromRoom = (int) ($session['room_id'] ?? $basePayload['room_id'] ?? 0);
        $targetRoom = (int) ($session['opponent_room_id'] ?? $basePayload['opponent_room_id'] ?? 0);
        $inviteId = (int) ($session['id'] ?? $basePayload['session_id'] ?? $basePayload['invite_id'] ?? 0);
        $status = (string) ($session['status'] ?? $basePayload['status'] ?? '');
        $inviteRemaining = (int) ($basePayload['invite_remaining_seconds'] ?? 0);
        if ($status === 'invited' && $inviteRemaining <= 0) {
            $invTs = strtotime((string) ($session['invite_expires_at'] ?? $basePayload['invite_expires_at'] ?? '')) ?: 0;
            $inviteRemaining = $invTs > time() ? ($invTs - time()) : 0;
        }

        $out = $basePayload;
        $out['from_room_id'] = $fromRoom > 0 ? $fromRoom : null;
        $out['target_room_id'] = $targetRoom > 0 ? $targetRoom : null;
        $out['invite_id'] = $inviteId;
        $out['session_id'] = $inviteId;
        $out['invite_remaining_seconds'] = $inviteRemaining;

        if ($status !== 'invited' || $viewerRoomId <= 0) {
            $out['incoming'] = false;
            $out['can_accept'] = false;
            $out['role'] = null;
            return $out;
        }

        $isInvitee = ($targetRoom > 0 && $viewerRoomId === $targetRoom);
        $isInviter = ($fromRoom > 0 && $viewerRoomId === $fromRoom);

        if ($isInvitee) {
            $inviterId = (int) ($session['started_by'] ?? $basePayload['started_by'] ?? 0);
            $inviter = pk_mode_user_brief($conn, $inviterId);
            $out['incoming'] = true;
            $out['can_accept'] = true;
            $out['role'] = 'invitee';
            $out['room_id'] = $viewerRoomId;
            $out['target_room_id'] = $targetRoom > 0 ? $targetRoom : $viewerRoomId;
            $out['target_user_id'] = (string) ((int) ($basePayload['target_user_id'] ?? 0) > 0
                ? (int) $basePayload['target_user_id']
                : pk_mode_room_owner_id($conn, $targetRoom > 0 ? $targetRoom : $viewerRoomId));
            $out['invite_remaining_seconds'] = $inviteRemaining;
            $out['user_id'] = (string) $inviter['user_id'];
            $out['display_id'] = (string) $inviter['display_id'];
            $out['user_name'] = (string) $inviter['name'];
            $out['owner_name'] = (string) $inviter['name'];
            $out['name'] = (string) $inviter['name'];
            $out['profile_url'] = (string) $inviter['profile_url'];
            $out['inviter'] = [
                'user_id' => (string) $inviter['user_id'],
                'display_id' => (string) $inviter['display_id'],
                'user_name' => (string) $inviter['name'],
                'name' => (string) $inviter['name'],
                'profile_url' => (string) $inviter['profile_url'],
            ];
            $out['badge_label'] = 'PK Invite Incoming';
            return $out;
        }

        if ($isInviter) {
            $out['incoming'] = false;
            $out['can_accept'] = false;
            $out['role'] = 'inviter';
            $out['room_id'] = $viewerRoomId;
            $out['target_room_id'] = $targetRoom > 0 ? $targetRoom : null;
            $out['target_user_id'] = (string) ((int) ($basePayload['target_user_id'] ?? 0));
            $out['invite_remaining_seconds'] = $inviteRemaining;
            $out['badge_label'] = 'PK Invite Sent';
            unset($out['inviter']);
            return $out;
        }

        $out['incoming'] = false;
        $out['can_accept'] = false;
        $out['role'] = null;
        return $out;
    }
}

if (!function_exists('pk_mode_push_session')) {
    /**
     * Push to host + opponent rooms (seat WS + rooms WS), AND to owner user sockets
     * on rooms-list/global WS so invite reaches Home / other room / background.
     */
    function pk_mode_push_session(string $event, array $payload, array $session, ?mysqli $conn = null): void
    {
        $host = (int) ($session['room_id'] ?? $payload['room_id'] ?? 0);
        $opp = (int) ($session['opponent_room_id'] ?? $payload['opponent_room_id'] ?? 0);
        $status = (string) ($session['status'] ?? $payload['status'] ?? '');
        $inviterId = (int) ($session['started_by'] ?? $payload['started_by'] ?? 0);
        $inviteeId = (int) ($payload['target_user_id'] ?? 0);
        if ($inviteeId <= 0 && $conn instanceof mysqli && $opp > 0) {
            $inviteeId = pk_mode_room_owner_id($conn, $opp);
        }
        if ($inviterId <= 0 && $conn instanceof mysqli && $host > 0) {
            $inviterId = pk_mode_room_owner_id($conn, $host);
        }

        $userEvents = [
            'pk:invite', 'pk:accepted', 'pk:rejected', 'pk:invite_timeout',
            'pk:started', 'pk:status', 'pk:updated', 'pk:ended',
        ];
        $splitInvite = $conn instanceof mysqli
            && $status === 'invited'
            && in_array($event, ['pk:invite', 'pk:status'], true);

        if ($splitInvite) {
            $forHost = $host > 0 ? pk_mode_invite_perspective($conn, $payload, $session, $host) : $payload;
            $forOpp = $opp > 0 ? pk_mode_invite_perspective($conn, $payload, $session, $opp) : $payload;

            // Room-scoped (people already inside each room — seat + rooms broadcast)
            if ($host > 0) {
                $h = array_merge($forHost, ['event' => $event, 'room_id' => $host]);
                unset($h['deliver_to_user_id'], $h['target_user_ids']);
                pk_mode_push($event, $h);
            }
            if ($opp > 0 && $opp !== $host) {
                $o = array_merge($forOpp, ['event' => $event, 'room_id' => $opp]);
                unset($o['deliver_to_user_id'], $o['target_user_ids']);
                pk_mode_push($event, $o);
            }

            // User-scoped on rooms-list WS (Home / other room / background)
            if ($inviterId > 0) {
                pk_mode_push($event, array_merge($forHost, [
                    'event' => $event,
                    'room_id' => $host,
                    'deliver_to_user_id' => $inviterId,
                    'target_user_id' => $inviteeId > 0 ? (string) $inviteeId : ($forHost['target_user_id'] ?? ''),
                    'role' => 'inviter',
                ]));
            }
            if ($inviteeId > 0) {
                $inviteePayload = array_merge($forOpp, [
                    'event' => $event,
                    'room_id' => $opp,
                    'deliver_to_user_id' => $inviteeId,
                    'target_user_id' => (string) $inviteeId,
                    'target_room_id' => $opp,
                    'role' => 'invitee',
                ]);
                pk_mode_push($event, $inviteePayload);
                if ($event === 'pk:invite') {
                    pk_mode_fcm_invite($conn, $inviteeId, $inviteePayload);
                }
            }
            return;
        }

        $relativeEvents = ['pk:started', 'pk:updated', 'pk:status', 'pk:ended', 'pk:accepted'];
        $splitRelative = in_array($event, $relativeEvents, true) && $opp > 0;

        if ($splitRelative) {
            // Keep absolute gift-bar scores identical on both rooms; only my/opponent_* are relative.
            $baseScores = pk_mode_attach_score_fields($payload, $session);
            $forHost = pk_mode_attach_score_fields(
                pk_mode_apply_viewer_scores($baseScores, $session, $host),
                $session
            );
            $forOpp = pk_mode_attach_score_fields(
                pk_mode_apply_viewer_scores($baseScores, $session, $opp),
                $session
            );
            if ($host > 0) {
                $h = array_merge($forHost, ['event' => $event, 'room_id' => $host]);
                unset($h['deliver_to_user_id'], $h['target_user_ids'], $h['deliver_to_user_ids']);
                pk_mode_push($event, $h);
            }
            if ($opp > 0 && $opp !== $host) {
                $o = array_merge($forOpp, ['event' => $event, 'room_id' => $opp]);
                unset($o['deliver_to_user_id'], $o['target_user_ids'], $o['deliver_to_user_ids']);
                pk_mode_push($event, $o);
            }
            // Score ticks stay seat-only (above). Owner rooms-WS mirror only for lifecycle.
            if (in_array($event, ['pk:started', 'pk:ended', 'pk:accepted'], true)) {
                if ($inviterId > 0) {
                    pk_mode_push($event, array_merge($forHost, [
                        'event' => $event,
                        'room_id' => $host,
                        'deliver_to_user_id' => $inviterId,
                    ]));
                }
                if ($inviteeId > 0) {
                    pk_mode_push($event, array_merge($forOpp, [
                        'event' => $event,
                        'room_id' => $opp,
                        'deliver_to_user_id' => $inviteeId,
                        'target_user_id' => (string) $inviteeId,
                        'target_room_id' => $opp,
                    ]));
                }
            }
            return;
        }

        $base = array_merge($payload, ['event' => $event]);
        if ($host > 0) {
            $h = array_merge($base, ['room_id' => $host]);
            unset($h['deliver_to_user_id'], $h['target_user_ids']);
            pk_mode_push($event, $h);
        }
        if ($opp > 0 && $opp !== $host) {
            $o = array_merge($base, ['room_id' => $opp]);
            unset($o['deliver_to_user_id'], $o['target_user_ids']);
            pk_mode_push($event, $o);
        }
        if (in_array($event, $userEvents, true)) {
            if ($inviterId > 0) {
                pk_mode_push($event, array_merge($base, [
                    'room_id' => $host,
                    'deliver_to_user_id' => $inviterId,
                ]));
            }
            if ($inviteeId > 0) {
                pk_mode_push($event, array_merge($base, [
                    'room_id' => $opp,
                    'deliver_to_user_id' => $inviteeId,
                    'target_user_id' => (string) $inviteeId,
                    'target_room_id' => $opp,
                ]));
            }
        }
    }
}

if (!function_exists('pk_mode_session_payload')) {
    /**
     * @param int $viewerRoomId when >0, my_room_score / opponent_room_score are relative to this room
     */
    function pk_mode_session_payload(
        mysqli $conn,
        array $session,
        bool $withRanking = true,
        int $rankLimit = 50,
        int $viewerRoomId = 0
    ): array {
        $sessionId = (int) ($session['id'] ?? 0);
        $roomId = (int) ($session['room_id'] ?? 0);
        $opponentRoomId = (int) ($session['opponent_room_id'] ?? 0);
        $status = (string) ($session['status'] ?? 'ended');
        $endsAt = (string) ($session['ends_at'] ?? '');
        $endsTs = strtotime($endsAt) ?: 0;
        $now = time();
        $remaining = 0;
        $inviteRemaining = 0;
        if ($status === 'active' && $endsTs > $now) {
            $remaining = $endsTs - $now;
        }
        if ($status === 'invited') {
            $invTs = strtotime((string) ($session['invite_expires_at'] ?? '')) ?: 0;
            $inviteRemaining = $invTs > $now ? ($invTs - $now) : 0;
        }

        $ranking = $withRanking && $sessionId > 0 ? pk_mode_ranking($conn, $sessionId, $rankLimit) : [];
        $top3 = array_slice($ranking, 0, 3);
        $sideARanking = [];
        $sideBRanking = [];
        $scoreA = 0.0;
        $scoreB = 0.0;
        if ($withRanking && $sessionId > 0 && $opponentRoomId > 0) {
            $sideARanking = pk_mode_ranking($conn, $sessionId, $rankLimit, $roomId);
            $sideBRanking = pk_mode_ranking($conn, $sessionId, $rankLimit, $opponentRoomId);
            $scoreA = pk_mode_side_total($conn, $sessionId, $roomId);
            $scoreB = pk_mode_side_total($conn, $sessionId, $opponentRoomId);
        } elseif ($withRanking && $sessionId > 0) {
            $sideARanking = $ranking;
            $scoreA = pk_mode_side_total($conn, $sessionId, $roomId);
        }

        $sideA = $roomId > 0
            ? pk_mode_build_side($conn, $roomId, $scoreA, $sideARanking)
            : ['room_id' => 0, 'score' => 0, 'total_coins' => 0, 'top3' => [], 'ranking' => [], 'seats' => []];
        $sideB = $opponentRoomId > 0
            ? pk_mode_build_side($conn, $opponentRoomId, $scoreB, $sideBRanking)
            : null;

        $payload = [
            'pk_active' => $status === 'active',
            'session_id' => $sessionId,
            'invite_id' => $sessionId,
            'room_id' => $roomId,
            'opponent_room_id' => $opponentRoomId > 0 ? $opponentRoomId : null,
            'status' => $status,
            'pk_type' => (string) ($session['pk_type'] ?? 'match_invitation'),
            'duration_seconds' => (int) ($session['duration_seconds'] ?? pk_mode_duration_seconds()),
            'duration_options' => pk_mode_duration_options($conn),
            'started_by' => (int) ($session['started_by'] ?? 0),
            'started_at' => (string) ($session['started_at'] ?? ''),
            'ends_at' => $endsAt,
            'invite_expires_at' => $session['invite_expires_at'] ?? null,
            'invite_remaining_seconds' => $inviteRemaining,
            'ended_at' => $session['ended_at'] ?? null,
            'ended_by' => isset($session['ended_by']) ? (int) $session['ended_by'] : null,
            'end_reason' => $session['end_reason'] ?? null,
            'remaining_seconds' => $remaining,
            'result_display_seconds' => 15,
            'badge' => 'PK',
            'badge_label' => $status === 'active' ? 'PK Active' : ($status === 'invited' ? 'PK Invite' : 'PK Ended'),
            // Ranking rows = senders; side totals = sum of receiver coins credited per room.
            'ranking_rule' => 'receiver_coins_per_room_bar__sender_ranking',
            'score_metric' => 'receiver_coins',
            'top3' => $top3,
            'ranking' => $ranking,
            'winner' => $top3[0] ?? null,
            'my_room_score' => $scoreA,
            'opponent_room_score' => $scoreB,
            'side_a' => $sideA,
            'side_b' => $sideB,
            'pk_modes_coming_soon' => ['special_pk', 'game_pk', 'random_match'],
        ];

        if ($viewerRoomId > 0) {
            $payload = pk_mode_apply_viewer_scores($payload, $session, $viewerRoomId);
        }
        $payload = pk_mode_attach_score_fields($payload, $session);
        return $payload;
    }
}

if (!function_exists('pk_mode_start')) {
    /**
     * @return array{ok:bool,message:string,http?:int,data?:array}
     */
    function pk_mode_start(mysqli $conn, int $roomId, int $actorId, ?int $durationSeconds = null): array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'message' => 'room_id and user_id are required', 'http' => 400];
        }
        $roomCheck = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
        if ($roomCheck) {
            $roomCheck->bind_param('i', $roomId);
            $roomCheck->execute();
            $exists = $roomCheck->get_result()->num_rows > 0;
            $roomCheck->close();
            if (!$exists) {
                return ['ok' => false, 'message' => 'Room not found', 'http' => 404];
            }
        }
        if (!pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can start PK', 'http' => 403];
        }

        $active = pk_mode_active_session($conn, $roomId);
        $active = pk_mode_finalize_if_expired($conn, $active);
        if ($active && ($active['status'] ?? '') === 'active') {
            return [
                'ok' => false,
                'message' => 'PK already active on this room',
                'http' => 409,
                'data' => pk_mode_session_payload($conn, $active),
            ];
        }

        $duration = $durationSeconds !== null && $durationSeconds > 0
            ? $durationSeconds
            : pk_mode_duration_seconds();
        $startedAt = date('Y-m-d H:i:s');
        $endsAt = date('Y-m-d H:i:s', time() + $duration);

        $ins = $conn->prepare("
            INSERT INTO room_pk_sessions
                (room_id, started_by, status, duration_seconds, started_at, ends_at)
            VALUES (?, ?, 'active', ?, ?, ?)
        ");
        if (!$ins) {
            return ['ok' => false, 'message' => 'Database error', 'http' => 500];
        }
        $ins->bind_param('iiiss', $roomId, $actorId, $duration, $startedAt, $endsAt);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            return ['ok' => false, 'message' => 'Failed to start PK: ' . $err, 'http' => 500];
        }
        $sessionId = (int) $ins->insert_id;
        $ins->close();

        $session = pk_mode_fetch_session($conn, $sessionId);
        $payload = pk_mode_session_payload($conn, $session ?: [
            'id' => $sessionId,
            'room_id' => $roomId,
            'started_by' => $actorId,
            'status' => 'active',
            'duration_seconds' => $duration,
            'started_at' => $startedAt,
            'ends_at' => $endsAt,
        ]);

        pk_mode_push('pk:started', array_merge($payload, [
            'event' => 'pk:started',
            'room_id' => $roomId,
        ]));
        pk_mode_push('pk:status', array_merge($payload, [
            'event' => 'pk:status',
            'room_id' => $roomId,
        ]));

        return ['ok' => true, 'message' => 'PK started', 'data' => $payload];
    }
}

if (!function_exists('pk_mode_end_session')) {
    function pk_mode_end_session(mysqli $conn, int $sessionId, int $endedBy, string $reason): ?array
    {
        pk_mode_ensure_tables($conn);
        $session = pk_mode_fetch_session($conn, $sessionId);
        if (!$session) {
            return null;
        }
        if (($session['status'] ?? '') !== 'active') {
            return $session;
        }
        $endedAt = date('Y-m-d H:i:s');
        $endedByVal = $endedBy > 0 ? $endedBy : null;
        if ($endedByVal === null) {
            $upd = $conn->prepare("
                UPDATE room_pk_sessions
                SET status = 'ended', ended_at = ?, ended_by = NULL, end_reason = ?
                WHERE id = ? AND status = 'active'
            ");
            if ($upd) {
                $upd->bind_param('ssi', $endedAt, $reason, $sessionId);
                $upd->execute();
                $upd->close();
            }
        } else {
            $upd = $conn->prepare("
                UPDATE room_pk_sessions
                SET status = 'ended', ended_at = ?, ended_by = ?, end_reason = ?
                WHERE id = ? AND status = 'active'
            ");
            if ($upd) {
                $upd->bind_param('sisi', $endedAt, $endedByVal, $reason, $sessionId);
                $upd->execute();
                $upd->close();
            }
        }
        $session = pk_mode_fetch_session($conn, $sessionId);
        if ($session) {
            // Always include full ranking + absolute scores for result patti (never 0-0 if gifts happened)
            $payload = pk_mode_session_payload($conn, $session, true, 50, 0);
            $payload['status'] = 'ended';
            $payload = pk_mode_attach_score_fields($payload, $session);
            pk_mode_push_session('pk:ended', $payload, $session, $conn);
            pk_mode_push_session('pk:status', $payload, $session, $conn);
        }
        return $session;
    }
}

if (!function_exists('pk_mode_stop')) {
    /**
     * @return array{ok:bool,message:string,http?:int,data?:array}
     */
    function pk_mode_stop(mysqli $conn, int $roomId, int $actorId): array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'message' => 'room_id and user_id are required', 'http' => 400];
        }
        if (!pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can stop PK', 'http' => 403];
        }
        $active = pk_mode_active_session($conn, $roomId);
        $active = pk_mode_finalize_if_expired($conn, $active);
        if (!$active) {
            return ['ok' => false, 'message' => 'No active PK on this room', 'http' => 404];
        }
        if (($active['status'] ?? '') === 'invited') {
            $cancelled = pk_mode_reject_or_cancel_invite($conn, (int) $active['id'], $actorId, 'cancelled');
            return [
                'ok' => true,
                'message' => 'PK invite cancelled',
                'data' => pk_mode_session_payload($conn, $cancelled ?: $active),
            ];
        }
        if (($active['status'] ?? '') !== 'active') {
            return ['ok' => false, 'message' => 'No active PK on this room', 'http' => 404];
        }
        $ended = pk_mode_end_session($conn, (int) $active['id'], $actorId, 'manual');
        $data = pk_mode_session_payload($conn, $ended ?: $active, true, 50, 0);
        if (is_array($ended)) {
            $data['status'] = 'ended';
            $data = pk_mode_attach_score_fields($data, $ended);
        }
        return [
            'ok' => true,
            'message' => 'PK stopped',
            'data' => $data,
        ];
    }
}

if (!function_exists('pk_mode_status')) {
    /**
     * @return array{ok:bool,message:string,data:array}
     */
    function pk_mode_status(mysqli $conn, int $roomId): array
    {
        pk_mode_ensure_tables($conn);
        $pkEnabled = pk_mode_is_enabled($conn, $roomId);
        $durationOptions = pk_mode_duration_options($conn);
        $active = pk_mode_active_session($conn, $roomId);
        $active = pk_mode_finalize_if_expired($conn, $active);
        if ($active && in_array(($active['status'] ?? ''), ['active', 'invited'], true)) {
            $payload = pk_mode_session_payload($conn, $active, true, 50, $roomId);
            $payload['pk_enabled'] = $pkEnabled;
            $payload['duration_options'] = $durationOptions;
            if (($active['status'] ?? '') === 'invited') {
                $payload = pk_mode_invite_perspective($conn, $payload, $active, $roomId);
            }
            return [
                'ok' => true,
                'message' => ($active['status'] ?? '') === 'invited' ? 'PK invite pending' : 'PK active',
                'data' => $payload,
            ];
        }
        // Last ended session (for result screen)
        $stmt = $conn->prepare("
            SELECT * FROM room_pk_sessions
            WHERE room_id = ? OR opponent_room_id = ?
            ORDER BY id DESC LIMIT 1
        ");
        $last = null;
        if ($stmt) {
            $stmt->bind_param('ii', $roomId, $roomId);
            $stmt->execute();
            $last = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }
        if ($last) {
            $payload = pk_mode_session_payload($conn, $last, true, 50, $roomId);
            $payload['pk_enabled'] = $pkEnabled;
            $payload['duration_options'] = $durationOptions;
            return [
                'ok' => true,
                'message' => 'PK not active',
                'data' => $payload,
            ];
        }
        return [
            'ok' => true,
            'message' => 'No PK session',
            'data' => [
                'pk_active' => false,
                'pk_enabled' => $pkEnabled,
                'session_id' => 0,
                'room_id' => $roomId,
                'opponent_room_id' => null,
                'status' => 'none',
                'remaining_seconds' => 0,
                'invite_remaining_seconds' => 0,
                'duration_options' => $durationOptions,
                'badge' => null,
                'badge_label' => null,
                'top3' => [],
                'ranking' => [],
                'winner' => null,
                'result_display_seconds' => 15,
                'ranking_rule' => 'sender_coins_only',
                'pk_modes_coming_soon' => ['special_pk', 'game_pk', 'random_match'],
            ],
        ];
    }
}

if (!function_exists('pk_mode_credit_sender')) {
    /**
     * After a successful gift in either PK room.
     * Side score = coins RECEIVED in that room (receiver share / gift value).
     * Ranking rows are still keyed by sender (top contributors) with room_id.
     *
     * @return array|null updated pk payload or null if no active PK
     */
    function pk_mode_credit_sender(mysqli $conn, int $roomId, int $senderId, float $coinsSent, int $giftCount = 1): ?array
    {
        if ($roomId <= 0 || $senderId <= 0 || $coinsSent <= 0) {
            return null;
        }
        pk_mode_ensure_tables($conn);
        $active = pk_mode_active_session($conn, $roomId);
        $active = pk_mode_finalize_if_expired($conn, $active);
        if (!$active || ($active['status'] ?? '') !== 'active') {
            return null;
        }
        $sessionId = (int) $active['id'];
        $giftCount = max(1, $giftCount);
        $ins = $conn->prepare("
            INSERT INTO room_pk_scores (session_id, room_id, sender_id, coins_sent, gift_count, updated_at)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                coins_sent = coins_sent + VALUES(coins_sent),
                gift_count = gift_count + VALUES(gift_count),
                updated_at = NOW()
        ");
        if (!$ins) {
            return null;
        }
        $ins->bind_param('iiidi', $sessionId, $roomId, $senderId, $coinsSent, $giftCount);
        $ins->execute();
        $ins->close();

        // Absolute scores for BOTH rooms (gift bar) — never viewer-relative zeros
        $payload = pk_mode_session_payload($conn, $active, true, 50, 0);
        $payload = pk_mode_attach_score_fields($payload, $active);
        $fromRoom = (int) ($active['room_id'] ?? 0);
        $targetRoom = (int) ($active['opponent_room_id'] ?? 0);
        $updatePayload = array_merge($payload, [
            'last_sender_id' => $senderId,
            'last_coins_added' => round($coinsSent, 2),
            'gift_room_id' => $roomId,
            'from_room_id' => $fromRoom,
            'target_room_id' => $targetRoom > 0 ? $targetRoom : null,
        ]);
        // Push identical absolute scores to both rooms (+ user sockets via push_session)
        pk_mode_push_session('pk:updated', $updatePayload, $active, $conn);
        return $updatePayload;
    }
}

if (!function_exists('pk_mode_active_map')) {
    /**
     * room_id => compact badge payload for room lists.
     * @return array<int,array>
     */
    function pk_mode_active_map(mysqli $conn, array $roomIds): array
    {
        pk_mode_ensure_tables($conn);
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds))));
        if ($roomIds === []) {
            return [];
        }
        // Expire due sessions first (best-effort)
        @$conn->query("
            UPDATE room_pk_sessions
            SET status = 'ended', ended_at = NOW(), end_reason = 'timer'
            WHERE status = 'active' AND ends_at <= NOW()
        ");

        $in = implode(',', $roomIds);
        $res = @$conn->query("
            SELECT id, room_id, opponent_room_id, ends_at, started_at, duration_seconds, status
            FROM room_pk_sessions
            WHERE status = 'active'
              AND (room_id IN ($in) OR opponent_room_id IN ($in))
        ");
        $map = [];
        if ($res) {
            $now = time();
            while ($row = $res->fetch_assoc()) {
                $endsTs = strtotime((string) $row['ends_at']) ?: 0;
                $badge = [
                    'pk_active' => true,
                    'session_id' => (int) $row['id'],
                    'badge' => 'PK',
                    'badge_label' => 'PK Active',
                    'ends_at' => (string) $row['ends_at'],
                    'remaining_seconds' => max(0, $endsTs - $now),
                    'opponent_room_id' => isset($row['opponent_room_id']) ? (int) $row['opponent_room_id'] : null,
                ];
                $rid = (int) $row['room_id'];
                $map[$rid] = $badge;
                $oid = (int) ($row['opponent_room_id'] ?? 0);
                if ($oid > 0) {
                    $map[$oid] = array_merge($badge, ['opponent_room_id' => $rid]);
                }
            }
        }
        return $map;
    }
}

if (!function_exists('pk_mode_attach_to_room_rows')) {
    /** Mutates room list rows with pk_active / pk_enabled / badge fields. */
    function pk_mode_attach_to_room_rows(mysqli $conn, array &$rooms): void
    {
        if ($rooms === []) {
            return;
        }
        pk_mode_ensure_tables($conn);
        $ids = [];
        foreach ($rooms as $r) {
            $id = (int) ($r['id'] ?? $r['room_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $enabledMap = [];
        if ($ids !== []) {
            $in = implode(',', array_map('intval', $ids));
            $res = @$conn->query("SELECT room_id, pk_enabled FROM room_pk_settings WHERE room_id IN ({$in})");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $enabledMap[(int) $row['room_id']] = ((int) $row['pk_enabled'] === 1);
                }
            }
        }
        $map = pk_mode_active_map($conn, $ids);
        foreach ($rooms as &$r) {
            $id = (int) ($r['id'] ?? $r['room_id'] ?? 0);
            $r['pk_enabled'] = ($id > 0 && !empty($enabledMap[$id]));
            if ($id > 0 && isset($map[$id])) {
                $r['pk_active'] = true;
                $r['pk_badge'] = $map[$id]['badge'];
                $r['pk_badge_label'] = $map[$id]['badge_label'];
                $r['pk_session_id'] = $map[$id]['session_id'];
                $r['pk_ends_at'] = $map[$id]['ends_at'];
                $r['pk_remaining_seconds'] = $map[$id]['remaining_seconds'];
            } else {
                $r['pk_active'] = false;
                $r['pk_badge'] = null;
                $r['pk_badge_label'] = null;
                $r['pk_session_id'] = 0;
                $r['pk_ends_at'] = null;
                $r['pk_remaining_seconds'] = 0;
            }
        }
        unset($r);
    }
}

if (!function_exists('pk_mode_is_enabled')) {
    function pk_mode_is_enabled(mysqli $conn, int $roomId): bool
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT COALESCE(pk_enabled, 0) AS pk_enabled FROM room_pk_settings WHERE room_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? ((int) $row['pk_enabled'] === 1) : false;
    }
}

if (!function_exists('pk_mode_set_enabled')) {
    /** @return array{ok:bool,message:string,http?:int,data?:array} */
    function pk_mode_set_enabled(mysqli $conn, int $roomId, int $actorId, bool $enabled): array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'message' => 'room_id and user_id are required', 'http' => 400];
        }
        if (!pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can enable PK', 'http' => 403];
        }
        $val = $enabled ? 1 : 0;
        $stmt = $conn->prepare("
            INSERT INTO room_pk_settings (room_id, pk_enabled, updated_by)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE pk_enabled = VALUES(pk_enabled), updated_by = VALUES(updated_by)
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error', 'http' => 500];
        }
        $stmt->bind_param('iii', $roomId, $val, $actorId);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['ok' => false, 'message' => 'Failed to update pk_enabled', 'http' => 500];
        }
        $stmt->close();
        // Person who toggled PK (owner OR admin) — same identity used in invite list
        $who = pk_mode_user_brief($conn, $actorId);
        $displayId = '';
        $uidStmt = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($uidStmt) {
            $uidStmt->bind_param('i', $actorId);
            $uidStmt->execute();
            $uidRow = $uidStmt->get_result()->fetch_assoc();
            $uidStmt->close();
            $displayId = trim((string) ($uidRow['unique_user_id'] ?? ''));
        }
        if ($displayId === '') {
            $displayId = (string) $actorId;
        }
        return [
            'ok' => true,
            'message' => $enabled ? 'PK enabled' : 'PK disabled',
            'data' => [
                'room_id' => $roomId,
                'pk_enabled' => $enabled,
                'enabled_by' => [
                    'user_id' => (string) $actorId,
                    'display_id' => $displayId,
                    'name' => (string) ($who['name'] ?? ''),
                    'owner_name' => (string) ($who['name'] ?? ''),
                    'user_name' => (string) ($who['name'] ?? ''),
                    'profile_url' => (string) ($who['profile_url'] ?? ''),
                ],
                'duration_options' => pk_mode_duration_options($conn),
            ],
        ];
    }
}

if (!function_exists('pk_mode_room_country')) {
    function pk_mode_room_country(mysqli $conn, int $roomId): string
    {
        if ($roomId <= 0) {
            return '';
        }
        $sql = "
            SELECT COALESCE(NULLIF(TRIM(u.country), ''), '') AS country
            FROM rooms r
            LEFT JOIN users u ON u.id = COALESCE(NULLIF(r.host_user_id, 0), r.creator_id)
            WHERE r.id = ?
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return '';
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return strtoupper(trim((string) ($row['country'] ?? '')));
    }
}

if (!function_exists('pk_mode_room_busy')) {
    function pk_mode_room_busy(mysqli $conn, int $roomId): bool
    {
        $s = pk_mode_active_session($conn, $roomId);
        $s = pk_mode_finalize_if_expired($conn, $s);
        return $s && in_array(($s['status'] ?? ''), ['active', 'invited'], true);
    }
}

if (!function_exists('pk_mode_list_opponents')) {
    /**
     * One row per other room with pk_enabled=1: the user who ran enable_pk
     * (room_pk_settings.updated_by). Not room title / not random participants.
     * Live + same country (when known), not already in PK/invite, not my room.
     * @return array{ok:bool,message:string,data?:array,http?:int}
     */
    function pk_mode_list_opponents(mysqli $conn, int $roomId, int $actorId, ?string $country = null): array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'message' => 'room_id and user_id are required', 'http' => 400];
        }
        if (!pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can list PK opponents', 'http' => 403];
        }
        $countryFilter = strtoupper(trim((string) $country));
        if ($countryFilter === '') {
            $countryFilter = pk_mode_room_country($conn, $roomId);
        }

        if (is_file(__DIR__ . '/room_country_helper.php')) {
            require_once __DIR__ . '/room_country_helper.php';
        }
        $activeWhere = function_exists('room_list_active_where_sql')
            ? ('(' . room_list_active_where_sql('r')
                . " OR LOWER(COALESCE(r.status,'')) IN ('open','active','live')"
                . " OR LOWER(COALESCE(r.room_status,'')) IN ('open','active','live'))")
            : "(LOWER(COALESCE(r.status, '')) IN ('open','active','live') OR LOWER(COALESCE(r.room_status, '')) IN ('open','active','live'))";

        // Person = who called enable_pk (updated_by). Legacy rows with NULL updated_by
        // fall back to room host/creator only if that user still can control the room.
        $enablerExpr = 'COALESCE(NULLIF(s.updated_by, 0), NULLIF(r.host_user_id, 0), NULLIF(r.creator_id, 0), 0)';

        $buildSql = static function (bool $requireLive) use ($activeWhere, $countryFilter, $enablerExpr): string {
            $sql = "
                SELECT r.id AS room_id,
                       {$enablerExpr} AS enabler_id,
                       u.name, u.username, u.profile_url, u.unique_user_id, u.country
                FROM room_pk_settings s
                INNER JOIN rooms r ON r.id = s.room_id
                INNER JOIN users u ON u.id = {$enablerExpr}
                WHERE s.pk_enabled = 1
                  AND r.id <> ?
                  AND {$enablerExpr} > 0
            ";
            if ($requireLive) {
                $sql .= " AND {$activeWhere} ";
            }
            if ($countryFilter !== '') {
                // Strict same-country: blank country does NOT leak into other countries
                $sql .= " AND UPPER(TRIM(COALESCE(u.country, ''))) = ? ";
            }
            $sql .= " ORDER BY r.id DESC LIMIT 100";
            return $sql;
        };

        $fetch = static function (mysqli $conn, string $sql, int $roomId, string $countryFilter) {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return [null, $conn->error];
            }
            if ($countryFilter !== '' && substr_count($sql, '?') >= 2) {
                $stmt->bind_param('is', $roomId, $countryFilter);
            } else {
                $stmt->bind_param('i', $roomId);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
            return [$rows, null];
        };

        [$rows, $err] = $fetch($conn, $buildSql(true), $roomId, $countryFilter);
        if ($rows === null) {
            $sqlMin = "
                SELECT r.id AS room_id,
                       COALESCE(NULLIF(s.updated_by, 0), NULLIF(r.creator_id, 0), 0) AS enabler_id,
                       u.name, u.username, u.profile_url, u.unique_user_id, u.country
                FROM room_pk_settings s
                INNER JOIN rooms r ON r.id = s.room_id
                INNER JOIN users u ON u.id = COALESCE(NULLIF(s.updated_by, 0), r.creator_id)
                WHERE s.pk_enabled = 1
                  AND r.id <> ?
                  AND COALESCE(NULLIF(s.updated_by, 0), NULLIF(r.creator_id, 0), 0) > 0
                ORDER BY r.id DESC LIMIT 100
            ";
            [$rows, $err] = $fetch($conn, $sqlMin, $roomId, '');
            if ($rows === null) {
                return ['ok' => false, 'message' => 'Database error: ' . ($err ?: $conn->error), 'http' => 500];
            }
        } elseif ($rows === []) {
            [$rows2] = $fetch($conn, $buildSql(false), $roomId, $countryFilter);
            if (is_array($rows2) && $rows2 !== []) {
                $rows = $rows2;
            }
        }

        $list = [];
        foreach ($rows as $row) {
            $enablerId = (int) ($row['enabler_id'] ?? 0);
            $rid = (int) $row['room_id'];
            if ($enablerId <= 0 || pk_mode_room_busy($conn, $rid)) {
                continue;
            }
            // Must still be owner/admin of that room (admin who enabled, or legacy host)
            if (!pk_mode_can_control($conn, $rid, $enablerId)) {
                continue;
            }
            $displayId = $row['unique_user_id'];
            $displayId = ($displayId !== null && $displayId !== '') ? (string) $displayId : (string) $enablerId;
            $personName = (string) ($row['name'] ?: $row['username'] ?: $enablerId);
            $avatar = (string) ($row['profile_url'] ?? '');
            if ($avatar !== '' && strpos($avatar, 'http') !== 0 && is_file(__DIR__ . '/shaheen_public_url.php')) {
                require_once __DIR__ . '/shaheen_public_url.php';
                if (function_exists('shaheen_public_url')) {
                    $abs = shaheen_public_url($avatar);
                    if ($abs) {
                        $avatar = (string) $abs;
                    }
                }
            }
            $list[] = [
                'user_id' => (string) $enablerId,
                'display_id' => $displayId,
                'uid' => $displayId,
                'name' => $personName,
                'owner_name' => $personName,
                'user_name' => $personName,
                'username' => (string) ($row['username'] ?? ''),
                'profile_url' => $avatar,
                'room_id' => (string) $rid,
                'pk_enabled' => true,
                'country' => strtoupper(trim((string) ($row['country'] ?? ''))),
            ];
        }
        return [
            'ok' => true,
            'message' => 'PK opponents',
            'data' => [
                'room_id' => (string) $roomId,
                'country' => $countryFilter,
                'opponents' => $list,
                'count' => count($list),
                'duration_options' => pk_mode_duration_options($conn),
            ],
        ];
    }
}

if (!function_exists('pk_mode_expire_invite')) {
    function pk_mode_expire_invite(mysqli $conn, int $sessionId): ?array
    {
        $session = pk_mode_fetch_session($conn, $sessionId);
        if (!$session || ($session['status'] ?? '') !== 'invited') {
            return $session;
        }
        $upd = $conn->prepare("
            UPDATE room_pk_sessions
            SET status = 'expired', ended_at = NOW(), end_reason = 'invite_timeout'
            WHERE id = ? AND status = 'invited'
        ");
        if ($upd) {
            $upd->bind_param('i', $sessionId);
            $upd->execute();
            $upd->close();
        }
        $session = pk_mode_fetch_session($conn, $sessionId);
        if ($session) {
            $payload = pk_mode_session_payload($conn, $session);
            pk_mode_push_session('pk:invite_timeout', $payload, $session, $conn);
            pk_mode_push_session('pk:status', $payload, $session, $conn);
        }
        return $session;
    }
}

if (!function_exists('pk_mode_reject_or_cancel_invite')) {
    function pk_mode_reject_or_cancel_invite(mysqli $conn, int $sessionId, int $actorId, string $reason = 'rejected'): ?array
    {
        $session = pk_mode_fetch_session($conn, $sessionId);
        if (!$session || ($session['status'] ?? '') !== 'invited') {
            return $session;
        }
        $upd = $conn->prepare("
            UPDATE room_pk_sessions
            SET status = ?, ended_at = NOW(), ended_by = ?, end_reason = ?
            WHERE id = ? AND status = 'invited'
        ");
        $status = $reason === 'cancelled' ? 'cancelled' : 'rejected';
        if ($upd) {
            $upd->bind_param('sisi', $status, $actorId, $reason, $sessionId);
            $upd->execute();
            $upd->close();
        }
        $session = pk_mode_fetch_session($conn, $sessionId);
        if ($session) {
            $payload = pk_mode_session_payload($conn, $session);
            $event = $reason === 'cancelled' ? 'pk:rejected' : 'pk:rejected';
            pk_mode_push_session($event, $payload, $session, $conn);
            pk_mode_push_session('pk:status', $payload, $session, $conn);
        }
        return $session;
    }
}

if (!function_exists('pk_mode_invite')) {
    /** @return array{ok:bool,message:string,http?:int,data?:array} */
    function pk_mode_invite(
        mysqli $conn,
        int $roomId,
        int $actorId,
        int $targetUserId,
        int $targetRoomId,
        ?int $durationSeconds = null
    ): array {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0 || $targetRoomId <= 0) {
            return ['ok' => false, 'message' => 'user_id, room_id, target_room_id required', 'http' => 400];
        }
        if ($roomId === $targetRoomId) {
            return ['ok' => false, 'message' => 'Cannot invite your own room', 'http' => 400];
        }
        if (!pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can invite', 'http' => 403];
        }
        if (!pk_mode_is_enabled($conn, $roomId) || !pk_mode_is_enabled($conn, $targetRoomId)) {
            return ['ok' => false, 'message' => 'Both rooms must have PK enabled', 'http' => 400];
        }
        if ($targetUserId > 0 && !pk_mode_can_control($conn, $targetRoomId, $targetUserId)) {
            // soft check — still allow if target_user is owner of that room
            $ownerStmt = $conn->prepare('SELECT COALESCE(NULLIF(host_user_id,0), creator_id) AS oid FROM rooms WHERE id = ? LIMIT 1');
            $ownerId = 0;
            if ($ownerStmt) {
                $ownerStmt->bind_param('i', $targetRoomId);
                $ownerStmt->execute();
                $or = $ownerStmt->get_result()->fetch_assoc();
                $ownerStmt->close();
                $ownerId = (int) ($or['oid'] ?? 0);
            }
            if ($ownerId > 0 && $ownerId !== $targetUserId) {
                return ['ok' => false, 'message' => 'target_user_id is not owner/admin of target room', 'http' => 400];
            }
        }
        $myCountry = pk_mode_room_country($conn, $roomId);
        $theirCountry = pk_mode_room_country($conn, $targetRoomId);
        if ($myCountry !== '' && $theirCountry !== '' && $myCountry !== $theirCountry) {
            return ['ok' => false, 'message' => 'Opponent must be same country', 'http' => 400];
        }
        if (pk_mode_room_busy($conn, $roomId) || pk_mode_room_busy($conn, $targetRoomId)) {
            return ['ok' => false, 'message' => 'Room already in PK or invite', 'http' => 409];
        }
        $options = pk_mode_duration_options($conn);
        $duration = $durationSeconds !== null && $durationSeconds > 0 ? $durationSeconds : ($options[0] ?? 300);
        if (!in_array($duration, $options, true)) {
            // allow any from options or closest — still accept if in list; else use default first
            if (!in_array($duration, $options, true)) {
                $duration = (int) ($options[0] ?? 300);
            }
        }
        $inviteSec = pk_mode_invite_timeout_seconds();
        $now = date('Y-m-d H:i:s');
        $inviteExp = date('Y-m-d H:i:s', time() + $inviteSec);
        // Placeholder ends_at = invite expiry until accepted
        $ins = $conn->prepare("
            INSERT INTO room_pk_sessions
                (room_id, opponent_room_id, started_by, status, pk_type, duration_seconds, started_at, ends_at, invite_expires_at)
            VALUES (?, ?, ?, 'invited', 'match_invitation', ?, ?, ?, ?)
        ");
        if (!$ins) {
            return ['ok' => false, 'message' => 'Database error', 'http' => 500];
        }
        $ins->bind_param('iiiisss', $roomId, $targetRoomId, $actorId, $duration, $now, $inviteExp, $inviteExp);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            return ['ok' => false, 'message' => 'Failed to create invite: ' . $err, 'http' => 500];
        }
        $sessionId = (int) $ins->insert_id;
        $ins->close();
        $session = pk_mode_fetch_session($conn, $sessionId);
        $sessionRow = $session ?: [
            'id' => $sessionId,
            'room_id' => $roomId,
            'opponent_room_id' => $targetRoomId,
            'started_by' => $actorId,
            'status' => 'invited',
            'duration_seconds' => $duration,
            'started_at' => $now,
            'ends_at' => $inviteExp,
            'invite_expires_at' => $inviteExp,
            'pk_type' => 'match_invitation',
        ];
        $base = pk_mode_session_payload($conn, $sessionRow);
        $base['target_user_id'] = $targetUserId > 0 ? $targetUserId : pk_mode_room_owner_id($conn, $targetRoomId);
        // Different socket payloads per room — invitee gets incoming/can_accept
        pk_mode_push_session('pk:invite', $base, $sessionRow, $conn);
        pk_mode_push_session('pk:status', $base, $sessionRow, $conn);
        // HTTP response = inviter perspective (caller)
        $forInviter = pk_mode_invite_perspective($conn, $base, $sessionRow, $roomId);
        $forInviter['target_user_id'] = $base['target_user_id'];
        return ['ok' => true, 'message' => 'PK invite sent', 'data' => $forInviter];
    }
}

if (!function_exists('pk_mode_accept')) {
    /** @return array{ok:bool,message:string,http?:int,data?:array} */
    function pk_mode_accept(mysqli $conn, int $roomId, int $actorId, int $sessionId): array
    {
        pk_mode_ensure_tables($conn);
        if ($roomId <= 0 || $actorId <= 0 || $sessionId <= 0) {
            return ['ok' => false, 'message' => 'user_id, room_id, session_id required', 'http' => 400];
        }
        $session = pk_mode_fetch_session($conn, $sessionId);
        $session = pk_mode_finalize_if_expired($conn, $session);
        if (!$session || ($session['status'] ?? '') !== 'invited') {
            return ['ok' => false, 'message' => 'Invite not found or expired', 'http' => 404];
        }
        $host = (int) $session['room_id'];
        $opp = (int) ($session['opponent_room_id'] ?? 0);
        if ($roomId !== $opp && $roomId !== $host) {
            return ['ok' => false, 'message' => 'Room not part of this invite', 'http' => 403];
        }
        // Target room owner/admin accepts (prefer opponent room)
        $acceptRoom = $opp > 0 ? $opp : $roomId;
        if (!pk_mode_can_control($conn, $acceptRoom, $actorId) && !pk_mode_can_control($conn, $roomId, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can accept', 'http' => 403];
        }
        $duration = (int) ($session['duration_seconds'] ?? 300);
        $startedAt = date('Y-m-d H:i:s');
        $endsAt = date('Y-m-d H:i:s', time() + $duration);
        $upd = $conn->prepare("
            UPDATE room_pk_sessions
            SET status = 'active', started_at = ?, ends_at = ?, invite_expires_at = NULL
            WHERE id = ? AND status = 'invited'
        ");
        if (!$upd) {
            return ['ok' => false, 'message' => 'Database error', 'http' => 500];
        }
        $upd->bind_param('ssi', $startedAt, $endsAt, $sessionId);
        if (!$upd->execute() || $upd->affected_rows < 1) {
            $upd->close();
            return ['ok' => false, 'message' => 'Failed to accept invite', 'http' => 409];
        }
        $upd->close();
        $session = pk_mode_fetch_session($conn, $sessionId);
        $payload = pk_mode_session_payload($conn, $session ?: []);
        pk_mode_push_session('pk:accepted', $payload, $session ?: [], $conn);
        pk_mode_push_session('pk:started', $payload, $session ?: [], $conn);
        pk_mode_push_session('pk:status', $payload, $session ?: [], $conn);
        return ['ok' => true, 'message' => 'PK started (both rooms)', 'data' => $payload];
    }
}

if (!function_exists('pk_mode_reject')) {
    /** @return array{ok:bool,message:string,http?:int,data?:array} */
    function pk_mode_reject(mysqli $conn, int $roomId, int $actorId, int $sessionId): array
    {
        pk_mode_ensure_tables($conn);
        if ($sessionId <= 0) {
            return ['ok' => false, 'message' => 'session_id / invite_id required', 'http' => 400];
        }
        $session = pk_mode_fetch_session($conn, $sessionId);
        if (!$session || ($session['status'] ?? '') !== 'invited') {
            return ['ok' => false, 'message' => 'Invite not found', 'http' => 404];
        }
        $host = (int) $session['room_id'];
        $opp = (int) ($session['opponent_room_id'] ?? 0);
        if ($roomId > 0 && $roomId !== $host && $roomId !== $opp) {
            return ['ok' => false, 'message' => 'Room not part of this invite', 'http' => 403];
        }
        if (!pk_mode_can_control($conn, $opp > 0 ? $opp : $host, $actorId)
            && !pk_mode_can_control($conn, $host, $actorId)) {
            return ['ok' => false, 'message' => 'Only room owner or admin can reject', 'http' => 403];
        }
        $ended = pk_mode_reject_or_cancel_invite($conn, $sessionId, $actorId, 'rejected');
        return [
            'ok' => true,
            'message' => 'PK invite rejected',
            'data' => pk_mode_session_payload($conn, $ended ?: $session),
        ];
    }
}
