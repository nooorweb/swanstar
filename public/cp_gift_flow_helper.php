<?php
/**
 * CP Gift Flow — send CP gift → pending request → 1:1 chat invite card (24 hour TTL).
 * Does NOT auto-create CP on gift send. Does NOT write to Sukoon Assistant.
 */

require_once __DIR__ . '/cp_relationship_helper.php';

if (!function_exists('cp_gift_flow_ttl_seconds')) {
    function cp_gift_flow_ttl_seconds(): int
    {
        return 86400;
    }
}

if (!function_exists('cp_gift_request_deadline_ts')) {
    /** Expiry = request created_at + TTL (not chat message time). */
    function cp_gift_request_deadline_ts(array $row): int
    {
        $createdAt = trim((string) ($row['created_at'] ?? ''));
        if ($createdAt !== '') {
            $createdTs = strtotime($createdAt);
            if ($createdTs !== false && $createdTs > 0) {
                return $createdTs + cp_gift_flow_ttl_seconds();
            }
        }
        $expiresAt = trim((string) ($row['expires_at'] ?? ''));
        if ($expiresAt !== '') {
            $expiresTs = strtotime($expiresAt);
            if ($expiresTs !== false && $expiresTs > 0) {
                return $expiresTs;
            }
        }
        return 0;
    }
}

if (!function_exists('cp_gift_request_expires_at')) {
    function cp_gift_request_expires_at(array $row): string
    {
        $deadlineTs = cp_gift_request_deadline_ts($row);
        return $deadlineTs > 0 ? date('Y-m-d H:i:s', $deadlineTs) : '';
    }
}

if (!function_exists('cp_gift_is_request_expired')) {
    function cp_gift_is_request_expired(array $row): bool
    {
        $deadlineTs = cp_gift_request_deadline_ts($row);
        return $deadlineTs > 0 && $deadlineTs < time();
    }
}

if (!function_exists('cp_gift_request_timing_fields')) {
    function cp_gift_request_timing_fields(array $row): array
    {
        $ttl = cp_gift_flow_ttl_seconds();
        $createdAt = trim((string) ($row['created_at'] ?? ''));
        $deadlineTs = cp_gift_request_deadline_ts($row);
        $remaining = $deadlineTs > 0 ? max(0, $deadlineTs - time()) : 0;

        return [
            'created_at' => $createdAt,
            'expires_at' => $deadlineTs > 0 ? date('Y-m-d H:i:s', $deadlineTs) : (string) ($row['expires_at'] ?? ''),
            'ttl_seconds' => $ttl,
            'seconds_remaining' => $remaining,
            'is_expired' => $remaining <= 0 && $deadlineTs > 0,
        ];
    }
}

if (!function_exists('cp_gift_ensure_cp_invite_enum')) {
    function cp_gift_ensure_cp_invite_enum(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $col = @$conn->query("SHOW COLUMNS FROM chat_messages LIKE 'message_type'");
        if (!$col || $col->num_rows === 0) {
            return;
        }
        $info = $col->fetch_assoc();
        $type = strtolower((string) ($info['Type'] ?? ''));
        if ($type === '' || strpos($type, 'enum(') !== 0) {
            return;
        }
        if (strpos($type, "'cp_invite'") !== false) {
            return;
        }
        if (!preg_match('/^enum\((.*)\)$/i', $type, $m)) {
            return;
        }
        $values = $m[1];
        try {
            $conn->query("ALTER TABLE chat_messages MODIFY COLUMN message_type ENUM({$values},'cp_invite') DEFAULT 'text'");
        } catch (Throwable $e) {
            // enum may already include cp_invite under PHP 8 mysqli exceptions
        }
    }
}

if (!function_exists('cp_gift_flow_ensure_schema')) {
    function cp_gift_flow_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        cp_rel_ensure_schema($conn);

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_gift_actions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                batch_id VARCHAR(80) NOT NULL,
                sender_id INT UNSIGNED NOT NULL,
                gift_id INT UNSIGNED NOT NULL,
                category_id INT UNSIGNED NOT NULL,
                status ENUM('pending','won','expired','cancelled') NOT NULL DEFAULT 'pending',
                winner_request_id INT UNSIGNED DEFAULT NULL,
                relationship_id INT UNSIGNED DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                resolved_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_cp_gift_batch (batch_id),
                KEY idx_cp_gift_action_sender (sender_id, status),
                KEY idx_cp_gift_action_expires (status, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS cp_gift_requests (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                gift_action_id INT UNSIGNED NOT NULL,
                gift_transaction_id INT UNSIGNED NOT NULL,
                sender_id INT UNSIGNED NOT NULL,
                receiver_id INT UNSIGNED NOT NULL,
                category_id INT UNSIGNED NOT NULL,
                status ENUM('pending','accepted','rejected','expired','closed_winner') NOT NULL DEFAULT 'pending',
                relationship_id INT UNSIGNED DEFAULT NULL,
                expires_at DATETIME NOT NULL,
                responded_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_cp_gift_tx (gift_transaction_id),
                KEY idx_cp_gift_req_receiver (receiver_id, status),
                KEY idx_cp_gift_req_action (gift_action_id, status),
                KEY idx_cp_gift_req_expires (status, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $msgCol = @$conn->query("SHOW COLUMNS FROM cp_gift_requests LIKE 'chat_message_id'");
        if ($msgCol && $msgCol->num_rows === 0) {
            @$conn->query("ALTER TABLE cp_gift_requests ADD COLUMN chat_message_id INT UNSIGNED DEFAULT NULL AFTER relationship_id");
            @$conn->query("ALTER TABLE cp_gift_requests ADD KEY idx_cp_gift_req_chat (chat_message_id)");
        }

        $actCol = @$conn->query("SHOW COLUMNS FROM cp_gift_actions LIKE 'status'");
        if ($actCol && $actCol->num_rows > 0) {
            $actInfo = $actCol->fetch_assoc();
            $actType = strtolower((string) ($actInfo['Type'] ?? ''));
            if (strpos($actType, "'cancelled'") === false && strpos($actType, 'enum(') === 0) {
                @$conn->query("ALTER TABLE cp_gift_actions MODIFY COLUMN status ENUM('pending','won','expired','cancelled') NOT NULL DEFAULT 'pending'");
            }
        }

        $col = @$conn->query("SHOW COLUMNS FROM chat_messages LIKE 'metadata'");
        if ($col && $col->num_rows === 0) {
            @$conn->query("ALTER TABLE chat_messages ADD COLUMN metadata TEXT NULL AFTER message");
        }

        cp_gift_ensure_cp_invite_enum($conn);

        $done = true;
    }
}

if (!function_exists('cp_gift_assistant_user_id')) {
    function cp_gift_assistant_user_id(mysqli $conn): int
    {
        static $cached = 0;
        if ($cached > 0) {
            return $cached;
        }

        $env = (int) (getenv('CP_ASSISTANT_USER_ID') ?: 0);
        if ($env > 0) {
            $cached = $env;
            return $cached;
        }

        $stmt = $conn->prepare("SELECT id FROM users WHERE username = 'sukoon_star_assistant' LIMIT 1");
        if ($stmt) {
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $cached = (int) $row['id'];
                return $cached;
            }
        }

        $stmt = $conn->prepare("SELECT id FROM users WHERE name LIKE '%Swan Star Assistant%' OR username LIKE '%assistant%' ORDER BY id ASC LIMIT 1");
        if ($stmt) {
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $cached = (int) $row['id'];
                return $cached;
            }
        }

        $username = 'sukoon_star_assistant';
        $name = 'Swan Star Assistant';
        $email = 'assistant@sukoonstar.internal';
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $ins = $conn->prepare("INSERT INTO users (username, password, name, email, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($ins) {
            $ins->bind_param('ssss', $username, $hash, $name, $email);
            if ($ins->execute()) {
                $cached = (int) $ins->insert_id;
                $ins->close();
                return $cached;
            }
            $ins->close();
        }

        return 0;
    }
}

if (!function_exists('cp_gift_is_eligible_gift')) {
    /**
     * Invite cards only for CP-tab gifts (gifts.category = 'cp').
     * Normal/simple gifts may still add CP points via cp_rel_apply_gift if mapped.
     */
    function cp_gift_is_eligible_gift(mysqli $conn, int $giftId): bool
    {
        $stmt = $conn->prepare("SELECT category FROM gifts WHERE id = ? AND is_active = 1 LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $giftId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return false;
        }

        return strtolower(trim((string) ($row['category'] ?? ''))) === 'cp';
    }
}

if (!function_exists('cp_gift_category_name')) {
    function cp_gift_category_name(mysqli $conn, int $categoryId): string
    {
        if ($categoryId <= 0) {
            return '';
        }
        $stmt = $conn->prepare('SELECT name FROM cp_categories WHERE id = ? AND is_active = 1 LIMIT 1');
        if (!$stmt) {
            return '';
        }
        $stmt->bind_param('i', $categoryId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return trim((string) ($row['name'] ?? ''));
    }
}

if (!function_exists('cp_gift_resolve_category_id')) {
    function cp_gift_resolve_category_id(mysqli $conn, int $giftId): int
    {
        cp_gift_flow_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT category_id FROM cp_category_gifts WHERE gift_id = ? AND is_active = 1 ORDER BY id ASC LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $giftId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['category_id'];
            }
        }
        $res = $conn->query("SELECT id FROM cp_categories WHERE slug = 'couple' AND is_active = 1 LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            return (int) $row['id'];
        }
        $res = $conn->query('SELECT id FROM cp_categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
        if ($res && ($row = $res->fetch_assoc())) {
            return (int) $row['id'];
        }
        return 1;
    }
}

if (!function_exists('cp_gift_flatten_fcm_metadata')) {
    /** @return array<string, string> */
    function cp_gift_flatten_fcm_metadata(array $metadata): array
    {
        $flat = [];
        foreach ($metadata as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $flat[(string) $key] = (string) $value;
                continue;
            }
            $flat[(string) $key] = json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return $flat;
    }
}

if (!function_exists('cp_gift_user_display_name')) {
    function cp_gift_user_display_name(mysqli $conn, int $userId): string
    {
        $stmt = $conn->prepare('SELECT name, username FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return 'User';
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return 'User';
        }
        $name = trim((string) ($row['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        return trim((string) ($row['username'] ?? 'User')) ?: 'User';
    }
}

if (!function_exists('cp_gift_invite_card_url')) {
    function cp_gift_invite_card_url(): string
    {
        $relative = 'uploads/cp/cp_invitation_card.png';
        if (function_exists('cp_rel_public_media_url')) {
            $url = cp_rel_public_media_url($relative);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
        return 'https://swanstarvoice.online/' . $relative;
    }
}

if (!function_exists('cp_gift_user_profile')) {
    /** @return array{user_id:int,name:string,username:string,profile_url:string} */
    function cp_gift_user_profile(mysqli $conn, int $userId): array
    {
        $empty = ['user_id' => $userId, 'name' => 'User', 'username' => '', 'profile_url' => ''];
        if ($userId <= 0) {
            return $empty;
        }
        $stmt = $conn->prepare('SELECT id, name, username, profile_url FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $empty;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $empty;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $username = trim((string) ($row['username'] ?? ''));
        $avatar = trim((string) ($row['profile_url'] ?? ''));
        $profileUrl = '';
        if ($avatar !== '' && function_exists('cp_rel_public_media_url')) {
            $profileUrl = (string) (cp_rel_public_media_url($avatar) ?? $avatar);
        } elseif ($avatar !== '') {
            $profileUrl = $avatar;
        }
        return [
            'user_id' => (int) $row['id'],
            'name' => $name !== '' ? $name : ($username !== '' ? $username : 'User'),
            'username' => $username,
            'profile_url' => $profileUrl,
        ];
    }
}

if (!function_exists('cp_gift_card_ui_status')) {
    /** Reject and timeout both render as expired on the chat card. */
    function cp_gift_card_ui_status(string $requestStatus): string
    {
        $requestStatus = strtolower(trim($requestStatus));
        if ($requestStatus === 'accepted') {
            return 'accepted';
        }
        if (in_array($requestStatus, ['rejected', 'expired', 'closed_winner'], true)) {
            return 'expired';
        }
        return 'pending';
    }
}

if (!function_exists('cp_gift_chat_has_metadata_column')) {
    function cp_gift_chat_has_metadata_column(mysqli $conn): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $col = @$conn->query("SHOW COLUMNS FROM chat_messages LIKE 'metadata'");
        $cached = ($col && $col->num_rows > 0);
        return $cached;
    }
}

if (!function_exists('cp_gift_resolve_chat_message_type')) {
    function cp_gift_resolve_chat_message_type(mysqli $conn): string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $col = @$conn->query("SHOW COLUMNS FROM chat_messages LIKE 'message_type'");
        if ($col && ($info = $col->fetch_assoc())) {
            $type = strtolower((string) ($info['Type'] ?? ''));
            if (strpos($type, 'enum(') !== 0 || strpos($type, "'cp_invite'") !== false) {
                $cached = 'cp_invite';
                return 'cp_invite';
            }
        }
        $cached = 'image';
        return 'image';
    }
}

if (!function_exists('cp_gift_public_gift_image_url')) {
    /** Absolute HTTPS URL for gifts.gift_image (invite card center art). */
    function cp_gift_public_gift_image_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            if (stripos($path, 'http://') === 0) {
                return 'https://' . substr($path, 7);
            }
            return $path;
        }
        $base = '';
        if (function_exists('cp_rel_public_media_url')) {
            $url = cp_rel_public_media_url($path);
            if (is_string($url) && $url !== '' && preg_match('#^https?://#i', $url)) {
                if (stripos($url, 'http://') === 0) {
                    return 'https://' . substr($url, 7);
                }
                return $url;
            }
            if (is_string($url) && $url !== '') {
                $path = ltrim($url, '/');
            }
        }
        $envBase = getenv('APP_BASE_URL');
        if (is_string($envBase) && trim($envBase) !== '') {
            $base = rtrim(trim($envBase), '/');
        } elseif (defined('APP_BASE_URL') && (string) APP_BASE_URL !== '') {
            $base = rtrim((string) APP_BASE_URL, '/');
        } else {
            $base = 'https://swanstarvoice.online';
        }
        if (stripos($base, 'http://') === 0) {
            $base = 'https://' . substr($base, 7);
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('cp_gift_gift_details')) {
    /** @return array{gift_name:string,gift_image:string,qty:int} */
    function cp_gift_gift_details(mysqli $conn, int $giftId, int $giftTransactionId = 0): array
    {
        $name = '';
        $image = '';
        $qty = 1;
        if ($giftId > 0) {
            $stmt = $conn->prepare('SELECT gift_name, gift_image FROM gifts WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $giftId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $name = trim((string) ($row['gift_name'] ?? ''));
                    $image = cp_gift_public_gift_image_url($row['gift_image'] ?? '');
                }
            }
        }
        if ($giftTransactionId > 0) {
            $qtyCol = @$conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
            if ($qtyCol && $qtyCol->num_rows > 0) {
                $q = $conn->prepare('SELECT quantity FROM gift_transactions WHERE id = ? LIMIT 1');
                if ($q) {
                    $q->bind_param('i', $giftTransactionId);
                    $q->execute();
                    $qr = $q->get_result()->fetch_assoc();
                    $q->close();
                    if ($qr && (int) $qr['quantity'] > 0) {
                        $qty = (int) $qr['quantity'];
                    }
                }
            }
        }
        return ['gift_name' => $name, 'gift_image' => $image, 'qty' => $qty];
    }
}

if (!function_exists('cp_gift_push_to_user')) {
    function cp_gift_push_to_user(mysqli $conn, int $userId, string $title, string $body, array $data): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            if (!function_exists('send_fcm_to_user') && is_file(__DIR__ . '/fcm_send_helper.php')) {
                require_once __DIR__ . '/fcm_send_helper.php';
            }
            if (function_exists('send_fcm_to_user')) {
                send_fcm_to_user($conn, $userId, $title, $body, $data);
            }
        } catch (Throwable $e) {
            error_log('cp_gift fcm: ' . $e->getMessage());
        }
    }
}

if (!function_exists('cp_gift_broadcast_chat')) {
    function cp_gift_broadcast_chat(string $event, array $payload): void
    {
        try {
            require_once __DIR__ . '/realtime_events.php';
            realtime_notify($event, $payload, 'chat');
        } catch (Throwable $e) {
            error_log('cp_gift chat ws: ' . $e->getMessage());
        }
    }
}

if (!function_exists('cp_gift_invite_metadata')) {
    function cp_gift_invite_metadata(array $parts): array
    {
        $status = (string) ($parts['status'] ?? 'pending');
        $cardStatus = cp_gift_card_ui_status($status);
        $secondsRemaining = $cardStatus === 'pending'
            ? (int) ($parts['seconds_remaining'] ?? 0)
            : 0;
        $canRespond = $cardStatus === 'pending' && $secondsRemaining > 0;

        return [
            'type' => 'cp_gift_request',
            'request_id' => (int) ($parts['request_id'] ?? 0),
            'gift_action_id' => (int) ($parts['gift_action_id'] ?? 0),
            'batch_id' => (string) ($parts['batch_id'] ?? ''),
            'sender_id' => (int) ($parts['sender_id'] ?? 0),
            'sender_name' => (string) ($parts['sender_name'] ?? ''),
            'sender_profile_url' => (string) ($parts['sender_profile_url'] ?? ''),
            'receiver_id' => (int) ($parts['receiver_id'] ?? 0),
            'receiver_name' => (string) ($parts['receiver_name'] ?? ''),
            'category_id' => (int) ($parts['category_id'] ?? 0),
            'category_name' => (string) ($parts['category_name'] ?? ''),
            'gift_id' => (int) ($parts['gift_id'] ?? 0),
            'gift_name' => (string) ($parts['gift_name'] ?? ''),
            // Real gift art for invite center (image_url stays invitation card)
            'gift_image' => (string) ($parts['gift_image'] ?? ''),
            'qty' => max(1, (int) ($parts['qty'] ?? 1)),
            'status' => $cardStatus,
            'request_status' => $status,
            'title' => 'I send you a CP invitation',
            'footer' => '*If not processed within 24 hours, the invitation will expire',
            'created_at' => (string) ($parts['created_at'] ?? ''),
            'expires_at' => (string) ($parts['expires_at'] ?? ''),
            'ttl_seconds' => (int) ($parts['ttl_seconds'] ?? cp_gift_flow_ttl_seconds()),
            'seconds_remaining' => $secondsRemaining,
            'can_respond' => $canRespond,
            'actions' => ['accept', 'reject'],
            'card_image' => 'uploads/cp/cp_invitation_card.png',
        ];
    }
}

if (!function_exists('cp_gift_ensure_chatroom')) {
    /** App chat list reads `chatrooms`, not `chat_conversations`. */
    function cp_gift_ensure_chatroom(mysqli $conn, int $userA, int $userB): int
    {
        if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
            return 0;
        }
        if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
            require_once __DIR__ . '/chat_realtime_helper.php';
            if (function_exists('chat_is_protected_system_peer')
                && (chat_is_protected_system_peer($conn, $userA) || chat_is_protected_system_peer($conn, $userB))) {
                return 0;
            }
            if (function_exists('chat_get_or_create_chatroom')) {
                return (int) chat_get_or_create_chatroom($conn, $userA, $userB);
            }
        }
        return 0;
    }
}

if (!function_exists('cp_gift_insert_direct_chat')) {
    function cp_gift_insert_direct_chat(
        mysqli $conn,
        int $fromUserId,
        int $toUserId,
        string $messageType,
        string $message,
        ?string $mediaUrl,
        array $metadata,
        bool $pushReceiver,
        string $pushTitle,
        string $pushBody,
        array $pushData,
        string $wsEvent = 'chat:message'
    ): int {
        $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_messages'");
        if (!$tableCheck || $tableCheck->num_rows === 0 || $fromUserId <= 0 || $toUserId <= 0) {
            return 0;
        }

        $metaJson = $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $hasMeta = cp_gift_chat_has_metadata_column($conn);
        $media = $mediaUrl !== null ? $mediaUrl : '';
        $createdAt = date('Y-m-d H:i:s');
        $chatroomId = function_exists('cp_gift_ensure_chatroom')
            ? cp_gift_ensure_chatroom($conn, $fromUserId, $toUserId)
            : 0;
        $hasChatroomCol = false;
        $col = @$conn->query("SHOW COLUMNS FROM chat_messages LIKE 'chatroom_id'");
        if ($col && $col->num_rows > 0) {
            $hasChatroomCol = true;
        }

        if ($hasChatroomCol && $chatroomId > 0 && $hasMeta) {
            $ins = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, media_url, metadata)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$ins) {
                return 0;
            }
            $ins->bind_param('iiissss', $fromUserId, $toUserId, $chatroomId, $messageType, $message, $media, $metaJson);
        } elseif ($hasChatroomCol && $chatroomId > 0) {
            $payload = $metaJson ? ($message . "\n<!--CP_META:" . $metaJson . '-->') : $message;
            $ins = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, media_url)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            if (!$ins) {
                return 0;
            }
            $ins->bind_param('iiisss', $fromUserId, $toUserId, $chatroomId, $messageType, $payload, $media);
        } elseif ($hasMeta) {
            $ins = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, message_type, message, media_url, metadata)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            if (!$ins) {
                return 0;
            }
            $ins->bind_param('iissss', $fromUserId, $toUserId, $messageType, $message, $media, $metaJson);
        } else {
            $payload = $metaJson ? ($message . "\n<!--CP_META:" . $metaJson . '-->') : $message;
            $ins = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, message_type, message, media_url)
                VALUES (?, ?, ?, ?, ?)
            ");
            if (!$ins) {
                return 0;
            }
            $ins->bind_param('iisss', $fromUserId, $toUserId, $messageType, $payload, $media);
        }

        $insOk = false;
        $insErr = '';
        try {
            $insOk = (bool) $ins->execute();
        } catch (Throwable $e) {
            $insOk = false;
            $insErr = $e->getMessage();
        }

        if (!$insOk) {
            $err = $insErr !== '' ? $insErr : (string) $ins->error;
            $ins->close();
            if ($messageType === 'cp_invite') {
                return cp_gift_insert_direct_chat(
                    $conn, $fromUserId, $toUserId, 'image', $message, $mediaUrl,
                    $metadata, $pushReceiver, $pushTitle, $pushBody, $pushData, $wsEvent
                );
            }
            error_log('cp_gift chat insert: ' . $err);
            return 0;
        }
        $messageId = (int) $ins->insert_id;
        $ins->close();
        if ($messageId <= 0) {
            return 0;
        }

        if ($chatroomId > 0) {
            @$conn->query("UPDATE chatrooms SET last_activity = NOW() WHERE id = {$chatroomId}");
        }

        $convTable = $conn->query("SHOW TABLES LIKE 'chat_conversations'");
        if ($convTable && $convTable->num_rows > 0) {
            $skipConv = false;
            if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
                require_once __DIR__ . '/chat_realtime_helper.php';
                if (function_exists('chat_is_protected_system_peer')
                    && (chat_is_protected_system_peer($conn, $fromUserId) || chat_is_protected_system_peer($conn, $toUserId))) {
                    $skipConv = true;
                }
            }
            if (!$skipConv) {
            $user1Id = min($fromUserId, $toUserId);
            $user2Id = max($fromUserId, $toUserId);
            $upd = $conn->prepare("
                INSERT INTO chat_conversations (user1_id, user2_id, last_message_id, last_message_at, user1_unread_count, user2_unread_count)
                VALUES (?, ?, ?, NOW(),
                    IF(? = user1_id, 0, 1),
                    IF(? = user2_id, 0, 1)
                )
                ON DUPLICATE KEY UPDATE
                    last_message_id = ?,
                    last_message_at = NOW(),
                    user1_unread_count = IF(? = user1_id, 0, user1_unread_count + 1),
                    user2_unread_count = IF(? = user2_id, 0, user2_unread_count + 1)
            ");
            if ($upd) {
                $upd->bind_param('iiiiiiii', $user1Id, $user2Id, $messageId, $fromUserId, $fromUserId, $messageId, $fromUserId, $fromUserId);
                $upd->execute();
                $upd->close();
            }
            }
        }

        $statusTable = $conn->query("SHOW TABLES LIKE 'chat_message_status'");
        if ($statusTable && $statusTable->num_rows > 0) {
            $st = $conn->prepare("INSERT INTO chat_message_status (message_id, user_id, status) VALUES (?, ?, 'sent')");
            if ($st) {
                $st->bind_param('ii', $messageId, $toUserId);
                $st->execute();
                $st->close();
            }
        }

        $sender = cp_gift_user_profile($conn, $fromUserId);
        $receiver = cp_gift_user_profile($conn, $toUserId);
        $wsData = [
            'message_id' => $messageId,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'sender_id' => $fromUserId,
            'receiver_id' => $toUserId,
            'chatroom_id' => $chatroomId,
            'message_type' => $messageType,
            'message' => $message,
            'image_url' => ($media !== '' ? $media : null),
            'media_url' => ($media !== '' ? $media : null),
            'metadata' => $metadata,
            'sender' => [
                'user_id' => $sender['user_id'],
                'username' => $sender['username'],
                'name' => $sender['name'],
                'profile_url' => $sender['profile_url'],
            ],
            'receiver' => [
                'user_id' => $receiver['user_id'],
                'username' => $receiver['username'],
                'name' => $receiver['name'],
                'profile_url' => $receiver['profile_url'],
            ],
            'created_at' => $createdAt,
        ];
        cp_gift_broadcast_chat($wsEvent, $wsData);
        if ($wsEvent !== 'message:new') {
            cp_gift_broadcast_chat('message:new', $wsData);
        }

        if ($pushReceiver) {
            cp_gift_push_to_user($conn, $toUserId, $pushTitle, $pushBody, $pushData);
        }

        return $messageId;
    }
}

if (!function_exists('cp_gift_update_chat_metadata')) {
    function cp_gift_update_chat_metadata(mysqli $conn, int $messageId, array $metadata): bool
    {
        if ($messageId <= 0) {
            return false;
        }
        $metaJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!cp_gift_chat_has_metadata_column($conn)) {
            return false;
        }
        $upd = $conn->prepare('UPDATE chat_messages SET metadata = ? WHERE id = ?');
        if (!$upd) {
            return false;
        }
        $upd->bind_param('si', $metaJson, $messageId);
        $ok = $upd->execute();
        $upd->close();
        return (bool) $ok;
    }
}

if (!function_exists('cp_gift_send_invite_chat')) {
    function cp_gift_send_invite_chat(mysqli $conn, array $ctx): int
    {
        $senderId = (int) ($ctx['sender_id'] ?? 0);
        $receiverId = (int) ($ctx['receiver_id'] ?? 0);
        // Ensure gift_image is always present for Flutter center art
        if (empty($ctx['gift_image']) && (int) ($ctx['gift_id'] ?? 0) > 0) {
            $gd = cp_gift_gift_details($conn, (int) $ctx['gift_id'], (int) ($ctx['gift_transaction_id'] ?? 0));
            if (empty($ctx['gift_name'])) {
                $ctx['gift_name'] = $gd['gift_name'];
            }
            $ctx['gift_image'] = $gd['gift_image'];
            if (empty($ctx['qty']) || (int) $ctx['qty'] < 1) {
                $ctx['qty'] = $gd['qty'];
            }
        }
        $metadata = cp_gift_invite_metadata($ctx);
        $messageType = cp_gift_resolve_chat_message_type($conn);
        $imageUrl = cp_gift_invite_card_url();
        $title = 'I send you a CP invitation';
        $senderName = (string) ($ctx['sender_name'] ?? 'Someone');

        $messageId = cp_gift_insert_direct_chat(
            $conn,
            $senderId,
            $receiverId,
            $messageType,
            $title,
            $imageUrl,
            $metadata,
            true,
            $senderName . ' sent a CP invitation',
            'CP invitation',
            [
                'type' => 'chat',
                'sender_id' => (string) $senderId,
                'sender_name' => $senderName,
                'receiver_id' => (string) $receiverId,
                'chatroom_id' => (string) $receiverId,
                'chat_message_type' => $messageType,
                'msg_type' => $messageType,
                'request_id' => (string) ($ctx['request_id'] ?? 0),
            ],
            'chat:message'
        );

        if ($messageId > 0) {
            $reqId = (int) ($ctx['request_id'] ?? 0);
            $upd = $conn->prepare('UPDATE cp_gift_requests SET chat_message_id = ? WHERE id = ?');
            if ($upd && $reqId > 0) {
                $upd->bind_param('ii', $messageId, $reqId);
                $upd->execute();
                $upd->close();
            }
        }
        return $messageId;
    }
}

if (!function_exists('cp_gift_sync_invite_chat')) {
    function cp_gift_sync_invite_chat(mysqli $conn, array $req, string $requestStatus): void
    {
        $messageId = (int) ($req['chat_message_id'] ?? 0);
        if ($messageId <= 0) {
            return;
        }
        $timing = cp_gift_request_timing_fields($req);
        $sender = cp_gift_user_profile($conn, (int) $req['sender_id']);
        $receiver = cp_gift_user_profile($conn, (int) $req['receiver_id']);
        $categoryName = (string) ($req['category_name'] ?? '');
        if ($categoryName === '') {
            $categoryName = cp_gift_category_name($conn, (int) ($req['category_id'] ?? 0));
        }
        $cardStatus = cp_gift_card_ui_status($requestStatus);
        $giftId = (int) ($req['gift_id'] ?? 0);
        $giftName = (string) ($req['gift_name'] ?? '');
        $giftImage = (string) ($req['gift_image'] ?? '');
        $qty = (int) ($req['qty'] ?? 1);
        if ($giftId > 0 && ($giftImage === '' || $giftName === '')) {
            $gd = cp_gift_gift_details($conn, $giftId, (int) ($req['gift_transaction_id'] ?? 0));
            if ($giftName === '') {
                $giftName = $gd['gift_name'];
            }
            if ($giftImage === '') {
                $giftImage = $gd['gift_image'];
            }
            if ($qty < 1) {
                $qty = $gd['qty'];
            }
        }
        $metadata = cp_gift_invite_metadata([
            'request_id' => (int) ($req['id'] ?? $req['request_id'] ?? 0),
            'gift_action_id' => (int) ($req['gift_action_id'] ?? 0),
            'batch_id' => (string) ($req['batch_id'] ?? ''),
            'sender_id' => (int) $req['sender_id'],
            'sender_name' => $sender['name'],
            'sender_profile_url' => $sender['profile_url'],
            'receiver_id' => (int) $req['receiver_id'],
            'receiver_name' => $receiver['name'],
            'category_id' => (int) ($req['category_id'] ?? 0),
            'category_name' => $categoryName,
            'gift_id' => $giftId,
            'gift_name' => $giftName,
            'gift_image' => $giftImage,
            'qty' => $qty,
            'status' => $requestStatus,
            'created_at' => $timing['created_at'],
            'expires_at' => $timing['expires_at'],
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $cardStatus === 'pending' ? $timing['seconds_remaining'] : 0,
        ]);
        cp_gift_update_chat_metadata($conn, $messageId, $metadata);

        $imageUrl = cp_gift_invite_card_url();
        $payload = [
            'message_id' => $messageId,
            'from_user_id' => (int) $req['sender_id'],
            'to_user_id' => (int) $req['receiver_id'],
            'sender_id' => (int) $req['sender_id'],
            'receiver_id' => (int) $req['receiver_id'],
            'message_type' => 'cp_invite',
            'message' => 'I send you a CP invitation',
            'image_url' => $imageUrl,
            'media_url' => $imageUrl,
            'metadata' => $metadata,
            'created_at' => $timing['created_at'],
        ];
        cp_gift_broadcast_chat('cp_invite_updated', $payload);
        cp_gift_broadcast_chat('chat:message_updated', $payload);
    }
}

if (!function_exists('cp_gift_send_terminated_chat')) {
    function cp_gift_send_terminated_chat(
        mysqli $conn,
        int $endedBy,
        int $otherUserId,
        int $relationshipId,
        string $categoryName
    ): int {
        $other = cp_gift_user_profile($conn, $otherUserId);
        $ender = cp_gift_user_profile($conn, $endedBy);
        $text = 'The cp relationship with ' . $other['name'] . ' has been terminated';
        $metadata = [
            'type' => 'cp_terminated',
            'relationship_id' => $relationshipId,
            'ended_by' => $endedBy,
            'category_name' => $categoryName,
        ];
        return cp_gift_insert_direct_chat(
            $conn,
            $endedBy,
            $otherUserId,
            'text',
            $text,
            null,
            $metadata,
            true,
            $ender['name'],
            $text,
            [
                'type' => 'chat',
                'sender_id' => (string) $endedBy,
                'sender_name' => $ender['name'],
                'receiver_id' => (string) $otherUserId,
                'chatroom_id' => (string) $endedBy,
                'chat_message_type' => 'text',
                'msg_type' => 'text',
                'cp_terminated' => '1',
            ],
            'chat:message'
        );
    }
}

if (!function_exists('cp_gift_parse_metadata_value')) {
    function cp_gift_parse_metadata_value($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $str = trim((string) $raw);
        if ($str === '') {
            return [];
        }
        $decoded = json_decode($str, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('cp_gift_enrich_api_chat_message')) {
    function cp_gift_enrich_api_chat_message(array $message, array $row): array
    {
        $meta = cp_gift_parse_metadata_value($row['metadata'] ?? ($message['metadata'] ?? null));
        $rawMessage = (string) ($row['message'] ?? $message['message'] ?? '');
        if (!$meta && $rawMessage !== '' && strpos($rawMessage, '<!--CP_META:') !== false) {
            if (preg_match('/<!--CP_META:(.*?)-->/s', $rawMessage, $m)) {
                $meta = cp_gift_parse_metadata_value($m[1]);
            }
        }
        $type = (string) ($message['message_type'] ?? $row['message_type'] ?? 'text');
        $isInvite = ($type === 'cp_invite') || (($meta['type'] ?? '') === 'cp_gift_request');
        $media = $message['media_url'] ?? $row['media_url'] ?? null;
        if (is_string($media) && $media !== '' && strpos($media, 'http') !== 0) {
            $media = function_exists('cp_rel_public_media_url') ? (cp_rel_public_media_url($media) ?: $media) : $media;
        }
        if ($isInvite) {
            if (!is_string($media) || $media === '') {
                $media = cp_gift_invite_card_url();
            }
            $message['message_type'] = 'cp_invite';
            $cleanMessage = trim(preg_replace('/\s*<!--CP_META:.*?-->/s', '', $rawMessage) ?? '');
            $message['message'] = $cleanMessage !== '' ? $cleanMessage : 'I send you a CP invitation';
            $message['image_url'] = $media;
            $message['media_url'] = $media;
            if (!empty($meta)) {
                $requestStatus = (string) ($meta['request_status'] ?? $meta['status'] ?? 'pending');
                $timing = cp_gift_request_timing_fields([
                    'created_at' => (string) ($meta['created_at'] ?? ''),
                    'expires_at' => (string) ($meta['expires_at'] ?? ''),
                ]);
                if ($requestStatus === 'pending' && !empty($timing['is_expired'])) {
                    $requestStatus = 'expired';
                }
                $cardStatus = cp_gift_card_ui_status($requestStatus);
                $meta['status'] = $cardStatus;
                $meta['request_status'] = (string) ($meta['request_status'] ?? $requestStatus);
                $meta['seconds_remaining'] = $cardStatus === 'pending' ? $timing['seconds_remaining'] : 0;
                $meta['expires_at'] = $timing['expires_at'] !== '' ? $timing['expires_at'] : ($meta['expires_at'] ?? '');
                $meta['ttl_seconds'] = $timing['ttl_seconds'];
                $meta['can_respond'] = $cardStatus === 'pending' && $meta['seconds_remaining'] > 0;
                // Backfill gift art for older invites that only had gift_id
                $giftIdMeta = (int) ($meta['gift_id'] ?? 0);
                if ($giftIdMeta > 0 && (empty($meta['gift_image']) || empty($meta['gift_name']))) {
                    // Lazy load only when needed; conn not available here — leave for caller with conn
                }
                if ($giftIdMeta > 0) {
                    $meta['gift_id'] = $giftIdMeta;
                }
                if (!isset($meta['qty']) || (int) $meta['qty'] < 1) {
                    $meta['qty'] = 1;
                }
            }
        } elseif ($rawMessage !== '') {
            $message['message'] = trim(preg_replace('/\s*<!--CP_META:.*?-->/s', '', $rawMessage) ?? $rawMessage);
        }
        if (!empty($meta)) {
            $message['metadata'] = $meta;
        }
        $message['from_user_id'] = (int) ($message['sender_id'] ?? $row['sender_id'] ?? 0);
        $message['to_user_id'] = (int) ($message['receiver_id'] ?? $row['receiver_id'] ?? 0);
        return $message;
    }
}

if (!function_exists('cp_gift_enrich_api_chat_message_with_conn')) {
    /** Same as enrich + resolve gift_image from gifts table when missing. */
    function cp_gift_enrich_api_chat_message_with_conn(mysqli $conn, array $message, array $row): array
    {
        $message = cp_gift_enrich_api_chat_message($message, $row);
        $meta = is_array($message['metadata'] ?? null) ? $message['metadata'] : [];
        $type = (string) ($message['message_type'] ?? '');
        $isInvite = ($type === 'cp_invite') || (($meta['type'] ?? '') === 'cp_gift_request');
        if (!$isInvite) {
            return $message;
        }
        $giftId = (int) ($meta['gift_id'] ?? 0);
        if ($giftId > 0 && (empty($meta['gift_image']) || empty($meta['gift_name']))) {
            $gd = cp_gift_gift_details($conn, $giftId, 0);
            if (empty($meta['gift_name']) && $gd['gift_name'] !== '') {
                $meta['gift_name'] = $gd['gift_name'];
            }
            if (empty($meta['gift_image']) && $gd['gift_image'] !== '') {
                $meta['gift_image'] = $gd['gift_image'];
            }
            if (!isset($meta['qty']) || (int) $meta['qty'] < 1) {
                $meta['qty'] = max(1, (int) $gd['qty']);
            }
            $message['metadata'] = $meta;
        } elseif (!empty($meta['gift_image'])) {
            $meta['gift_image'] = cp_gift_public_gift_image_url((string) $meta['gift_image']);
            $message['metadata'] = $meta;
        }
        return $message;
    }
}

if (!function_exists('cp_gift_send_assistant_message')) {
    function cp_gift_send_assistant_message(mysqli $conn, int $receiverId, string $text, array $metadata = [], string $title = 'Sukoon Star Assistant'): bool
    {
        if (is_file(__DIR__ . '/assistant_helper.php')) {
            require_once __DIR__ . '/assistant_helper.php';
        }
        if (function_exists('assistant_send_notice')) {
            $msgType = (string) ($metadata['type'] ?? 'cp_notification');
            $res = assistant_send_notice($conn, $receiverId, $title, $text, $msgType, $metadata);
            return !empty($res['ok']);
        }
        return false;
    }
}

if (!function_exists('cp_gift_is_assistant_cp_chat_noise')) {
    /**
     * Legacy Assistant DM rows that Flutter still renders as CP invitation cards.
     * Real CP invites live in 1:1 chat (message_type=cp_invite) — keep those.
     */
    function cp_gift_is_assistant_cp_chat_noise(array $row): bool
    {
        $type = strtolower(trim((string) ($row['message_type'] ?? '')));
        if ($type === 'cp_invite') {
            return true;
        }
        $msg = (string) ($row['message'] ?? '');
        if ($msg !== '' && (
            stripos($msg, 'CP request') !== false
            || stripos($msg, 'CP invitation') !== false
            || stripos($msg, 'cp relationship') !== false
        )) {
            return true;
        }
        $media = (string) ($row['media_url'] ?? '');
        if ($media !== '' && stripos($media, 'cp_invitation') !== false) {
            return true;
        }
        $metaRaw = $row['metadata'] ?? null;
        $meta = [];
        if (is_array($metaRaw)) {
            $meta = $metaRaw;
        } elseif (is_string($metaRaw) && $metaRaw !== '') {
            $decoded = json_decode($metaRaw, true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $metaType = strtolower(trim((string) ($meta['type'] ?? '')));
        if ($metaType !== '' && (
            strpos($metaType, 'cp_gift') === 0
            || $metaType === 'cp_terminated'
            || $metaType === 'cp_invite'
        )) {
            return true;
        }
        return false;
    }
}

if (!function_exists('cp_gift_purge_assistant_cp_history')) {
    /** Soft-delete legacy CP notices from Assistant DMs. Does not touch 1:1 cp_invite chats. */
    function cp_gift_purge_assistant_cp_history(mysqli $conn): int
    {
        $assistantId = cp_gift_assistant_user_id($conn);
        if ($assistantId <= 0) {
            return 0;
        }
        $sql = "
            UPDATE chat_messages
            SET is_deleted = 1
            WHERE is_deleted = 0
              AND (sender_id = ? OR receiver_id = ?)
              AND (
                    message_type = 'cp_invite'
                 OR message LIKE '%CP request%'
                 OR message LIKE '%CP invitation%'
                 OR message LIKE '%cp relationship%'
                 OR IFNULL(media_url, '') LIKE '%cp_invitation%'
                 OR IFNULL(metadata, '') LIKE '%cp_gift_%'
                 OR IFNULL(metadata, '') LIKE '%\"type\":\"cp_%'
              )
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $assistantId, $assistantId);
        $stmt->execute();
        $n = (int) $stmt->affected_rows;
        $stmt->close();
        return $n;
    }
}

if (!function_exists('cp_gift_format_request_row')) {
    function cp_gift_format_request_row(array $row): array
    {
        $timing = cp_gift_request_timing_fields($row);

        return [
            'request_id' => (int) ($row['id'] ?? 0),
            'gift_action_id' => (int) ($row['gift_action_id'] ?? 0),
            'batch_id' => (string) ($row['batch_id'] ?? ''),
            'gift_transaction_id' => (int) ($row['gift_transaction_id'] ?? 0),
            'sender_id' => (int) ($row['sender_id'] ?? 0),
            'receiver_id' => (int) ($row['receiver_id'] ?? 0),
            'category_id' => (int) ($row['category_id'] ?? 0),
            'category_name' => (string) ($row['category_name'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'relationship_id' => isset($row['relationship_id']) ? (int) $row['relationship_id'] : null,
            'created_at' => $timing['created_at'],
            'expires_at' => $timing['expires_at'],
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $timing['seconds_remaining'],
            'is_expired' => $timing['is_expired'],
            'can_respond' => ((string) ($row['status'] ?? '') === 'pending') && empty($timing['is_expired']) && $timing['seconds_remaining'] > 0,
            'card_status' => cp_gift_card_ui_status((string) ($row['status'] ?? '')),
            'responded_at' => $row['responded_at'] ?? null,
            'sender_name' => (string) ($row['sender_name'] ?? ''),
            'receiver_name' => (string) ($row['receiver_name'] ?? ''),
            'gift_id' => (int) ($row['gift_id'] ?? 0),
            'gift_name' => (string) ($row['gift_name'] ?? ''),
            'gift_image' => cp_gift_public_gift_image_url((string) ($row['gift_image'] ?? '')),
            'qty' => (int) ($row['qty'] ?? 1),
            'chat_message_id' => isset($row['chat_message_id']) ? (int) $row['chat_message_id'] : null,
        ];
    }
}

if (!function_exists('cp_gift_on_gift_sent')) {
    /**
     * Called after gift_transactions insert for CP-category gifts.
     * Creates pending requests — does NOT create active CP.
     */
    function cp_gift_on_gift_sent(
        mysqli $conn,
        int $senderId,
        int $receiverId,
        int $giftId,
        int $giftTransactionId,
        ?string $batchId = null
    ): array {
        cp_gift_flow_ensure_schema($conn);

        if ($senderId <= 0 || $receiverId <= 0 || $giftId <= 0 || $giftTransactionId <= 0) {
            return ['ok' => false, 'message' => 'Invalid parameters'];
        }
        if ($senderId === $receiverId) {
            return ['ok' => false, 'message' => 'Cannot send CP gift to yourself'];
        }
        if (!cp_gift_is_eligible_gift($conn, $giftId)) {
            return ['ok' => false, 'message' => 'Not a CP gift'];
        }

        $categoryId = cp_gift_resolve_category_id($conn, $giftId);

        // Active bond for this category: gift still sends, but no new invite card.
        $activeRel = cp_rel_find_between($conn, $senderId, $receiverId, $categoryId, 'active');
        if ($activeRel) {
            return [
                'ok' => true,
                'skipped_invite' => true,
                'message' => 'Gift sent without invite — CP already active',
                'relationship_id' => (int) $activeRel['id'],
            ];
        }

        $batchId = trim((string) $batchId);
        if ($batchId === '') {
            $batchId = 'tx_' . $giftTransactionId;
        }
        if (strlen($batchId) > 80) {
            $batchId = substr($batchId, 0, 80);
        }

        $expiresAt = date('Y-m-d H:i:s', time() + cp_gift_flow_ttl_seconds());

        $dup = $conn->prepare('SELECT id FROM cp_gift_requests WHERE gift_transaction_id = ? LIMIT 1');
        $dup->bind_param('i', $giftTransactionId);
        $dup->execute();
        $dupRow = $dup->get_result()->fetch_assoc();
        $dup->close();
        if ($dupRow) {
            return ['ok' => true, 'message' => 'Already processed', 'request_id' => (int) $dupRow['id']];
        }

        $pendingPair = $conn->prepare("
            SELECT id FROM cp_gift_requests
            WHERE category_id = ? AND status = 'pending'
              AND (
                    (sender_id = ? AND receiver_id = ?)
                 OR (sender_id = ? AND receiver_id = ?)
              )
            ORDER BY id DESC
            LIMIT 1
        ");
        if ($pendingPair) {
            $pendingPair->bind_param('iiiii', $categoryId, $senderId, $receiverId, $receiverId, $senderId);
            $pendingPair->execute();
            $pendingRow = $pendingPair->get_result()->fetch_assoc();
            $pendingPair->close();
            if ($pendingRow) {
                $pendingId = (int) $pendingRow['id'];
                $fullPend = $conn->prepare('SELECT * FROM cp_gift_requests WHERE id = ? LIMIT 1');
                if ($fullPend) {
                    $fullPend->bind_param('i', $pendingId);
                    $fullPend->execute();
                    $fullRow = $fullPend->get_result()->fetch_assoc();
                    $fullPend->close();
                    if ($fullRow) {
                        $sender = cp_gift_user_profile($conn, $senderId);
                        $receiver = cp_gift_user_profile($conn, $receiverId);
                        $timing = cp_gift_request_timing_fields($fullRow);
                        $giftDetails = cp_gift_gift_details($conn, $giftId, $giftTransactionId);
                        cp_gift_send_invite_chat($conn, [
                            'request_id' => $pendingId,
                            'gift_action_id' => (int) $fullRow['gift_action_id'],
                            'sender_id' => $senderId,
                            'sender_name' => $sender['name'],
                            'sender_profile_url' => $sender['profile_url'],
                            'receiver_id' => $receiverId,
                            'receiver_name' => $receiver['name'],
                            'category_id' => $categoryId,
                            'category_name' => cp_gift_category_name($conn, $categoryId),
                            'gift_id' => $giftId,
                            'gift_name' => $giftDetails['gift_name'],
                            'gift_image' => $giftDetails['gift_image'],
                            'qty' => $giftDetails['qty'],
                            'status' => 'pending',
                            'created_at' => $timing['created_at'],
                            'expires_at' => $timing['expires_at'],
                            'ttl_seconds' => $timing['ttl_seconds'],
                            'seconds_remaining' => $timing['seconds_remaining'],
                        ]);
                    }
                }
                return [
                    'ok' => true,
                    'message' => 'Pending CP invite already exists',
                    'request_id' => $pendingId,
                    'skipped_invite' => false,
                ];
            }
        }

        $actionStmt = $conn->prepare('SELECT * FROM cp_gift_actions WHERE batch_id = ? LIMIT 1 FOR UPDATE');
        if (!$actionStmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $actionStmt->bind_param('s', $batchId);
        $actionStmt->execute();
        $action = $actionStmt->get_result()->fetch_assoc();
        $actionStmt->close();

        $actionId = 0;
        if ($action) {
            if ($action['status'] !== 'pending') {
                // After accept/end the old batch is won. Open a fresh invite for this gift.
                $batchId = 'tx_' . $giftTransactionId;
                $action = null;
            } elseif ((int) $action['sender_id'] !== $senderId || (int) $action['gift_id'] !== $giftId) {
                return ['ok' => false, 'message' => 'Batch mismatch for sender/gift'];
            } else {
                $actionId = (int) $action['id'];
            }
        }
        if (!$action) {
            $ins = $conn->prepare("
                INSERT INTO cp_gift_actions (batch_id, sender_id, gift_id, category_id, status, expires_at)
                VALUES (?, ?, ?, ?, 'pending', ?)
            ");
            if (!$ins) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $ins->bind_param('siiis', $batchId, $senderId, $giftId, $categoryId, $expiresAt);
            $ins->execute();
            $actionId = (int) $ins->insert_id;
            $ins->close();
        }

        $exists = $conn->prepare("SELECT id FROM cp_gift_requests WHERE gift_action_id = ? AND receiver_id = ? AND status = 'pending' LIMIT 1");
        $exists->bind_param('ii', $actionId, $receiverId);
        $exists->execute();
        $existsRow = $exists->get_result()->fetch_assoc();
        $exists->close();
        if ($existsRow) {
            return ['ok' => true, 'message' => 'Request already exists for receiver', 'request_id' => (int) $existsRow['id']];
        }

        $req = $conn->prepare("
            INSERT INTO cp_gift_requests
            (gift_action_id, gift_transaction_id, sender_id, receiver_id, category_id, status, expires_at)
            VALUES (?, ?, ?, ?, ?, 'pending', ?)
        ");
        if (!$req) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $req->bind_param('iiiiis', $actionId, $giftTransactionId, $senderId, $receiverId, $categoryId, $expiresAt);
        $req->execute();
        $requestId = (int) $req->insert_id;
        $req->close();

        $createdAt = '';
        $fetchReq = $conn->prepare('SELECT created_at FROM cp_gift_requests WHERE id = ? LIMIT 1');
        if ($fetchReq) {
            $fetchReq->bind_param('i', $requestId);
            $fetchReq->execute();
            $fetchRow = $fetchReq->get_result()->fetch_assoc();
            $fetchReq->close();
            if ($fetchRow) {
                $createdAt = (string) ($fetchRow['created_at'] ?? '');
                $expiresAt = cp_gift_request_expires_at($fetchRow);
                $syncExp = $conn->prepare('UPDATE cp_gift_requests SET expires_at = ? WHERE id = ?');
                if ($syncExp) {
                    $syncExp->bind_param('si', $expiresAt, $requestId);
                    $syncExp->execute();
                    $syncExp->close();
                }
            }
        }
        if ($createdAt === '') {
            $createdAt = date('Y-m-d H:i:s');
            $expiresAt = cp_gift_request_expires_at(['created_at' => $createdAt]);
        }

        $sender = cp_gift_user_profile($conn, $senderId);
        $receiver = cp_gift_user_profile($conn, $receiverId);
        $senderName = $sender['name'];
        $categoryName = cp_gift_category_name($conn, $categoryId);
        $giftDetails = cp_gift_gift_details($conn, $giftId, $giftTransactionId);
        $timing = cp_gift_request_timing_fields([
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
        ]);
        cp_gift_send_invite_chat($conn, [
            'request_id' => $requestId,
            'gift_action_id' => $actionId,
            'batch_id' => $batchId,
            'sender_id' => $senderId,
            'sender_name' => $senderName,
            'sender_profile_url' => $sender['profile_url'],
            'receiver_id' => $receiverId,
            'receiver_name' => $receiver['name'],
            'category_id' => $categoryId,
            'category_name' => $categoryName,
            'gift_id' => $giftId,
            'gift_name' => $giftDetails['gift_name'],
            'gift_image' => $giftDetails['gift_image'],
            'qty' => $giftDetails['qty'],
            'status' => 'pending',
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $timing['seconds_remaining'],
        ]);

        cp_gift_send_assistant_message(
            $conn,
            $receiverId,
            "{$senderName} sent you a CP invitation in {$categoryName}!",
            [
                'type' => 'cp_invite_received',
                'request_id' => $requestId,
                'gift_action_id' => $actionId,
                'batch_id' => $batchId,
                'sender_id' => $senderId,
                'sender_name' => $senderName,
                'category_id' => $categoryId,
                'category_name' => $categoryName,
                'gift_name' => $giftDetails['gift_name'],
                'gift_image' => $giftDetails['gift_image'],
            ],
            'CP Invitation'
        );

        return [
            'ok' => true,
            'message' => 'CP gift request created',
            'request_id' => $requestId,
            'gift_action_id' => $actionId,
            'batch_id' => $batchId,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'ttl_seconds' => cp_gift_flow_ttl_seconds(),
        ];
    }
}

if (!function_exists('cp_gift_respond')) {
    function cp_gift_respond(mysqli $conn, int $requestId, int $userId, bool $accept): array
    {
        cp_gift_flow_ensure_schema($conn);

        $stmt = $conn->prepare("
            SELECT r.*, a.batch_id, a.status AS action_status, a.winner_request_id, a.gift_id
            FROM cp_gift_requests r
            JOIN cp_gift_actions a ON a.id = r.gift_action_id
            WHERE r.id = ?
            LIMIT 1
            FOR UPDATE
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $req = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$req) {
            return ['ok' => false, 'message' => 'Request not found'];
        }
        if ((int) $req['receiver_id'] !== $userId && (int) $req['sender_id'] !== $userId) {
            return ['ok' => false, 'message' => 'Not authorized'];
        }
        if ($req['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'Request already handled'];
        }
        if (cp_gift_is_request_expired($req)) {
            $exp = $conn->prepare("UPDATE cp_gift_requests SET status = 'expired', responded_at = NOW() WHERE id = ? AND status = 'pending'");
            if ($exp) {
                $exp->bind_param('i', $requestId);
                $exp->execute();
                $exp->close();
            }
            $req['status'] = 'expired';
            cp_gift_sync_invite_chat($conn, $req, 'expired');
            return ['ok' => false, 'message' => 'Request expired'];
        }

        $actionId = (int) $req['gift_action_id'];
        $actionLock = $conn->prepare('SELECT * FROM cp_gift_actions WHERE id = ? LIMIT 1 FOR UPDATE');
        $actionLock->bind_param('i', $actionId);
        $actionLock->execute();
        $action = $actionLock->get_result()->fetch_assoc();
        $actionLock->close();

        if (!$action || $action['status'] !== 'pending') {
            $upd = $conn->prepare("UPDATE cp_gift_requests SET status = 'closed_winner', responded_at = NOW() WHERE id = ? AND status = 'pending'");
            $upd->bind_param('i', $requestId);
            $upd->execute();
            $upd->close();
            $req['status'] = 'closed_winner';
            cp_gift_sync_invite_chat($conn, $req, 'closed_winner');
            return ['ok' => false, 'message' => 'Another user already accepted this CP gift'];
        }

        if (!$accept) {
            $rej = $conn->prepare("UPDATE cp_gift_requests SET status = 'rejected', responded_at = NOW() WHERE id = ?");
            $rej->bind_param('i', $requestId);
            $rej->execute();
            $rej->close();
            $req['status'] = 'rejected';
            cp_gift_sync_invite_chat($conn, $req, 'rejected');

            $left = $conn->prepare("SELECT COUNT(*) AS c FROM cp_gift_requests WHERE gift_action_id = ? AND status = 'pending'");
            if ($left) {
                $left->bind_param('i', $actionId);
                $left->execute();
                $leftRow = $left->get_result()->fetch_assoc();
                $left->close();
                if ((int) ($leftRow['c'] ?? 0) === 0) {
                    $cancel = $conn->prepare("UPDATE cp_gift_actions SET status = 'cancelled', resolved_at = NOW() WHERE id = ? AND status = 'pending'");
                    if ($cancel) {
                        $cancel->bind_param('i', $actionId);
                        $cancel->execute();
                        $cancel->close();
                    }
                }
            }
            $receiverProfile = cp_gift_user_profile($conn, (int) $req['receiver_id']);
            $receiverName = !empty($receiverProfile['name']) ? $receiverProfile['name'] : 'User';
            $categoryName = cp_gift_category_name($conn, (int) ($req['category_id'] ?? 0));
            cp_gift_send_assistant_message(
                $conn,
                (int) $req['sender_id'],
                "{$receiverName} declined your CP invitation in {$categoryName}.",
                [
                    'type' => 'cp_declined',
                    'request_id' => $requestId,
                    'gift_action_id' => $actionId,
                    'partner_id' => (int) $req['receiver_id'],
                    'partner_name' => $receiverName,
                    'category_id' => (int) $req['category_id'],
                    'category_name' => $categoryName,
                ],
                'CP Invitation Declined'
            );

            return ['ok' => true, 'status' => 'rejected', 'message' => 'CP request rejected'];
        }

        $senderId = (int) $req['sender_id'];
        $receiverId = (int) $req['receiver_id'];
        $categoryId = (int) $req['category_id'];

        if (cp_rel_count_active($conn, $senderId) >= cp_rel_max_active()) {
            return ['ok' => false, 'message' => 'Sender reached max active CP relationships'];
        }
        if (cp_rel_count_active($conn, $receiverId) >= cp_rel_max_active()) {
            return ['ok' => false, 'message' => 'Maximum ' . cp_rel_max_active() . ' active CP relationships reached'];
        }

        $existing = cp_rel_find_between($conn, $senderId, $receiverId, $categoryId, 'active');
        if ($existing) {
            return ['ok' => false, 'message' => 'You are already CP in this category'];
        }

        $created = cp_rel_activate_or_create($conn, $senderId, $receiverId, $categoryId);
        if (empty($created['ok'])) {
            return ['ok' => false, 'message' => (string) ($created['message'] ?? 'Could not create CP relationship')];
        }
        $relationshipId = (int) $created['relationship_id'];

        $acc = $conn->prepare("UPDATE cp_gift_requests SET status = 'accepted', relationship_id = ?, responded_at = NOW() WHERE id = ?");
        $acc->bind_param('ii', $relationshipId, $requestId);
        $acc->execute();
        $acc->close();

        $win = $conn->prepare("
            UPDATE cp_gift_actions
            SET status = 'won', winner_request_id = ?, relationship_id = ?, resolved_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        $win->bind_param('iii', $requestId, $relationshipId, $actionId);
        $win->execute();
        if ($win->affected_rows === 0) {
            return ['ok' => false, 'message' => 'Could not confirm — another user accepted first'];
        }
        $win->close();

        $close = $conn->prepare("
            UPDATE cp_gift_requests
            SET status = 'closed_winner', responded_at = NOW()
            WHERE gift_action_id = ? AND id != ? AND status = 'pending'
        ");
        $close->bind_param('ii', $actionId, $requestId);
        $close->execute();
        $close->close();

        $giftDetails = cp_gift_gift_details($conn, (int) ($req['gift_id'] ?? 0), (int) ($req['gift_transaction_id'] ?? 0));
        $req['gift_name'] = $giftDetails['gift_name'];
        $req['gift_image'] = $giftDetails['gift_image'];
        $req['qty'] = $giftDetails['qty'];
        $req['status'] = 'accepted';
        $req['relationship_id'] = $relationshipId;
        cp_gift_sync_invite_chat($conn, $req, 'accepted');

        $others = $conn->prepare("SELECT * FROM cp_gift_requests WHERE gift_action_id = ? AND id != ? AND chat_message_id IS NOT NULL");
        if ($others) {
            $others->bind_param('ii', $actionId, $requestId);
            $others->execute();
            $otherRows = $others->get_result()->fetch_all(MYSQLI_ASSOC);
            $others->close();
            foreach ($otherRows ?: [] as $other) {
                cp_gift_sync_invite_chat($conn, $other, (string) ($other['status'] ?? 'closed_winner'));
            }
        }

        $receiverProfile = cp_gift_user_profile($conn, (int) $req['receiver_id']);
        $receiverName = !empty($receiverProfile['name']) ? $receiverProfile['name'] : 'User';
        $categoryName = cp_gift_category_name($conn, (int) ($req['category_id'] ?? 0));
        cp_gift_send_assistant_message(
            $conn,
            (int) $req['sender_id'],
            "Congratulations! {$receiverName} accepted your CP invitation. You are now CP partners in {$categoryName}!",
            [
                'type' => 'cp_accepted',
                'relationship_id' => $relationshipId,
                'request_id' => $requestId,
                'gift_action_id' => $actionId,
                'partner_id' => (int) $req['receiver_id'],
                'partner_name' => $receiverName,
                'category_id' => (int) $req['category_id'],
                'category_name' => $categoryName,
            ],
            'CP Invitation Accepted'
        );

        return [
            'ok' => true,
            'status' => 'accepted',
            'message' => 'CP relationship created',
            'relationship_id' => $relationshipId,
            'request_id' => $requestId,
            'gift_action_id' => $actionId,
        ];
    }
}

if (!function_exists('cp_gift_repair_request_chat')) {
    function cp_gift_repair_request_chat(mysqli $conn, int $requestId): int
    {
        if ($requestId <= 0) {
            return 0;
        }
        $q = $conn->prepare("
            SELECT r.*, a.batch_id, a.gift_id
            FROM cp_gift_requests r
            JOIN cp_gift_actions a ON a.id = r.gift_action_id
            WHERE r.id = ? AND r.status = 'pending' AND (r.chat_message_id IS NULL OR r.chat_message_id = 0)
            LIMIT 1
        ");
        if (!$q) {
            return 0;
        }
        $q->bind_param('i', $requestId);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();
        $q->close();
        if (!$row) {
            return 0;
        }

        $senderId = (int) $row['sender_id'];
        $receiverId = (int) $row['receiver_id'];
        $giftId = (int) $row['gift_id'];
        $actionId = (int) $row['gift_action_id'];
        $batchId = (string) $row['batch_id'];
        $categoryId = (int) $row['category_id'];
        $sender = cp_gift_user_profile($conn, $senderId);
        $receiver = cp_gift_user_profile($conn, $receiverId);
        $giftDetails = cp_gift_gift_details($conn, $giftId, (int) $row['gift_transaction_id']);
        $timing = cp_gift_request_timing_fields($row);

        return cp_gift_send_invite_chat($conn, [
            'request_id' => $requestId,
            'gift_action_id' => $actionId,
            'batch_id' => $batchId,
            'sender_id' => $senderId,
            'sender_name' => $sender['name'],
            'sender_profile_url' => $sender['profile_url'],
            'receiver_id' => $receiverId,
            'receiver_name' => $receiver['name'],
            'category_id' => $categoryId,
            'category_name' => cp_gift_category_name($conn, $categoryId),
            'gift_id' => $giftId,
            'gift_name' => $giftDetails['gift_name'],
            'gift_image' => $giftDetails['gift_image'],
            'qty' => $giftDetails['qty'],
            'status' => 'pending',
            'created_at' => (string) $row['created_at'],
            'expires_at' => (string) $row['expires_at'],
            'ttl_seconds' => $timing['ttl_seconds'],
            'seconds_remaining' => $timing['seconds_remaining'],
        ]);
    }
}

if (!function_exists('cp_gift_list_requests')) {
    function cp_gift_list_requests(mysqli $conn, int $userId, string $role = 'receiver', ?string $status = 'pending'): array
    {
        cp_gift_flow_ensure_schema($conn);
        $sql = "
            SELECT r.*, a.batch_id, a.gift_id, g.gift_name, g.gift_image,
                   c.name AS category_name,
                   us.name AS sender_name, us.username AS sender_username,
                   ur.name AS receiver_name, ur.username AS receiver_username
            FROM cp_gift_requests r
            JOIN cp_gift_actions a ON a.id = r.gift_action_id
            LEFT JOIN gifts g ON g.id = a.gift_id
            LEFT JOIN cp_categories c ON c.id = r.category_id
            JOIN users us ON us.id = r.sender_id
            JOIN users ur ON ur.id = r.receiver_id
            WHERE 1=1
        ";
        if ($role === 'sender') {
            $sql .= ' AND r.sender_id = ?';
        } else {
            $sql .= ' AND r.receiver_id = ?';
        }
        if ($status !== null && $status !== 'all') {
            $sql .= ' AND r.status = ?';
        }
        $sql .= ' ORDER BY r.created_at DESC LIMIT 100';

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($status !== null && $status !== 'all') {
            $stmt->bind_param('is', $userId, $status);
        } else {
            $stmt->bind_param('i', $userId);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $out = [];
        foreach ($rows ?: [] as $row) {
            if ($row['status'] === 'pending' && (empty($row['chat_message_id']) || (int)$row['chat_message_id'] <= 0)) {
                $repairedMsgId = cp_gift_repair_request_chat($conn, (int) $row['id']);
                if ($repairedMsgId > 0) {
                    $row['chat_message_id'] = $repairedMsgId;
                }
            }
            $out[] = cp_gift_format_request_row($row);
        }
        return $out;
    }
}

if (!function_exists('cp_gift_action_status')) {
    function cp_gift_action_status(mysqli $conn, int $userId, ?int $actionId = null, ?string $batchId = null): ?array
    {
        cp_gift_flow_ensure_schema($conn);
        if ($actionId === null && ($batchId === null || $batchId === '')) {
            return null;
        }

        if ($actionId !== null && $actionId > 0) {
            $stmt = $conn->prepare('SELECT * FROM cp_gift_actions WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $actionId);
        } else {
            $stmt = $conn->prepare('SELECT * FROM cp_gift_actions WHERE batch_id = ? LIMIT 1');
            $stmt->bind_param('s', $batchId);
        }
        $stmt->execute();
        $action = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$action) {
            return null;
        }
        if ((int) $action['sender_id'] !== $userId) {
            $chk = $conn->prepare('SELECT id FROM cp_gift_requests WHERE gift_action_id = ? AND receiver_id = ? LIMIT 1');
            $aid = (int) $action['id'];
            $chk->bind_param('ii', $aid, $userId);
            $chk->execute();
            $allowed = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$allowed) {
                return null;
            }
        }

        $reqStmt = $conn->prepare('SELECT * FROM cp_gift_requests WHERE gift_action_id = ? ORDER BY id ASC');
        $aid = (int) $action['id'];
        $reqStmt->bind_param('i', $aid);
        $reqStmt->execute();
        $requests = $reqStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $reqStmt->close();

        $formatted = [];
        foreach ($requests ?: [] as $r) {
            $r['batch_id'] = $action['batch_id'];
            $formatted[] = cp_gift_format_request_row($r);
        }

        return [
            'gift_action_id' => (int) $action['id'],
            'batch_id' => (string) $action['batch_id'],
            'sender_id' => (int) $action['sender_id'],
            'gift_id' => (int) $action['gift_id'],
            'category_id' => (int) $action['category_id'],
            'status' => (string) $action['status'],
            'winner_request_id' => $action['winner_request_id'] ? (int) $action['winner_request_id'] : null,
            'relationship_id' => $action['relationship_id'] ? (int) $action['relationship_id'] : null,
            'created_at' => (string) ($action['created_at'] ?? ''),
            'expires_at' => (string) ($action['expires_at'] ?? ''),
            'ttl_seconds' => cp_gift_flow_ttl_seconds(),
            'resolved_at' => $action['resolved_at'],
            'requests' => $formatted,
        ];
    }
}

if (!function_exists('cp_gift_expire_due')) {
    function cp_gift_expire_due(mysqli $conn): array
    {
        cp_gift_flow_ensure_schema($conn);
        $summary = ['actions_expired' => 0, 'requests_expired' => 0, 'notified_senders' => 0];

        $ttl = cp_gift_flow_ttl_seconds();
        $res = $conn->query("
            SELECT * FROM cp_gift_requests
            WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL {$ttl} SECOND)
            ORDER BY id ASC
            LIMIT 500
        ");
        if ($res) {
            while ($request = $res->fetch_assoc()) {
                $requestId = (int) $request['id'];
                $actionId = (int) $request['gift_action_id'];
                $conn->begin_transaction();
                try {
                    $lock = $conn->prepare("SELECT id FROM cp_gift_requests WHERE id = ? AND status = 'pending' FOR UPDATE");
                    $lock->bind_param('i', $requestId);
                    $lock->execute();
                    $locked = $lock->get_result()->fetch_assoc();
                    $lock->close();
                    if (!$locked) {
                        $conn->rollback();
                        continue;
                    }

                    $conn->query("UPDATE cp_gift_requests SET status = 'expired', responded_at = NOW() WHERE id = {$requestId}");
                    $summary['requests_expired']++;
                    $request['status'] = 'expired';
                    cp_gift_sync_invite_chat($conn, $request, 'expired');

                    $pending = $conn->query("SELECT id FROM cp_gift_requests WHERE gift_action_id = {$actionId} AND status = 'pending' LIMIT 1");
                    if (!$pending || $pending->num_rows === 0) {
                        $actionRow = $conn->query("SELECT batch_id, sender_id FROM cp_gift_actions WHERE id = {$actionId} LIMIT 1");
                        $actionData = $actionRow ? $actionRow->fetch_assoc() : null;
                        $conn->query("
                            UPDATE cp_gift_actions
                            SET status = 'expired', resolved_at = NOW()
                            WHERE id = {$actionId} AND status = 'pending'
                        ");
                        if ($conn->affected_rows > 0) {
                            $summary['actions_expired']++;
                        }
                    }

                    $conn->commit();

                    $receiverProfile = cp_gift_user_profile($conn, (int) $request['receiver_id']);
                    $receiverName = !empty($receiverProfile['name']) ? $receiverProfile['name'] : 'User';
                    $categoryName = cp_gift_category_name($conn, (int) ($request['category_id'] ?? 0));
                    cp_gift_send_assistant_message(
                        $conn,
                        (int) $request['sender_id'],
                        "Your CP invitation to {$receiverName} in {$categoryName} has expired.",
                        [
                            'type' => 'cp_expired',
                            'request_id' => $requestId,
                            'gift_action_id' => $actionId,
                            'partner_id' => (int) $request['receiver_id'],
                            'partner_name' => $receiverName,
                            'category_id' => (int) ($request['category_id'] ?? 0),
                            'category_name' => $categoryName,
                        ],
                        'CP Invitation Expired'
                    );
                } catch (Throwable $e) {
                    $conn->rollback();
                    error_log('cp_gift_expire request: ' . $e->getMessage());
                }
            }
        }

        $res = $conn->query("
            SELECT a.*
            FROM cp_gift_actions a
            WHERE a.status = 'pending'
              AND NOT EXISTS (
                SELECT 1 FROM cp_gift_requests r
                WHERE r.gift_action_id = a.id AND r.status = 'pending'
              )
            ORDER BY a.id ASC
            LIMIT 200
        ");
        if (!$res) {
            return $summary;
        }

        while ($action = $res->fetch_assoc()) {
            $actionId = (int) $action['id'];

            $conn->begin_transaction();
            try {
                $lock = $conn->prepare("SELECT id FROM cp_gift_actions WHERE id = ? AND status = 'pending' FOR UPDATE");
                $lock->bind_param('i', $actionId);
                $lock->execute();
                $locked = $lock->get_result()->fetch_assoc();
                $lock->close();
                if (!$locked) {
                    $conn->rollback();
                    continue;
                }

                $conn->query("UPDATE cp_gift_actions SET status = 'expired', resolved_at = NOW() WHERE id = {$actionId}");
                $conn->query("
                    UPDATE cp_gift_requests
                    SET status = 'expired', responded_at = NOW()
                    WHERE gift_action_id = {$actionId} AND status = 'pending'
                ");
                $summary['actions_expired']++;
                $summary['requests_expired'] += $conn->affected_rows;

                $toSync = $conn->query("SELECT * FROM cp_gift_requests WHERE gift_action_id = {$actionId} AND chat_message_id IS NOT NULL");
                if ($toSync) {
                    while ($syncRow = $toSync->fetch_assoc()) {
                        cp_gift_sync_invite_chat($conn, $syncRow, (string) ($syncRow['status'] ?? 'expired'));
                    }
                }

                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('cp_gift_expire: ' . $e->getMessage());
            }
        }

        return $summary;
    }
}
