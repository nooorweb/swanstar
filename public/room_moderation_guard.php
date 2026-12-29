<?php
/**
 * Shared guard for room kick/ban protection set by platform admin and SVIP8 immunity.
 */

require_once __DIR__ . '/anti_ban_helper.php';

function getRoomKickBanProtectionMessage(): string
{
    return antiBanMessage();
}

function getSvip8ProtectionMessage(): string
{
    return 'This user is SVIP8 and cannot be kicked or blocked.';
}

function getSvip8ProtectionErrorPayload(): array
{
    return [
        'status' => 'error',
        'code' => 'svip8_protected',
        'ban_protected' => 1,
        'message' => getSvip8ProtectionMessage(),
    ];
}

function respondSvip8Protected(): void
{
    http_response_code(200);
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode(getSvip8ProtectionErrorPayload());
    exit;
}

function moderationSendJson(int $httpCode, array $payload): void
{
    http_response_code($httpCode);
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode($payload);
    exit;
}

function isUserActiveSvip8($conn, $user_id): bool
{
    $user_id = (int)$user_id;
    if ($user_id <= 0 || !($conn instanceof mysqli)) {
        return false;
    }

    // VIP is not part of this rule; if user has active VIP, SVIP cannot be active
    $vipCheck = $conn->prepare("SELECT id FROM user_vips WHERE user_id = ? AND is_active = 1 AND expires_at > NOW() LIMIT 1");
    if ($vipCheck) {
        $vipCheck->bind_param("i", $user_id);
        $vipCheck->execute();
        $hasVip = $vipCheck->get_result()->fetch_assoc();
        $vipCheck->close();
        if ($hasVip) {
            return false;
        }
    }

    // Check user_svips table for active svip_level = 8
    $stmt = $conn->prepare("
        SELECT id, svip_level
        FROM user_svips
        WHERE user_id = ? AND is_active = 1 AND svip_level = 8 AND (expires_at > NOW() OR expires_at IS NULL)
        ORDER BY id DESC
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row && (int)$row['svip_level'] === 8) {
            return true;
        }
    }

    // Check users table svip_level
    $uStmt = $conn->prepare("SELECT svip_level FROM users WHERE id = ? LIMIT 1");
    if ($uStmt) {
        $uStmt->bind_param("i", $user_id);
        $uStmt->execute();
        $uRow = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();
        if ($uRow && (int)$uRow['svip_level'] === 8) {
            $sCheck = $conn->prepare("SELECT is_active, expires_at FROM user_svips WHERE user_id = ? ORDER BY id DESC LIMIT 1");
            if ($sCheck) {
                $sCheck->bind_param("i", $user_id);
                $sCheck->execute();
                $sRow = $sCheck->get_result()->fetch_assoc();
                $sCheck->close();
                if ($sRow) {
                    if ((int)$sRow['is_active'] === 1 && ($sRow['expires_at'] === null || strtotime($sRow['expires_at']) > time())) {
                        return true;
                    }
                    return false;
                }
            }
            return true;
        }
    }

    return false;
}

function ensureRoomModerationSchema($conn)
{
    return;
}

function isUserRoomKickBanProtected($conn, $user_id) {
    return isUserAntiBanProtected($conn, (int) $user_id) || isUserActiveSvip8($conn, $user_id);
}

function getRoomKickBanProtectionError($conn, $user_id) {
    if (isUserAntiBanProtected($conn, (int) $user_id)) {
        return antiBanMessage();
    }
    if (isUserActiveSvip8($conn, $user_id)) {
        return getSvip8ProtectionMessage();
    }
    return null;
}

function respondRoomKickBanProtectionError($user_id) {
    moderationSendJson(403, antiBanErrorPayload());
}

function assertUserCanBeRoomKickedOrBanned($conn, $user_id) {
    assertUserNotAntiBanProtected($conn, (int) $user_id);
    if (isUserActiveSvip8($conn, $user_id)) {
        respondSvip8Protected();
    }
}

function assertUserCanBeAccountBanned(mysqli $conn, int $userId, int $requestedAdminId = 0): int
{
    if (antiBanMainWebAdminId($conn, $requestedAdminId) > 0) {
        return antiBanRequireMainWebAdmin($conn, $requestedAdminId);
    }
    assertUserCanBeRoomKickedOrBanned($conn, $userId);
    return 0;
}

function getKickBanAllowanceForUser($conn, int $target_user_id): array
{
    $antiBan = isUserAntiBanProtected($conn, $target_user_id);
    $isSvip8 = !$antiBan && isUserActiveSvip8($conn, $target_user_id);
    $protected = $antiBan || $isSvip8;

    return [
        'target_user_id' => $target_user_id,
        'anti_ban' => $antiBan ? 1 : 0,
        'room_kick_ban_protected' => $protected ? 1 : 0,
        'can_kick_or_ban' => $protected ? 0 : 1,
        'message' => $isSvip8
            ? getSvip8ProtectionMessage()
            : ($protected ? getRoomKickBanProtectionMessage() : null),
    ];
}

function respondBanProtectionStatus($conn, int $target_user_id): void
{
    if ($target_user_id <= 0) {
        moderationSendJson(400, ['status' => 'error', 'message' => 'target_user_id is required']);
    }
    $stmt = $conn->prepare('SELECT u.anti_ban, u.anti_ban_set_by, u.anti_ban_set_at, a.username AS anti_ban_set_by_name FROM users u LEFT JOIN admins a ON a.id = u.anti_ban_set_by WHERE u.id = ? LIMIT 1');
    $stmt->bind_param('i', $target_user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        moderationSendJson(404, ['status' => 'error', 'message' => 'User not found']);
    }
    $flag = (int) $row['anti_ban'] === 1;
    $svip = !$flag && isUserActiveSvip8($conn, $target_user_id);
    $row['anti_ban'] = $flag ? 1 : 0;
    $row['anti_ban_set_by'] = $row['anti_ban_set_by'] === null ? null : (int) $row['anti_ban_set_by'];
    moderationSendJson(200, array_merge($row, ['status' => 'success',
        'ban_protected' => $flag || $svip ? 1 : 0,
        'message' => $flag ? antiBanMessage() : ($svip ? getSvip8ProtectionMessage() : null)]));
}
