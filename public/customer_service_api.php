<?php
/**
 * Swan Star Customer Service API.
 * Mobile actions use the configured static Bearer token. Admin actions require
 * the authenticated web-admin session and never accept mobile Bearer auth.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/customer_service_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function cs_response(int $httpStatus, string $status, array $data = [], string $code = '', string $message = ''): void
{
    http_response_code($httpStatus);
    $payload = ['status' => $status];
    if ($status === 'success') {
        $payload['data'] = $data;
    } else {
        $payload['code'] = $code !== '' ? $code : 'request_failed';
        $payload['message'] = $message !== '' ? $message : 'Request failed.';
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function cs_bearer_token(): string
{
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header === '' && function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $header = (string) $value;
                break;
            }
        }
    }
    return preg_match('/^Bearer\s+(.+)$/i', trim($header), $match) ? trim($match[1]) : '';
}

function cs_require_mobile_auth(string $expectedToken): void
{
    $provided = cs_bearer_token();
    if ($provided === '' || !hash_equals($expectedToken, $provided)) {
        cs_response(401, 'error', [], 'unauthorized', 'A valid Bearer token is required.');
    }
}

function cs_require_method(string $method): void
{
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), $method) !== 0) {
        header('Allow: ' . $method);
        cs_response(405, 'error', [], 'method_not_allowed', $method . ' is required for this action.');
    }
}

function cs_require_same_origin_admin_write(): void
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        return;
    }
    $originHost = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?? ''));
    $requestHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
    if ($originHost === '' || $requestHost === '') {
        return;
    }
    if (hash_equals($requestHost, $originHost)) {
        return;
    }
    $allowedHosts = [
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        'swanstarvoice.online',
        'localhost',
        '127.0.0.1',
    ];
    if (in_array($originHost, $allowedHosts, true) && in_array($requestHost, $allowedHosts, true)) {
        return;
    }
    cs_response(403, 'error', [], 'origin_forbidden', 'Admin changes must come from this admin portal.');
}

function cs_require_user(mysqli $conn, int $userId): array
{
    $user = customer_service_user($conn, $userId);
    if ($user === null) {
        cs_response(404, 'error', [], 'user_not_found', 'The requested user does not exist.');
    }
    return $user;
}

function cs_json_or_form_input(): array
{
    $input = $_POST;
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'application/json') !== false) {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        if (is_array($decoded)) {
            $input = array_merge($input, $decoded);
        }
    }
    return $input;
}

try {
    customer_service_ensure_schema($conn);
    @$conn->query("SET time_zone = '+00:00'");

    $input = cs_json_or_form_input();
    $action = trim((string) ($input['action'] ?? $_GET['action'] ?? ''));
    $adminActions = ['admin_users', 'assign_agent', 'unassign_agent', 'admin_overview'];
    $mobileActions = ['me', 'session', 'send', 'agent_inbox', 'query', 'mark_read', 'heartbeat'];

    if ($action === '' || (!in_array($action, $adminActions, true) && !in_array($action, $mobileActions, true))) {
        cs_response(400, 'error', [], 'invalid_action', 'A supported action is required.');
    }

    if (in_array($action, $adminActions, true)) {
        if (!customer_service_admin_allowed($conn)) {
            cs_response(401, 'error', [], 'admin_auth_required', 'An authorized web admin session is required.');
        }

        if ($action === 'admin_users') {
            cs_require_method('GET');
            $q = trim((string) ($_GET['q'] ?? ''));
            $numericSearch = $q !== '' && ctype_digit($q);
            $like = '%' . $q . '%';
            if ($numericSearch) {
                $userId = (int) $q;
                $stmt = $conn->prepare(
                    "SELECT id AS user_id, COALESCE(NULLIF(name, ''), NULLIF(username, ''), CONCAT('User ', id)) AS name,
                            COALESCE(profile_url, '') AS avatar, is_customer_support_agent AS is_agent
                     FROM users
                     WHERE id = ? OR name LIKE ? OR username LIKE ?
                     ORDER BY (id = ?) DESC, is_customer_support_agent DESC, id DESC LIMIT 50"
                );
                if (!$stmt) {
                    cs_response(500, 'error', [], 'query_failed', 'Unable to search users.');
                }
                $stmt->bind_param('issi', $userId, $like, $like, $userId);
            } else {
                $stmt = $conn->prepare(
                    "SELECT id AS user_id, COALESCE(NULLIF(name, ''), NULLIF(username, ''), CONCAT('User ', id)) AS name,
                            COALESCE(profile_url, '') AS avatar, is_customer_support_agent AS is_agent
                     FROM users
                     WHERE (? = '' OR name LIKE ? OR username LIKE ?)
                     ORDER BY is_customer_support_agent DESC, id DESC LIMIT 50"
                );
                if (!$stmt) {
                    cs_response(500, 'error', [], 'query_failed', 'Unable to search users.');
                }
                $stmt->bind_param('sss', $q, $like, $like);
            }
            if (!$stmt->execute()) {
                cs_response(500, 'error', [], 'query_failed', 'Unable to search users.');
            }
            $result = $stmt->get_result();
            $users = [];
            while ($row = $result->fetch_assoc()) {
                $users[] = [
                    'user_id' => (int) $row['user_id'],
                    'name' => (string) $row['name'],
                    'avatar' => customer_service_public_url($row['avatar'] ?? ''),
                    'is_agent' => (bool) $row['is_agent'],
                ];
            }
            $stmt->close();
            cs_response(200, 'success', ['users' => $users]);
        }

        if ($action === 'assign_agent' || $action === 'unassign_agent') {
            cs_require_method('POST');
            cs_require_same_origin_admin_write();
            $targetUserId = (int) ($input['target_user_id'] ?? 0);
            $user = cs_require_user($conn, $targetUserId);
            $flag = $action === 'assign_agent' ? 1 : 0;
            $oldFlag = (int) ($user['is_customer_support_agent'] ?? 0);
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare(
                    'UPDATE users SET is_customer_support_agent = ?, last_support_heartbeat_at = NULL WHERE id = ?'
                );
                if (!$stmt) {
                    throw new RuntimeException('update_failed');
                }
                $stmt->bind_param('ii', $flag, $targetUserId);
                if (!$stmt->execute()) {
                    throw new RuntimeException('update_failed');
                }
                $stmt->close();
                if ($flag === 0) {
                    // Preserve every old reply while releasing unfinished work
                    // so another active agent can take over on their next reply.
                    $release = $conn->prepare(
                        "UPDATE customer_service_queries
                         SET assigned_agent_id = NULL, updated_at = UTC_TIMESTAMP()
                         WHERE assigned_agent_id = ? AND status = 'in_progress'"
                    );
                    if (!$release) {
                        throw new RuntimeException('release_failed');
                    }
                    $release->bind_param('i', $targetUserId);
                    if (!$release->execute()) {
                        throw new RuntimeException('release_failed');
                    }
                    $release->close();
                }
                $conn->commit();
            } catch (Throwable $adminUpdateError) {
                $conn->rollback();
                cs_response(500, 'error', [], 'update_failed', 'Unable to update the support agent.');
            }
            customer_service_log_admin_change(
                $conn,
                $flag ? 'assign_customer_support_agent' : 'unassign_customer_support_agent',
                $targetUserId,
                (string) $oldFlag,
                (string) $flag
            );
            cs_response(200, 'success', [
                'user_id' => $targetUserId,
                'is_agent' => (bool) $flag,
            ]);
        }

        if ($action === 'admin_overview') {
            cs_require_method('GET');
            $agents = [];
            $result = $conn->query(
                "SELECT id AS user_id,
                        COALESCE(NULLIF(name, ''), NULLIF(username, ''), CONCAT('User ', id)) AS name,
                        COALESCE(profile_url, '') AS avatar,
                        last_support_heartbeat_at,
                        (last_support_heartbeat_at >= (UTC_TIMESTAMP() - INTERVAL 2 MINUTE)) AS is_available
                 FROM users WHERE is_customer_support_agent = 1 ORDER BY is_available DESC, name ASC"
            );
            while ($result && ($row = $result->fetch_assoc())) {
                $agentId = (int) $row['user_id'];
                $handlingStmt = $conn->prepare(
                    "SELECT q.id AS query_id,
                            COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), CONCAT('User ', u.id)) AS user_name,
                            q.status
                     FROM customer_service_queries q JOIN users u ON u.id = q.user_id
                     WHERE q.assigned_agent_id = ? AND q.status IN ('waiting', 'in_progress')
                     ORDER BY q.updated_at DESC"
                );
                if (!$handlingStmt) {
                    throw new RuntimeException('Unable to load agent workloads.');
                }
                $handlingStmt->bind_param('i', $agentId);
                $handlingStmt->execute();
                $handlingResult = $handlingStmt->get_result();
                $handling = [];
                while ($item = $handlingResult->fetch_assoc()) {
                    $handling[] = [
                        'query_id' => (int) $item['query_id'],
                        'user_name' => (string) $item['user_name'],
                        'status' => (string) $item['status'],
                    ];
                }
                $handlingStmt->close();
                $agents[] = [
                    'user_id' => $agentId,
                    'name' => (string) $row['name'],
                    'avatar' => customer_service_public_url($row['avatar'] ?? ''),
                    'is_agent' => true,
                    'is_available' => (bool) $row['is_available'],
                    'active_query_count' => count($handling),
                    'handling' => $handling,
                    'last_heartbeat_at' => customer_service_iso_time($row['last_support_heartbeat_at'] ?? ''),
                ];
            }

            $queryRows = $conn->query(
                customer_service_query_select_sql()
                . " WHERE q.status IN ('waiting', 'in_progress')
                    ORDER BY FIELD(q.status, 'waiting', 'in_progress'), q.updated_at DESC LIMIT 500"
            );
            $queries = [];
            while ($queryRows && ($row = $queryRows->fetch_assoc())) {
                $queries[] = customer_service_format_query($conn, $row);
            }
            cs_response(200, 'success', ['agents' => $agents, 'queries' => $queries]);
        }
    }

    cs_require_mobile_auth((string) $API_TOKEN);
    $userId = (int) ($input['user_id'] ?? $_GET['user_id'] ?? 0);
    $user = cs_require_user($conn, $userId);
    $isAgent = (int) ($user['is_customer_support_agent'] ?? 0) === 1;
    $availability = customer_service_availability($conn);

    if ($action === 'me') {
        cs_require_method('GET');
        $unreadCount = customer_service_customer_total_unread_count($conn, $userId);
        $agentUnreadCount = $isAgent ? customer_service_agent_total_unread_count($conn, $userId) : 0;
        cs_response(200, 'success', array_merge([
            'is_agent' => $isAgent,
            'unread_count' => $unreadCount,
            'agent_unread_count' => $agentUnreadCount,
        ], $availability));
    }

    if ($action === 'session') {
        cs_require_method('GET');
        $queryRow = customer_service_get_open_query_for_user($conn, $userId);
        $query = $queryRow ? customer_service_format_query($conn, $queryRow, $userId, false) : null;
        $unreadCount = $query ? (int) ($query['unread_count'] ?? 0) : customer_service_customer_total_unread_count($conn, $userId);
        cs_response(200, 'success', array_merge([
            'is_agent' => $isAgent,
            'query' => $query,
            'unread_count' => $unreadCount,
            'messages' => $query ? customer_service_messages($conn, (int) $query['id'], $userId) : [],
        ], $availability));
    }

    if ($action === 'heartbeat') {
        cs_require_method('POST');
        if (!$isAgent) {
            cs_response(403, 'error', [], 'agent_required', 'Only Customer Support Agents can send a heartbeat.');
        }
        $stmt = $conn->prepare('UPDATE users SET last_support_heartbeat_at = UTC_TIMESTAMP() WHERE id = ? AND is_customer_support_agent = 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
        cs_response(200, 'success', [
            'is_agent' => true,
            'is_available' => true,
            'last_support_heartbeat_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    if ($action === 'agent_inbox') {
        cs_require_method('GET');
        if (!$isAgent) {
            cs_response(403, 'error', [], 'agent_required', 'Only Customer Support Agents can view the agent inbox.');
        }
        $sql = customer_service_query_select_sql()
            . " WHERE q.status IN ('waiting', 'in_progress')
                ORDER BY FIELD(q.status, 'waiting', 'in_progress'), q.updated_at DESC LIMIT 200";
        $result = $conn->query($sql);
        $queries = [];
        $totalAgentUnread = 0;
        while ($result && ($row = $result->fetch_assoc())) {
            $formatted = customer_service_format_query($conn, $row, $userId, true);
            $totalAgentUnread += (int) ($formatted['unread_count'] ?? 0);
            $queries[] = $formatted;
        }
        cs_response(200, 'success', [
            'queries' => $queries,
            'unread_count' => $totalAgentUnread,
        ]);
    }

    if ($action === 'query') {
        cs_require_method('GET');
        $queryId = (int) ($_GET['query_id'] ?? $input['query_id'] ?? 0);
        $queryRow = customer_service_get_query_row($conn, $queryId);
        if (!$queryRow) {
            cs_response(404, 'error', [], 'query_not_found', 'Customer Service query not found.');
        }
        if (!$isAgent && (int) $queryRow['user_id'] !== $userId) {
            cs_response(403, 'error', [], 'query_forbidden', 'You cannot view this Customer Service query.');
        }
        $viewingAsAgent = $isAgent && (int) $queryRow['user_id'] !== $userId;
        $formatted = customer_service_format_query($conn, $queryRow, $userId, $viewingAsAgent);
        cs_response(200, 'success', [
            'query' => $formatted,
            'unread_count' => (int) ($formatted['unread_count'] ?? 0),
            'messages' => customer_service_messages($conn, $queryId, $userId),
        ]);
    }

    if ($action === 'mark_read') {
        cs_require_method('POST');
        $queryId = (int) ($input['query_id'] ?? $_GET['query_id'] ?? $_POST['query_id'] ?? 0);
        if ($queryId <= 0 && !$isAgent) {
            $openQ = customer_service_get_open_query_for_user($conn, $userId);
            if ($openQ) {
                $queryId = (int) ($openQ['id'] ?? 0);
            }
        }

        if ($queryId > 0) {
            $queryRow = customer_service_get_query_row($conn, $queryId);
            if (!$queryRow) {
                cs_response(404, 'error', [], 'query_not_found', 'Customer Service query not found.');
            }
            if (!$isAgent && (int) $queryRow['user_id'] !== $userId) {
                cs_response(403, 'error', [], 'query_forbidden', 'You cannot update this Customer Service query.');
            }
            $stmt = $conn->prepare(
                "INSERT INTO customer_service_query_reads (query_id, user_id, last_read_message_id, read_at)
                 SELECT ?, ?, COALESCE(MAX(id), 0), UTC_TIMESTAMP()
                 FROM customer_service_messages WHERE query_id = ?
                 ON DUPLICATE KEY UPDATE
                    last_read_message_id = VALUES(last_read_message_id), read_at = VALUES(read_at)"
            );
            $stmt->bind_param('iii', $queryId, $userId, $queryId);
            $stmt->execute();
            $stmt->close();
        } elseif (!$isAgent) {
            $stmt = $conn->prepare(
                "INSERT INTO customer_service_query_reads (query_id, user_id, last_read_message_id, read_at)
                 SELECT q.id, ?, COALESCE(MAX(m.id), 0), UTC_TIMESTAMP()
                 FROM customer_service_queries q
                 LEFT JOIN customer_service_messages m ON m.query_id = q.id
                 WHERE q.user_id = ?
                 GROUP BY q.id
                 ON DUPLICATE KEY UPDATE
                    last_read_message_id = VALUES(last_read_message_id), read_at = VALUES(read_at)"
            );
            if ($stmt) {
                $stmt->bind_param('ii', $userId, $userId);
                $stmt->execute();
                $stmt->close();
            }
        }

        cs_response(200, 'success', [
            'query_id' => $queryId,
            'unread_count' => 0,
        ]);
    }

    if ($action === 'send') {
        cs_require_method('POST');
        $senderRole = trim((string) ($input['sender_role'] ?? ''));
        $messageType = trim((string) ($input['message_type'] ?? 'text'));
        $message = trim((string) ($input['message'] ?? ''));
        $queryId = (int) ($input['query_id'] ?? 0);
        $duration = max(0, min(86400, (int) ($input['duration'] ?? 0)));
        if (!in_array($senderRole, ['user', 'agent'], true)) {
            cs_response(422, 'error', [], 'invalid_sender_role', 'sender_role must be user or agent.');
        }
        if (!in_array($messageType, ['text', 'image', 'voice'], true)) {
            cs_response(422, 'error', [], 'invalid_message_type', 'message_type must be text, image, or voice.');
        }
        if ($messageType === 'text' && $message === '') {
            cs_response(422, 'error', [], 'message_required', 'A text message is required.');
        }
        if ($senderRole === 'agent' && !$isAgent) {
            cs_response(403, 'error', [], 'agent_required', 'Only Customer Support Agents can reply as an agent.');
        }
        if ($senderRole === 'agent' && $queryId <= 0) {
            cs_response(422, 'error', [], 'query_id_required', 'query_id is required for an agent reply.');
        }

        $storedUpload = null;
        $createdQuery = false;
        $firstAgentReply = false;
        $conn->begin_transaction();
        try {
            if ($senderRole === 'user') {
                $lockUser = $conn->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
                $lockUser->bind_param('i', $userId);
                $lockUser->execute();
                $lockUser->store_result();
                $lockUser->close();

                $find = $conn->prepare(
                    "SELECT id FROM customer_service_queries
                     WHERE user_id = ? AND status IN ('waiting', 'in_progress') ORDER BY id DESC LIMIT 1 FOR UPDATE"
                );
                $find->bind_param('i', $userId);
                $find->execute();
                $open = $find->get_result()->fetch_assoc();
                $find->close();
                if ($open) {
                    $openId = (int) $open['id'];
                    if ($queryId > 0 && $queryId !== $openId) {
                        throw new DomainException('query_forbidden');
                    }
                    $queryId = $openId;
                } else {
                    // A stale closed query_id from the client must not block the
                    // documented lifecycle: the next send starts a new query.
                    $insertQuery = $conn->prepare(
                        "INSERT INTO customer_service_queries
                            (channel_type, user_id, status, reminder_due_at, created_at, updated_at)
                         VALUES ('customer_service', ?, 'waiting', UTC_TIMESTAMP() + INTERVAL 5 MINUTE, UTC_TIMESTAMP(), UTC_TIMESTAMP())"
                    );
                    $insertQuery->bind_param('i', $userId);
                    if (!$insertQuery->execute()) {
                        throw new RuntimeException('query_create_failed');
                    }
                    $queryId = (int) $conn->insert_id;
                    $insertQuery->close();
                    $createdQuery = true;
                }
            } else {
                $lock = $conn->prepare(
                    "SELECT status, assigned_agent_id FROM customer_service_queries WHERE id = ? FOR UPDATE"
                );
                $lock->bind_param('i', $queryId);
                $lock->execute();
                $queryState = $lock->get_result()->fetch_assoc();
                $lock->close();
                if (!$queryState) {
                    throw new DomainException('query_not_found');
                }
                if ((string) $queryState['status'] === 'closed') {
                    throw new DomainException('query_closed');
                }
                $assignedAgentId = (int) ($queryState['assigned_agent_id'] ?? 0);
                if ($assignedAgentId > 0 && $assignedAgentId !== $userId) {
                    throw new DomainException('query_taken');
                }
                if ($assignedAgentId === 0 && (string) $queryState['status'] === 'waiting') {
                    $claim = $conn->prepare(
                        "UPDATE customer_service_queries
                         SET status = 'in_progress', assigned_agent_id = ?, first_agent_reply_at = UTC_TIMESTAMP(),
                             reminder_due_at = NULL, updated_at = UTC_TIMESTAMP()
                         WHERE id = ? AND status = 'waiting' AND assigned_agent_id IS NULL"
                    );
                    $claim->bind_param('ii', $userId, $queryId);
                    $claim->execute();
                    if ($claim->affected_rows !== 1) {
                        $claim->close();
                        throw new DomainException('query_taken');
                    }
                    $claim->close();
                    $firstAgentReply = true;
                } elseif ($assignedAgentId === 0) {
                    $claim = $conn->prepare(
                        "UPDATE customer_service_queries
                         SET assigned_agent_id = ?, updated_at = UTC_TIMESTAMP()
                         WHERE id = ? AND status = 'in_progress' AND assigned_agent_id IS NULL"
                    );
                    $claim->bind_param('ii', $userId, $queryId);
                    $claim->execute();
                    if ($claim->affected_rows !== 1) {
                        $claim->close();
                        throw new DomainException('query_taken');
                    }
                    $claim->close();
                }
            }

            if ($messageType !== 'text') {
                $storedUpload = customer_service_store_upload($messageType);
            }
            $attachment = (string) ($storedUpload['relative'] ?? '');
            $insertMessage = $conn->prepare(
                "INSERT INTO customer_service_messages
                    (channel_type, query_id, sender_id, sender_role, message_type, body, attachment_url, duration, created_at)
                 VALUES ('customer_service', ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())"
            );
            $insertMessage->bind_param('iissssi', $queryId, $userId, $senderRole, $messageType, $message, $attachment, $duration);
            if (!$insertMessage->execute()) {
                throw new RuntimeException('message_save_failed');
            }
            $insertMessage->close();
            $touch = $conn->prepare('UPDATE customer_service_queries SET updated_at = UTC_TIMESTAMP() WHERE id = ?');
            $touch->bind_param('i', $queryId);
            $touch->execute();
            $touch->close();
            $conn->commit();
        } catch (Throwable $sendError) {
            $conn->rollback();
            if (is_array($storedUpload) && !empty($storedUpload['absolute']) && is_file($storedUpload['absolute'])) {
                @unlink($storedUpload['absolute']);
            }
            $known = [
                'query_forbidden' => [403, 'query_forbidden', 'This query does not belong to the user.'],
                'query_closed' => [409, 'query_closed', 'This Customer Service query is already closed.'],
                'query_taken' => [409, 'query_taken', 'Another agent is already handling this query.'],
                'query_not_found' => [404, 'query_not_found', 'Customer Service query not found.'],
                'image_required' => [422, 'image_required', 'An image file is required.'],
                'voice_required' => [422, 'voice_required', 'A voice file is required.'],
                'image_upload_failed' => [422, 'image_upload_failed', 'The image upload failed.'],
                'voice_upload_failed' => [422, 'voice_upload_failed', 'The voice upload failed.'],
                'image_size_invalid' => [422, 'image_size_invalid', 'Image must be between 1 byte and 10 MB.'],
                'voice_size_invalid' => [422, 'voice_size_invalid', 'Voice note must be between 1 byte and 25 MB.'],
                'image_type_invalid' => [422, 'image_type_invalid', 'Image must be JPEG, PNG, WebP, or GIF.'],
                'voice_type_invalid' => [422, 'voice_type_invalid', 'Voice note must be an M4A/AAC audio file.'],
            ];
            $key = $sendError->getMessage();
            if (isset($known[$key])) {
                [$statusCode, $code, $errorMessage] = $known[$key];
                cs_response($statusCode, 'error', [], $code, $errorMessage);
            }
            throw $sendError;
        }

        if ($senderRole === 'agent') {
            // Cancel 5-minute reminder: "An agent replies. Notify that customer. Cancel the 5-minute reminder."
            $cancelReminder = $conn->prepare("UPDATE customer_service_queries SET reminder_due_at = NULL WHERE id = ?");
            if ($cancelReminder) {
                $cancelReminder->bind_param('i', $queryId);
                $cancelReminder->execute();
                $cancelReminder->close();
            }

            // Notify customer
            $queryRow = customer_service_get_query_row($conn, $queryId);
            $customerUserId = (int) ($queryRow['user_id'] ?? 0);
            if ($customerUserId > 0) {
                customer_service_notify_user(
                    $conn,
                    $customerUserId,
                    'Swan Star Customer Service',
                    'You have a new reply from customer support.',
                    [
                        'type' => 'customer_service',
                        'audience' => 'user',
                        'query_id' => (string) $queryId,
                    ]
                );
            }
        } elseif ($senderRole === 'user') {
            $queryRow = customer_service_get_query_row($conn, $queryId);
            if ($createdQuery || (string) ($queryRow['status'] ?? '') === 'waiting') {
                customer_service_notify_available_agents($conn, $queryId, false);
            }
        }

        $queryRow = customer_service_get_query_row($conn, $queryId);
        $freshAvailability = customer_service_availability($conn);
        $formattedQuery = customer_service_format_query($conn, $queryRow ?: [], $userId, $senderRole === 'agent');
        cs_response(200, 'success', array_merge([
            'query' => $formattedQuery,
            'unread_count' => (int) ($formattedQuery['unread_count'] ?? 0),
            'messages' => customer_service_messages($conn, $queryId, $userId),
        ], $freshAvailability));
    }

    cs_response(400, 'error', [], 'invalid_action', 'A supported action is required.');
} catch (Throwable $error) {
    error_log('Customer Service API error: ' . $error->getMessage());
    cs_response(500, 'error', [], 'server_error', 'The Customer Service request could not be completed.');
}
