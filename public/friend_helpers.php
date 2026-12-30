<?php
/**
 * Friend requests + mutual friendships.
 * Tables: friend_requests, friendships.
 */

if (!function_exists('friend_ensure_schema')) {
    function friend_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS friend_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                from_user_id INT UNSIGNED NOT NULL,
                to_user_id INT UNSIGNED NOT NULL,
                status ENUM('pending','accepted','rejected','cancelled') NOT NULL DEFAULT 'pending',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_friend_req_pair (from_user_id, to_user_id),
                KEY idx_friend_req_to_status (to_user_id, status),
                KEY idx_friend_req_from_status (from_user_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS friendships (
                user_id INT UNSIGNED NOT NULL,
                friend_user_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, friend_user_id),
                KEY idx_friendships_friend (friend_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('friend_public_media_url')) {
    function friend_public_media_url(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $base = '';
        if (defined('APP_BASE_URL')) {
            $base = rtrim((string) APP_BASE_URL, '/');
        }
        if ($base === '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if ($host !== '') {
                $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                $base = ($https ? 'https' : 'http') . '://' . $host;
            }
        }
        if ($base === '') {
            return $path;
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('friend_iso_datetime')) {
    function friend_iso_datetime(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0000-00-00 00:00:00') {
            return gmdate('Y-m-d\TH:i:s\Z');
        }
        $ts = strtotime($raw);
        if ($ts === false || $ts <= 0) {
            return gmdate('Y-m-d\TH:i:s\Z');
        }
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}

if (!function_exists('friend_load_user')) {
    function friend_load_user(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, username, name, profile_url FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            $stmt = $conn->prepare('SELECT id, username, profile_url FROM users WHERE id = ? LIMIT 1');
        }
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

if (!function_exists('friend_user_card')) {
    function friend_user_card(mysqli $conn, int $userId, ?array $row = null): array
    {
        if ($row === null) {
            $row = friend_load_user($conn, $userId) ?: [];
        }
        $name = trim((string) ($row['name'] ?? ''));
        $username = trim((string) ($row['username'] ?? ''));
        if ($name === '') {
            $name = $username !== '' ? $username : ('User ' . $userId);
        }
        return [
            'user_id' => $userId,
            'name' => $name,
            'username' => $username,
            'profile_url' => friend_public_media_url($row['profile_url'] ?? null),
        ];
    }
}

if (!function_exists('friend_are_friends')) {
    function friend_are_friends(mysqli $conn, int $userA, int $userB): bool
    {
        if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
            return false;
        }
        friend_ensure_schema($conn);
        $stmt = $conn->prepare('
            SELECT 1 FROM friendships
            WHERE user_id = ? AND friend_user_id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $userA, $userB);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if (!$ok) {
            return false;
        }
        // Mutual required
        $stmt = $conn->prepare('
            SELECT 1 FROM friendships
            WHERE user_id = ? AND friend_user_id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $userB, $userA);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('friend_users_blocked')) {
    function friend_users_blocked(mysqli $conn, int $userA, int $userB): bool
    {
        if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
            return false;
        }
        try {
            $stmt = $conn->prepare('
                SELECT 1 FROM chat_blocked_users
                WHERE (user_id = ? AND blocked_user_id = ?)
                   OR (user_id = ? AND blocked_user_id = ?)
                LIMIT 1
            ');
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('iiii', $userA, $userB, $userB, $userA);
            $stmt->execute();
            $blocked = $stmt->get_result()->fetch_assoc() !== null;
            $stmt->close();
            return $blocked;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('friend_can_send_dm')) {
    /**
     * Mutual friends, active CP partners, or active coin-seller DMs.
     * Protected system peers are exempt. Blocked pairs cannot chat.
     */
    function friend_can_send_dm(mysqli $conn, int $senderId, int $receiverId): bool
    {
        if ($senderId <= 0 || $receiverId <= 0 || $senderId === $receiverId) {
            return false;
        }
        if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
            require_once __DIR__ . '/chat_realtime_helper.php';
            if (function_exists('chat_is_protected_system_peer')
                && (chat_is_protected_system_peer($conn, $senderId)
                    || chat_is_protected_system_peer($conn, $receiverId))) {
                return true;
            }
        }
        if (friend_users_blocked($conn, $senderId, $receiverId)) {
            return false;
        }
        if (is_file(__DIR__ . '/coin_seller_helpers.php')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
            if (function_exists('coin_seller_dm_bypass')
                && coin_seller_dm_bypass($conn, $senderId, $receiverId)) {
                return true;
            }
        }
        if (friend_are_friends($conn, $senderId, $receiverId)) {
            return true;
        }

        // CP acceptance is mutual consent to chat, even without a friend request.
        $userA = min($senderId, $receiverId);
        $userB = max($senderId, $receiverId);
        $stmt = $conn->prepare("SELECT 1 FROM cp_relationships r
            WHERE r.user_a_id = ? AND r.user_b_id = ? AND r.status = 'active'
              AND NOT EXISTS (
                  SELECT 1 FROM chat_blocked_users b
                  WHERE (b.user_id = r.user_a_id AND b.blocked_user_id = r.user_b_id)
                     OR (b.user_id = r.user_b_id AND b.blocked_user_id = r.user_a_id)
              )
            LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $userA, $userB);
        $stmt->execute();
        $isPartner = $stmt->get_result()->fetch_assoc() !== null;
        $stmt->close();
        return $isPartner;
    }
}

if (!function_exists('friend_find_pending')) {
    function friend_find_pending(mysqli $conn, int $fromUserId, int $toUserId): ?array
    {
        $stmt = $conn->prepare("
            SELECT id, from_user_id, to_user_id, status, created_at, updated_at
            FROM friend_requests
            WHERE from_user_id = ? AND to_user_id = ? AND status = 'pending'
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $fromUserId, $toUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('friend_get_request')) {
    function friend_get_request(mysqli $conn, int $requestId): ?array
    {
        if ($requestId <= 0) {
            return null;
        }
        $stmt = $conn->prepare("
            SELECT id, from_user_id, to_user_id, status, created_at, updated_at
            FROM friend_requests WHERE id = ? LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('friend_relation_status')) {
    /**
     * @return array{status:string,request_id:?int}
     */
    function friend_relation_status(mysqli $conn, int $me, int $other): array
    {
        friend_ensure_schema($conn);
        if ($me <= 0 || $other <= 0 || $me === $other) {
            return ['status' => 'none', 'request_id' => null];
        }
        if (friend_are_friends($conn, $me, $other)) {
            return ['status' => 'friends', 'request_id' => null];
        }
        $out = friend_find_pending($conn, $me, $other);
        if ($out) {
            return ['status' => 'pending_outgoing', 'request_id' => (int) $out['id']];
        }
        $in = friend_find_pending($conn, $other, $me);
        if ($in) {
            return ['status' => 'pending_incoming', 'request_id' => (int) $in['id']];
        }
        return ['status' => 'none', 'request_id' => null];
    }
}

if (!function_exists('friend_create_friendship')) {
    function friend_create_friendship(mysqli $conn, int $userA, int $userB): void
    {
        $stmt = $conn->prepare('
            INSERT IGNORE INTO friendships (user_id, friend_user_id, created_at)
            VALUES (?, ?, NOW()), (?, ?, NOW())
        ');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iiii', $userA, $userB, $userB, $userA);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('friend_remove_friendship')) {
    /** Delete A↔B rows from friendships (both directions). */
    function friend_remove_friendship(mysqli $conn, int $userA, int $userB): void
    {
        if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
            return;
        }
        $stmt = $conn->prepare('
            DELETE FROM friendships
            WHERE (user_id = ? AND friend_user_id = ?)
               OR (user_id = ? AND friend_user_id = ?)
        ');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iiii', $userA, $userB, $userB, $userA);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('friend_unfriend')) {
    /**
     * Remove an established mutual friendship. Does not touch pending requests.
     *
     * @return array{ok:bool,message:string,data?:array}
     */
    function friend_unfriend(mysqli $conn, int $userId, int $targetUserId): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'user_id is required'];
        }
        if ($targetUserId <= 0) {
            return ['ok' => false, 'message' => 'target_user_id is required'];
        }
        if ($userId === $targetUserId) {
            return ['ok' => false, 'message' => 'Cannot unfriend yourself'];
        }
        if (!friend_are_friends($conn, $userId, $targetUserId)) {
            return ['ok' => false, 'message' => 'Not friends'];
        }

        friend_remove_friendship($conn, $userId, $targetUserId);

        return [
            'ok' => true,
            'message' => 'Unfriended',
            'data' => [
                'status' => 'none',
                'target_user_id' => $targetUserId,
            ],
        ];
    }
}

if (!function_exists('friend_send_push')) {
    /**
     * Fire-and-forget FCM via existing helper (same path as chat).
     * Failures are logged; they never block the friend API response.
     */
    function friend_send_push(mysqli $conn, int $toUserId, string $title, string $body, array $data): void
    {
        if ($toUserId <= 0 || $title === '' || $body === '') {
            return;
        }
        try {
            $cfgFile = __DIR__ . '/fcm_config.php';
            $fcmFile = __DIR__ . '/fcm_send_helper.php';
            if (is_file($cfgFile)) {
                include_once $cfgFile;
            }
            if (is_file($fcmFile)) {
                include_once $fcmFile;
            }
            if (!function_exists('send_fcm_to_user')) {
                error_log('friend_send_push: send_fcm_to_user missing');
                return;
            }
            $payload = [];
            foreach ($data as $k => $v) {
                $payload[(string) $k] = is_string($v) ? $v : (string) $v;
            }
            $out = send_fcm_to_user($conn, $toUserId, $title, $body, $payload);
            if (empty($out['sent'])) {
                error_log('friend_send_push not sent to ' . $toUserId . ': ' . ($out['message'] ?? 'unknown'));
            }
        } catch (Throwable $e) {
            error_log('friend_send_push: ' . $e->getMessage());
        }
    }
}

if (!function_exists('friend_push_request')) {
    /** Push to target when a new friend request is created. */
    function friend_push_request(mysqli $conn, int $fromUserId, int $toUserId, int $requestId): void
    {
        $from = friend_user_card($conn, $fromUserId);
        $name = (string) ($from['name'] ?? 'Someone');
        friend_send_push(
            $conn,
            $toUserId,
            'Friend request',
            $name . ' wants to be your friend',
            [
                'type' => 'friend_request',
                'sender_id' => (string) $fromUserId,
                'from_user_id' => (string) $fromUserId,
                'sender_name' => $name,
                'sender_username' => (string) ($from['username'] ?? ''),
                'request_id' => (string) $requestId,
            ]
        );
    }
}

if (!function_exists('friend_push_accepted')) {
    /** Push to original sender when their request is accepted. */
    function friend_push_accepted(mysqli $conn, int $accepterUserId, int $originalSenderId, int $requestId): void
    {
        $accepter = friend_user_card($conn, $accepterUserId);
        $name = (string) ($accepter['name'] ?? 'Someone');
        friend_send_push(
            $conn,
            $originalSenderId,
            'Friend request accepted',
            $name . ' accepted your friend request',
            [
                'type' => 'friend_accepted',
                'sender_id' => (string) $accepterUserId,
                'from_user_id' => (string) $accepterUserId,
                'sender_name' => $name,
                'request_id' => (string) $requestId,
            ]
        );
    }
}

if (!function_exists('friend_ensure_dm_and_notify')) {
    function friend_ensure_dm_and_notify(mysqli $conn, int $fromUserId, int $toUserId): void
    {
        if ($fromUserId <= 0 || $toUserId <= 0 || $fromUserId === $toUserId) {
            return;
        }
        $chatroomId = 0;
        if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
            require_once __DIR__ . '/chat_realtime_helper.php';
            if (function_exists('chat_is_protected_system_peer')
                && (chat_is_protected_system_peer($conn, $fromUserId)
                    || chat_is_protected_system_peer($conn, $toUserId))) {
                return;
            }
            if (function_exists('chat_get_or_create_chatroom')) {
                $chatroomId = (int) chat_get_or_create_chatroom($conn, $fromUserId, $toUserId);
            }
        }
        if ($chatroomId <= 0) {
            return;
        }

        $from = friend_user_card($conn, $fromUserId);
        $text = $from['name'] . ' sent you a friend request';

        $tableCheck = @$conn->query("SHOW TABLES LIKE 'chat_messages'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            return;
        }

        // Avoid spamming duplicate pending notifications in the same thread.
        $dup = $conn->prepare("
            SELECT id FROM chat_messages
            WHERE chatroom_id = ? AND sender_id = ? AND receiver_id = ?
              AND message_type = 'text' AND message = ?
            ORDER BY id DESC LIMIT 1
        ");
        if ($dup) {
            $dup->bind_param('iiis', $chatroomId, $fromUserId, $toUserId, $text);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();
            if ($exists) {
                return;
            }
        }

        $ins = $conn->prepare("
            INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, created_at)
            VALUES (?, ?, ?, 'text', ?, NOW())
        ");
        if (!$ins) {
            return;
        }
        $ins->bind_param('iiis', $fromUserId, $toUserId, $chatroomId, $text);
        if (!$ins->execute()) {
            $ins->close();
            return;
        }
        $messageId = (int) $ins->insert_id;
        $ins->close();

        $upd = $conn->prepare('UPDATE chatrooms SET last_activity = NOW() WHERE id = ?');
        if ($upd) {
            $upd->bind_param('i', $chatroomId);
            $upd->execute();
            $upd->close();
        }

        if ($messageId > 0 && function_exists('chat_after_message_saved')) {
            try {
                chat_after_message_saved(
                    $conn,
                    $messageId,
                    $chatroomId,
                    $fromUserId,
                    $toUserId,
                    $text,
                    'text',
                    null,
                    date('Y-m-d H:i:s'),
                    true
                );
            } catch (Throwable $e) {
                error_log('friend notify chat: ' . $e->getMessage());
            }
        }
    }
}

if (!function_exists('friend_upsert_pending_request')) {
    function friend_upsert_pending_request(mysqli $conn, int $fromUserId, int $toUserId): int
    {
        $existing = $conn->prepare("
            SELECT id, status FROM friend_requests
            WHERE from_user_id = ? AND to_user_id = ?
            LIMIT 1
        ");
        if ($existing) {
            $existing->bind_param('ii', $fromUserId, $toUserId);
            $existing->execute();
            $row = $existing->get_result()->fetch_assoc();
            $existing->close();
            if ($row) {
                $id = (int) $row['id'];
                if (($row['status'] ?? '') === 'pending') {
                    return $id;
                }
                $upd = $conn->prepare("
                    UPDATE friend_requests
                    SET status = 'pending', updated_at = NOW(), created_at = NOW()
                    WHERE id = ?
                ");
                if ($upd) {
                    $upd->bind_param('i', $id);
                    $upd->execute();
                    $upd->close();
                }
                return $id;
            }
        }

        $ins = $conn->prepare("
            INSERT INTO friend_requests (from_user_id, to_user_id, status, created_at, updated_at)
            VALUES (?, ?, 'pending', NOW(), NOW())
        ");
        if (!$ins) {
            return 0;
        }
        $ins->bind_param('ii', $fromUserId, $toUserId);
        if (!$ins->execute()) {
            $ins->close();
            // Race: another pending/row may exist
            $again = friend_find_pending($conn, $fromUserId, $toUserId);
            return $again ? (int) $again['id'] : 0;
        }
        $id = (int) $ins->insert_id;
        $ins->close();
        return $id;
    }
}

if (!function_exists('friend_send_request')) {
    /**
     * @return array{ok:bool,message:string,data?:array}
     */
    function friend_send_request(mysqli $conn, int $userId, int $targetUserId): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0 || $targetUserId <= 0) {
            return ['ok' => false, 'message' => 'user_id and target_user_id are required'];
        }
        if ($userId === $targetUserId) {
            return ['ok' => false, 'message' => 'Cannot send a friend request to yourself'];
        }
        if (!friend_load_user($conn, $targetUserId)) {
            return ['ok' => false, 'message' => 'Target user not found'];
        }
        if (friend_are_friends($conn, $userId, $targetUserId)) {
            return ['ok' => false, 'message' => 'Already friends'];
        }

        $outgoing = friend_find_pending($conn, $userId, $targetUserId);
        if ($outgoing) {
            return [
                'ok' => true,
                'message' => 'Friend request already sent',
                'data' => [
                    'status' => 'pending_outgoing',
                    'request_id' => (int) $outgoing['id'],
                ],
            ];
        }

        // Reverse pending → auto-accept (recommended)
        $incoming = friend_find_pending($conn, $targetUserId, $userId);
        if ($incoming) {
            $respond = friend_respond_request($conn, $userId, (int) $incoming['id'], true, $targetUserId);
            if ($respond['ok']) {
                return [
                    'ok' => true,
                    'message' => 'accepted',
                    'data' => [
                        'status' => 'friends',
                        'request_id' => (int) $incoming['id'],
                    ],
                ];
            }
            return $respond;
        }

        $requestId = friend_upsert_pending_request($conn, $userId, $targetUserId);
        if ($requestId <= 0) {
            return ['ok' => false, 'message' => 'Failed to create friend request'];
        }

        try {
            friend_ensure_dm_and_notify($conn, $userId, $targetUserId);
        } catch (Throwable $e) {
            error_log('friend_send_request notify: ' . $e->getMessage());
        }

        friend_push_request($conn, $userId, $targetUserId, $requestId);

        return [
            'ok' => true,
            'message' => 'Friend request sent',
            'data' => [
                'status' => 'pending_outgoing',
                'request_id' => $requestId,
            ],
        ];
    }
}

if (!function_exists('friend_cancel_request')) {
    /**
     * @return array{ok:bool,message:string,data?:array}
     */
    function friend_cancel_request(mysqli $conn, int $userId, int $requestId = 0, int $targetUserId = 0): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'user_id is required'];
        }

        $row = null;
        if ($requestId > 0) {
            $row = friend_get_request($conn, $requestId);
        } elseif ($targetUserId > 0) {
            $row = friend_find_pending($conn, $userId, $targetUserId);
            if (!$row) {
                // Allow cancel of non-pending via unique pair lookup
                $stmt = $conn->prepare("
                    SELECT id, from_user_id, to_user_id, status, created_at, updated_at
                    FROM friend_requests
                    WHERE from_user_id = ? AND to_user_id = ?
                    LIMIT 1
                ");
                if ($stmt) {
                    $stmt->bind_param('ii', $userId, $targetUserId);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc() ?: null;
                    $stmt->close();
                }
            }
        }

        if (!$row) {
            return ['ok' => false, 'message' => 'Friend request not found'];
        }
        if ((int) $row['from_user_id'] !== $userId) {
            return ['ok' => false, 'message' => 'Only the sender can cancel this request'];
        }
        if (($row['status'] ?? '') !== 'pending') {
            return [
                'ok' => true,
                'message' => 'Request already closed',
                'data' => ['status' => 'none'],
            ];
        }

        $id = (int) $row['id'];
        $upd = $conn->prepare("
            UPDATE friend_requests SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND status = 'pending'
        ");
        if (!$upd) {
            return ['ok' => false, 'message' => 'Failed to cancel request'];
        }
        $upd->bind_param('i', $id);
        $upd->execute();
        $upd->close();

        return [
            'ok' => true,
            'message' => 'Friend request cancelled',
            'data' => ['status' => 'none'],
        ];
    }
}

if (!function_exists('friend_respond_request')) {
    /**
     * @return array{ok:bool,message:string,data?:array}
     */
    function friend_respond_request(
        mysqli $conn,
        int $userId,
        int $requestId,
        bool $accept,
        int $fromUserIdHint = 0
    ): array {
        friend_ensure_schema($conn);
        if ($userId <= 0 || $requestId <= 0) {
            return ['ok' => false, 'message' => 'user_id and request_id are required'];
        }

        $row = friend_get_request($conn, $requestId);
        if (!$row) {
            // Optional helper: locate by from_user_id if request_id stale
            if ($fromUserIdHint > 0) {
                $row = friend_find_pending($conn, $fromUserIdHint, $userId);
            }
        }
        if (!$row) {
            return ['ok' => false, 'message' => 'Friend request not found'];
        }
        if ((int) $row['to_user_id'] !== $userId) {
            return ['ok' => false, 'message' => 'Only the receiver can respond to this request'];
        }
        if (($row['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'message' => 'Only pending requests can be responded to'];
        }

        $id = (int) $row['id'];
        $fromId = (int) $row['from_user_id'];
        $toId = (int) $row['to_user_id'];

        if ($accept) {
            $conn->begin_transaction();
            try {
                $upd = $conn->prepare("
                    UPDATE friend_requests SET status = 'accepted', updated_at = NOW()
                    WHERE id = ? AND status = 'pending'
                ");
                if (!$upd) {
                    throw new RuntimeException('Failed to accept request');
                }
                $upd->bind_param('i', $id);
                $upd->execute();
                if ($upd->affected_rows < 1) {
                    $upd->close();
                    throw new RuntimeException('Request is no longer pending');
                }
                $upd->close();

                friend_create_friendship($conn, $fromId, $toId);

                // Close any reverse pending row
                $rev = $conn->prepare("
                    UPDATE friend_requests SET status = 'accepted', updated_at = NOW()
                    WHERE from_user_id = ? AND to_user_id = ? AND status = 'pending'
                ");
                if ($rev) {
                    $rev->bind_param('ii', $toId, $fromId);
                    $rev->execute();
                    $rev->close();
                }

                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                return ['ok' => false, 'message' => $e->getMessage()];
            }

            try {
                if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
                    require_once __DIR__ . '/chat_realtime_helper.php';
                    if (function_exists('chat_get_or_create_chatroom')) {
                        chat_get_or_create_chatroom($conn, $fromId, $toId);
                    }
                }
            } catch (Throwable $e) {
                error_log('friend accept chatroom: ' . $e->getMessage());
            }

            // Push to original sender (fromId); accepter is toId ($userId).
            friend_push_accepted($conn, $toId, $fromId, $id);

            return [
                'ok' => true,
                'message' => 'accepted',
                'data' => [
                    'status' => 'friends',
                    'request_id' => $id,
                ],
            ];
        }

        $upd = $conn->prepare("
            UPDATE friend_requests SET status = 'rejected', updated_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        if (!$upd) {
            return ['ok' => false, 'message' => 'Failed to reject request'];
        }
        $upd->bind_param('i', $id);
        $upd->execute();
        $upd->close();

        return [
            'ok' => true,
            'message' => 'rejected',
            'data' => ['status' => 'none'],
        ];
    }
}

if (!function_exists('friend_format_request_row')) {
    function friend_format_request_row(mysqli $conn, array $row, string $peerSide): array
    {
        $fromId = (int) ($row['from_user_id'] ?? 0);
        $toId = (int) ($row['to_user_id'] ?? 0);
        $out = [
            'request_id' => (int) ($row['id'] ?? 0),
            'from_user_id' => $fromId,
            'to_user_id' => $toId,
            'status' => (string) ($row['status'] ?? 'pending'),
            'created_at' => friend_iso_datetime($row['created_at'] ?? null),
        ];
        if ($peerSide === 'from') {
            $out['from_user'] = friend_user_card($conn, $fromId, [
                'id' => $fromId,
                'username' => $row['from_username'] ?? null,
                'name' => $row['from_name'] ?? null,
                'profile_url' => $row['from_profile_url'] ?? null,
            ]);
        } else {
            $out['to_user'] = friend_user_card($conn, $toId, [
                'id' => $toId,
                'username' => $row['to_username'] ?? null,
                'name' => $row['to_name'] ?? null,
                'profile_url' => $row['to_profile_url'] ?? null,
            ]);
        }
        return $out;
    }
}

if (!function_exists('friend_list_friends')) {
    function friend_list_friends(mysqli $conn, int $userId): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0) {
            return [];
        }
        $sql = "
            SELECT u.id, u.username, u.name, u.profile_url
            FROM friendships f
            INNER JOIN friendships f2
                ON f2.user_id = f.friend_user_id AND f2.friend_user_id = f.user_id
            INNER JOIN users u ON u.id = f.friend_user_id
            WHERE f.user_id = ?
            ORDER BY u.username ASC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $stmt = $conn->prepare("
                SELECT u.id, u.username, u.profile_url
                FROM friendships f
                INNER JOIN friendships f2
                    ON f2.user_id = f.friend_user_id AND f2.friend_user_id = f.user_id
                INNER JOIN users u ON u.id = f.friend_user_id
                WHERE f.user_id = ?
                ORDER BY u.username ASC
            ");
        }
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $friends = [];
        while ($row = $res->fetch_assoc()) {
            $friends[] = friend_user_card($conn, (int) $row['id'], $row);
        }
        $stmt->close();
        return $friends;
    }
}

if (!function_exists('friend_list_incoming')) {
    function friend_list_incoming(mysqli $conn, int $userId): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0) {
            return [];
        }
        $sql = "
            SELECT fr.id, fr.from_user_id, fr.to_user_id, fr.status, fr.created_at, fr.updated_at,
                   u.username AS from_username, u.name AS from_name, u.profile_url AS from_profile_url
            FROM friend_requests fr
            INNER JOIN users u ON u.id = fr.from_user_id
            WHERE fr.to_user_id = ? AND fr.status = 'pending'
            ORDER BY fr.created_at DESC, fr.id DESC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $stmt = $conn->prepare("
                SELECT fr.id, fr.from_user_id, fr.to_user_id, fr.status, fr.created_at, fr.updated_at,
                       u.username AS from_username, u.profile_url AS from_profile_url
                FROM friend_requests fr
                INNER JOIN users u ON u.id = fr.from_user_id
                WHERE fr.to_user_id = ? AND fr.status = 'pending'
                ORDER BY fr.created_at DESC, fr.id DESC
            ");
        }
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = friend_format_request_row($conn, $row, 'from');
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('friend_list_outgoing')) {
    function friend_list_outgoing(mysqli $conn, int $userId): array
    {
        friend_ensure_schema($conn);
        if ($userId <= 0) {
            return [];
        }
        $sql = "
            SELECT fr.id, fr.from_user_id, fr.to_user_id, fr.status, fr.created_at, fr.updated_at,
                   u.username AS to_username, u.name AS to_name, u.profile_url AS to_profile_url
            FROM friend_requests fr
            INNER JOIN users u ON u.id = fr.to_user_id
            WHERE fr.from_user_id = ? AND fr.status = 'pending'
            ORDER BY fr.created_at DESC, fr.id DESC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $stmt = $conn->prepare("
                SELECT fr.id, fr.from_user_id, fr.to_user_id, fr.status, fr.created_at, fr.updated_at,
                       u.username AS to_username, u.profile_url AS to_profile_url
                FROM friend_requests fr
                INNER JOIN users u ON u.id = fr.to_user_id
                WHERE fr.from_user_id = ? AND fr.status = 'pending'
                ORDER BY fr.created_at DESC, fr.id DESC
            ");
        }
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = friend_format_request_row($conn, $row, 'to');
        }
        $stmt->close();
        return $out;
    }
}
