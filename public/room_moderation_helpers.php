<?php
/**
 * Shared room kick / antiban / admin helpers for platform admin and room creators.
 */

require_once __DIR__ . '/room_moderation_guard.php';

function ensureRoomModerationColumns($conn): void
{
    return;
}

function roomChatMuteErrorPayload(): array
{
    return [
        'status' => 'error',
        'code' => 'chat_muted',
        'message' => 'Chat is muted by the room owner',
    ];
}

function parseRoomChatMuteInput(array $input): ?bool
{
    foreach (['chat_muted', 'is_chat_muted', 'muted'] as $key) {
        if (!array_key_exists($key, $input)) {
            continue;
        }
        $value = $input[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return (int) $value === 1;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['false', 'no', 'off', ''], true)) {
                return false;
            }
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($parsed !== null) {
            return $parsed;
        }
    }
    return null;
}

function roomChatMuteFlags(bool $muted): array
{
    return [
        'chat_muted' => $muted,
        'is_chat_muted' => $muted,
    ];
}

function roomChatMuteEventNames(bool $muted): array
{
    $events = ['room:chat_mute_updated', 'room_chat_mute_updated'];
    $events[] = $muted ? 'room:chat_muted' : 'room:chat_unmuted';
    return $events;
}

function roomChatMuteBroadcastPayload(int $room_id, bool $muted, int $muted_by = 0): array
{
    $payload = array_merge(roomChatMuteFlags($muted), [
        'room_id' => $room_id,
        'muted' => $muted,
    ]);
    if ($muted_by > 0) {
        $payload['muted_by'] = $muted_by;
    }
    return $payload;
}

function isRoomChatMuted($conn, int $room_id): bool
{
    if ($room_id <= 0 || !($conn instanceof mysqli)) {
        return false;
    }

    ensureRoomModerationColumns($conn);
    $stmt = $conn->prepare('SELECT chat_muted FROM rooms WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $room_id);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && (int) ($row['chat_muted'] ?? 0) === 1;
}

function attachRoomChatMuteToPayload(array $payload, $conn, int $room_id): array
{
    return array_merge($payload, roomChatMuteFlags(isRoomChatMuted($conn, $room_id)));
}

function roomChatMuteBlocksSender($conn, int $room_id, int $user_id): bool
{
    if ($room_id <= 0 || $user_id <= 0 || !isRoomChatMuted($conn, $room_id)) {
        return false;
    }
    return !isRoomCreatorOrAdmin($conn, $room_id, $user_id);
}

function broadcastRoomChatMuteUpdated(int $room_id, bool $muted, int $muted_by): void
{
    try {
        if (!function_exists('ws_push_seats_batch')) {
            require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (!function_exists('ws_push_seats_batch')) {
            return;
        }
        $payload = roomChatMuteBroadcastPayload($room_id, $muted, $muted_by);
        $events = [];
        foreach (roomChatMuteEventNames($muted) as $event) {
            $events[] = ['event' => $event, 'data' => $payload];
        }
        ws_push_seats_batch($events, $room_id);
    } catch (Throwable $e) {
        error_log('room chat mute broadcast: ' . $e->getMessage());
    }
}

function isRoomChatClearControlMessage(string $message): bool
{
    return (bool) preg_match('/^<<ROOM_CHAT_CLEAR:/i', trim($message));
}

function roomChatVisibleWhereSql(string $roomMessagesAlias = 'rm', string $roomsAlias = 'r'): string
{
    return "($roomsAlias.chat_cleared_at IS NULL OR $roomMessagesAlias.created_at > $roomsAlias.chat_cleared_at)";
}

function roomChatClearBroadcastPayload(int $room_id, int $cleared_by): array
{
    return [
        'room_id' => $room_id,
        'cleared_by' => $cleared_by,
        'chat_cleared' => true,
    ];
}

function broadcastRoomChatCleared(int $room_id, int $cleared_by): void
{
    try {
        if (!function_exists('ws_push_seats')) {
            require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (!function_exists('ws_push_seats')) {
            return;
        }
        ws_push_seats('room:chat_cleared', roomChatClearBroadcastPayload($room_id, $cleared_by), $room_id);
    } catch (Throwable $e) {
        error_log('room:chat_cleared broadcast: ' . $e->getMessage());
    }
}

/**
 * @return array{ok:bool,http?:int,message?:string,deleted?:int}
 */
function performRoomChatClear($conn, int $room_id, int $actor_id): array
{
    ensureRoomModerationColumns($conn);

    if ($room_id <= 0 || $actor_id <= 0) {
        return ['ok' => false, 'http' => 400, 'message' => 'room_id and user_id are required'];
    }

    if (!isRoomCreatorOrAdmin($conn, $room_id, $actor_id)) {
        return ['ok' => false, 'http' => 403, 'message' => 'Only room owner or room admin can clear chat'];
    }

    $roomStmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
    if (!$roomStmt) {
        return ['ok' => false, 'http' => 500, 'message' => 'Failed to clear room chat'];
    }
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        return ['ok' => false, 'http' => 404, 'message' => 'Room not found'];
    }

    $deleted = 0;
    $del = $conn->prepare('DELETE FROM room_messages WHERE room_id = ?');
    if ($del) {
        $del->bind_param('i', $room_id);
        $del->execute();
        $deleted = $del->affected_rows;
        $del->close();
    }

    $upd = $conn->prepare('UPDATE rooms SET chat_cleared_at = NOW(), updated_at = NOW() WHERE id = ?');
    if (!$upd) {
        return ['ok' => false, 'http' => 500, 'message' => 'Failed to clear room chat'];
    }
    $upd->bind_param('i', $room_id);
    if (!$upd->execute()) {
        $upd->close();
        return ['ok' => false, 'http' => 500, 'message' => 'Failed to clear room chat'];
    }
    $upd->close();

    return ['ok' => true, 'deleted' => $deleted];
}

function clearRoomChat($conn, int $room_id, int $actor_id): void
{
    $result = performRoomChatClear($conn, $room_id, $actor_id);
    if (!$result['ok']) {
        moderationSendJson((int) ($result['http'] ?? 400), [
            'status' => 'error',
            'message' => $result['message'] ?? 'Failed to clear room chat',
        ]);
    }

    broadcastRoomChatCleared($room_id, $actor_id);

    moderationJsonSuccess('Room chat cleared', roomChatClearBroadcastPayload($room_id, $actor_id));
}

function setRoomChatMuted($conn, int $room_id, int $owner_id, bool $muted): void
{
    ensureRoomModerationColumns($conn);

    $roomStmt = $conn->prepare('SELECT id, creator_id FROM rooms WHERE id = ? LIMIT 1');
    if (!$roomStmt) {
        moderationJsonError('Failed to update chat mute', 500);
    }
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        moderationJsonError('Room not found', 404);
    }

    if ((int) $room['creator_id'] !== $owner_id) {
        moderationSendJson(403, [
            'status' => 'error',
            'message' => 'Only the room owner can mute or unmute chat',
        ]);
    }

    $flag = $muted ? 1 : 0;
    $stmt = $conn->prepare('UPDATE rooms SET chat_muted = ?, updated_at = NOW() WHERE id = ?');
    if (!$stmt) {
        moderationJsonError('Failed to update chat mute', 500);
    }
    $stmt->bind_param('ii', $flag, $room_id);
    if (!$stmt->execute()) {
        $stmt->close();
        moderationJsonError('Failed to update chat mute', 500);
    }
    $stmt->close();

    broadcastRoomChatMuteUpdated($room_id, $muted, $owner_id);

    moderationSendJson(200, array_merge(roomChatMuteFlags($muted), [
        'status' => 'success',
        'room_id' => $room_id,
        'muted_by' => $owner_id,
    ]));
}

function respondRoomChatMuteState($conn, int $room_id): void
{
    $roomStmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
    if (!$roomStmt) {
        moderationJsonError('Failed to load chat mute', 500);
    }
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $exists = $roomStmt->get_result()->num_rows > 0;
    $roomStmt->close();

    if (!$exists) {
        moderationJsonError('Room not found', 404);
    }

    $muted = isRoomChatMuted($conn, $room_id);
    moderationSendJson(200, array_merge(roomChatMuteFlags($muted), [
        'status' => 'success',
        'room_id' => $room_id,
    ]));
}

function persistRoomAdmin($conn, int $room_id, int $user_id): void
{
    ensureRoomModerationColumns($conn);
    $stmt = $conn->prepare('
        INSERT INTO room_admins (room_id, user_id, assigned_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE assigned_at = assigned_at
    ');
    $stmt->bind_param('ii', $room_id, $user_id);
    $stmt->execute();
    $stmt->close();
}

function revokePersistedRoomAdmin($conn, int $room_id, int $user_id): void
{
    ensureRoomModerationColumns($conn);
    $stmt = $conn->prepare('DELETE FROM room_admins WHERE room_id = ? AND user_id = ?');
    $stmt->bind_param('ii', $room_id, $user_id);
    $stmt->execute();
    $stmt->close();
}

function hasPersistedRoomAdmin($conn, int $room_id, int $user_id): bool
{
    ensureRoomModerationColumns($conn);
    $stmt = $conn->prepare('SELECT id FROM room_admins WHERE room_id = ? AND user_id = ? LIMIT 1');
    $stmt->bind_param('ii', $room_id, $user_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function applyRoomAdminFlagOnParticipant($conn, int $room_id, int $user_id, int $is_admin): void
{
    ensureRoomModerationColumns($conn);
    $upd = $conn->prepare('UPDATE room_participants SET is_admin = ? WHERE room_id = ? AND user_id = ?');
    $upd->bind_param('iii', $is_admin, $room_id, $user_id);
    $upd->execute();
    $upd->close();
}

function restoreRoomAdminFlagOnJoin($conn, int $room_id, int $user_id): int
{
    if ($user_id <= 0 || isRoomCreator($conn, $room_id, $user_id)) {
        return 0;
    }
    $isAdmin = hasPersistedRoomAdmin($conn, $room_id, $user_id) ? 1 : 0;
    if ($isAdmin === 1) {
        applyRoomAdminFlagOnParticipant($conn, $room_id, $user_id, 1);
    }
    return $isAdmin;
}

function roomModerationPowersForRole(string $role): array
{
    $isOwner = $role === 'owner';
    $isAdmin = $role === 'admin' || $isOwner;
    return [
        'role' => $role,
        'is_owner' => $isOwner ? 1 : 0,
        'is_admin' => $isAdmin ? 1 : 0,
        'can_kick' => $isAdmin ? 1 : 0,
        'can_ban' => $isAdmin ? 1 : 0,
        'can_unban' => $isAdmin ? 1 : 0,
        'can_add_admin' => $isOwner ? 1 : 0,
        'can_remove_admin' => $isOwner ? 1 : 0,
        'can_list_users' => $isAdmin ? 1 : 0,
        'can_check_ban_status' => $isAdmin ? 1 : 0,
    ];
}

function moderationJsonSuccess(string $message, array $data = []): void
{
    moderationSendJson(200, ['status' => 'success', 'message' => $message, 'data' => $data]);
}

function moderationJsonError(string $message, int $httpCode = 400, array $extra = []): void
{
    moderationSendJson($httpCode, array_merge(['status' => 'error', 'message' => $message], $extra));
}

function updateRoomParticipantCount($conn, int $room_id): void
{
    $stmt = $conn->prepare('
        UPDATE rooms
        SET participant_count = (SELECT COUNT(*) FROM room_participants WHERE room_id = ?),
            updated_at = NOW()
        WHERE id = ?
    ');
    $stmt->bind_param('ii', $room_id, $room_id);
    $stmt->execute();
    $stmt->close();
}

function isRoomCreator($conn, int $room_id, int $user_id): bool
{
    $stmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? AND creator_id = ? LIMIT 1');
    $stmt->bind_param('ii', $room_id, $user_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function isRoomCreatorOrAdmin($conn, int $room_id, int $user_id): bool
{
    if (isRoomCreator($conn, $room_id, $user_id)) {
        return true;
    }

    return isRoomAdminMember($conn, $room_id, $user_id);
}

function isRoomAdminMember($conn, int $room_id, int $user_id): bool
{
    if (isRoomCreator($conn, $room_id, $user_id)) {
        return false;
    }

    if (hasPersistedRoomAdmin($conn, $room_id, $user_id)) {
        return true;
    }

    ensureRoomModerationColumns($conn);
    $stmt = $conn->prepare('
        SELECT id FROM room_participants
        WHERE room_id = ? AND user_id = ? AND is_admin = 1
        LIMIT 1
    ');
    $stmt->bind_param('ii', $room_id, $user_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function getRoomModerationPowers($conn, int $room_id, int $user_id): array
{
    $isOwner = isRoomCreator($conn, $room_id, $user_id);
    $isAdmin = isRoomAdminMember($conn, $room_id, $user_id);

    if ($isOwner) {
        $powers = roomModerationPowersForRole('owner');
    } elseif ($isAdmin) {
        $powers = roomModerationPowersForRole('admin');
    } else {
        $powers = roomModerationPowersForRole('member');
    }

    return array_merge($powers, roomChatMuteFlags(isRoomChatMuted($conn, $room_id)));
}

function assertActorCanModerateTarget($conn, int $room_id, int $actor_id, int $target_user_id): void
{
    if (!isRoomCreatorOrAdmin($conn, $room_id, $actor_id)) {
        moderationJsonError('Only room owner or room admin can moderate users', 403);
    }

    $roomStmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ? LIMIT 1');
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        moderationJsonError('Room not found', 404);
    }

    if ((int) $room['creator_id'] === $target_user_id) {
        moderationJsonError('Cannot kick or ban the room owner', 403);
    }

    if ($actor_id === $target_user_id) {
        moderationJsonError('You cannot moderate yourself', 400);
    }

    if (!isRoomCreator($conn, $room_id, $actor_id) && isRoomAdminMember($conn, $room_id, $target_user_id)) {
        moderationJsonError('Room admins cannot kick or ban other room admins', 403);
    }
}

function fetchRoomAdminsForUserApi($conn, int $room_id): array
{
    ensureRoomModerationColumns($conn);

    $roomStmt = $conn->prepare('SELECT id, name, creator_id FROM rooms WHERE id = ? LIMIT 1');
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        moderationJsonError('Room not found', 404);
    }

    $ownerId = (int) $room['creator_id'];
    $owner = null;
    if ($ownerId > 0) {
        $ownerStmt = $conn->prepare('SELECT id AS user_id, username, name, profile_url FROM users WHERE id = ? LIMIT 1');
        $ownerStmt->bind_param('i', $ownerId);
        $ownerStmt->execute();
        $owner = $ownerStmt->get_result()->fetch_assoc();
        $ownerStmt->close();
        if ($owner) {
            $owner['is_owner'] = 1;
            $owner['is_admin'] = 1;
            $owner['role'] = 'owner';
        }
    }

    $stmt = $conn->prepare('
        SELECT u.id AS user_id, u.username, u.name, u.profile_url,
               1 AS is_admin, ra.assigned_at AS joined_at,
               COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected
        FROM room_admins ra
        JOIN users u ON u.id = ra.user_id
        WHERE ra.room_id = ? AND ra.user_id != ?
        ORDER BY ra.assigned_at ASC
    ');
    $stmt->bind_param('ii', $room_id, $ownerId);
    $stmt->execute();
    $admins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($admins as &$admin) {
        $admin['is_owner'] = 0;
        $admin['is_admin'] = 1;
        $admin['role'] = 'admin';
        $admin['room_kick_ban_protected'] = (int) ($admin['room_kick_ban_protected'] ?? 0);
    }
    unset($admin);

    return [
        'room_id' => $room_id,
        'room_name' => $room['name'] ?? '',
        'owner' => $owner,
        'admins' => $admins,
    ];
}

function fetchRoomAdminUserIds($conn, int $room_id): array
{
    $ctx = roomSeatRoleContext($conn, $room_id);

    return $ctx['admin_user_ids'];
}

function roomSeatRoleContext($conn, int $room_id): array
{
    ensureRoomModerationColumns($conn);
    if (!function_exists('room_seat_app_user_id')) {
        require_once __DIR__ . '/room_seat_switch_helper.php';
    }

    $creatorId = 0;
    $roomStmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ? LIMIT 1');
    if ($roomStmt) {
        $roomStmt->bind_param('i', $room_id);
        $roomStmt->execute();
        $roomRow = $roomStmt->get_result()->fetch_assoc();
        $roomStmt->close();
        $creatorId = (int) ($roomRow['creator_id'] ?? 0);
    }

    $adminInternalIds = [];
    $adminStmt = $conn->prepare('SELECT user_id FROM room_admins WHERE room_id = ?');
    if ($adminStmt) {
        $adminStmt->bind_param('i', $room_id);
        $adminStmt->execute();
        $res = $adminStmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0 && $uid !== $creatorId) {
                $adminInternalIds[$uid] = true;
            }
        }
        $adminStmt->close();
    }

    $participantStmt = $conn->prepare('
        SELECT user_id FROM room_participants
        WHERE room_id = ? AND is_admin = 1
    ');
    if ($participantStmt) {
        $participantStmt->bind_param('i', $room_id);
        $participantStmt->execute();
        $res = $participantStmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0 && $uid !== $creatorId) {
                $adminInternalIds[$uid] = true;
            }
        }
        $participantStmt->close();
    }

    $adminUserIds = [];
    if ($adminInternalIds !== []) {
        $ids = array_map('intval', array_keys($adminInternalIds));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $userStmt = $conn->prepare("
            SELECT id, unique_user_id
            FROM users
            WHERE id IN ($placeholders)
            ORDER BY id ASC
        ");
        if ($userStmt) {
            $userStmt->bind_param($types, ...$ids);
            $userStmt->execute();
            $res = $userStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $internalId = (int) ($row['id'] ?? 0);
                $appId = room_seat_app_user_id($internalId, $row['unique_user_id'] ?? 0, $internalId);
                if ($appId > 0) {
                    $adminUserIds[] = $appId;
                }
            }
            $userStmt->close();
        }
    }

    return [
        'creator_id' => $creatorId,
        'admin_internal_ids' => $adminInternalIds,
        'admin_user_ids' => $adminUserIds,
    ];
}

function roomSeatRoleFields($conn, int $room_id, int $internalUserId, ?array $ctx = null): array
{
    if ($internalUserId <= 0) {
        return ['is_admin' => 0, 'is_owner' => 0, 'role' => 'member'];
    }
    if ($ctx === null) {
        $ctx = roomSeatRoleContext($conn, $room_id);
    }
    if ($internalUserId === (int) ($ctx['creator_id'] ?? 0)) {
        return ['is_admin' => 0, 'is_owner' => 1, 'role' => 'owner'];
    }
    if (!empty($ctx['admin_internal_ids'][$internalUserId])) {
        return ['is_admin' => 1, 'is_owner' => 0, 'role' => 'admin'];
    }

    return ['is_admin' => 0, 'is_owner' => 0, 'role' => 'member'];
}

function roomSeatAttachRoleFields($conn, int $room_id, array &$seat, int $internalUserId, bool $isOccupied, ?array $ctx = null): void
{
    $fields = roomSeatRoleFields($conn, $room_id, $isOccupied ? $internalUserId : 0, $ctx);
    $seat['is_admin'] = (int) $fields['is_admin'];
    $seat['is_owner'] = (int) $fields['is_owner'];
    $seat['role'] = $fields['role'];
}

function roomModerationPushAdminEvent(int $room_id, string $event, int $target_user_id, array $extra = []): void
{
    if ($room_id <= 0 || $target_user_id <= 0) {
        return;
    }
    if ($event !== 'room:admin_added' && $event !== 'room:admin_removed') {
        return;
    }

    $payload = array_merge([
        'room_id' => $room_id,
        'target_user_id' => $target_user_id,
        'is_admin' => $event === 'room:admin_added' ? 1 : 0,
    ], $extra);

    try {
        if (!function_exists('ws_push_seats')) {
            require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (function_exists('ws_push_seats')) {
            ws_push_seats($event, $payload, $room_id);
        }
        if (!function_exists('room_seat_notify_seats_refresh')) {
            @require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (function_exists('room_seat_notify_seats_refresh')) {
            room_seat_notify_seats_refresh($room_id);
        }
    } catch (Throwable $e) {
        error_log($event . ' push: ' . $e->getMessage());
    }
}

function userIsInRoom($conn, int $room_id, int $user_id): bool
{
    $participant = $conn->prepare('SELECT id FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1');
    $participant->bind_param('ii', $room_id, $user_id);
    $participant->execute();
    $inParticipants = $participant->get_result()->num_rows > 0;
    $participant->close();

    if ($inParticipants) {
        return true;
    }

    $seat = $conn->prepare('SELECT id FROM room_seats WHERE room_id = ? AND user_id = ? AND is_occupied = 1 LIMIT 1');
    $seat->bind_param('ii', $room_id, $user_id);
    $seat->execute();
    $inSeat = $seat->get_result()->num_rows > 0;
    $seat->close();

    return $inSeat;
}

function kickUserFromRoom($conn, int $room_id, int $target_user_id, int $kicked_by, string $duration = '30min', bool $admin_override = false): void
{
    ensureRoomModerationColumns($conn);
    ensureRoomKickoutsSchema($conn);

    if ($room_id <= 0 || $target_user_id <= 0) {
        moderationJsonError('room_id and target_user_id are required');
    }

    $roomStmt = $conn->prepare('SELECT id, creator_id FROM rooms WHERE id = ? LIMIT 1');
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        moderationJsonError('Room not found', 404);
    }

    if (!$admin_override) {
        assertActorCanModerateTarget($conn, $room_id, $kicked_by, $target_user_id);
    }

    assertUserCanBeRoomKickedOrBanned($conn, $target_user_id);

    if (!userIsInRoom($conn, $room_id, $target_user_id)) {
        moderationJsonError('User is not in this room', 404);
    }

    $durationMap = [
        '5min' => '+5 minutes',
        '30min' => '+30 minutes',
        '1hour' => '+1 hour',
        '24hours' => '+24 hours',
        'permanent' => '+10 years',
    ];
    $durationKey = strtolower(trim($duration));
    $expires_at = date('Y-m-d H:i:s', strtotime($durationMap[$durationKey] ?? '+30 minutes'));

    if (!function_exists('room_seat_find_user_seat')) {
        require_once __DIR__ . '/room_seat_switch_helper.php';
    }
    $fromSeat = room_seat_find_user_seat($conn, $room_id, $target_user_id);

    $conn->begin_transaction();
    try {
        antiBanLockModerationTarget($conn, (int) $target_user_id);
        $del = $conn->prepare('DELETE FROM room_participants WHERE room_id = ? AND user_id = ?');
        $del->bind_param('ii', $room_id, $target_user_id);
        $del->execute();
        $del->close();

        $clearSeat = $conn->prepare('
            UPDATE room_seats
            SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL
            WHERE room_id = ? AND user_id = ?
        ');
        $clearSeat->bind_param('ii', $room_id, $target_user_id);
        $clearSeat->execute();
        $clearSeat->close();

        $delKick = $conn->prepare('DELETE FROM room_kickouts WHERE room_id = ? AND user_id = ?');
        $delKick->bind_param('ii', $room_id, $target_user_id);
        $delKick->execute();
        $delKick->close();

        $kick = $conn->prepare('
            INSERT INTO room_kickouts (room_id, user_id, kicked_by, duration, expires_at)
            VALUES (?, ?, ?, ?, ?)
        ');
        $kick->bind_param('iiiss', $room_id, $target_user_id, $kicked_by, $durationKey, $expires_at);
        $kick->execute();
        $kick->close();

        updateRoomParticipantCount($conn, $room_id);
        $conn->commit();

        roomModerationVoiceDisconnect($conn, $room_id, $target_user_id);
        roomModerationNotifyRemoved($room_id, $target_user_id, 'kick', [
            'kicked_by' => $kicked_by,
            'duration' => $durationKey,
            'expires_at' => $expires_at,
            'from_seat' => $fromSeat,
            'message' => 'You were kicked from this room.',
        ]);

        moderationJsonSuccess('User kicked from room', [
            'room_id' => $room_id,
            'user_id' => $target_user_id,
            'kicked_by' => $kicked_by,
            'duration' => $durationKey,
            'expires_at' => $expires_at,
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        moderationJsonError('Failed to kick user: ' . $e->getMessage(), 500);
    }
}

function banUserFromRoom($conn, int $room_id, int $target_user_id, int $banned_by, string $duration = '1day', string $reason = '', bool $admin_override = false): void
{
    ensureRoomModerationColumns($conn);

    if ($room_id <= 0 || $target_user_id <= 0) {
        moderationJsonError('room_id and target_user_id are required');
    }

    $roomStmt = $conn->prepare('SELECT id, creator_id FROM rooms WHERE id = ? LIMIT 1');
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();
    $roomStmt->close();

    if (!$room) {
        moderationJsonError('Room not found', 404);
    }

    if (!$admin_override) {
        assertActorCanModerateTarget($conn, $room_id, $banned_by, $target_user_id);
    }

    assertUserCanBeRoomKickedOrBanned($conn, $target_user_id);

    if (!function_exists('room_seat_find_user_seat')) {
        require_once __DIR__ . '/room_seat_switch_helper.php';
    }
    $fromSeat = room_seat_find_user_seat($conn, $room_id, $target_user_id);
    $wasInRoom = userIsInRoom($conn, $room_id, $target_user_id);

    $durationMap = [
        '1day' => '+1 day',
        '3days' => '+3 days',
        '7days' => '+7 days',
        '1month' => '+1 month',
        '24hours' => '+24 hours',
        '24h' => '+24 hours',
        '7d' => '+7 days',
        'permanent' => '+10 years',
    ];
    $durationKey = strtolower(trim($duration));
    $banned_until = date('Y-m-d H:i:s', strtotime($durationMap[$durationKey] ?? '+1 day'));

    $conn->begin_transaction();
    try {
        antiBanLockModerationTarget($conn, (int) $target_user_id);
        $ban = $conn->prepare('
            INSERT INTO user_bans (user_id, room_id, banned_by, ban_duration, banned_until, ban_reason, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                banned_by = VALUES(banned_by),
                ban_duration = VALUES(ban_duration),
                banned_until = VALUES(banned_until),
                ban_reason = VALUES(ban_reason),
                is_active = 1,
                unbanned_at = NULL,
                unbanned_by = NULL,
                created_at = NOW()
        ');
        $ban->bind_param('iiisss', $target_user_id, $room_id, $banned_by, $durationKey, $banned_until, $reason);
        $ban->execute();
        $ban->close();

        $block = $conn->prepare('
            INSERT INTO room_blocked_users (room_id, user_id, blocked_by, reason, expires_at, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                blocked_by = VALUES(blocked_by),
                reason = VALUES(reason),
                expires_at = VALUES(expires_at),
                is_active = 1,
                blocked_at = NOW()
        ');
        if ($block) {
            $block->bind_param('iiiss', $room_id, $target_user_id, $banned_by, $reason, $banned_until);
            $block->execute();
            $block->close();
        }

        if ($wasInRoom) {
            $del = $conn->prepare('DELETE FROM room_participants WHERE room_id = ? AND user_id = ?');
            $del->bind_param('ii', $room_id, $target_user_id);
            $del->execute();
            $del->close();

            $clearSeat = $conn->prepare('
                UPDATE room_seats
                SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL
                WHERE room_id = ? AND user_id = ?
            ');
            $clearSeat->bind_param('ii', $room_id, $target_user_id);
            $clearSeat->execute();
            $clearSeat->close();

            updateRoomParticipantCount($conn, $room_id);
        }

        $conn->commit();

        if ($wasInRoom) {
            roomModerationVoiceDisconnect($conn, $room_id, $target_user_id);
            roomModerationNotifyRemoved($room_id, $target_user_id, 'block', [
                'banned_by' => $banned_by,
                'duration' => $durationKey,
                'expires_at' => $banned_until,
                'from_seat' => $fromSeat,
                'message' => 'You were blocked from this room.',
            ]);
        }

        moderationJsonSuccess('User banned from room', [
            'room_id' => $room_id,
            'user_id' => $target_user_id,
            'banned_by' => $banned_by,
            'ban_duration' => $durationKey,
            'banned_until' => $banned_until,
            'reason' => $reason,
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        moderationJsonError('Failed to ban user: ' . $e->getMessage(), 500);
    }
}

function setRoomKickBanProtection($conn, int $target_user_id, int $set_by, int $protected): void
{
    moderationSendJson(200, antiBanSetProtection($conn, $target_user_id, $protected, $set_by));
}

function addRoomAdmin($conn, int $room_id, int $target_user_id, int $creator_id): void
{
    ensureRoomModerationColumns($conn);

    if (!isRoomCreator($conn, $room_id, $creator_id)) {
        moderationJsonError('Only the room creator can assign room admins', 403);
    }

    if ($target_user_id <= 0) {
        moderationJsonError('target_user_id is required');
    }

    if ($target_user_id === $creator_id) {
        moderationJsonError('Room creator is already the owner', 400);
    }

    if (!userIsInRoom($conn, $room_id, $target_user_id)) {
        moderationJsonError('User must be in the room to become admin', 404);
    }

    $check = $conn->prepare('SELECT id, is_admin FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1');
    $check->bind_param('ii', $room_id, $target_user_id);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();
    $check->close();

    if (hasPersistedRoomAdmin($conn, $room_id, $target_user_id)
        || ($row && (int) ($row['is_admin'] ?? 0) === 1)) {
        moderationJsonError('User is already a room admin', 400);
    }

    persistRoomAdmin($conn, $room_id, $target_user_id);

    if (!$row) {
        $add = $conn->prepare('
            INSERT INTO room_participants (room_id, user_id, is_host, is_admin, joined_at)
            VALUES (?, ?, 0, 1, NOW())
        ');
        $add->bind_param('ii', $room_id, $target_user_id);
        $add->execute();
        $add->close();
        updateRoomParticipantCount($conn, $room_id);
    } else {
        applyRoomAdminFlagOnParticipant($conn, $room_id, $target_user_id, 1);
    }

    $powers = getRoomModerationPowers($conn, $room_id, $target_user_id);
    roomModerationPushAdminEvent($room_id, 'room:admin_added', $target_user_id, [
        'message' => 'You are now a room admin',
        'powers' => $powers,
    ]);
    moderationJsonSuccess('ok', [
        'room_id' => $room_id,
        'target_user_id' => $target_user_id,
        'user_id' => $target_user_id,
        'is_admin' => 1,
        'powers' => $powers,
    ]);
}

function removeRoomAdmin($conn, int $room_id, int $target_user_id, int $creator_id): void
{
    ensureRoomModerationColumns($conn);

    if (!isRoomCreator($conn, $room_id, $creator_id)) {
        moderationJsonError('Only the room creator can remove room admins', 403);
    }

    if (isRoomCreator($conn, $room_id, $target_user_id)) {
        moderationJsonError('Cannot remove admin role from room creator', 403);
    }

    revokePersistedRoomAdmin($conn, $room_id, $target_user_id);
    applyRoomAdminFlagOnParticipant($conn, $room_id, $target_user_id, 0);

    $powers = getRoomModerationPowers($conn, $room_id, $target_user_id);
    // Include powers on WS so clients can drop get_room_powers polls after remove.
    roomModerationPushAdminEvent($room_id, 'room:admin_removed', $target_user_id, [
        'message' => 'You are no longer a room admin',
        'powers' => $powers,
    ]);
    moderationJsonSuccess('ok', [
        'room_id' => $room_id,
        'target_user_id' => $target_user_id,
        'user_id' => $target_user_id,
        'is_admin' => 0,
        'powers' => $powers,
    ]);
}

function roomUsersBaseSql(): string
{
    return "
        FROM (
            SELECT room_id, user_id FROM room_participants
            UNION
            SELECT room_id, user_id FROM room_seats
            WHERE is_occupied = 1 AND user_id IS NOT NULL
        ) ru
        JOIN users u ON u.id = ru.user_id
        JOIN rooms r ON r.id = ru.room_id
        LEFT JOIN room_participants rp ON rp.room_id = ru.room_id AND rp.user_id = ru.user_id
        LEFT JOIN room_admins ra ON ra.room_id = ru.room_id AND ra.user_id = ru.user_id
        LEFT JOIN room_seats rs ON rs.room_id = ru.room_id AND rs.user_id = ru.user_id AND rs.is_occupied = 1
        LEFT JOIN users cu ON cu.id = r.creator_id
    ";
}

function mapRoomUserRow(array $row): array
{
    $row['is_host'] = (int) ($row['is_host'] ?? 0);
    $row['is_admin'] = (int) ($row['is_admin'] ?? 0);
    $row['room_kick_ban_protected'] = (int) ($row['room_kick_ban_protected'] ?? 0);
    $row['can_kick_or_ban'] = $row['room_kick_ban_protected'] === 1 ? 0 : 1;
    $row['kick_ban_block_message'] = $row['room_kick_ban_protected'] === 1 ? getRoomKickBanProtectionMessage() : null;
    $row['seat_number'] = isset($row['seat_number']) ? (int) $row['seat_number'] : null;
    $row['in_participants'] = (int) ($row['in_participants'] ?? 0);
    $row['on_seat'] = (int) ($row['on_seat'] ?? 0);
    return $row;
}

function roomMembersOnlySql(): string
{
    return ' AND NOT (COALESCE(rp.is_host, 0) = 1 OR r.creator_id = ru.user_id) ';
}

function fetchRoomUsersForModeration($conn, int $room_id, bool $members_only = false): array
{
    ensureRoomModerationColumns($conn);

    $sql = "
        SELECT
            ru.room_id,
            ru.user_id,
            CASE
                WHEN rp.is_host = 1 THEN 1
                WHEN r.creator_id = ru.user_id THEN 1
                ELSE 0
            END AS is_host,
            CASE
                WHEN ra.user_id IS NOT NULL OR COALESCE(rp.is_admin, 0) = 1 THEN 1
                ELSE 0
            END AS is_admin,
            COALESCE(rp.joined_at, rs.occupied_at, NOW()) AS joined_at,
            u.username,
            u.name,
            u.profile_url,
            COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected,
            rs.seat_number,
            CASE WHEN rp.user_id IS NULL THEN 0 ELSE 1 END AS in_participants,
            CASE WHEN rs.user_id IS NULL THEN 0 ELSE 1 END AS on_seat,
            r.name AS room_name,
            r.creator_id
        " . roomUsersBaseSql() . "
        WHERE ru.room_id = ?" . ($members_only ? roomMembersOnlySql() : '') . "
        ORDER BY is_admin DESC, joined_at ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $rows = array_map('mapRoomUserRow', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $stmt->close();

    return $rows;
}

function fetchAllRoomParticipants($conn, string $search = '', int $limit = 50, int $offset = 0, int $room_id = 0, bool $members_only = false): array
{
    ensureRoomModerationColumns($conn);

    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);
    $search = trim($search);

    $where = '1=1';
    if ($members_only) {
        $where .= roomMembersOnlySql();
    }
    $params = [];
    $types = '';

    if ($room_id > 0) {
        $where .= ' AND ru.room_id = ?';
        $params[] = $room_id;
        $types .= 'i';
    }

    if ($search !== '') {
        if (ctype_digit($search)) {
            $where .= ' AND (u.id = ? OR r.id = ? OR ru.user_id = ?)';
            $id = (int) $search;
            $params[] = $id;
            $params[] = $id;
            $params[] = $id;
            $types .= 'iii';
        } else {
            $like = '%' . $search . '%';
            $where .= ' AND (u.username LIKE ? OR u.name LIKE ? OR r.name LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'sss';
        }
    }

    $select = "
        SELECT
            ru.room_id,
            ru.user_id,
            CASE
                WHEN rp.is_host = 1 THEN 1
                WHEN r.creator_id = ru.user_id THEN 1
                ELSE 0
            END AS is_host,
            CASE
                WHEN ra.user_id IS NOT NULL OR COALESCE(rp.is_admin, 0) = 1 THEN 1
                ELSE 0
            END AS is_admin,
            COALESCE(rp.joined_at, rs.occupied_at, NOW()) AS joined_at,
            u.username,
            u.name,
            u.profile_url,
            COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected,
            rs.seat_number,
            CASE WHEN rp.user_id IS NULL THEN 0 ELSE 1 END AS in_participants,
            CASE WHEN rs.user_id IS NULL THEN 0 ELSE 1 END AS on_seat,
            r.name AS room_name,
            r.creator_id,
            cu.username AS creator_username,
            cu.name AS creator_name
    ";

    $sql = $select . roomUsersBaseSql() . " WHERE {$where} ORDER BY ru.room_id DESC, joined_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = array_map('mapRoomUserRow', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $stmt->close();

    $countSql = "SELECT COUNT(*) AS total " . roomUsersBaseSql() . " WHERE {$where}";
    $countParams = array_slice($params, 0, count($params) - 2);
    $countTypes = substr($types, 0, -2);

    $countStmt = $conn->prepare($countSql);
    if ($countTypes !== '') {
        $countStmt->bind_param($countTypes, ...$countParams);
    }
    $countStmt->execute();
    $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    return ['participants' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
}

function fetchRoomsForModerationFilter($conn, bool $members_only = false): array
{
    $hostFilter = $members_only ? "
        AND NOT (
            COALESCE(rp.is_host, 0) = 1 OR r.creator_id = ru.user_id
        )
    " : '';

    $result = $conn->query("
        SELECT r.id, r.name, r.creator_id,
            (SELECT COUNT(DISTINCT ru.user_id) FROM (
                SELECT room_id, user_id FROM room_participants
                UNION
                SELECT room_id, user_id FROM room_seats WHERE is_occupied = 1 AND user_id IS NOT NULL
            ) ru
            LEFT JOIN room_participants rp ON rp.room_id = ru.room_id AND rp.user_id = ru.user_id
            WHERE ru.room_id = r.id {$hostFilter}
            ) AS user_count
        FROM rooms r
        ORDER BY r.id DESC
    ");

    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function mapAntibanAdminUserRow(array $row): array
{
    $row['user_id'] = (int) ($row['user_id'] ?? 0);
    $row['anti_ban'] = (int) ($row['anti_ban'] ?? 0) === 1 ? 1 : 0;
    $row['anti_ban_set_by'] = isset($row['anti_ban_set_by']) ? (int) $row['anti_ban_set_by'] : null;
    // Older list callers still consume these aliases; use the same policy as bans.
    $row['room_kick_ban_protected'] = $row['anti_ban'];
    $row['room_kick_ban_protected_by'] = $row['anti_ban_set_by'];
    $row['room_kick_ban_protected_at'] = $row['anti_ban_set_at'] ?? null;
    $row['can_kick_or_ban'] = $row['anti_ban'] === 1 ? 0 : 1;
    $row['kick_ban_block_message'] = $row['anti_ban'] === 1 ? antiBanMessage() : null;
    return $row;
}

function fetchAllUsersForAntibanAdmin($conn, string $search = '', int $limit = 50, int $offset = 0, string $protection_filter = 'all'): array
{
    ensureRoomModerationSchema($conn);

    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);
    $search = trim($search);
    $protection_filter = in_array($protection_filter, ['all', 'protected', 'unprotected'], true) ? $protection_filter : 'all';

    $where = '1=1';
    $params = [];
    $types = '';

    if ($protection_filter === 'protected') {
        $where .= ' AND COALESCE(u.anti_ban, 0) = 1';
    } elseif ($protection_filter === 'unprotected') {
        $where .= ' AND COALESCE(u.anti_ban, 0) = 0';
    }

    if ($search !== '') {
        if (ctype_digit($search)) {
            $where .= ' AND u.id = ?';
            $params[] = (int) $search;
            $types .= 'i';
        } else {
            $like = '%' . $search . '%';
            $where .= ' AND (u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'sss';
        }
    }

    $select = "
        SELECT
            u.id AS user_id,
            u.username,
            u.name,
            u.profile_url,
            u.email,
            COALESCE(u.anti_ban, 0) AS anti_ban,
            u.anti_ban_set_by,
            u.anti_ban_set_at
        FROM users u
        WHERE {$where}
        ORDER BY u.anti_ban DESC, u.id DESC
        LIMIT ? OFFSET ?
    ";

    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';

    $stmt = $conn->prepare($select);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = array_map('mapAntibanAdminUserRow', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $stmt->close();

    $countParams = array_slice($params, 0, count($params) - 2);
    $countTypes = substr($types, 0, -2);
    $countSql = "
        SELECT COUNT(*) AS total
        FROM users u
        WHERE {$where}
    ";

    $countStmt = $conn->prepare($countSql);
    if ($countTypes !== '') {
        $countStmt->bind_param($countTypes, ...$countParams);
    }
    $countStmt->execute();
    $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    return ['users' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
}

function roomModerationResolveInternalUserId($conn, int $user_id): int
{
    if ($user_id <= 0) {
        return 0;
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $resolved = unique_id_resolve_user_id($conn, $user_id);
        if ($resolved > 0) {
            return $resolved;
        }
    }
    return $user_id;
}

/**
 * Active kick or block restriction for a user in a room.
 *
 * @return array{code:string,action:string,message:string,expires_at:?string,duration:?string,actor_id:?int}|null
 */
function getActiveRoomRestriction($conn, int $room_id, int $user_id): ?array
{
    if ($room_id <= 0 || $user_id <= 0) {
        return null;
    }

    $internalId = roomModerationResolveInternalUserId($conn, $user_id);

    if (!function_exists('checkRoomKickout')) {
        require_once __DIR__ . '/check_room_kickout.php';
    }
    $kick = checkRoomKickout($conn, $internalId, $room_id);
    if ($kick) {
        return [
            'code' => 'kicked',
            'action' => 'kick',
            'message' => $kick['message'] ?? 'You were kicked from this room.',
            'expires_at' => $kick['expires_at'] ?? null,
            'duration' => $kick['duration'] ?? null,
            'actor_id' => null,
            'restriction_info' => $kick,
        ];
    }

    if (!function_exists('checkRoomBan')) {
        require_once __DIR__ . '/check_room_ban.php';
    }
    $ban = checkRoomBan($conn, $internalId, $room_id);
    if ($ban) {
        return [
            'code' => 'blocked',
            'action' => 'block',
            'message' => $ban['message'] ?? 'You are blocked from this room.',
            'expires_at' => $ban['banned_until'] ?? null,
            'duration' => $ban['ban_duration'] ?? null,
            'actor_id' => isset($ban['banned_by']) ? (int) $ban['banned_by'] : null,
            'restriction_info' => $ban,
        ];
    }

    return null;
}

function roomModerationRejectPayload(array $restriction): array
{
    return [
        'status' => 'error',
        'code' => $restriction['code'] ?? 'kicked',
        'action' => $restriction['action'] ?? 'kick',
        'message' => $restriction['message'] ?? 'You cannot join this room.',
        'expires_at' => $restriction['expires_at'] ?? null,
        'duration' => $restriction['duration'] ?? null,
        'restriction_info' => $restriction['restriction_info'] ?? $restriction,
    ];
}

function roomModerationRejectJoin($conn, int $room_id, int $user_id): void
{
    $restriction = getActiveRoomRestriction($conn, $room_id, $user_id);
    if (!$restriction) {
        return;
    }
    moderationSendJson(403, roomModerationRejectPayload($restriction));
}

function roomModerationVoiceDisconnect($conn, int $room_id, int $user_id): void
{
    if ($room_id <= 0 || $user_id <= 0) {
        return;
    }

    if (!function_exists('room_voice_engine_get')) {
        require_once __DIR__ . '/room_voice_engine_helper.php';
    }
    if (!function_exists('livekit_load_credentials')) {
        require_once __DIR__ . '/livekit_config_helper.php';
    }

    $engine = room_voice_engine_get($conn, $room_id);
    if ($engine !== VOICE_ENGINE_LIVEKIT) {
        return;
    }

    // Match token identity (brand-prefixed user id used at join time)
    $identity = livekit_participant_identity($user_id);

    $creds = livekit_load_credentials();
    if (function_exists('livekit_remove_participant')) {
        livekit_remove_participant($creds, livekit_room_name($room_id), $identity);
    }
}

function roomModerationNotifyRemoved(int $room_id, int $target_user_id, string $action, array $extra = []): void
{
    if ($room_id <= 0 || $target_user_id <= 0) {
        return;
    }

    $action = $action === 'block' ? 'block' : 'kick';
    $duration = isset($extra['duration']) ? (string) $extra['duration'] : null;
    $expiresAt = $extra['expires_at'] ?? $extra['banned_until'] ?? null;
    $fromSeat = $extra['from_seat'] ?? null;
    $actorId = (int) ($extra['kicked_by'] ?? $extra['banned_by'] ?? $extra['actor_id'] ?? 0);
    $message = (string) ($extra['message'] ?? (
        $action === 'block'
            ? 'You were blocked from this room.'
            : 'You were kicked from this room.'
    ));

    $payload = [
        'type' => 'user:kicked',
        'room_id' => $room_id,
        'user_id' => $target_user_id,
        'from_seat' => $fromSeat,
        'action' => $action,
        'duration' => $duration,
        'expires_at' => $expiresAt,
        'message' => $message,
    ];
    if ($actorId > 0) {
        $payload['actor_id'] = $actorId;
        $payload[$action === 'block' ? 'banned_by' : 'kicked_by'] = $actorId;
    }

    try {
        if (!function_exists('ws_push_seats')) {
            require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (function_exists('ws_push_seats')) {
            ws_push_seats('user:kicked', $payload, $room_id);
            ws_push_seats('kicked', $payload, $room_id);
        }
        if (!function_exists('room_seat_notify_seats_refresh')) {
            @require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (function_exists('room_seat_notify_seats_refresh')) {
            room_seat_notify_seats_refresh($room_id);
        }
    } catch (Throwable $e) {
        error_log('roomModerationNotifyRemoved: ' . $e->getMessage());
    }
}

function ensureRoomKickoutsSchema($conn): void
{
    static $done = false;
    if ($done || !($conn instanceof mysqli)) {
        return;
    }
    @$conn->query("
        CREATE TABLE IF NOT EXISTS room_kickouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            user_id INT NOT NULL,
            kicked_by INT NOT NULL,
            reason TEXT NULL,
            duration VARCHAR(32) NULL,
            kicked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NULL,
            KEY idx_room_user (room_id, user_id),
            KEY idx_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $col = @$conn->query("SHOW COLUMNS FROM room_kickouts LIKE 'duration'");
    if ($col && $col->num_rows === 0) {
        @$conn->query("ALTER TABLE room_kickouts ADD COLUMN duration VARCHAR(32) NULL AFTER kicked_by");
    }
    $done = true;
}

function fetchRoomBlockListForApi($conn, int $room_id): array
{
    ensureRoomModerationColumns($conn);
    ensureRoomKickoutsSchema($conn);

    $blocked = [];
    $stmt = $conn->prepare("
        SELECT ub.user_id, ub.room_id, ub.banned_by, ub.ban_duration AS duration,
               ub.banned_until AS expires_at, ub.banned_until, ub.ban_reason AS reason,
               ub.created_at, ub.is_active,
               u.username, u.name, u.profile_url, u.unique_user_id,
               'block' AS restriction_type
        FROM user_bans ub
        JOIN users u ON u.id = ub.user_id
        WHERE ub.room_id = ?
          AND ub.is_active = 1
          AND (ub.banned_until IS NULL OR ub.banned_until > NOW())
        ORDER BY ub.created_at DESC
    ");
    if ($stmt) {
        $stmt->bind_param('i', $room_id);
        if ($stmt->execute()) {
            $blocked = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        }
        $stmt->close();
    }

    // Also include room_blocked_users rows that may not have a matching user_bans row
    $seen = [];
    foreach ($blocked as $row) {
        $seen[(int) ($row['user_id'] ?? 0)] = true;
    }
    $rbStmt = $conn->prepare("
        SELECT rb.user_id, rb.room_id, rb.blocked_by AS banned_by, NULL AS duration,
               rb.expires_at, rb.expires_at AS banned_until, rb.reason,
               rb.blocked_at AS created_at, rb.is_active,
               u.username, u.name, u.profile_url, u.unique_user_id,
               'block' AS restriction_type
        FROM room_blocked_users rb
        JOIN users u ON u.id = rb.user_id
        WHERE rb.room_id = ?
          AND rb.is_active = 1
          AND (rb.expires_at IS NULL OR rb.expires_at > NOW())
        ORDER BY rb.blocked_at DESC
    ");
    if ($rbStmt) {
        $rbStmt->bind_param('i', $room_id);
        if ($rbStmt->execute()) {
            $extra = $rbStmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
            foreach ($extra as $row) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0 && empty($seen[$uid])) {
                    $blocked[] = $row;
                    $seen[$uid] = true;
                }
            }
        }
        $rbStmt->close();
    }

    $kicks = [];
    $kickStmt = $conn->prepare("
        SELECT rk.id, rk.room_id, rk.user_id, rk.kicked_by,
               COALESCE(rk.duration, rk.reason) AS duration,
               rk.expires_at, rk.kicked_at,
               u.username, u.name, u.profile_url, u.unique_user_id,
               'kick' AS restriction_type
        FROM room_kickouts rk
        JOIN users u ON u.id = rk.user_id
        WHERE rk.room_id = ?
          AND rk.expires_at > NOW()
        ORDER BY rk.kicked_at DESC
    ");
    if ($kickStmt) {
        $kickStmt->bind_param('i', $room_id);
        if ($kickStmt->execute()) {
            $kicks = $kickStmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        }
        $kickStmt->close();
    }

    return [
        'room_id' => $room_id,
        'blocked_users' => $blocked,
        'active_kickouts' => $kicks,
        // Flat list some Flutter builds expect
        'blacklist' => array_merge($blocked, $kicks),
    ];
}

function unbanUserFromRoom($conn, int $room_id, int $target_user_id, int $actor_id = 0): void
{
    if (!clearRoomRestriction($conn, $room_id, $target_user_id, $actor_id)) {
        return;
    }
    moderationJsonSuccess('User unblocked from room', [
        'room_id' => $room_id,
        'user_id' => roomModerationResolveInternalUserId($conn, $target_user_id),
    ]);
}

function clearRoomRestriction($conn, int $room_id, int $target_user_id, int $actor_id = 0): bool
{
    ensureRoomModerationColumns($conn);

    if ($room_id <= 0 || $target_user_id <= 0) {
        moderationJsonError('room_id and target_user_id are required');
        return false;
    }

    $internalId = roomModerationResolveInternalUserId($conn, $target_user_id);
    if ($actor_id > 0 && !isRoomCreatorOrAdmin($conn, $room_id, $actor_id)) {
        moderationJsonError('Only room owner or room admin can unban users', 403);
        return false;
    }

    $conn->begin_transaction();
    try {
        $ban = $conn->prepare('
            UPDATE user_bans
            SET is_active = 0, unbanned_at = NOW(), unbanned_by = ?
            WHERE room_id = ? AND user_id = ? AND is_active = 1
        ');
        $unbannedBy = $actor_id > 0 ? $actor_id : null;
        $ban->bind_param('iii', $unbannedBy, $room_id, $internalId);
        $ban->execute();
        $ban->close();

        $block = $conn->prepare('UPDATE room_blocked_users SET is_active = 0 WHERE room_id = ? AND user_id = ?');
        $block->bind_param('ii', $room_id, $internalId);
        $block->execute();
        $block->close();

        $kick = $conn->prepare('DELETE FROM room_kickouts WHERE room_id = ? AND user_id = ?');
        $kick->bind_param('ii', $room_id, $internalId);
        $kick->execute();
        $kick->close();

        $conn->commit();
        return true;
    } catch (Exception $e) {
        $conn->rollback();
        moderationJsonError('Failed to unban user: ' . $e->getMessage(), 500);
        return false;
    }
}
