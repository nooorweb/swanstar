<?php
/**
 * Agency follow → owner invite.
 * Owner lists followers, taps Invite, card goes to 1:1 chat (not Assistant).
 * Follower Accept/Reject updates the same chat card + owner status.
 */

if (!function_exists('agency_follow_ensure_schema')) {
    function agency_follow_ensure_schema(mysqli $conn): void
    {
        return;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS agency_follows (
                id INT NOT NULL AUTO_INCREMENT,
                agency_id INT NOT NULL,
                user_id INT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_agency_follow (agency_id, user_id),
                KEY idx_follow_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS agency_follow_invites (
                id INT NOT NULL AUTO_INCREMENT,
                agency_id INT NOT NULL,
                user_id INT NOT NULL,
                owner_user_id INT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                pending_message_id INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                responded_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_invite_agency_status (agency_id, status),
                KEY idx_invite_user_status (user_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $chatCol = @$conn->query("SHOW COLUMNS FROM agency_follow_invites LIKE 'chat_message_id'");
        if (!$chatCol || $chatCol->num_rows === 0) {
            @$conn->query('ALTER TABLE agency_follow_invites ADD COLUMN chat_message_id INT NULL DEFAULT NULL AFTER pending_message_id');
        }
        if (function_exists('agency_follow_ensure_chat_enum')) {
            agency_follow_ensure_chat_enum($conn);
        }
        $metaCol = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
        if (!$metaCol || $metaCol->num_rows === 0) {
            @$conn->query('ALTER TABLE admin_messages ADD COLUMN metadata LONGTEXT NULL DEFAULT NULL');
        }
    }
}

if (!function_exists('agency_follow_ensure_chat_enum')) {
    /** Add agency_invite to chat_messages.message_type (same pattern as CP). */
    function agency_follow_ensure_chat_enum(mysqli $conn): void
    {
        return;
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
        if (strpos($type, "'agency_invite'") !== false) {
            return;
        }
        if (!preg_match('/^enum\((.*)\)$/i', $type, $m)) {
            return;
        }
        $values = $m[1];
        try {
            $conn->query("ALTER TABLE chat_messages MODIFY COLUMN message_type ENUM({$values},'agency_invite') DEFAULT 'text'");
        } catch (Throwable $e) {
            // already present or not enum
        }
    }
}

if (!function_exists('agency_follow_resolve_user')) {
    function agency_follow_resolve_user(mysqli $conn, $raw): int
    {
        if (function_exists('unique_id_resolve_user_id')) {
            $id = unique_id_resolve_user_id($conn, $raw);
            if ($id > 0) {
                return $id;
            }
        }
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0') {
            return 0;
        }
        if (ctype_digit($raw)) {
            return (int) $raw;
        }
        return 0;
    }
}

if (!function_exists('agency_follow_resolve_agency')) {
    function agency_follow_resolve_agency(mysqli $conn, $raw): int
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0') {
            return 0;
        }
        if (ctype_digit($raw)) {
            $id = (int) $raw;
            $stmt = $conn->prepare('SELECT id FROM agencies WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['id'];
                }
            }
        }
        $code = str_pad(ltrim($raw, '0') === '' ? '0' : ltrim($raw, '0'), 8, '0', STR_PAD_LEFT);
        $stmt = $conn->prepare('SELECT id FROM agencies WHERE agency_code = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }
}

if (!function_exists('agency_follow_user_has_agency')) {
    /** Owns an agency or is already a member of any agency. */
    function agency_follow_user_has_agency(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM agencies WHERE user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $ok = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            if ($ok) {
                return true;
            }
        }
        $stmt = $conn->prepare('SELECT id FROM agency_members WHERE user_id = ? LIMIT 1');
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

if (!function_exists('agency_follow_load_agency')) {
    function agency_follow_load_agency(mysqli $conn, int $agencyId): ?array
    {
        if ($agencyId <= 0) {
            return null;
        }
        $stmt = $conn->prepare("
            SELECT a.id, a.agency_name, a.agency_code, a.user_id AS owner_user_id,
                   u.unique_user_id AS owner_unique_id, u.username AS owner_name, u.profile_url AS owner_avatar
            FROM agencies a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $agencyId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_follow_is_following')) {
    function agency_follow_is_following(mysqli $conn, int $agencyId, int $userId): bool
    {
        if ($agencyId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM agency_follows WHERE agency_id = ? AND user_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $agencyId, $userId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('agency_follow_find_pending')) {
    function agency_follow_find_pending(mysqli $conn, int $agencyId, int $userId): ?array
    {
        $stmt = $conn->prepare("SELECT * FROM agency_follow_invites WHERE agency_id = ? AND user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $agencyId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_follow_get_invite')) {
    function agency_follow_get_invite(mysqli $conn, int $inviteId): ?array
    {
        if ($inviteId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT * FROM agency_follow_invites WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $inviteId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_follow_owner_display_id')) {
    function agency_follow_owner_display_id(array $agency): string
    {
        $u = trim((string) ($agency['owner_unique_id'] ?? ''));
        if ($u !== '') {
            return $u;
        }
        $id = (int) ($agency['owner_user_id'] ?? 0);
        return $id > 0 ? (string) $id : '';
    }
}

if (!function_exists('agency_follow_format_invite')) {
    function agency_follow_format_invite(array $row, array $agency = []): array
    {
        $open = ((string) ($row['status'] ?? '')) === 'pending';
        $name = (string) ($agency['agency_name'] ?? $row['agency_name'] ?? '');
        $code = (string) ($agency['agency_code'] ?? $row['agency_code'] ?? '');
        $ownerId = agency_follow_owner_display_id($agency ?: $row);
        return [
            'request_id' => (int) ($row['id'] ?? 0),
            'invite_id' => (int) ($row['id'] ?? 0),
            'id' => (int) ($row['id'] ?? 0),
            'agency_id' => (int) ($row['agency_id'] ?? 0),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_id' => $ownerId,
            'agency_name' => $name,
            'agency_code' => $code,
            'status' => (string) ($row['status'] ?? 'pending'),
            'pending' => $open,
            'can_approve' => $open,
            'can_reject' => $open,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'chat_message_id' => (int) ($row['chat_message_id'] ?? 0),
            'invite_text' => 'Invite you to join the agency',
            'approve_label' => 'Accept',
            'reject_label' => 'Reject',
            'accept_label' => 'Accept',
            'decline_label' => 'Reject',
        ];
    }
}

if (!function_exists('agency_follow_is_member_of')) {
    function agency_follow_is_member_of(mysqli $conn, int $agencyId, int $userId): bool
    {
        if ($agencyId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $agencyId, $userId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('agency_follow_is_owner_follower')) {
    function agency_follow_is_owner_follower(mysqli $conn, int $ownerUserId, int $followerId, int $agencyId = 0): bool
    {
        if ($ownerUserId <= 0 || $followerId <= 0 || $ownerUserId === $followerId) {
            return false;
        }
        if (is_file(__DIR__ . '/user_follow_helper.php')) {
            require_once __DIR__ . '/user_follow_helper.php';
            if (function_exists('user_follow_is_following') && user_follow_is_following($conn, $followerId, $ownerUserId)) {
                return true;
            }
        }
        if ($agencyId > 0 && agency_follow_is_following($conn, $agencyId, $followerId)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('agency_follow_latest_invite')) {
    function agency_follow_latest_invite(mysqli $conn, int $agencyId, int $userId): ?array
    {
        $stmt = $conn->prepare(
            'SELECT * FROM agency_follow_invites WHERE agency_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $agencyId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_follow_chat_card_meta')) {
    function agency_follow_chat_card_meta(array $agency, array $invite, string $status = 'pending'): array
    {
        $open = $status === 'pending';
        $fmt = agency_follow_format_invite($invite, $agency);
        $fmt['status'] = $status;
        $fmt['pending'] = $open;
        $fmt['can_approve'] = $open;
        $fmt['can_reject'] = $open;
        $fmt['show_accept_reject'] = $open;
        return [
            'type' => 'agency_join_invite',
            'message_type' => 'agency_invite',
            'agency_name' => (string) ($fmt['agency_name'] ?? ''),
            'agency_code' => (string) ($fmt['agency_code'] ?? ''),
            'agency_id' => (int) ($fmt['agency_id'] ?? 0),
            'owner_id' => (string) ($fmt['owner_id'] ?? ''),
            'owner_user_id' => (int) ($fmt['owner_user_id'] ?? 0),
            'user_id' => (int) ($fmt['user_id'] ?? 0),
            'invite_text' => 'Invite you to join the agency',
            'request_id' => (int) ($fmt['request_id'] ?? 0),
            'invite_id' => (int) ($fmt['invite_id'] ?? 0),
            'can_approve' => $open,
            'can_reject' => $open,
            'show_accept_reject' => $open,
            'approve_label' => 'Accept',
            'reject_label' => 'Reject',
            'accept_label' => 'Accept',
            'decline_label' => 'Reject',
            'status' => $status,
            'sender_name' => (string) ($agency['owner_name'] ?? ''),
        ];
    }
}

if (!function_exists('agency_follow_send_invite_chat')) {
    function agency_follow_send_invite_chat(mysqli $conn, array $agency, array $invite): int
    {
        if (!is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            return 0;
        }
        require_once __DIR__ . '/cp_gift_flow_helper.php';
        agency_follow_ensure_chat_enum($conn);
        $ownerId = (int) ($agency['owner_user_id'] ?? $invite['owner_user_id'] ?? 0);
        $followerId = (int) ($invite['user_id'] ?? 0);
        if ($ownerId <= 0 || $followerId <= 0) {
            return 0;
        }
        $status = (string) ($invite['status'] ?? 'pending');
        $meta = agency_follow_chat_card_meta($agency, $invite, $status);
        $ownerName = trim((string) ($agency['owner_name'] ?? 'Agency owner'));
        if ($ownerName === '') {
            $ownerName = 'Agency owner';
        }
        $agencyName = (string) ($agency['agency_name'] ?? 'Agency');
        $cardText = 'Invite you to join the agency';
        $pushTitle = $ownerName;
        $pushBody = 'Invited you to join ' . $agencyName;
        $pushData = [
            'type' => 'chat',
            'sender_id' => (string) $ownerId,
            'sender_name' => $ownerName,
            'receiver_id' => (string) $followerId,
            'chatroom_id' => (string) $ownerId,
            'message_type' => 'agency_invite',
            'request_id' => (string) ($invite['id'] ?? 0),
        ];
        $messageId = 0;
        if (function_exists('cp_gift_insert_direct_chat')) {
            $messageId = (int) cp_gift_insert_direct_chat(
                $conn,
                $ownerId,
                $followerId,
                'agency_invite',
                $cardText,
                null,
                $meta,
                true,
                $pushTitle,
                $pushBody,
                $pushData,
                'chat:message'
            );
            if ($messageId <= 0) {
                $messageId = (int) cp_gift_insert_direct_chat(
                    $conn,
                    $ownerId,
                    $followerId,
                    'text',
                    $cardText,
                    null,
                    $meta,
                    true,
                    $pushTitle,
                    $pushBody,
                    $pushData,
                    'chat:message'
                );
            }
        }
        if ($messageId > 0) {
            $inviteId = (int) ($invite['id'] ?? 0);
            $up = $conn->prepare('UPDATE agency_follow_invites SET chat_message_id = ? WHERE id = ?');
            if ($up && $inviteId > 0) {
                $up->bind_param('ii', $messageId, $inviteId);
                $up->execute();
                $up->close();
            }
        }
        return $messageId;
    }
}

if (!function_exists('agency_follow_sync_invite_chat')) {
    function agency_follow_sync_invite_chat(mysqli $conn, array $invite, array $agency, string $status): void
    {
        $messageId = (int) ($invite['chat_message_id'] ?? 0);
        $ownerId = (int) ($invite['owner_user_id'] ?? $agency['owner_user_id'] ?? 0);
        $followerId = (int) ($invite['user_id'] ?? 0);
        $invite['status'] = $status;
        $meta = agency_follow_chat_card_meta($agency, $invite, $status);
        if ($messageId > 0 && is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            if (function_exists('cp_gift_update_chat_metadata')) {
                cp_gift_update_chat_metadata($conn, $messageId, $meta);
            }
            $payload = [
                'message_id' => $messageId,
                'from_user_id' => $ownerId,
                'to_user_id' => $followerId,
                'sender_id' => $ownerId,
                'receiver_id' => $followerId,
                'message_type' => 'agency_invite',
                'message' => 'Invite you to join the agency',
                'metadata' => $meta,
                'status' => $status,
                'request_id' => (int) ($invite['id'] ?? 0),
            ];
            if (function_exists('cp_gift_broadcast_chat')) {
                cp_gift_broadcast_chat('agency_invite_updated', $payload);
                cp_gift_broadcast_chat('chat:message_updated', $payload);
            }
        }
        if ($ownerId > 0 && $followerId > 0 && is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            $text = $status === 'accepted'
                ? 'Accepted your agency invitation'
                : 'Rejected your agency invitation';
            if (function_exists('cp_gift_insert_direct_chat')) {
                cp_gift_insert_direct_chat(
                    $conn,
                    $followerId,
                    $ownerId,
                    'text',
                    $text,
                    null,
                    [
                        'type' => 'agency_join_status',
                        'request_id' => (int) ($invite['id'] ?? 0),
                        'status' => $status,
                        'agency_name' => (string) ($agency['agency_name'] ?? ''),
                    ],
                    true,
                    'Agency invite',
                    $text,
                    [
                        'type' => 'chat',
                        'sender_id' => (string) $followerId,
                        'receiver_id' => (string) $ownerId,
                        'message_type' => 'text',
                        'request_id' => (string) ($invite['id'] ?? 0),
                        'invite_status' => $status,
                    ],
                    'chat:message'
                );
            }
        }
    }
}

if (!function_exists('agency_follow_owner_send_invite')) {
    /**
     * Owner taps Invite on a follower. Sends 1:1 chat card (not Assistant).
     *
     * @return array{ok:bool,message:string,code?:string,data?:?array}
     */
    function agency_follow_owner_send_invite(mysqli $conn, int $ownerUserId, int $followerId, int $agencyId = 0): array
    {
        agency_follow_ensure_schema($conn);
        if ($ownerUserId <= 0 || $followerId <= 0) {
            return ['ok' => false, 'message' => 'owner_id and follower user_id required', 'code' => 'missing_params', 'data' => null];
        }
        if ($ownerUserId === $followerId) {
            return ['ok' => false, 'message' => 'Cannot invite yourself', 'code' => 'self', 'data' => null];
        }
        if ($agencyId <= 0) {
            $agencyId = agency_follow_owner_agency_id($conn, $ownerUserId);
        }
        $agency = agency_follow_load_agency($conn, $agencyId);
        if (!$agency) {
            return ['ok' => false, 'message' => 'Agency not found', 'code' => 'no_agency', 'data' => null];
        }
        if ((int) $agency['owner_user_id'] !== $ownerUserId) {
            return ['ok' => false, 'message' => 'Only the agency owner can invite', 'code' => 'not_owner', 'data' => null];
        }
        if (!agency_follow_is_owner_follower($conn, $ownerUserId, $followerId, $agencyId)) {
            return ['ok' => false, 'message' => 'User is not a follower of this owner', 'code' => 'not_a_follower', 'data' => null];
        }
        if (agency_follow_is_member_of($conn, $agencyId, $followerId)) {
            return ['ok' => false, 'message' => 'User is already a member of this agency', 'code' => 'already_member', 'data' => null];
        }
        if (agency_follow_user_has_agency($conn, $followerId)) {
            return ['ok' => false, 'message' => 'User already has an agency', 'code' => 'already_has_agency', 'data' => null];
        }
        $existing = agency_follow_find_pending($conn, $agencyId, $followerId);
        if ($existing) {
            $fmt = agency_follow_format_invite($existing, $agency);
            return ['ok' => false, 'message' => 'Invite already pending', 'code' => 'already_pending', 'data' => $fmt];
        }

        $stmt = $conn->prepare("
            INSERT INTO agency_follow_invites (agency_id, user_id, owner_user_id, status, created_at)
            VALUES (?, ?, ?, 'pending', NOW())
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Failed to create invite', 'code' => 'insert_failed', 'data' => null];
        }
        $stmt->bind_param('iii', $agencyId, $followerId, $ownerUserId);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['ok' => false, 'message' => 'Failed to create invite', 'code' => 'insert_failed', 'data' => null];
        }
        $inviteId = (int) $stmt->insert_id;
        $stmt->close();
        $row = agency_follow_get_invite($conn, $inviteId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Failed to create invite', 'code' => 'insert_failed', 'data' => null];
        }
        $chatId = agency_follow_send_invite_chat($conn, $agency, $row);
        $row['chat_message_id'] = $chatId;
        $fmt = agency_follow_format_invite($row, $agency);
        $fmt['chat_message_id'] = $chatId;
        return [
            'ok' => true,
            'message' => 'Invite sent in 1:1 chat',
            'data' => $fmt,
        ];
    }
}

if (!function_exists('agency_follow_list_owner_followers')) {
    /**
     * @return list<array<string,mixed>>
     */
    function agency_follow_list_owner_followers(mysqli $conn, int $ownerUserId, int $agencyId): array
    {
        agency_follow_ensure_schema($conn);
        $ids = [];
        if (is_file(__DIR__ . '/user_follow_helper.php')) {
            require_once __DIR__ . '/user_follow_helper.php';
            if (function_exists('user_follow_ensure_schema')) {
                user_follow_ensure_schema($conn);
            }
        }
        $uf = @$conn->query("SHOW TABLES LIKE 'user_follows'");
        if ($uf && $uf->num_rows > 0) {
            $st = $conn->prepare('SELECT follower_id, created_at FROM user_follows WHERE following_id = ? ORDER BY created_at DESC');
            if ($st) {
                $st->bind_param('i', $ownerUserId);
                $st->execute();
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $fid = (int) $r['follower_id'];
                    if ($fid > 0 && $fid !== $ownerUserId) {
                        $ids[$fid] = (string) ($r['created_at'] ?? '');
                    }
                }
                $st->close();
            }
        }
        if ($agencyId > 0) {
            $st = $conn->prepare('SELECT user_id, created_at FROM agency_follows WHERE agency_id = ? ORDER BY created_at DESC');
            if ($st) {
                $st->bind_param('i', $agencyId);
                $st->execute();
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $fid = (int) $r['user_id'];
                    if ($fid > 0 && $fid !== $ownerUserId && !isset($ids[$fid])) {
                        $ids[$fid] = (string) ($r['created_at'] ?? '');
                    }
                }
                $st->close();
            }
        }
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($ids as $fid => $followedAt) {
            $st = $conn->prepare(
                'SELECT id, unique_user_id, username, name, profile_url FROM users WHERE id = ? LIMIT 1'
            );
            if (!$st) {
                $st = $conn->prepare(
                    'SELECT id, unique_user_id, username, profile_url FROM users WHERE id = ? LIMIT 1'
                );
            }
            $user = null;
            if ($st) {
                $st->bind_param('i', $fid);
                $st->execute();
                $user = $st->get_result()->fetch_assoc();
                $st->close();
            }
            $name = trim((string) ($user['name'] ?? $user['username'] ?? ''));
            $avatar = (string) ($user['profile_url'] ?? '');
            $alreadyMember = agency_follow_is_member_of($conn, $agencyId, $fid);
            $hasAgency = agency_follow_user_has_agency($conn, $fid);
            $latest = $agencyId > 0 ? agency_follow_latest_invite($conn, $agencyId, $fid) : null;
            $inviteStatus = $latest ? (string) ($latest['status'] ?? 'none') : 'none';
            if ($inviteStatus === '') {
                $inviteStatus = 'none';
            }
            $pending = $inviteStatus === 'pending';
            $hide = $alreadyMember || $hasAgency;
            $out[] = [
                'user_id' => $fid,
                'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                'name' => $name,
                'username' => (string) ($user['username'] ?? ''),
                'avatar' => $avatar,
                'profile_url' => $avatar,
                'already_member' => $alreadyMember,
                'has_agency' => $hasAgency,
                'invite_status' => $inviteStatus,
                'request_id' => $latest ? (int) $latest['id'] : 0,
                'can_invite' => !$hide && !$pending,
                'invite_hidden' => $hide,
                'invite_disabled' => $pending,
                'followed_at' => $followedAt,
            ];
        }
        return $out;
    }
}

if (!function_exists('agency_follow_enrich_chat_message')) {
    function agency_follow_enrich_chat_message(array $message, array $row): array
    {
        $meta = $message['metadata'] ?? $row['metadata'] ?? null;
        if (is_string($meta) && $meta !== '') {
            $decoded = json_decode($meta, true);
            $meta = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($meta)) {
            $meta = [];
        }
        $type = (string) ($message['message_type'] ?? $row['message_type'] ?? '');
        $metaType = (string) ($meta['type'] ?? '');
        $isInvite = ($type === 'agency_invite') || ($metaType === 'agency_join_invite');
        if (!$isInvite) {
            return $message;
        }
        $status = (string) ($meta['status'] ?? 'pending');
        $open = $status === 'pending';
        $meta['type'] = 'agency_join_invite';
        $meta['message_type'] = 'agency_invite';
        $meta['invite_text'] = (string) ($meta['invite_text'] ?? 'Invite you to join the agency');
        $meta['approve_label'] = 'Accept';
        $meta['reject_label'] = 'Reject';
        $meta['accept_label'] = 'Accept';
        $meta['decline_label'] = 'Reject';
        $meta['can_approve'] = $open;
        $meta['can_reject'] = $open;
        $meta['show_accept_reject'] = $open;
        $meta['status'] = $status;
        $message['message_type'] = 'agency_invite';
        $message['metadata'] = $meta;
        $message['message'] = $meta['invite_text'];
        foreach ([
            'agency_name', 'owner_id', 'invite_text', 'request_id', 'invite_id',
            'can_approve', 'can_reject', 'approve_label', 'reject_label', 'status',
            'agency_id', 'agency_code',
        ] as $k) {
            if (array_key_exists($k, $meta)) {
                $message[$k] = $meta[$k];
            }
        }
        return $message;
    }
}

if (!function_exists('agency_follow_enrich_chat_message_with_conn')) {
    function agency_follow_enrich_chat_message_with_conn(mysqli $conn, array $message, array $row): array
    {
        $message = agency_follow_enrich_chat_message($message, $row);
        $rid = (int) ($message['request_id'] ?? $message['metadata']['request_id'] ?? 0);
        $type = (string) ($message['message_type'] ?? '');
        $metaType = (string) ($message['metadata']['type'] ?? '');
        if ($rid <= 0 || ($type !== 'agency_invite' && $metaType !== 'agency_join_invite')) {
            return $message;
        }
        $live = agency_follow_get_invite($conn, $rid);
        if (!$live) {
            return $message;
        }
        $st = (string) ($live['status'] ?? 'pending');
        $open = $st === 'pending';
        $message['status'] = $st;
        $message['can_approve'] = $open;
        $message['can_reject'] = $open;
        if (isset($message['metadata']) && is_array($message['metadata'])) {
            $message['metadata']['status'] = $st;
            $message['metadata']['can_approve'] = $open;
            $message['metadata']['can_reject'] = $open;
            $message['metadata']['show_accept_reject'] = $open;
        }
        return $message;
    }
}

if (!function_exists('agency_follow_owner_agency_id')) {
    function agency_follow_owner_agency_id(mysqli $conn, int $ownerUserId): int
    {
        if ($ownerUserId <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM agencies WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $ownerUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }
}

if (!function_exists('agency_follow_on_owner_followed')) {
    /** When a user follows an agency owner, put them in that agency invite list. */
    function agency_follow_on_owner_followed(mysqli $conn, int $followerId, int $ownerUserId): array
    {
        $agencyId = agency_follow_owner_agency_id($conn, $ownerUserId);
        if ($agencyId <= 0) {
            return ['ok' => true, 'message' => 'Followed. Target has no agency.', 'data' => null];
        }
        return agency_follow_do_follow($conn, $followerId, $agencyId);
    }
}

if (!function_exists('agency_follow_on_owner_unfollowed')) {
    function agency_follow_on_owner_unfollowed(mysqli $conn, int $followerId, int $ownerUserId): array
    {
        $agencyId = agency_follow_owner_agency_id($conn, $ownerUserId);
        if ($agencyId <= 0) {
            return ['ok' => true, 'message' => 'Unfollowed', 'data' => null];
        }
        return agency_follow_do_unfollow($conn, $followerId, $agencyId);
    }
}

if (!function_exists('agency_follow_do_follow')) {
    /**
     * @return array{ok:bool,message:string,data:?array}
     */
    function agency_follow_do_follow(mysqli $conn, int $userId, int $agencyId): array
    {
        agency_follow_ensure_schema($conn);
        $agency = agency_follow_load_agency($conn, $agencyId);
        if (!$agency) {
            return ['ok' => false, 'message' => 'Agency not found', 'data' => null];
        }
        $already = agency_follow_is_following($conn, $agencyId, $userId);
        if (!$already) {
            $ins = $conn->prepare('INSERT INTO agency_follows (agency_id, user_id, created_at) VALUES (?, ?, NOW())');
            if (!$ins) {
                return ['ok' => false, 'message' => 'Failed to follow', 'data' => null];
            }
            $ins->bind_param('ii', $agencyId, $userId);
            if (!$ins->execute()) {
                $err = $ins->error;
                $ins->close();
                if (stripos($err, 'duplicate') === false) {
                    return ['ok' => false, 'message' => 'Failed to follow', 'data' => null];
                }
            } else {
                $ins->close();
            }
        }

        $hasAgency = agency_follow_user_has_agency($conn, $userId);
        $data = [
            'following' => true,
            'invited' => false,
            'has_agency' => $hasAgency,
            'agency_id' => $agencyId,
            'agency_name' => (string) $agency['agency_name'],
            'agency_code' => (string) $agency['agency_code'],
            'owner_id' => agency_follow_owner_display_id($agency),
            'invite' => null,
        ];
        $msg = $already ? 'Already following' : 'Followed';
        return ['ok' => true, 'message' => $msg, 'data' => $data];
    }
}

if (!function_exists('agency_follow_do_unfollow')) {
    function agency_follow_do_unfollow(mysqli $conn, int $userId, int $agencyId): array
    {
        agency_follow_ensure_schema($conn);
        $del = $conn->prepare('DELETE FROM agency_follows WHERE agency_id = ? AND user_id = ?');
        if ($del) {
            $del->bind_param('ii', $agencyId, $userId);
            $del->execute();
            $del->close();
        }
        $pend = $conn->prepare("UPDATE agency_follow_invites SET status = 'declined', responded_at = NOW() WHERE agency_id = ? AND user_id = ? AND status = 'pending'");
        if ($pend) {
            $pend->bind_param('ii', $agencyId, $userId);
            $pend->execute();
            $pend->close();
        }
        return ['ok' => true, 'message' => 'Unfollowed', 'data' => ['following' => false, 'agency_id' => $agencyId]];
    }
}

if (!function_exists('agency_follow_list_invites')) {
    /**
     * Owner invite tab: pending followers who do NOT already have an agency.
     *
     * @return list<array<string,mixed>>
     */
    function agency_follow_list_invites(mysqli $conn, int $agencyId): array
    {
        agency_follow_ensure_schema($conn);
        $sql = "
            SELECT i.*, a.agency_name, a.agency_code, a.user_id AS owner_user_id,
                   u.unique_user_id, u.username, u.profile_url, ou.unique_user_id AS owner_unique_id
            FROM agency_follow_invites i
            INNER JOIN agencies a ON a.id = i.agency_id
            LEFT JOIN users u ON u.id = i.user_id
            LEFT JOIN users ou ON ou.id = a.user_id
            WHERE i.agency_id = ?
            ORDER BY i.created_at DESC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $agencyId);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $fmt = agency_follow_format_invite($row, $row);
            $fmt['username'] = (string) ($row['username'] ?? '');
            $fmt['name'] = (string) ($row['username'] ?? '');
            $fmt['avatar'] = (string) ($row['profile_url'] ?? '');
            $fmt['profile_url'] = (string) ($row['profile_url'] ?? '');
            $fmt['unique_user_id'] = (string) ($row['unique_user_id'] ?? '');
            $fmt['invite_status'] = (string) ($fmt['status'] ?? '');
            $out[] = $fmt;
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('agency_follow_admin_list')) {
    /**
     * Admin panel: all follow/join invites across agencies.
     *
     * @return list<array<string,mixed>>
     */
    function agency_follow_admin_list(mysqli $conn, string $status = 'pending', int $limit = 200): array
    {
        agency_follow_ensure_schema($conn);
        $limit = max(1, min(500, $limit));
        $sql = "
            SELECT i.*, a.agency_name, a.agency_code, a.user_id AS owner_user_id,
                   u.unique_user_id, u.username, u.name AS user_name, u.profile_url,
                   ou.unique_user_id AS owner_unique_id, ou.username AS owner_username
            FROM agency_follow_invites i
            INNER JOIN agencies a ON a.id = i.agency_id
            LEFT JOIN users u ON u.id = i.user_id
            LEFT JOIN users ou ON ou.id = a.user_id
            WHERE 1=1
        ";
        $types = '';
        $params = [];
        if (in_array($status, ['pending', 'accepted', 'declined'], true)) {
            $sql .= ' AND i.status = ?';
            $types .= 's';
            $params[] = $status;
        }
        $sql .= ' ORDER BY i.created_at DESC LIMIT ?';
        $types .= 'i';
        $params[] = $limit;
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $fmt = agency_follow_format_invite($row, $row);
            $fmt['username'] = (string) ($row['username'] ?? '');
            $fmt['name'] = (string) ($row['user_name'] ?? $row['username'] ?? '');
            $fmt['unique_user_id'] = (string) ($row['unique_user_id'] ?? '');
            $fmt['owner_username'] = (string) ($row['owner_username'] ?? '');
            $fmt['owner_unique_id'] = (string) ($row['owner_unique_id'] ?? '');
            $out[] = $fmt;
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('agency_follow_accept')) {
    function agency_follow_accept(mysqli $conn, int $inviteId, int $userId, bool $asAdmin = false): array
    {
        agency_follow_ensure_schema($conn);
        $row = agency_follow_get_invite($conn, $inviteId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Invite not found', 'data' => null];
        }
        if (!$asAdmin && (int) $row['user_id'] !== $userId) {
            return ['ok' => false, 'message' => 'Only the invited user can agree', 'data' => null];
        }
        $userId = (int) $row['user_id'];
        if ((string) $row['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'Invite already ' . ($row['status'] ?? 'processed'), 'data' => agency_follow_format_invite($row)];
        }
        if (agency_follow_user_has_agency($conn, $userId)) {
            $conn->query("UPDATE agency_follow_invites SET status = 'declined', responded_at = NOW() WHERE id = " . (int) $inviteId);
            return ['ok' => false, 'message' => 'You already have an agency', 'data' => null];
        }

        $agencyId = (int) $row['agency_id'];
        if ($agencyId <= 0) {
            return ['ok' => false, 'message' => 'Invite has no agency', 'data' => null];
        }
        if (!is_file(__DIR__ . '/agency_user_info_helper.php')) {
            return ['ok' => false, 'message' => 'Failed to join agency', 'data' => null];
        }
        require_once __DIR__ . '/agency_user_info_helper.php';
        $member = agency_user_insert_member($conn, $agencyId, $userId, 'member');
        if (!$member) {
            return ['ok' => false, 'message' => 'Failed to add agency member', 'code' => 'member_insert_failed', 'data' => null];
        }
        $agencyInfo = agency_user_info($conn, $userId);
        if ((int) ($agencyInfo['is_member_of_agency'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'Joined row missing after insert', 'code' => 'member_not_visible', 'data' => [
                'member' => $member,
                'agency_info' => $agencyInfo,
            ]];
        }

        $up = $conn->prepare("UPDATE agency_follow_invites SET status = 'accepted', responded_at = NOW() WHERE id = ?");
        if ($up) {
            $up->bind_param('i', $inviteId);
            $up->execute();
            $up->close();
        }
        $cancel = $conn->prepare("UPDATE agency_follow_invites SET status = 'declined', responded_at = NOW() WHERE user_id = ? AND status = 'pending' AND id != ?");
        if ($cancel) {
            $cancel->bind_param('ii', $userId, $inviteId);
            $cancel->execute();
            $cancel->close();
        }

        $agency = agency_follow_load_agency($conn, $agencyId) ?: [];
        $row['status'] = 'accepted';
        $fmt = agency_follow_format_invite($row, $agency);
        $fmt['pending'] = false;
        $fmt['can_approve'] = false;
        $fmt['can_reject'] = false;
        $fmt['joined'] = true;
        $fmt['agency_id'] = $agencyId;
        $fmt['member'] = [
            'id' => (int) ($member['id'] ?? 0),
            'agency_id' => $agencyId,
            'user_id' => $userId,
            'role' => (string) ($member['role'] ?? 'member'),
            'joined_at' => (string) ($member['joined_at'] ?? ''),
        ];
        $fmt['agency_info'] = $agencyInfo;
        $fresh = agency_follow_get_invite($conn, $inviteId) ?: $row;
        agency_follow_sync_invite_chat($conn, $fresh, $agency, 'accepted');

        return ['ok' => true, 'message' => 'Joined agency successfully', 'data' => $fmt];
    }
}

if (!function_exists('agency_follow_decline')) {
    function agency_follow_decline(mysqli $conn, int $inviteId, int $userId, bool $asAdmin = false): array
    {
        agency_follow_ensure_schema($conn);
        $row = agency_follow_get_invite($conn, $inviteId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Invite not found', 'data' => null];
        }
        if (!$asAdmin && (int) $row['user_id'] !== $userId) {
            return ['ok' => false, 'message' => 'Only the invited user can decline', 'data' => null];
        }
        $userId = (int) $row['user_id'];
        if ((string) $row['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'Invite already ' . ($row['status'] ?? 'processed'), 'data' => agency_follow_format_invite($row)];
        }
        $up = $conn->prepare("UPDATE agency_follow_invites SET status = 'declined', responded_at = NOW() WHERE id = ?");
        if (!$up) {
            return ['ok' => false, 'message' => 'Failed to decline', 'data' => null];
        }
        $up->bind_param('i', $inviteId);
        $up->execute();
        $up->close();
        $row['status'] = 'declined';
        $agency = agency_follow_load_agency($conn, (int) $row['agency_id']) ?: [];
        $fmt = agency_follow_format_invite($row, $agency);
        $fmt['pending'] = false;
        $fmt['can_approve'] = false;
        $fmt['can_reject'] = false;
        $fmt['joined'] = false;
        $fresh = agency_follow_get_invite($conn, $inviteId) ?: $row;
        agency_follow_sync_invite_chat($conn, $fresh, $agency, 'declined');
        return ['ok' => true, 'message' => 'Invite declined. You were not added to the agency.', 'data' => $fmt];
    }
}

if (!function_exists('agency_follow_hydrate_user_messages')) {
    function agency_follow_hydrate_user_messages(mysqli $conn, array &$messages): void
    {
        $ids = [];
        foreach ($messages as $msg) {
            $type = (string) ($msg['type'] ?? $msg['message']['message_type'] ?? '');
            if (strpos($type, 'agency_join_') !== 0) {
                continue;
            }
            $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? $msg['invite_id'] ?? 0);
            if ($rid > 0) {
                $ids[$rid] = true;
            }
        }
        if ($ids === []) {
            return;
        }
        agency_follow_ensure_schema($conn);
        $in = implode(',', array_map('intval', array_keys($ids)));
        $res = @$conn->query("SELECT * FROM agency_follow_invites WHERE id IN ({$in})");
        if (!$res) {
            return;
        }
        $byId = [];
        while ($row = $res->fetch_assoc()) {
            $byId[(int) $row['id']] = $row;
        }
        foreach ($messages as &$msg) {
            $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
            if ($rid <= 0 || empty($byId[$rid])) {
                continue;
            }
            $row = $byId[$rid];
            $st = (string) ($row['status'] ?? 'pending');
            $open = $st === 'pending';
            $agency = agency_follow_load_agency($conn, (int) $row['agency_id']) ?: [];
            $patch = [
                'request_id' => $rid,
                'invite_id' => $rid,
                'agency_id' => (int) $row['agency_id'],
                'agency_name' => (string) ($agency['agency_name'] ?? ''),
                'agency_code' => (string) ($agency['agency_code'] ?? ''),
                'owner_id' => agency_follow_owner_display_id($agency),
                'status' => $st,
                'can_approve' => $open,
                'can_reject' => $open,
                'show_accept_reject' => $open,
                'approve_label' => 'Accept',
                'reject_label' => 'Reject',
                'accept_label' => 'Accept',
                'decline_label' => 'Reject',
                'invite_text' => 'Invite you to join the agency',
            ];
            $msg['metadata'] = array_merge($msg['metadata'] ?? [], $patch);
            if (isset($msg['message']) && is_array($msg['message'])) {
                $msg['message']['metadata'] = array_merge($msg['message']['metadata'] ?? [], $patch);
                foreach ($patch as $k => $v) {
                    $msg['message'][$k] = $v;
                    $msg[$k] = $v;
                }
            } else {
                foreach ($patch as $k => $v) {
                    $msg[$k] = $v;
                }
            }
        }
        unset($msg);
    }
}
