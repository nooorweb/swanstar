<?php
declare(strict_types=1);

// Uses the existing role hierarchy/storage and Assistant inbox. No runtime DDL.
function staff_role_numeric_id($value, string $field): int
{
    if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
        || (int) $value <= 0 || (string) (int) $value !== ltrim((string) $value, '0')) {
        throw new RuntimeException($field . ' required (numeric users.id)', 400);
    }
    return (int) $value;
}

function staff_role_user(mysqli $conn, int $id, bool $lock = false): array
{
    $stmt = $conn->prepare('SELECT id,name,username,unique_user_id,profile_url,country FROM users WHERE id=?'
        . ($lock ? ' FOR UPDATE' : ''));
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) {
        throw new RuntimeException('User not found', 404);
    }
    return $user;
}

function staff_role_keys(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $keys = [];
    foreach ($stmt->get_result() as $row) {
        $key = flutter_staff_role_key_from_name((string) $row['name']);
        if ($key === '' && in_array(flutter_staff_normalize_role((string) $row['name']),
            ['subadminuser', 'countryhead', 'countryheadmanager'], true)) {
            $key = 'admin';
        }
        if ($key !== '') {
            $keys[$key] = true;
        }
    }
    $stmt->close();
    return array_keys($keys);
}

function staff_role_validate(mysqli $conn, int $actorId, string $actorRole, array $target, string $role): array
{
    $actor = staff_role_user($conn, $actorId);
    if (!in_array($actorRole, staff_role_keys($conn, $actorId), true)
        || !flutter_staff_can_assign_role($actorRole, $role)) {
        throw new RuntimeException('You cannot assign this role', 403);
    }
    if (!flutter_staff_same_country((string) $actor['country'], (string) $target['country'])) {
        throw new RuntimeException('You can only assign roles to users in your own country', 403);
    }
    return $actor;
}

function staff_role_has(mysqli $conn, int $userId, string $role): bool
{
    return in_array($role, staff_role_keys($conn, $userId), true);
}

function staff_role_grant(mysqli $conn, int $actorId, int $targetId, string $actorRole, string $role): bool
{
    if (staff_role_has($conn, $targetId, $role)) {
        return false;
    }
    $label = flutter_staff_role_label($role);
    $stmt = $conn->prepare('SELECT id FROM roles WHERE name=? LIMIT 1');
    $stmt->bind_param('s', $label);
    $stmt->execute();
    $roleId = (int) ($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    if ($roleId <= 0) {
        throw new RuntimeException('Role is not configured', 500);
    }
    // Same storage and attribution as flutter_staff_assign_role, without its self notice.
    $stmt = $conn->prepare('INSERT INTO user_roles (user_id,role_id,assigned_by,assigned_by_role) VALUES (?,?,?,?)');
    $stmt->bind_param('iiis', $targetId, $roleId, $actorId, $actorRole);
    $stmt->execute();
    $stmt->close();
    try {
        if (!function_exists('user_tag_sync_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
            require_once __DIR__ . '/user_tag_helper.php';
        }
        if (function_exists('user_tag_sync_staff_role')) {
            user_tag_sync_staff_role($conn, $targetId, $label);
        }
    } catch (Throwable $tagErr) {
        error_log('staff_role_grant tag sync error: ' . $tagErr->getMessage());
    }
    if ($role === 'bd') {
        flutter_staff_sync_bd_developer($conn, $targetId, $actorId);
    }
    return true;
}

function staff_role_store_notice(mysqli $conn, int $userId, string $title, string $body, array $meta): array
{
    $type = $meta['type'];
    $json = json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $conn->prepare("INSERT INTO admin_messages
        (message_type,title,content,message,image_path,country,is_global,target_type,target_user_id,metadata,created_at)
        VALUES (?,?,?,?,'','',0,'user',?,?,NOW())");
    $stmt->bind_param('ssssis', $type, $title, $body, $body, $userId, $json);
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare('INSERT INTO user_messages (user_id,message_id,is_read,created_at) VALUES (?,?,0,NOW())');
    $stmt->bind_param('ii', $userId, $id);
    $stmt->execute();
    $stmt->close();
    return ['user_id' => $userId, 'message_id' => $id, 'title' => $title, 'content' => $body,
        'message_type' => $type, 'metadata' => $meta];
}

function staff_role_finish_notice(mysqli $conn, int $id, string $status): array
{
    $stmt = $conn->prepare('SELECT target_user_id,metadata FROM admin_messages WHERE id=?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        throw new RuntimeException('Role request message not found', 409);
    }
    $meta = json_decode((string) $row['metadata'], true, 512, JSON_THROW_ON_ERROR);
    $meta['type'] = 'staff_role_request_' . $status;
    $meta['status'] = $status;
    $meta['can_approve'] = false;
    $meta['can_reject'] = false;
    $type = $meta['type'];
    $title = $status === 'approved' ? 'Role accepted' : 'Request rejected';
    $body = 'The ' . flutter_staff_role_label((string) $meta['role']) . ' role request was ' . $status . '.';
    $json = json_encode($meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $conn->prepare('UPDATE admin_messages SET message_type=?,title=?,content=?,message=?,metadata=? WHERE id=?');
    $stmt->bind_param('sssssi', $type, $title, $body, $body, $json, $id);
    $stmt->execute();
    $stmt->close();
    return ['user_id' => (int) $row['target_user_id'], 'message_id' => $id, 'title' => $title,
        'content' => $body, 'message_type' => $type, 'metadata' => $meta];
}

function staff_role_dispatch_notice(mysqli $conn, array $notice): void
{
    // Dispatch only after commit, through the existing Assistant/chat and FCM pipe.
    try {
        require_once __DIR__ . '/realtime_events.php';
        realtime_notify('assistant_message_received', $notice + ['created_at' => date('Y-m-d H:i:s')], 'chat');
    } catch (Throwable $e) {
        error_log('staff role realtime dispatch failed');
    }
    try {
        if (is_file(__DIR__ . '/fcm_config.php')) {
            require_once __DIR__ . '/fcm_config.php';
        }
        if (is_file(__DIR__ . '/fcm_send_helper.php')) {
            require_once __DIR__ . '/fcm_send_helper.php';
        }
        if (function_exists('send_fcm_to_user')) {
            $payload = array_merge($notice['metadata'], ['message_id' => (string) $notice['message_id'],
                'message_type' => $notice['message_type'], 'sender_name' => 'Swan Star Assistant',
                'title' => $notice['title'], 'body' => $notice['content']]);
            send_fcm_to_user($conn, $notice['user_id'], $notice['title'], $notice['content'], $payload);
        }
    } catch (Throwable $e) {
        error_log('staff role push dispatch failed');
    }
}

function staff_role_handle_action(mysqli $conn, array $req, string $action, string $method): array
{
    if (!flutter_staff_bearer_ok()) {
        throw new RuntimeException('Unauthorized', 401);
    }
    if ($method !== 'POST') {
        throw new RuntimeException('POST required', 405);
    }
    $rawActor = null;
    foreach (['actor_user_id','actorUserId','super_admin_user_id','admin_user_id','staff_user_id',
        'sent_by_admin_id','admin_id','user_id','userId'] as $field) {
        if (isset($req[$field])) {
            $rawActor = $req[$field];
            break;
        }
    }
    $actorId = staff_role_numeric_id($rawActor, 'actor_user_id');
    $actor = staff_role_user($conn, $actorId);
    $notices = [];
    if ($action === 'respond_role_request') {
        $requestId = staff_role_numeric_id($req['request_id'] ?? null, 'request_id');
        $decision = $req['decision'] ?? '';
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new RuntimeException('decision must be approve or reject', 400);
        }
        $conn->begin_transaction();
        try {
            // The same target lock serializes requests, self grants and responses.
            $target = staff_role_user($conn, $actorId, true);
            $stmt = $conn->prepare('SELECT * FROM staff_role_requests WHERE id=? FOR UPDATE');
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$request) {
                throw new RuntimeException('Role request not found', 404);
            }
            if ((int) $request['target_user_id'] !== $actorId) {
                throw new RuntimeException('Only the target user may respond', 403);
            }
            if ($request['status'] !== 'pending') {
                throw new RuntimeException('Role request has already been answered', 409);
            }
            $status = $decision === 'approve' ? 'approved' : 'rejected';
            if ($decision === 'approve') {
                staff_role_validate($conn, (int) $request['actor_user_id'], $request['actor_role'], $target, $request['role']);
                staff_role_grant($conn, (int) $request['actor_user_id'], $actorId, $request['actor_role'], $request['role']);
            }
            $stmt = $conn->prepare('UPDATE staff_role_requests SET status=?,responded_at=NOW() WHERE id=? AND status=\'pending\'');
            $stmt->bind_param('si', $status, $requestId);
            $stmt->execute();
            $stmt->close();
            $notices[] = staff_role_finish_notice($conn, (int) $request['pending_message_id'], $status);
            $notices[] = staff_role_finish_notice($conn, (int) $request['sent_message_id'], $status);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
        $response = ['status' => 'success', 'message' => $status === 'approved' ? 'Role accepted' : 'Request rejected',
            'data' => ['request_id' => $requestId, 'status' => $status, 'role' => $request['role'], 'user_id' => $actorId]];
    } else {
        $keys = staff_role_keys($conn, $actorId);
        $requestedRole = $req['actor_role'] ?? $req['staff_key'] ?? '';
        $actorRole = is_string($requestedRole) ? strtolower(trim($requestedRole)) : '';
        if (!in_array($actorRole, $keys, true)) {
            $actorRole = '';
            foreach (['manager','assistant_manager','super_admin','admin','bd'] as $key) {
                if (in_array($key, $keys, true)) {
                    $actorRole = $key;
                    break;
                }
            }
        }
        $role = fsh_pick_target_role($req, flutter_staff_assignable_roles($actorRole));
        if (!in_array($role, ['assistant_manager','admin','bd','super_admin'], true)) {
            throw new RuntimeException('role required (assistant_manager, admin, bd, super_admin)', 400);
        }
        $targetId = staff_role_numeric_id($req['target_user_id'] ?? null, 'target_user_id');
        $self = $actorId === $targetId;
        if ($action === 'request_role' && $self) {
            throw new RuntimeException('Use assign_role for your own account', 400);
        }
        if ($action !== 'request_role' && !$self) {
            throw new RuntimeException('This user must approve the role', 403);
        }
        $conn->begin_transaction();
        try {
            $target = staff_role_user($conn, $targetId, true);
            $actor = staff_role_validate($conn, $actorId, $actorRole, $target, $role);
            if ($self) {
                $granted = staff_role_grant($conn, $actorId, $targetId, $actorRole, $role);
                $response = ['status' => 'success', 'message' => $granted ? 'Role assigned' : 'Role is already assigned',
                    'data' => ['user_id' => $targetId, 'unique_user_id' => (string) ($target['unique_user_id'] ?? ''),
                        'name' => $target['name'], 'country' => $target['country'], 'role' => flutter_staff_role_label($role),
                        'staff_key' => $role, 'already' => !$granted, 'assigned_by' => $actorId, 'assigned_by_role' => $actorRole]];
            } else {
                if (staff_role_has($conn, $targetId, $role)) {
                    throw new RuntimeException('Role is already assigned', 409);
                }
                $stmt = $conn->prepare("SELECT id FROM staff_role_requests WHERE actor_user_id=? AND target_user_id=? AND role=? AND status='pending' FOR UPDATE");
                $stmt->bind_param('iis', $actorId, $targetId, $role);
                $stmt->execute();
                $existing = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $requestId = (int) ($existing['id'] ?? 0);
                $targetName = trim((string) $target['name']) ?: (string) $target['username'];
                if (!$existing) {
                    $stmt = $conn->prepare('INSERT INTO staff_role_requests (actor_user_id,target_user_id,actor_role,role) VALUES (?,?,?,?)');
                    $stmt->bind_param('iiss', $actorId, $targetId, $actorRole, $role);
                    $stmt->execute();
                    $requestId = (int) $stmt->insert_id;
                    $stmt->close();
                    $actorName = trim((string) $actor['name']) ?: (string) $actor['username'];
                    $meta = ['type' => 'staff_role_request_pending', 'request_id' => $requestId, 'status' => 'pending',
                        'role' => $role, 'actor_user_id' => $actorId, 'actor_name' => $actorName, 'actor_role' => $actorRole,
                        'target_user_id' => $targetId, 'can_approve' => true, 'can_reject' => true];
                    $notices[] = staff_role_store_notice($conn, $targetId, 'Role request', $actorName . ' ('
                        . flutter_staff_role_label($actorRole) . ') wants to assign you the role ' . flutter_staff_role_label($role) . '.', $meta);
                    $meta = ['type' => 'staff_role_request_sent', 'request_id' => $requestId, 'status' => 'sent',
                        'role' => $role, 'target_user_id' => $targetId, 'target_name' => $targetName,
                        'can_approve' => false, 'can_reject' => false];
                    $notices[] = staff_role_store_notice($conn, $actorId, 'Request sent', 'Request is sent to '
                        . $targetName . '. They must approve it in Swan Star Assistant.', $meta);
                    $pendingId = $notices[0]['message_id'];
                    $sentId = $notices[1]['message_id'];
                    $stmt = $conn->prepare('UPDATE staff_role_requests SET pending_message_id=?,sent_message_id=? WHERE id=?');
                    $stmt->bind_param('iii', $pendingId, $sentId, $requestId);
                    $stmt->execute();
                    $stmt->close();
                }
                $response = ['status' => 'success', 'message' => 'Request sent', 'data' => [
                    'request_id' => $requestId, 'target_name' => $targetName, 'role' => $role, 'status' => 'pending']];
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }
    foreach ($notices as $notice) {
        staff_role_dispatch_notice($conn, $notice);
    }
    return $response;
}
