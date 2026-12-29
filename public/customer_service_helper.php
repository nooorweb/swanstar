<?php
/**
 * Customer Service support-channel helpers.
 *
 * This subsystem deliberately uses its own tables. Nothing here writes to the
 * normal user chat, room chat, conversation, or assistant-message tables.
 */

if (!function_exists('customer_service_ensure_schema')) {
    function customer_service_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('customer_service_iso_time')) {
    function customer_service_iso_time($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $timestamp = strtotime($value . ' UTC');
        return $timestamp === false ? null : gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }
}

if (!function_exists('customer_service_public_url')) {
    function customer_service_public_url($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (preg_match('~^https://~i', $value)) {
            return $value;
        }
        return 'https://swanstarvoice.online/' . ltrim($value, '/');
    }
}

if (!function_exists('customer_service_user')) {
    function customer_service_user(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $conn->prepare(
            "SELECT id, COALESCE(NULLIF(name, ''), NULLIF(username, ''), CONCAT('User ', id)) AS display_name,
                    profile_url, is_customer_support_agent, last_support_heartbeat_at
             FROM users WHERE id = ? LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }
}

if (!function_exists('customer_service_is_agent')) {
    function customer_service_is_agent(mysqli $conn, int $userId): bool
    {
        $user = customer_service_user($conn, $userId);
        return $user !== null && (int) ($user['is_customer_support_agent'] ?? 0) === 1;
    }
}

if (!function_exists('customer_service_availability')) {
    /** @return array{agents_available:bool,available_agent_count:int} */
    function customer_service_availability(mysqli $conn): array
    {
        $result = $conn->query(
            "SELECT COUNT(*) AS total
             FROM users
             WHERE is_customer_support_agent = 1
               AND last_support_heartbeat_at >= (UTC_TIMESTAMP() - INTERVAL 2 MINUTE)"
        );
        $count = $result ? (int) (($result->fetch_assoc()['total'] ?? 0)) : 0;
        return [
            'agents_available' => $count > 0,
            'available_agent_count' => $count,
        ];
    }
}

if (!function_exists('customer_service_query_select_sql')) {
    function customer_service_query_select_sql(): string
    {
        return "SELECT q.id, q.user_id,
                       COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), CONCAT('User ', u.id)) AS user_name,
                       COALESCE(u.profile_url, '') AS user_avatar,
                       q.status, q.assigned_agent_id,
                       COALESCE(NULLIF(a.name, ''), NULLIF(a.username, ''), '') AS assigned_agent_name,
                       COALESCE(m.body, '') AS last_body,
                       COALESCE(m.message_type, '') AS last_message_type,
                       q.created_at, q.updated_at
                FROM customer_service_queries q
                JOIN users u ON u.id = q.user_id
                LEFT JOIN users a ON a.id = q.assigned_agent_id
                LEFT JOIN customer_service_messages m ON m.id = (
                    SELECT cm.id FROM customer_service_messages cm
                    WHERE cm.query_id = q.id ORDER BY cm.id DESC LIMIT 1
                )";
    }
}

if (!function_exists('customer_service_last_message_label')) {
    function customer_service_last_message_label(array $row): string
    {
        $type = (string) ($row['last_message_type'] ?? '');
        if ($type === 'image') {
            return 'Photo';
        }
        if ($type === 'voice') {
            return 'Voice note';
        }
        return (string) ($row['last_body'] ?? '');
    }
}

if (!function_exists('customer_service_unread_count')) {
    function customer_service_unread_count(mysqli $conn, int $queryId, int $viewerId, bool $viewerIsAgent): int
    {
        $role = $viewerIsAgent ? 'user' : 'agent';
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total
             FROM customer_service_messages m
             LEFT JOIN customer_service_query_reads r
               ON r.query_id = m.query_id AND r.user_id = ?
             WHERE m.query_id = ? AND m.sender_role = ?
               AND m.id > COALESCE(r.last_read_message_id, 0)"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('iis', $viewerId, $queryId, $role);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['total'] ?? 0);
    }
}

if (!function_exists('customer_service_format_query')) {
    function customer_service_format_query(mysqli $conn, array $row, int $viewerId = 0, ?bool $viewerIsAgent = null): array
    {
        $queryId = (int) ($row['id'] ?? 0);
        $unread = isset($row['unread_count'])
            ? (int) $row['unread_count']
            : ($viewerId > 0
                ? customer_service_unread_count($conn, $queryId, $viewerId, (bool) $viewerIsAgent)
                : 0);
        return [
            'id' => $queryId,
            'user_id' => (int) ($row['user_id'] ?? 0),
            'user_name' => (string) ($row['user_name'] ?? ''),
            'user_avatar' => customer_service_public_url($row['user_avatar'] ?? ''),
            'status' => (string) ($row['status'] ?? 'waiting'),
            'assigned_agent_id' => !empty($row['assigned_agent_id']) ? (int) $row['assigned_agent_id'] : null,
            'assigned_agent_name' => (string) ($row['assigned_agent_name'] ?? ''),
            'last_message' => customer_service_last_message_label($row),
            'unread_count' => $unread,
            'created_at' => customer_service_iso_time($row['created_at'] ?? ''),
            'updated_at' => customer_service_iso_time($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('customer_service_get_query_row')) {
    function customer_service_get_query_row(mysqli $conn, int $queryId): ?array
    {
        $sql = customer_service_query_select_sql() . ' WHERE q.id = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $queryId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }
}

if (!function_exists('customer_service_get_open_query_for_user')) {
    function customer_service_get_open_query_for_user(mysqli $conn, int $userId): ?array
    {
        $sql = customer_service_query_select_sql()
            . " WHERE q.user_id = ? AND q.status IN ('waiting', 'in_progress') ORDER BY q.id DESC LIMIT 1";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }
}

if (!function_exists('customer_service_customer_total_unread_count')) {
    function customer_service_customer_total_unread_count(mysqli $conn, int $userId): int
    {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total
             FROM customer_service_messages m
             JOIN customer_service_queries q ON q.id = m.query_id
             LEFT JOIN customer_service_query_reads r
               ON r.query_id = m.query_id AND r.user_id = ?
             WHERE q.user_id = ?
               AND m.sender_role = 'agent'
               AND m.id > COALESCE(r.last_read_message_id, 0)"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $userId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['total'] ?? 0);
    }
}

if (!function_exists('customer_service_agent_total_unread_count')) {
    function customer_service_agent_total_unread_count(mysqli $conn, int $agentId): int
    {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total
             FROM customer_service_messages m
             JOIN customer_service_queries q ON q.id = m.query_id
             LEFT JOIN customer_service_query_reads r
               ON r.query_id = m.query_id AND r.user_id = ?
             WHERE q.status IN ('waiting', 'in_progress')
               AND m.sender_role = 'user'
               AND m.id > COALESCE(r.last_read_message_id, 0)"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $agentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['total'] ?? 0);
    }
}

if (!function_exists('customer_service_messages')) {
    function customer_service_messages(mysqli $conn, int $queryId, int $viewerId = 0): array
    {
        $lastReadId = 0;
        if ($viewerId > 0) {
            $rStmt = $conn->prepare('SELECT last_read_message_id FROM customer_service_query_reads WHERE query_id = ? AND user_id = ? LIMIT 1');
            if ($rStmt) {
                $rStmt->bind_param('ii', $queryId, $viewerId);
                $rStmt->execute();
                $rRow = $rStmt->get_result()->fetch_assoc();
                $rStmt->close();
                if ($rRow && isset($rRow['last_read_message_id'])) {
                    $lastReadId = (int) $rRow['last_read_message_id'];
                }
            }
        }

        $stmt = $conn->prepare(
            "SELECT m.id, m.query_id, m.sender_id,
                    COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''),
                        CASE WHEN m.sender_role = 'system' THEN 'Customer Service' ELSE CONCAT('User ', m.sender_id) END) AS sender_name,
                    m.sender_role, m.message_type, COALESCE(m.body, '') AS body,
                    m.attachment_url, m.duration, m.created_at
             FROM customer_service_messages m
             LEFT JOIN users u ON u.id = m.sender_id
             WHERE m.query_id = ? ORDER BY m.id ASC"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $queryId);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = [];
        while ($row = $result->fetch_assoc()) {
            $msgId = (int) $row['id'];
            $senderId = (int) $row['sender_id'];
            $isRead = ($viewerId > 0) ? ($msgId <= $lastReadId || $senderId === $viewerId) : true;
            $messages[] = [
                'id' => $msgId,
                'query_id' => (int) $row['query_id'],
                'sender_id' => $senderId,
                'sender_name' => (string) $row['sender_name'],
                'sender_role' => (string) $row['sender_role'],
                'message_type' => (string) $row['message_type'],
                'body' => (string) $row['body'],
                'attachment_url' => customer_service_public_url($row['attachment_url'] ?? ''),
                'duration' => (int) $row['duration'],
                'is_read' => (bool) $isRead,
                'created_at' => customer_service_iso_time($row['created_at'] ?? ''),
            ];
        }
        $stmt->close();
        return $messages;
    }
}

if (!function_exists('customer_service_store_upload')) {
    /** @return array{relative:string,absolute:string} */
    function customer_service_store_upload(string $messageType): array
    {
        $field = $messageType === 'image' ? 'image' : 'voice';
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            throw new InvalidArgumentException($field . '_required');
        }
        $file = $_FILES[$field];
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($field . '_upload_failed');
        }
        $size = (int) ($file['size'] ?? 0);
        $max = $messageType === 'image' ? 10 * 1024 * 1024 : 25 * 1024 * 1024;
        if ($size <= 0 || $size > $max) {
            throw new InvalidArgumentException($field . '_size_invalid');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->file($tmp));
        $imageTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        $voiceTypes = [
            'audio/mp4' => 'm4a',
            'audio/x-m4a' => 'm4a',
            'audio/m4a' => 'm4a',
            'audio/aac' => 'm4a',
        ];
        $allowed = $messageType === 'image' ? $imageTypes : $voiceTypes;
        if (!isset($allowed[$mime])) {
            throw new InvalidArgumentException($field . '_type_invalid');
        }

        $subdir = gmdate('Y/m');
        $directory = __DIR__ . '/uploads/customer_service/' . $subdir;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('upload_directory_failed');
        }
        $filename = bin2hex(random_bytes(18)) . '.' . $allowed[$mime];
        $absolute = $directory . '/' . $filename;
        if (!move_uploaded_file($tmp, $absolute)) {
            throw new RuntimeException('upload_save_failed');
        }
        return [
            'relative' => 'uploads/customer_service/' . $subdir . '/' . $filename,
            'absolute' => $absolute,
        ];
    }
}

if (!function_exists('customer_service_notify_user')) {
    function customer_service_notify_user(mysqli $conn, int $userId, string $title, string $body, array $data): array
    {
        $config = __DIR__ . '/fcm_config.php';
        if (is_file($config)) {
            require_once $config;
        }
        require_once __DIR__ . '/fcm_send_helper.php';
        if (!function_exists('send_fcm_to_user')) {
            $err = 'FCM helper unavailable';
            error_log("[CustomerService FCM] User ID: {$userId} | Token Found: no | Error: {$err}");
            return ['success' => false, 'sent' => false, 'message' => $err, 'token_found' => false, 'firebase_error' => $err];
        }

        $tokens = function_exists('fcm_get_user_tokens') ? fcm_get_user_tokens($conn, $userId) : [];
        $tokenFound = !empty($tokens);

        // Ensure string types for all data values as required by FCM specification
        $cleanData = [];
        foreach ($data as $k => $v) {
            $cleanData[(string) $k] = is_string($v) ? $v : (string) $v;
        }

        $out = send_fcm_to_user($conn, $userId, $title, $body, $cleanData);

        $msgId = $out['response']['name'] ?? ($out['response']['message_id'] ?? null);
        $error = empty($out['success']) ? ($out['message'] ?? 'Unknown error') : null;

        $out['token_found'] = $tokenFound;
        $out['firebase_message_id'] = $msgId;
        $out['firebase_error'] = $error;

        if (!empty($out['success']) && $msgId) {
            error_log("[CustomerService FCM] User ID: {$userId} | Token Found: yes | Firebase Message ID: {$msgId}");
        } else {
            $errStr = $error ?: ($tokenFound ? 'Unknown error' : 'No FCM token found');
            error_log("[CustomerService FCM] User ID: {$userId} | Token Found: " . ($tokenFound ? 'yes' : 'no') . " | Error: {$errStr}");
        }

        return $out;
    }
}

if (!function_exists('customer_service_notify_available_agents')) {
    function customer_service_notify_available_agents(mysqli $conn, int $queryId, bool $reminder = false): array
    {
        $stmt = $conn->prepare(
            "SELECT id FROM users
             WHERE is_customer_support_agent = 1
               AND last_support_heartbeat_at >= (UTC_TIMESTAMP() - INTERVAL 2 MINUTE)"
        );
        if (!$stmt) {
            return ['eligible' => 0, 'sent' => 0];
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $agentIds = [];
        while ($row = $result->fetch_assoc()) {
            $agentIds[] = (int) $row['id'];
        }
        $stmt->close();

        // If nobody is available, do not push, but still save the query
        if (empty($agentIds)) {
            return ['eligible' => 0, 'sent' => 0];
        }

        $title = $reminder ? 'Customer Service Reminder' : 'New Customer Service Query';
        $body = $reminder
            ? 'A customer service query is still waiting.'
            : 'A user is waiting for support.';
        $type = $reminder ? 'customer_service_reminder' : 'customer_service';
        $sent = 0;
        foreach ($agentIds as $agentId) {
            $out = customer_service_notify_user($conn, $agentId, $title, $body, [
                'type' => (string) $type,
                'audience' => 'agent',
                'query_id' => (string) $queryId,
            ]);
            if (!empty($out['sent'])) {
                $sent++;
            }
        }
        return ['eligible' => count($agentIds), 'sent' => $sent];
    }
}

if (!function_exists('customer_service_process_due_reminders')) {
    /** Claim due reminders atomically, then notify currently available agents once. */
    function customer_service_process_due_reminders(mysqli $conn, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $result = $conn->query(
            "SELECT id FROM customer_service_queries
             WHERE status = 'waiting'
               AND reminder_sent_at IS NULL
               AND reminder_due_at IS NOT NULL
               AND reminder_due_at <= UTC_TIMESTAMP()
             ORDER BY reminder_due_at ASC LIMIT {$limit}"
        );
        if (!$result) {
            return ['claimed' => 0, 'notifications_sent' => 0];
        }
        $ids = [];
        while ($row = $result->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }

        $claimed = 0;
        $sent = 0;
        $claim = $conn->prepare(
            "UPDATE customer_service_queries
             SET reminder_sent_at = UTC_TIMESTAMP()
             WHERE id = ? AND status = 'waiting' AND reminder_sent_at IS NULL"
        );
        if (!$claim) {
            return ['claimed' => 0, 'notifications_sent' => 0];
        }
        foreach ($ids as $queryId) {
            $claim->bind_param('i', $queryId);
            $claim->execute();
            if ($claim->affected_rows !== 1) {
                continue;
            }
            $claimed++;
            $out = customer_service_notify_available_agents($conn, $queryId, true);
            $sent += (int) ($out['sent'] ?? 0);
        }
        $claim->close();
        return ['claimed' => $claimed, 'notifications_sent' => $sent];
    }
}

if (!function_exists('customer_service_admin_allowed')) {
    function customer_service_admin_allowed(mysqli $conn): bool
    {
        $adminId = (int) ($_SESSION['user_id'] ?? 0);
        if ($adminId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT role, is_active FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$admin || (int) ($admin['is_active'] ?? 1) !== 1) {
            return false;
        }
        if (strtolower(trim((string) ($admin['role'] ?? ''))) === 'admin') {
            return true;
        }
        $perm = $conn->prepare("SELECT 1 FROM admin_permissions WHERE admin_id = ? AND permission_key = 'customer_service' LIMIT 1");
        if (!$perm) {
            return false;
        }
        $perm->bind_param('i', $adminId);
        $perm->execute();
        $allowed = (bool) $perm->get_result()->fetch_row();
        $perm->close();
        return $allowed;
    }
}

if (!function_exists('customer_service_log_admin_change')) {
    function customer_service_log_admin_change(mysqli $conn, string $action, int $targetUserId, string $oldValue, string $newValue): void
    {
        $adminId = (int) ($_SESSION['user_id'] ?? 0);
        if ($adminId <= 0) {
            return;
        }
        $stmt = $conn->prepare(
            'INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('isiss', $adminId, $action, $targetUserId, $oldValue, $newValue);
        $stmt->execute();
        $stmt->close();
    }
}
