<?php

function channel_column_exists(mysqli $conn, string $table, string $column): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function channel_index_exists(mysqli $conn, string $table, string $indexName): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeIndex = $conn->real_escape_string($indexName);
    $result = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function channel_add_column_if_missing(mysqli $conn, string $table, string $column, string $definition): void
{
    if (!channel_column_exists($conn, $table, $column)) {
        $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function channel_ensure_schema(mysqli $conn): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS channels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            slug VARCHAR(180) NOT NULL,
            description TEXT DEFAULT NULL,
            cover_image TEXT DEFAULT NULL,
            visibility ENUM('public') NOT NULL DEFAULT 'public',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by_admin_id INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_channel_slug (slug),
            INDEX idx_channel_active (is_active),
            INDEX idx_channel_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS channel_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            channel_id INT NOT NULL,
            user_id INT NOT NULL,
            role ENUM('member', 'admin') NOT NULL DEFAULT 'member',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME DEFAULT NULL,
            UNIQUE KEY uniq_channel_user (channel_id, user_id),
            INDEX idx_channel_members_channel (channel_id),
            INDEX idx_channel_members_user (user_id),
            INDEX idx_channel_members_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS channel_messages (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            channel_id INT NOT NULL,
            sender_id INT NOT NULL,
            message LONGTEXT DEFAULT NULL,
            message_type ENUM('text', 'image', 'voice', 'file') NOT NULL DEFAULT 'text',
            file_path TEXT DEFAULT NULL,
            media_duration INT DEFAULT NULL,
            metadata_json LONGTEXT DEFAULT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            deleted_at DATETIME DEFAULT NULL,
            INDEX idx_channel_messages_channel (channel_id),
            INDEX idx_channel_messages_sender (sender_id),
            INDEX idx_channel_messages_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS channel_activity_logs (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            channel_id INT NOT NULL,
            actor_user_id INT DEFAULT NULL,
            actor_admin_id INT DEFAULT NULL,
            target_user_id INT DEFAULT NULL,
            action_type VARCHAR(50) NOT NULL,
            details_json LONGTEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_channel_activity_channel (channel_id),
            INDEX idx_channel_activity_action (action_type),
            INDEX idx_channel_activity_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    channel_add_column_if_missing($conn, 'channels', 'cover_image', 'TEXT DEFAULT NULL');
    channel_add_column_if_missing($conn, 'channels', 'visibility', "ENUM('public') NOT NULL DEFAULT 'public'");
    channel_add_column_if_missing($conn, 'channels', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');
    channel_add_column_if_missing($conn, 'channels', 'created_by_admin_id', 'INT DEFAULT NULL');

    if (!channel_index_exists($conn, 'channels', 'uniq_channel_slug')) {
        $conn->query("CREATE UNIQUE INDEX uniq_channel_slug ON channels (slug)");
    }
    if (!channel_index_exists($conn, 'channel_members', 'uniq_channel_user')) {
        $conn->query("CREATE UNIQUE INDEX uniq_channel_user ON channel_members (channel_id, user_id)");
    }
}

function channel_request_json(): array
{
    static $payload = null;
    if ($payload !== null) {
        return $payload;
    }

    $payload = [];
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false || stripos($contentType, 'text/json') !== false) {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
    }

    return $payload;
}

function channel_request_value(string $key, $default = null)
{
    $json = channel_request_json();
    if (array_key_exists($key, $json)) {
        return $json[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function channel_response(string $status, string $message, array $data = [], int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

function channel_request_headers(): array
{
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            return $headers;
        }
    }

    $headers = [];
    foreach ($_SERVER as $key => $value) {
        if (strpos($key, 'HTTP_') !== 0) {
            continue;
        }

        $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
        $headers[$name] = $value;
    }

    return $headers;
}

function channel_request_bearer_token(): string
{
    $headers = channel_request_headers();
    $authorization = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    if (is_string($authorization) && $authorization !== '') {
        if (preg_match('/Bearer\s+(\S+)/i', $authorization, $matches)) {
            return trim((string) $matches[1]);
        }
        if (preg_match('/^bearer(\S+)$/i', trim($authorization), $matches)) {
            return trim((string) $matches[1]);
        }
    }

    if (!function_exists('mobile_read_auth_header')) {
        $compat = __DIR__ . '/mobile_api_compat_helper.php';
        if (is_file($compat)) {
            require_once $compat;
        }
    }

    if (function_exists('mobile_read_auth_header')) {
        $auth = mobile_read_auth_header();
        if ($auth !== '') {
            global $API_TOKEN;
            $staticToken = (string) ($API_TOKEN ?? '');
            $isStatic = $staticToken !== '' && function_exists('mobile_api_token_valid')
                && mobile_api_token_valid($staticToken);
            if (!$isStatic) {
                if (preg_match('/Bearer\s+(\S+)/i', $auth, $matches)) {
                    return trim((string) $matches[1]);
                }
                if (preg_match('/^bearer(\S+)$/i', $auth, $matches)) {
                    return trim((string) $matches[1]);
                }
                return trim($auth);
            }
        }
    }

    foreach (['token', 'api_token'] as $key) {
        if (!empty($_GET[$key])) {
            return trim((string) $_GET[$key]);
        }
        if (!empty($_POST[$key])) {
            return trim((string) $_POST[$key]);
        }
    }

    return '';
}

function channel_find_user_by_token(mysqli $conn, string $token): ?array
{
    if ($token === '') {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM users
        WHERE api_token = ?
        LIMIT 1
    ");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc() ?: null;
    $stmt->close();

    return $user;
}

function channel_require_api_user(mysqli $conn): array
{
    $token = channel_request_bearer_token();
    if ($token === '') {
        channel_response('error', 'Authorization token missing', [], 401);
    }

    $user = channel_find_user_by_token($conn, $token);
    if (!$user) {
        channel_response('error', 'Invalid or expired token', [], 401);
    }

    if (!function_exists('ban_enforce_exit_if_banned')) {
        $banHelper = __DIR__ . '/ban_enforcement_helper.php';
        if (is_file($banHelper)) {
            require_once $banHelper;
        }
    }
    if (function_exists('ban_enforce_exit_if_banned')) {
        ban_enforce_exit_if_banned($conn, (int) ($user['id'] ?? 0));
    }

    return $user;
}

function channel_build_absolute_url(string $path): string
{
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/' . ltrim($path, '/');
}

function channel_slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? $value : 'channel';
}

function channel_generate_unique_slug(mysqli $conn, string $name): string
{
    $base = channel_slugify($name);
    $slug = $base;
    $suffix = 1;

    while (true) {
        $stmt = $conn->prepare("SELECT id FROM channels WHERE slug = ? LIMIT 1");
        $stmt->bind_param('s', $slug);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            return $slug;
        }

        $suffix++;
        $slug = $base . '-' . $suffix;
    }
}

function channel_user_exists(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function channel_member_role(mysqli $conn, int $channelId, int $userId): ?string
{
    $stmt = $conn->prepare("
        SELECT role
        FROM channel_members
        WHERE channel_id = ? AND user_id = ? AND is_active = 1
        LIMIT 1
    ");
    $stmt->bind_param('ii', $channelId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $role = null;
    if ($row = $result->fetch_assoc()) {
        $role = (string) $row['role'];
    }
    $stmt->close();
    return $role;
}

function channel_join_member(mysqli $conn, int $channelId, int $userId, string $role = 'member'): void
{
    $stmt = $conn->prepare("
        INSERT INTO channel_members (channel_id, user_id, role, is_active, joined_at, last_seen_at)
        VALUES (?, ?, ?, 1, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            role = VALUES(role),
            is_active = 1,
            last_seen_at = NOW()
    ");
    $stmt->bind_param('iis', $channelId, $userId, $role);
    $stmt->execute();
    $stmt->close();
}

function channel_touch_member(mysqli $conn, int $channelId, int $userId): void
{
    $stmt = $conn->prepare("
        UPDATE channel_members
        SET last_seen_at = NOW()
        WHERE channel_id = ? AND user_id = ?
    ");
    $stmt->bind_param('ii', $channelId, $userId);
    $stmt->execute();
    $stmt->close();
}

function channel_log_activity(
    mysqli $conn,
    int $channelId,
    string $actionType,
    ?int $actorUserId = null,
    ?int $actorAdminId = null,
    ?int $targetUserId = null,
    array $details = []
): void {
    $detailsJson = !empty($details) ? json_encode($details, JSON_UNESCAPED_SLASHES) : null;
    $stmt = $conn->prepare("
        INSERT INTO channel_activity_logs
            (channel_id, actor_user_id, actor_admin_id, target_user_id, action_type, details_json)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('iiiiss', $channelId, $actorUserId, $actorAdminId, $targetUserId, $actionType, $detailsJson);
    $stmt->execute();
    $stmt->close();
}

function channel_get_upload_config(string $messageType): array
{
    switch ($messageType) {
        case 'image':
            return [
                'dir' => 'uploads/channels/images/',
                'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            ];
        case 'voice':
            return [
                'dir' => 'uploads/channels/voice/',
                'extensions' => ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'webm', 'amr'],
            ];
        default:
            return [
                'dir' => 'uploads/channels/files/',
                'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'txt', 'mp4', 'mov', 'mp3', 'wav'],
            ];
    }
}

function channel_handle_media_upload(string $fieldName, string $messageType): array
{
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        return [null, null];
    }

    $config = channel_get_upload_config($messageType);
    $extension = strtolower(pathinfo((string) $_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $config['extensions'], true)) {
        throw new RuntimeException('Invalid file type for ' . $messageType . ' message');
    }

    $relativeDir = $config['dir'];
    $absoluteDir = __DIR__ . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('Failed to create upload directory');
    }

    $filename = $messageType . '_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $extension;
    $relativePath = $relativeDir . $filename;
    $absolutePath = __DIR__ . '/' . $relativePath;

    if (!move_uploaded_file((string) $_FILES[$fieldName]['tmp_name'], $absolutePath)) {
        throw new RuntimeException('Failed to store uploaded file');
    }

    return [$relativePath, channel_build_absolute_url($relativePath)];
}

function channel_fetch_channels(mysqli $conn, int $userId = 0): array
{
    channel_ensure_schema($conn);

    $sql = "
        SELECT
            c.*,
            (SELECT COUNT(*) FROM channel_members cm WHERE cm.channel_id = c.id AND cm.is_active = 1) AS member_count,
            (SELECT COUNT(*) FROM channel_members cm WHERE cm.channel_id = c.id AND cm.is_active = 1 AND cm.role = 'admin') AS channel_admin_count,
            (SELECT COUNT(*) FROM channel_messages msg WHERE msg.channel_id = c.id AND msg.is_deleted = 0) AS message_count,
            (SELECT MAX(msg.created_at) FROM channel_messages msg WHERE msg.channel_id = c.id AND msg.is_deleted = 0) AS last_message_at";

    if ($userId > 0) {
        $sql .= ",
            EXISTS(
                SELECT 1 FROM channel_members cm
                WHERE cm.channel_id = c.id AND cm.user_id = ? AND cm.is_active = 1
            ) AS is_joined,
            (
                SELECT cm.role FROM channel_members cm
                WHERE cm.channel_id = c.id AND cm.user_id = ? AND cm.is_active = 1
                LIMIT 1
            ) AS member_role";
    }

    $sql .= "
        FROM channels c
        ORDER BY c.is_active DESC, c.updated_at DESC, c.created_at DESC
    ";

    $stmt = $conn->prepare($sql);
    if ($userId > 0) {
        $stmt->bind_param('ii', $userId, $userId);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (int) $row['is_active'];
        $row['member_count'] = (int) $row['member_count'];
        $row['channel_admin_count'] = (int) $row['channel_admin_count'];
        $row['message_count'] = (int) $row['message_count'];
        $row['is_joined'] = isset($row['is_joined']) ? (bool) $row['is_joined'] : false;
        $row['cover_image_url'] = !empty($row['cover_image']) ? channel_build_absolute_url((string) $row['cover_image']) : null;
        $rows[] = $row;
    }
    $stmt->close();

    return $rows;
}

function channel_fetch_members(mysqli $conn, int $channelId): array
{
    $stmt = $conn->prepare("
        SELECT
            cm.channel_id,
            cm.user_id,
            cm.role,
            cm.joined_at,
            cm.last_seen_at,
            u.username,
            COALESCE(NULLIF(u.name, ''), u.username) AS display_name,
            u.profile_url,
            (
                SELECT COUNT(*)
                FROM channel_messages msg
                WHERE msg.channel_id = cm.channel_id AND msg.sender_id = cm.user_id AND msg.is_deleted = 0
            ) AS sent_messages
        FROM channel_members cm
        JOIN users u ON u.id = cm.user_id
        WHERE cm.channel_id = ? AND cm.is_active = 1
        ORDER BY FIELD(cm.role, 'admin', 'member'), cm.joined_at ASC
    ");
    $stmt->bind_param('i', $channelId);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $row['user_id'] = (int) $row['user_id'];
        $row['sent_messages'] = (int) $row['sent_messages'];
        $row['profile_url'] = !empty($row['profile_url']) ? channel_build_absolute_url((string) $row['profile_url']) : null;
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function channel_fetch_messages(mysqli $conn, int $channelId, int $limit = 100, int $offset = 0): array
{
    $stmt = $conn->prepare("
        SELECT
            msg.*,
            u.username,
            COALESCE(NULLIF(u.name, ''), u.username) AS display_name,
            u.profile_url
        FROM channel_messages msg
        JOIN users u ON u.id = msg.sender_id
        WHERE msg.channel_id = ? AND msg.is_deleted = 0
        ORDER BY msg.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param('iii', $channelId, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['channel_id'] = (int) $row['channel_id'];
        $row['sender_id'] = (int) $row['sender_id'];
        $row['media_duration'] = $row['media_duration'] !== null ? (int) $row['media_duration'] : null;
        $row['file_url'] = !empty($row['file_path']) ? channel_build_absolute_url((string) $row['file_path']) : null;
        $row['profile_url'] = !empty($row['profile_url']) ? channel_build_absolute_url((string) $row['profile_url']) : null;
        $rows[] = $row;
    }
    $stmt->close();

    return array_reverse($rows);
}

function channel_fetch_activity(mysqli $conn, int $channelId, int $limit = 100): array
{
    $stmt = $conn->prepare("
        SELECT
            log.*,
            u.username AS actor_username,
            COALESCE(NULLIF(u.name, ''), u.username) AS actor_display_name,
            tu.username AS target_username,
            COALESCE(NULLIF(tu.name, ''), tu.username) AS target_display_name,
            a.username AS actor_admin_username
        FROM channel_activity_logs log
        LEFT JOIN users u ON u.id = log.actor_user_id
        LEFT JOIN users tu ON tu.id = log.target_user_id
        LEFT JOIN admins a ON a.id = log.actor_admin_id
        WHERE log.channel_id = ?
        ORDER BY log.created_at DESC
        LIMIT ?
    ");
    $stmt->bind_param('ii', $channelId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['channel_id'] = (int) $row['channel_id'];
        $row['actor_user_id'] = $row['actor_user_id'] !== null ? (int) $row['actor_user_id'] : null;
        $row['actor_admin_id'] = $row['actor_admin_id'] !== null ? (int) $row['actor_admin_id'] : null;
        $row['target_user_id'] = $row['target_user_id'] !== null ? (int) $row['target_user_id'] : null;
        $row['details'] = !empty($row['details_json']) ? json_decode((string) $row['details_json'], true) : null;
        unset($row['details_json']);
        $rows[] = $row;
    }
    $stmt->close();

    return $rows;
}

function channel_fetch_channel_dashboard(mysqli $conn, int $channelId, int $viewerUserId = 0): ?array
{
    $channels = channel_fetch_channels($conn, $viewerUserId);
    foreach ($channels as $channel) {
        if ((int) $channel['id'] === $channelId) {
            $channel['members'] = channel_fetch_members($conn, $channelId);
            $channel['messages'] = channel_fetch_messages($conn, $channelId, 100, 0);
            $channel['activity'] = channel_fetch_activity($conn, $channelId, 100);
            return $channel;
        }
    }

    return null;
}
