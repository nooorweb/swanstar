<?php
/**
 * Room chat image helpers: schema, level gate, mute, upload, persist, broadcast.
 */

require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/user_level_helpers.php';

if (!function_exists('room_chat_image_min_level')) {
    function room_chat_image_min_level(): int
    {
        return 10;
    }
}

if (!function_exists('room_chat_image_max_bytes')) {
    function room_chat_image_max_bytes(): int
    {
        return 10 * 1024 * 1024;
    }
}

if (!function_exists('room_chat_public_base_url')) {
    function room_chat_public_base_url(): string
    {
        $base = getenv('APP_BASE_URL');
        if ($base === false || trim((string) $base) === '') {
            $base = 'https://swanstarvoice.online/';
        }
        return rtrim((string) $base, '/') . '/';
    }
}

if (!function_exists('room_chat_public_media_url')) {
    function room_chat_public_media_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            // Force https for clients
            if (stripos($path, 'http://') === 0) {
                $path = 'https://' . substr($path, 7);
            }
            return $path;
        }
        return room_chat_public_base_url() . ltrim($path, '/');
    }
}

if (!function_exists('room_chat_ensure_message_columns')) {
    function room_chat_ensure_message_columns(mysqli $conn): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        $ready = true;

        $cols = [];
        $res = @$conn->query('SHOW COLUMNS FROM room_messages');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[strtolower((string) $row['Field'])] = true;
            }
        }

        if (!isset($cols['message_type'])) {
            @$conn->query("ALTER TABLE room_messages ADD COLUMN message_type VARCHAR(32) NOT NULL DEFAULT 'text' AFTER message");
        }
        if (!isset($cols['media_url'])) {
            @$conn->query('ALTER TABLE room_messages ADD COLUMN media_url TEXT NULL AFTER message_type');
        }
    }
}

if (!function_exists('room_chat_user_exists')) {
    function room_chat_user_exists(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('room_chat_sending_level')) {
    function room_chat_sending_level(mysqli $conn, int $userId): int
    {
        return (int) user_level_primary_display($conn, $userId);
    }
}

if (!function_exists('room_chat_can_send_image')) {
    /**
     * @return array{ok:bool,message?:string,level?:int}
     */
    function room_chat_can_send_image(mysqli $conn, int $userId): array
    {
        if ($userId <= 0 || !room_chat_user_exists($conn, $userId)) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        $level = room_chat_sending_level($conn, $userId);
        $min = room_chat_image_min_level();
        if ($level < $min) {
            return [
                'ok' => false,
                'message' => 'Sending level ' . $min . ' required',
                'level' => $level,
            ];
        }
        return ['ok' => true, 'level' => $level];
    }
}

if (!function_exists('room_chat_mute_blocks')) {
    /**
     * @return array{ok:bool,message?:string}
     */
    function room_chat_mute_blocks(mysqli $conn, int $roomId, int $userId): array
    {
        if (function_exists('roomChatMuteBlocksSender') && roomChatMuteBlocksSender($conn, $roomId, $userId)) {
            $payload = function_exists('roomChatMuteErrorPayload')
                ? roomChatMuteErrorPayload()
                : ['status' => 'error', 'message' => 'Chat is muted by the room owner'];
            return [
                'ok' => false,
                'message' => (string) ($payload['message'] ?? 'Chat is muted by the room owner'),
            ];
        }
        return ['ok' => true];
    }
}

if (!function_exists('room_chat_is_allowed_media_url')) {
    function room_chat_is_allowed_media_url(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https://#i', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || empty($parts['path'])) {
            return false;
        }
        $path = (string) $parts['path'];
        if (stripos($path, '/uploads/room_chat/') === false) {
            return false;
        }
        // Reject obvious local/device paths disguised as query junk
        if (preg_match('#(file:|content:|/storage/emulated|/data/user/)#i', $url)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('room_chat_normalize_media_url')) {
    function room_chat_normalize_media_url(?string $raw): string
    {
        $url = room_chat_public_media_url($raw);
        if ($url === '' || !room_chat_is_allowed_media_url($url)) {
            return '';
        }
        return $url;
    }
}

if (!function_exists('room_chat_upload_image_file')) {
    /**
     * @param array $file $_FILES['image'] style
     * @return array{ok:bool,message?:string,media_url?:string,relative_path?:string}
     */
    function room_chat_upload_image_file(array $file, int $roomId): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Image upload failed'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > room_chat_image_max_bytes()) {
            return ['ok' => false, 'message' => 'Image too large. Maximum size is 10MB'];
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'message' => 'Invalid upload'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($mimeMap[$mime])) {
            return ['ok' => false, 'message' => 'Invalid image type. Allowed: jpg, png, webp, gif'];
        }
        if (@getimagesize($tmp) === false) {
            return ['ok' => false, 'message' => 'File is not a valid image'];
        }

        $ext = $mimeMap[$mime];
        $roomId = max(0, $roomId);
        $baseRel = 'uploads/room_chat';
        $baseAbs = __DIR__ . '/' . $baseRel;
        if (!is_dir($baseAbs)) {
            if (!@mkdir($baseAbs, 0775, true) && !is_dir($baseAbs)) {
                return ['ok' => false, 'message' => 'Failed to create upload directory'];
            }
            @chmod($baseAbs, 0775);
        }
        if (!is_writable($baseAbs)) {
            return ['ok' => false, 'message' => 'Upload directory is not writable'];
        }

        $relDir = $baseRel . '/' . $roomId;
        $absDir = __DIR__ . '/' . $relDir;
        if (!is_dir($absDir)) {
            if (!@mkdir($absDir, 0775, true) && !is_dir($absDir)) {
                return ['ok' => false, 'message' => 'Failed to create upload directory'];
            }
            @chmod($absDir, 0775);
        }
        if (!is_writable($absDir)) {
            return ['ok' => false, 'message' => 'Upload directory is not writable'];
        }

        $name = bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
        $relPath = $relDir . '/' . $name;
        $absPath = $absDir . '/' . $name;
        if (!move_uploaded_file($tmp, $absPath)) {
            return ['ok' => false, 'message' => 'Failed to save image'];
        }
        @chmod($absPath, 0644);

        $mediaUrl = room_chat_public_media_url($relPath);
        return [
            'ok' => true,
            'media_url' => $mediaUrl,
            'relative_path' => $relPath,
        ];
    }
}

if (!function_exists('room_chat_insert_message')) {
    /**
     * @return int|false message id
     */
    function room_chat_insert_message(
        mysqli $conn,
        int $roomId,
        int $userId,
        string $message,
        string $messageType = 'text',
        ?string $mediaUrl = null
    ) {
        room_chat_ensure_message_columns($conn);
        $messageType = strtolower(trim($messageType));
        if ($messageType === '') {
            $messageType = 'text';
        }
        $mediaUrl = $mediaUrl !== null && $mediaUrl !== '' ? room_chat_public_media_url($mediaUrl) : '';
        if ($mediaUrl === '') {
            $mediaUrl = '';
        }

        $stmt = $conn->prepare(
            'INSERT INTO room_messages (room_id, user_id, message, message_type, media_url, created_at)
             VALUES (?, ?, ?, ?, NULLIF(?, \'\'), NOW())'
        );
        if (!$stmt) {
            // Fallback if columns somehow missing mid-flight
            $stmt = $conn->prepare(
                'INSERT INTO room_messages (room_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())'
            );
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('iis', $roomId, $userId, $message);
            $ok = $stmt->execute();
            $id = $ok ? (int) $stmt->insert_id : false;
            $stmt->close();
            return $id;
        }
        $stmt->bind_param('iisss', $roomId, $userId, $message, $messageType, $mediaUrl);
        $ok = $stmt->execute();
        $id = $ok ? (int) $stmt->insert_id : false;
        $stmt->close();
        return $id;
    }
}

if (!function_exists('room_chat_fetch_user_public')) {
    function room_chat_fetch_user_public(mysqli $conn, int $userId): array
    {
        $stmt = $conn->prepare('SELECT id, username, name, profile_url, country FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return [
                'user_id' => $userId,
                'username' => 'User',
                'user_name' => 'User',
                'profile_url' => null,
                'is_mastermind' => 0,
            ];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $out = [
            'user_id' => (int) ($row['id'] ?? $userId),
            'username' => (string) ($row['username'] ?? 'User'),
            'user_name' => (string) ($row['name'] ?? ($row['username'] ?? 'User')),
            'profile_url' => room_chat_public_media_url($row['profile_url'] ?? null) ?: null,
            'country' => $row['country'] ?? null,
            'is_mastermind' => 0,
        ];

        if (function_exists('applyMastermindMask')) {
            require_once __DIR__ . '/mastermind_helpers.php';
            $masked = applyMastermindMask($conn, [
                'user_id' => $out['user_id'],
                'username' => $out['username'],
                'name' => $out['user_name'],
                'user_name' => $out['user_name'],
                'profile_url' => $out['profile_url'],
                'country' => $out['country'],
            ], true);
            $out['username'] = (string) ($masked['username'] ?? $out['username']);
            $out['user_name'] = (string) ($masked['user_name'] ?? $out['user_name']);
            if (!empty($masked['is_mastermind'])) {
                $out['user_id'] = null;
                $out['is_mastermind'] = 1;
                $out['profile_url'] = room_chat_public_media_url($masked['profile_url'] ?? $out['profile_url']) ?: null;
            }
        }

        return $out;
    }
}

if (!function_exists('room_chat_format_message_row')) {
    function room_chat_format_message_row(array $row, ?mysqli $conn = null): array
    {
        $messageType = strtolower(trim((string) ($row['message_type'] ?? 'text')));
        if ($messageType === '') {
            $messageType = 'text';
        }
        $mediaUrl = room_chat_public_media_url($row['media_url'] ?? '');
        if ($messageType === 'image' && $mediaUrl === '' && !empty($row['attachment_url'])) {
            $mediaUrl = room_chat_public_media_url((string) $row['attachment_url']);
        }

        $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;
        $username = (string) ($row['username'] ?? 'User');
        $userName = (string) ($row['user_name'] ?? ($row['name'] ?? $username));
        $profileUrl = room_chat_public_media_url($row['profile_url'] ?? null) ?: null;
        $isMastermind = !empty($row['is_mastermind']) ? 1 : 0;

        if ($conn instanceof mysqli && $userId > 0 && function_exists('applyMastermindMask')) {
            require_once __DIR__ . '/mastermind_helpers.php';
            $masked = applyMastermindMask($conn, [
                'user_id' => $userId,
                'username' => $username,
                'name' => $userName,
                'user_name' => $userName,
                'profile_url' => $profileUrl,
                'country' => $row['country'] ?? null,
            ], true);
            $username = (string) ($masked['username'] ?? $username);
            $userName = (string) ($masked['user_name'] ?? $userName);
            if (!empty($masked['is_mastermind'])) {
                $userId = 0;
                $isMastermind = 1;
                $profileUrl = room_chat_public_media_url($masked['profile_url'] ?? $profileUrl) ?: null;
            }
        }

        $created = (string) ($row['created_at'] ?? $row['timestamp'] ?? date('Y-m-d H:i:s'));
        $tsIso = $created;
        try {
            $dt = new DateTime($created);
            $dt->setTimezone(new DateTimeZone('UTC'));
            $tsIso = $dt->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable $e) {
            $tsIso = gmdate('Y-m-d\TH:i:s\Z');
        }

        $message = (string) ($row['message'] ?? '');
        $payload = [
            'message_id' => isset($row['message_id']) ? (int) $row['message_id'] : (isset($row['id']) ? (int) $row['id'] : null),
            'room_id' => (int) ($row['room_id'] ?? 0),
            'user_id' => $userId > 0 ? $userId : null,
            'username' => $username,
            'user_name' => $userName,
            'profile_url' => $profileUrl,
            'message' => $message,
            'message_text' => $message,
            'caption' => $message,
            'message_type' => $messageType,
            'media_url' => $mediaUrl,
            'attachment_url' => $mediaUrl,
            'image_url' => $messageType === 'image' ? $mediaUrl : '',
            'is_mastermind' => $isMastermind,
            'timestamp' => $tsIso,
            'created_at' => $created,
        ];

        return $payload;
    }
}

if (!function_exists('room_chat_broadcast_payload')) {
    function room_chat_broadcast_payload(array $payload): array
    {
        return array_merge($payload, [
            'event' => 'message',
            'action' => 'message',
            'type' => 'message',
            'data' => $payload,
        ]);
    }
}

if (!function_exists('room_chat_broadcast_to_room')) {
    function room_chat_broadcast_to_room(int $roomId, array $payload): bool
    {
        try {
            if (!function_exists('ws_push_seats')) {
                require_once __DIR__ . '/websocket_push_helper.php';
            }
            if (!function_exists('ws_push_seats')) {
                return false;
            }
            return ws_push_seats('message', $payload, $roomId);
        } catch (Throwable $e) {
            error_log('room_chat_broadcast_to_room: ' . $e->getMessage());
            return false;
        }
    }
}
