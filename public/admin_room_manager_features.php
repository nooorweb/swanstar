<?php
/**
 * Extended room management features for admin panel.
 * Included by admin_room_manager.php
 */

if (!defined('ROOM_LOCK_GOLD_COST')) {
    define('ROOM_LOCK_GOLD_COST', 5000);
    define('GIFT_RECEIVER_BACKUP_RATE', 0.10);
    define('ROOM_WEEKLY_BONUS_RATE', 0.08);
}

require_once __DIR__ . '/room_moderation_guard.php';
require_once __DIR__ . '/ranking_time_helper.php';

function ensureRoomFeatureSchema($conn) {
    static $done = false;
    if ($done) {
        return;
    }
    // Schema is applied via sql/room_admin_features_schema.sql migration.
    $done = true;
}

function jsonRoomSuccess($message, $data = []) {
    echo json_encode(['status' => 'success', 'message' => $message, 'data' => $data]);
}

function jsonRoomError($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
}

function parseKickDuration($duration) {
    $map = [
        '5min' => '+5 minutes',
        '30min' => '+30 minutes',
        '1hour' => '+1 hour',
        '24hours' => '+24 hours',
        'permanent' => '+10 years',
    ];
    $key = strtolower(trim($duration));
    return $map[$key] ?? '+30 minutes';
}

function parseBanDuration($duration) {
    $map = [
        '5min' => '+5 minutes',
        '30min' => '+30 minutes',
        '1hour' => '+1 hour',
        '24hours' => '+24 hours',
        '7days' => '+7 days',
        '30days' => '+30 days',
        'permanent' => '+10 years',
    ];
    $key = strtolower(trim($duration));
    return $map[$key] ?? '+24 hours';
}

function adminKickUserFromRoom($conn, $room_id, $target_user_id, $admin_id, $duration = '30min') {
    ensureRoomFeatureSchema($conn);
    if ($room_id <= 0 || $target_user_id <= 0) {
        jsonRoomError('room_id and target_user_id are required');
        return;
    }

    assertUserNotAntiBanProtected($conn, (int) $target_user_id);
    if (isUserActiveSvip8($conn, $target_user_id)) {
        respondSvip8Protected();
    }

    $protectionError = getRoomKickBanProtectionError($conn, $target_user_id);
    if ($protectionError) {
        jsonRoomError($protectionError);
        return;
    }

    $expires_at = date('Y-m-d H:i:s', strtotime(parseKickDuration($duration)));

    $creatorStmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ?');
    $creatorStmt->bind_param('i', $room_id);
    $creatorStmt->execute();
    $creatorRow = $creatorStmt->get_result()->fetch_assoc();
    $kicked_by = (int)($creatorRow['creator_id'] ?? $admin_id);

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

        $clearSeat = $conn->prepare('UPDATE room_seats SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL WHERE room_id = ? AND user_id = ?');
        $clearSeat->bind_param('ii', $room_id, $target_user_id);
        $clearSeat->execute();

        $delKick = $conn->prepare('DELETE FROM room_kickouts WHERE room_id = ? AND user_id = ?');
        $delKick->bind_param('ii', $room_id, $target_user_id);
        $delKick->execute();

        $kick = $conn->prepare('INSERT INTO room_kickouts (room_id, user_id, kicked_by, duration, expires_at) VALUES (?, ?, ?, ?, ?)');
        $kick->bind_param('iiiss', $room_id, $target_user_id, $kicked_by, $duration, $expires_at);
        $kick->execute();

        updateParticipantCount($conn, $room_id);
        $conn->commit();
        if (!function_exists('room_seat_notify_kick')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        room_seat_notify_kick($room_id, $target_user_id, [
            'kicked_by' => $kicked_by,
            'admin_id' => $admin_id,
            'duration' => $duration,
            'expires_at' => $expires_at,
            'from_seat' => $fromSeat,
            'message' => 'You were removed from this room by admin',
        ]);
        jsonRoomSuccess('User kicked from room', ['room_id' => $room_id, 'user_id' => $target_user_id, 'expires_at' => $expires_at]);
    } catch (Exception $e) {
        $conn->rollback();
        jsonRoomError('Failed to kick user: ' . $e->getMessage(), 500);
    }
}

function adminBanUserFromRoom($conn, $room_id, $target_user_id, $admin_id, $duration = '24hours', $reason = '') {
    ensureRoomFeatureSchema($conn);
    if ($room_id <= 0 || $target_user_id <= 0) {
        jsonRoomError('room_id and target_user_id are required');
        return;
    }

    assertUserNotAntiBanProtected($conn, (int) $target_user_id);
    if (isUserActiveSvip8($conn, $target_user_id)) {
        respondSvip8Protected();
    }

    $protectionError = getRoomKickBanProtectionError($conn, $target_user_id);
    if ($protectionError) {
        jsonRoomError($protectionError);
        return;
    }

    $banned_until = date('Y-m-d H:i:s', strtotime(parseBanDuration($duration)));

    $creatorStmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ?');
    $creatorStmt->bind_param('i', $room_id);
    $creatorStmt->execute();
    $creatorRow = $creatorStmt->get_result()->fetch_assoc();
    $banned_by = (int)($creatorRow['creator_id'] ?? $admin_id);

    $conn->begin_transaction();
    try {
        antiBanLockModerationTarget($conn, (int) $target_user_id);
        $ban = $conn->prepare('INSERT INTO user_bans (user_id, room_id, banned_by, ban_duration, banned_until, ban_reason) VALUES (?, ?, ?, ?, ?, ?)');
        $ban->bind_param('iiisss', $target_user_id, $room_id, $banned_by, $duration, $banned_until, $reason);
        $ban->execute();

        $block = $conn->prepare('INSERT INTO room_blocked_users (room_id, user_id, blocked_by, reason, expires_at, is_active) VALUES (?, ?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE blocked_by = VALUES(blocked_by), reason = VALUES(reason), expires_at = VALUES(expires_at), is_active = 1, blocked_at = NOW()');
        $block->bind_param('iiiss', $room_id, $target_user_id, $banned_by, $reason, $banned_until);
        $block->execute();

        $del = $conn->prepare('DELETE FROM room_participants WHERE room_id = ? AND user_id = ?');
        $del->bind_param('ii', $room_id, $target_user_id);
        $del->execute();

        $clearSeat = $conn->prepare('UPDATE room_seats SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL WHERE room_id = ? AND user_id = ?');
        $clearSeat->bind_param('ii', $room_id, $target_user_id);
        $clearSeat->execute();

        updateParticipantCount($conn, $room_id);
        $conn->commit();
        jsonRoomSuccess('User banned from room', ['room_id' => $room_id, 'user_id' => $target_user_id, 'banned_until' => $banned_until]);
    } catch (Exception $e) {
        $conn->rollback();
        jsonRoomError('Failed to ban user: ' . $e->getMessage(), 500);
    }
}

function adminUnbanUserFromRoom($conn, $room_id, $target_user_id) {
    ensureRoomFeatureSchema($conn);
    if (clearRoomRestriction($conn, (int) $room_id, (int) $target_user_id, 0)) {
        jsonRoomSuccess('User unblocked from room', ['room_id' => $room_id, 'user_id' => $target_user_id]);
    }
}

function adminInviteUserToSeat($conn, $room_id, $target_user_id, $seat_number, $admin_id) {
    if ($room_id <= 0 || $target_user_id <= 0 || $seat_number <= 0) {
        jsonRoomError('room_id, target_user_id and seat_number are required');
        return;
    }

    $participant = $conn->prepare('SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?');
    $participant->bind_param('ii', $room_id, $target_user_id);
    $participant->execute();
    if ($participant->get_result()->num_rows === 0) {
        $add = $conn->prepare('INSERT INTO room_participants (room_id, user_id, is_host, joined_at) VALUES (?, ?, 0, NOW())');
        $add->bind_param('ii', $room_id, $target_user_id);
        $add->execute();
        updateParticipantCount($conn, $room_id);
    }

    assignUserToSeat($conn, $room_id, $target_user_id, $seat_number, $admin_id);
}

function adminGetRoomRankings($conn, $room_id, $period = 'all') {
    ensureRoomFeatureSchema($conn);
    if ($room_id <= 0) {
        jsonRoomError('room_id is required');
        return;
    }

    $dateFilter = '';
    $bindTypes = 'i';
    $bindValues = [$room_id];
    if ($period === 'weekly') {
        $dateFilter = ' AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
    } elseif ($period === 'today') {
        $todayRange = ranking_today_range_utc();
        $dateFilter = ' AND gt.created_at >= ? AND gt.created_at < ?';
        $bindTypes .= 'ss';
        $bindValues[] = $todayRange['start'];
        $bindValues[] = $todayRange['end'];
    }

    $sql = "
        SELECT u.id AS user_id, u.username, u.name,
            COALESCE(SUM(CASE WHEN gt.sender_id = u.id THEN gt.gift_price ELSE 0 END), 0) AS sending_total,
            COALESCE(SUM(CASE WHEN gt.receiver_id = u.id THEN gt.gift_price ELSE 0 END), 0) AS receiving_total,
            COALESCE(rs.receiving_value, 0) AS seat_receiving_value
        FROM gift_transactions gt
        JOIN users u ON u.id IN (gt.sender_id, gt.receiver_id)
        LEFT JOIN room_seats rs ON rs.room_id = gt.room_id AND rs.user_id = u.id
        WHERE gt.room_id = ? {$dateFilter}
        GROUP BY u.id, u.username, u.name, rs.receiving_value
        HAVING sending_total > 0 OR receiving_total > 0
        ORDER BY sending_total DESC, receiving_total DESC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($bindTypes, ...$bindValues);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $sending = $rows;
    usort($sending, fn($a, $b) => (float)$b['sending_total'] <=> (float)$a['sending_total']);
    $receiving = $rows;
    usort($receiving, fn($a, $b) => (float)$b['receiving_total'] <=> (float)$a['receiving_total']);

    $rank = 1;
    foreach ($sending as &$row) {
        $row['rank'] = $rank++;
    }
    unset($row);
    $rank = 1;
    foreach ($receiving as &$row) {
        $row['receiving_rank'] = $rank++;
    }
    unset($row);

    jsonRoomSuccess('Room rankings loaded', [
        'sending_ranking' => $sending,
        'receiving_ranking' => $receiving,
        'period' => $period,
    ]);
}

function adminGetRoomBlockList($conn, $room_id) {
    ensureRoomFeatureSchema($conn);
    if (function_exists('fetchRoomBlockListForApi')) {
        $list = fetchRoomBlockListForApi($conn, (int) $room_id);
        jsonRoomSuccess('Block list loaded', $list);
        return;
    }
    $stmt = $conn->prepare("
        SELECT rb.*, u.username, u.name, u.email,
               ub.banned_until, ub.ban_duration, ub.ban_reason
        FROM room_blocked_users rb
        JOIN users u ON u.id = rb.user_id
        LEFT JOIN user_bans ub ON ub.room_id = rb.room_id AND ub.user_id = rb.user_id
        WHERE rb.room_id = ? AND rb.is_active = 1
        ORDER BY rb.blocked_at DESC
    ");
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $kickStmt = $conn->prepare("
        SELECT rk.*, u.username, u.name
        FROM room_kickouts rk
        JOIN users u ON u.id = rk.user_id
        WHERE rk.room_id = ? AND rk.expires_at > NOW()
        ORDER BY rk.kicked_at DESC
    ");
    $kickStmt->bind_param('i', $room_id);
    $kickStmt->execute();
    $kicks = $kickStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonRoomSuccess('Block list loaded', ['blocked_users' => $rows, 'active_kickouts' => $kicks]);
}

function adminGetRoomAdmins($conn, $room_id) {
    ensureRoomFeatureSchema($conn);
    $stmt = $conn->prepare("
        SELECT rp.user_id, rp.is_host, rp.is_admin, rp.joined_at,
               u.username, u.name, u.email
        FROM room_participants rp
        JOIN users u ON u.id = rp.user_id
        WHERE rp.room_id = ? AND (rp.is_admin = 1 OR rp.is_host = 1)
        ORDER BY rp.is_host DESC, rp.joined_at ASC
    ");
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $admins = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $membersStmt = $conn->prepare("
        SELECT rp.user_id, rp.is_host, rp.is_admin, rp.joined_at,
               u.username, u.name, u.email, rs.seat_number,
               COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected
        FROM room_participants rp
        JOIN users u ON u.id = rp.user_id
        LEFT JOIN room_seats rs ON rs.room_id = rp.room_id AND rs.user_id = rp.user_id AND rs.is_occupied = 1
        WHERE rp.room_id = ?
        ORDER BY rp.is_host DESC, rp.is_admin DESC, rp.joined_at ASC
    ");
    $membersStmt->bind_param('i', $room_id);
    $membersStmt->execute();
    $members = $membersStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonRoomSuccess('Room admins and members loaded', ['admins' => $admins, 'members' => $members]);
}

function adminAddRoomAdmin($conn, $room_id, $target_user_id, $admin_id) {
    ensureRoomFeatureSchema($conn);
    if (function_exists('persistRoomAdmin')) {
        persistRoomAdmin($conn, (int) $room_id, (int) $target_user_id);
    }
    $check = $conn->prepare('SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?');
    $check->bind_param('ii', $room_id, $target_user_id);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        $add = $conn->prepare('INSERT INTO room_participants (room_id, user_id, is_host, is_admin, joined_at) VALUES (?, ?, 0, 1, NOW())');
        $add->bind_param('ii', $room_id, $target_user_id);
        $add->execute();
        updateParticipantCount($conn, $room_id);
    } else {
        $upd = $conn->prepare('UPDATE room_participants SET is_admin = 1 WHERE room_id = ? AND user_id = ?');
        $upd->bind_param('ii', $room_id, $target_user_id);
        $upd->execute();
    }
    jsonRoomSuccess('ok');
    if (function_exists('roomModerationPushAdminEvent')) {
        require_once __DIR__ . '/room_moderation_helpers.php';
        roomModerationPushAdminEvent((int) $room_id, 'room:admin_added', (int) $target_user_id, [
            'message' => 'You are now a room admin',
        ]);
    }
}

function adminRemoveRoomAdmin($conn, $room_id, $target_user_id) {
    ensureRoomFeatureSchema($conn);
    $hostCheck = $conn->prepare('SELECT is_host FROM room_participants WHERE room_id = ? AND user_id = ?');
    $hostCheck->bind_param('ii', $room_id, $target_user_id);
    $hostCheck->execute();
    $row = $hostCheck->get_result()->fetch_assoc();
    if ($row && (int)$row['is_host'] === 1) {
        jsonRoomError('Cannot remove room owner as admin');
        return;
    }
    if (function_exists('revokePersistedRoomAdmin')) {
        revokePersistedRoomAdmin($conn, (int) $room_id, (int) $target_user_id);
    }
    $upd = $conn->prepare('UPDATE room_participants SET is_admin = 0 WHERE room_id = ? AND user_id = ?');
    $upd->bind_param('ii', $room_id, $target_user_id);
    $upd->execute();
    jsonRoomSuccess('ok');
    if (function_exists('roomModerationPushAdminEvent')) {
        require_once __DIR__ . '/room_moderation_helpers.php';
        roomModerationPushAdminEvent((int) $room_id, 'room:admin_removed', (int) $target_user_id, [
            'message' => 'You are no longer a room admin',
        ]);
    }
}

function adminGetRoomEmojis($conn) {
    ensureRoomFeatureSchema($conn);
    $tabs = $conn->query('SELECT * FROM room_emoji_tabs ORDER BY sort_order ASC, id ASC')->fetch_all(MYSQLI_ASSOC);
    $emojis = $conn->query('SELECT e.*, t.tab_key, t.tab_label FROM room_emojis e JOIN room_emoji_tabs t ON t.id = e.tab_id ORDER BY t.sort_order, e.sort_order, e.id')->fetch_all(MYSQLI_ASSOC);
    jsonRoomSuccess('Room emojis loaded', ['tabs' => $tabs, 'emojis' => $emojis]);
}

function adminSaveEmojiTab($conn, $data) {
    ensureRoomFeatureSchema($conn);
    $id = isset($data['tab_id']) ? (int)$data['tab_id'] : 0;
    $tab_key = trim($data['tab_key'] ?? '');
    $tab_label = trim($data['tab_label'] ?? '');
    $sort_order = (int)($data['sort_order'] ?? 0);
    $is_active = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    if ($tab_key === '' || $tab_label === '') {
        jsonRoomError('tab_key and tab_label are required');
        return;
    }

    if ($id > 0) {
        $stmt = $conn->prepare('UPDATE room_emoji_tabs SET tab_key = ?, tab_label = ?, sort_order = ?, is_active = ? WHERE id = ?');
        $stmt->bind_param('ssiii', $tab_key, $tab_label, $sort_order, $is_active, $id);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare('INSERT INTO room_emoji_tabs (tab_key, tab_label, sort_order, is_active) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssii', $tab_key, $tab_label, $sort_order, $is_active);
        $stmt->execute();
        $id = $conn->insert_id;
    }
    jsonRoomSuccess('Emoji tab saved', ['tab_id' => $id]);
}

function adminSaveRoomEmoji($conn, $data) {
    ensureRoomFeatureSchema($conn);
    $id = isset($data['emoji_id']) ? (int)$data['emoji_id'] : 0;
    $tab_id = (int)($data['tab_id'] ?? 0);
    $emoji_key = trim($data['emoji_key'] ?? '');
    $emoji_char = trim($data['emoji_char'] ?? '');
    $gold_cost = (float)($data['gold_cost'] ?? 0);
    $sort_order = (int)($data['sort_order'] ?? 0);
    $is_active = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    if ($tab_id <= 0 || $emoji_key === '') {
        jsonRoomError('tab_id and emoji_key are required');
        return;
    }

    if ($id > 0) {
        $stmt = $conn->prepare('UPDATE room_emojis SET tab_id = ?, emoji_key = ?, emoji_char = ?, gold_cost = ?, sort_order = ?, is_active = ? WHERE id = ?');
        $stmt->bind_param('issdiii', $tab_id, $emoji_key, $emoji_char, $gold_cost, $sort_order, $is_active, $id);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare('INSERT INTO room_emojis (tab_id, emoji_key, emoji_char, gold_cost, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('issdii', $tab_id, $emoji_key, $emoji_char, $gold_cost, $sort_order, $is_active);
        $stmt->execute();
        $id = $conn->insert_id;
    }
    jsonRoomSuccess('Room emoji saved', ['emoji_id' => $id]);
}

function adminDeleteRoomEmoji($conn, $emoji_id) {
    ensureRoomFeatureSchema($conn);
    $stmt = $conn->prepare('DELETE FROM room_emojis WHERE id = ?');
    $stmt->bind_param('i', $emoji_id);
    $stmt->execute();
    jsonRoomSuccess('Room emoji deleted');
}

function adminGetRoomMusic($conn, $room_id) {
    ensureRoomFeatureSchema($conn);
    $stmt = $conn->prepare('SELECT rs.*, u.username, u.name FROM room_songs rs JOIN users u ON u.id = rs.uploaded_by WHERE rs.room_id = ? ORDER BY rs.created_at DESC');
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $songs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    jsonRoomSuccess('Room music loaded', ['songs' => $songs]);
}

function adminUploadRoomMusic($conn, $room_id, $admin_id) {
    ensureRoomFeatureSchema($conn);
    if ($room_id <= 0) {
        jsonRoomError('room_id is required');
        return;
    }
    if (!isset($_FILES['song']) || $_FILES['song']['error'] !== UPLOAD_ERR_OK) {
        jsonRoomError('Valid song file is required');
        return;
    }

    $targetDir = __DIR__ . '/uploads/room_songs/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $ext = strtolower(pathinfo($_FILES['song']['name'], PATHINFO_EXTENSION));
    $allowed = ['mp3', 'mp4', 'm4a', 'wav'];
    if (!in_array($ext, $allowed, true)) {
        jsonRoomError('Allowed formats: mp3, mp4, m4a, wav');
        return;
    }

    $filename = 'room_' . $room_id . '_' . time() . '.' . $ext;
    $targetFile = $targetDir . $filename;
    if (!move_uploaded_file($_FILES['song']['tmp_name'], $targetFile)) {
        jsonRoomError('Failed to save uploaded file', 500);
        return;
    }

    $publicUrl = 'uploads/room_songs/' . $filename;
    $title = trim($_POST['title'] ?? $_FILES['song']['name']);
    $stmt = $conn->prepare('INSERT INTO room_songs (room_id, uploaded_by, title, file_url) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iiss', $room_id, $admin_id, $title, $publicUrl);
    $stmt->execute();

    jsonRoomSuccess('Song uploaded', ['song_id' => $conn->insert_id, 'file_url' => $publicUrl]);
}

function adminDeleteRoomMusic($conn, $song_id) {
    ensureRoomFeatureSchema($conn);
    $stmt = $conn->prepare('UPDATE room_songs SET is_active = 0 WHERE id = ?');
    $stmt->bind_param('i', $song_id);
    $stmt->execute();
    jsonRoomSuccess('Song removed');
}

function adminGetRoomRewards($conn, $room_id) {
    ensureRoomFeatureSchema($conn);

    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime('sunday this week'));

    $giftStmt = $conn->prepare('SELECT COALESCE(SUM(gift_price), 0) AS total FROM gift_transactions WHERE room_id = ? AND created_at >= ?');
    $giftStmt->bind_param('is', $room_id, $weekStart);
    $giftStmt->execute();
    $weeklyGifts = (float)($giftStmt->get_result()->fetch_assoc()['total'] ?? 0);

    $roomStmt = $conn->prepare('SELECT creator_id, is_gold_locked, lock_expires_at FROM rooms WHERE id = ?');
    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();
    $room = $roomStmt->get_result()->fetch_assoc();

    $ledgerStmt = $conn->prepare('SELECT COALESCE(SUM(receiver_backup), 0) AS backup_total, COALESCE(SUM(owner_weekly_pool), 0) AS owner_pool FROM room_reward_ledger WHERE room_id = ?');
    $ledgerStmt->bind_param('i', $room_id);
    $ledgerStmt->execute();
    $ledger = $ledgerStmt->get_result()->fetch_assoc();

    $weeklyReward = round($weeklyGifts * ROOM_WEEKLY_BONUS_RATE, 2);
    $estimatedBackup = round($weeklyGifts * GIFT_RECEIVER_BACKUP_RATE, 2);

    jsonRoomSuccess('Room rewards loaded', [
        'config' => [
            'room_lock_gold_cost' => ROOM_LOCK_GOLD_COST,
            'receiver_backup_rate' => GIFT_RECEIVER_BACKUP_RATE,
            'weekly_owner_bonus_rate' => ROOM_WEEKLY_BONUS_RATE,
        ],
        'room' => $room,
        'weekly_gifts_total' => $weeklyGifts,
        'weekly_owner_bonus' => $weeklyReward,
        'estimated_receiver_backup' => $estimatedBackup,
        'recorded_backup_total' => (float)($ledger['backup_total'] ?? 0),
        'recorded_owner_pool' => (float)($ledger['owner_pool'] ?? 0),
        'week_start' => $weekStart,
        'week_end' => $weekEnd,
    ]);
}

function adminLockRoom($conn, $room_id, $password, $admin_id) {
    ensureRoomFeatureSchema($conn);
    if ($password === '') {
        jsonRoomError('Lock password is required');
        return;
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
    $stmt = $conn->prepare('UPDATE rooms SET is_gold_locked = 1, is_private = 1, password = ?, lock_pin_code = ?, lock_password_hash = ?, lock_expires_at = ?, updated_at = NOW() WHERE id = ?');
    $stmt->bind_param('ssssi', $hash, $password, $hash, $expires, $room_id);
    $stmt->execute();
    jsonRoomSuccess('Room locked (admin override)', [
        'gold_cost' => ROOM_LOCK_GOLD_COST,
        'lock_expires_at' => $expires,
    ]);
}

function adminUnlockRoom($conn, $room_id) {
    ensureRoomFeatureSchema($conn);
    $stmt = $conn->prepare('UPDATE rooms SET is_gold_locked = 0, is_private = 0, password = NULL, lock_pin_code = NULL, lock_password_hash = NULL, lock_expires_at = NULL, updated_at = NOW() WHERE id = ?');
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    jsonRoomSuccess('Room unlocked');
}

function adminGetAgenciesForRoomPanel($conn) {
    ensureRoomFeatureSchema($conn);
    $rows = $conn->query("
        SELECT a.id, a.agency_name, a.agency_code, a.user_id AS owner_id,
               u.username AS owner_username, u.name AS owner_name,
               (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) AS member_count
        FROM agencies a
        JOIN users u ON u.id = a.user_id
        ORDER BY a.agency_name ASC
    ")->fetch_all(MYSQLI_ASSOC);
    jsonRoomSuccess('Agencies loaded', ['agencies' => $rows]);
}

function adminGetAgencyAdmins($conn, $agency_id) {
    ensureRoomFeatureSchema($conn);
    $ownerStmt = $conn->prepare("
        SELECT a.user_id AS owner_id, u.username, u.name, u.email
        FROM agencies a JOIN users u ON u.id = a.user_id WHERE a.id = ?
    ");
    $ownerStmt->bind_param('i', $agency_id);
    $ownerStmt->execute();
    $owner = $ownerStmt->get_result()->fetch_assoc();

    $membersStmt = $conn->prepare("
        SELECT am.user_id, am.role, am.joined_at, u.username, u.name, u.email,
               COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected
        FROM agency_members am
        JOIN users u ON u.id = am.user_id
        WHERE am.agency_id = ?
        ORDER BY FIELD(am.role, 'admin', 'member'), am.joined_at ASC
    ");
    $membersStmt->bind_param('i', $agency_id);
    $membersStmt->execute();
    $members = $membersStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonRoomSuccess('Agency admins loaded', ['owner' => $owner, 'members' => $members]);
}

function adminSetAgencyAdmin($conn, $agency_id, $target_user_id, $make_admin = true) {
    ensureRoomFeatureSchema($conn);
    $role = $make_admin ? 'admin' : 'member';
    $check = $conn->prepare('SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ?');
    $check->bind_param('ii', $agency_id, $target_user_id);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        $ins = $conn->prepare("INSERT INTO agency_members (agency_id, user_id, role, joined_at) VALUES (?, ?, ?, NOW())");
        $ins->bind_param('iis', $agency_id, $target_user_id, $role);
        $ins->execute();
        if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
            require_once __DIR__ . '/user_tag_helper.php';
        }
        if (function_exists('user_tag_assign')) {
            user_tag_assign($conn, (int) $target_user_id, 'Host');
        }
    } else {
        $upd = $conn->prepare("UPDATE agency_members SET role = ? WHERE agency_id = ? AND user_id = ?");
        $upd->bind_param('sii', $role, $agency_id, $target_user_id);
        $upd->execute();
    }
    jsonRoomSuccess($make_admin ? 'Agency admin added' : 'Agency admin removed');
}

function adminSetRoomKickBanProtection($conn, $target_user_id, $admin_id, $protected = 1) {
    moderationSendJson(200, antiBanSetProtection($conn, (int) $target_user_id, (int) $protected, (int) $admin_id));
}

function adminGetRoomKickBanProtection($conn, $target_user_id) {
    ensureRoomModerationSchema($conn);
    $stmt = $conn->prepare('SELECT id, username, name, room_kick_ban_protected, room_kick_ban_protected_by, room_kick_ban_protected_at FROM users WHERE id = ?');
    $stmt->bind_param('i', $target_user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        jsonRoomError('User not found');
        return;
    }
    jsonRoomSuccess('Protection status loaded', ['user' => $row]);
}

function handleRoomFeatureAction($conn, $action, $post) {
    ensureRoomFeatureSchema($conn);

    $room_id = isset($post['room_id']) ? (int)$post['room_id'] : 0;
    $target_user_id = isset($post['target_user_id']) ? (int)$post['target_user_id'] : 0;
    $admin_id = isset($post['admin_id']) ? (int)$post['admin_id'] : 0;
    $agency_id = isset($post['agency_id']) ? (int)$post['agency_id'] : 0;

    switch ($action) {
        case 'kick_user':
            if (isUserActiveSvip8($conn, $target_user_id)) {
                respondSvip8Protected();
            }
            adminKickUserFromRoom($conn, $room_id, $target_user_id, $admin_id, $post['duration'] ?? '30min');
            break;
        case 'ban_user':
            if (isUserActiveSvip8($conn, $target_user_id)) {
                respondSvip8Protected();
            }
            adminBanUserFromRoom($conn, $room_id, $target_user_id, $admin_id, $post['duration'] ?? '24hours', $post['reason'] ?? '');
            break;
        case 'unban_user':
            adminUnbanUserFromRoom($conn, $room_id, $target_user_id);
            break;
        case 'invite_to_seat':
            adminInviteUserToSeat($conn, $room_id, $target_user_id, (int)($post['seat_number'] ?? 0), $admin_id);
            break;
        case 'get_room_rankings':
            adminGetRoomRankings($conn, $room_id, $post['period'] ?? 'all');
            break;
        case 'get_room_block_list':
            adminGetRoomBlockList($conn, $room_id);
            break;
        case 'get_room_admins':
            adminGetRoomAdmins($conn, $room_id);
            break;
        case 'add_room_admin':
            adminAddRoomAdmin($conn, $room_id, $target_user_id, $admin_id);
            break;
        case 'remove_room_admin':
            adminRemoveRoomAdmin($conn, $room_id, $target_user_id);
            break;
        case 'get_room_emojis':
            adminGetRoomEmojis($conn);
            break;
        case 'save_emoji_tab':
            adminSaveEmojiTab($conn, $post);
            break;
        case 'save_room_emoji':
            adminSaveRoomEmoji($conn, $post);
            break;
        case 'delete_room_emoji':
            adminDeleteRoomEmoji($conn, (int)($post['emoji_id'] ?? 0));
            break;
        case 'get_room_music':
            adminGetRoomMusic($conn, $room_id);
            break;
        case 'upload_room_music':
            adminUploadRoomMusic($conn, $room_id, $admin_id);
            break;
        case 'delete_room_music':
            adminDeleteRoomMusic($conn, (int)($post['song_id'] ?? 0));
            break;
        case 'get_room_rewards':
            adminGetRoomRewards($conn, $room_id);
            break;
        case 'lock_room':
            adminLockRoom($conn, $room_id, $post['password'] ?? '', $admin_id);
            break;
        case 'unlock_room':
            adminUnlockRoom($conn, $room_id);
            break;
        case 'get_agencies_panel':
            adminGetAgenciesForRoomPanel($conn);
            break;
        case 'get_agency_admins':
            adminGetAgencyAdmins($conn, $agency_id);
            break;
        case 'set_agency_admin':
            adminSetAgencyAdmin($conn, $agency_id, $target_user_id, (int)($post['make_admin'] ?? 1) === 1);
            break;
        case 'set_room_kick_ban_protection':
            adminSetRoomKickBanProtection($conn, $target_user_id, $admin_id, (int)($post['protected'] ?? 1));
            break;
        case 'get_room_kick_ban_protection':
            adminGetRoomKickBanProtection($conn, $target_user_id);
            break;
        default:
            return false;
    }
    return true;
}
