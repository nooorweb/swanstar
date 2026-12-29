<?php
/**
 * Ban Appeal API
 *
 * User:
 *   POST ban_appeal_api.php?action=submit
 *   multipart/form-data: user_id, appeal_text, image(optional)
 *
 * Admin:
 *   GET/POST ban_appeal_api.php?action=list&status=under_reviewed
 *   POST ban_appeal_api.php?action=update_status
 *   fields/json: appeal_id, status(approved|rejected), admin_id(optional), admin_note(optional)
 */

include_once __DIR__ . '/config.php';

function appealJson($status, $message, $data = null, $httpCode = 200) {
    http_response_code($httpCode);
    header('Content-Type: application/json');
    $response = [
        'status' => $status,
        'message' => $message,
    ];
    if ($data !== null) {
        $response['data'] = $data;
    }
    echo json_encode($response);
    exit;
}

function appealInput() {
    static $json = null;
    if ($json === null) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw, true);
        $json = is_array($decoded) ? $decoded : [];
    }
    return array_merge($json, $_GET, $_POST);
}

function appealParam($key, $default = null) {
    $input = appealInput();
    return array_key_exists($key, $input) ? $input[$key] : $default;
}

function ensureBanAppealsSchema($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS ban_appeals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        ban_type VARCHAR(32) NOT NULL DEFAULT 'account_ban',
        room_id INT NULL,
        ban_id INT NULL,
        appeal_text TEXT NOT NULL,
        image_path VARCHAR(500) DEFAULT NULL,
        status ENUM('under_reviewed','approved','rejected') NOT NULL DEFAULT 'under_reviewed',
        admin_note TEXT DEFAULT NULL,
        reviewed_by INT DEFAULT NULL,
        reviewed_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user_status (user_id, status),
        INDEX idx_status_created (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        appealJson('error', 'Failed to prepare appeal table: ' . $conn->error, null, 500);
    }
}

function absoluteAppealUrl($path) {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('/^https?:\/\//i', $path)) return $path;
    $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
    return 'https://' . $host . '/' . ltrim($path, '/');
}

function resolveAppealUser($conn, $uid) {
    $uid = trim((string)$uid);
    if ($uid === '') return null;

    $stmt = $conn->prepare("SELECT id, unique_user_id, username, name, email, profile_url, is_banned, ban_reason, ban_expires_at
        FROM users
        WHERE id = ? OR unique_user_id = ? OR CAST(id AS CHAR) = ?
        LIMIT 1");
    $stmt->bind_param('sss', $uid, $uid, $uid);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result ? $result->fetch_assoc() : null;
}

function getActiveBanInfo($conn, $user) {
    $now = date('Y-m-d H:i:s');
    $isAccountBanned = isset($user['is_banned']) && (int)$user['is_banned'] === 1;
    $accountExpiry = $user['ban_expires_at'] ?? null;
    if ($isAccountBanned && (empty($accountExpiry) || $accountExpiry > $now)) {
        return [
            'ban_type' => 'account_ban',
            'room_id' => null,
            'ban_id' => null,
            'reason' => $user['ban_reason'] ?? 'Account banned',
            'expires_at' => $accountExpiry,
        ];
    }

    $userId = (int)$user['id'];
    $stmt = $conn->prepare("SELECT id, room_id, ban_reason, banned_until
        FROM user_bans
        WHERE user_id = ? AND (banned_until IS NULL OR banned_until > NOW())
        ORDER BY id DESC
        LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $ban = $result->fetch_assoc()) {
        return [
            'ban_type' => 'room_ban',
            'room_id' => isset($ban['room_id']) ? (int)$ban['room_id'] : null,
            'ban_id' => isset($ban['id']) ? (int)$ban['id'] : null,
            'reason' => $ban['ban_reason'] ?? 'Room banned',
            'expires_at' => $ban['banned_until'] ?? null,
        ];
    }

    return null;
}

function handleSubmitAppeal($conn) {
    $uid = appealParam('user_id', appealParam('uid', ''));
    $appealText = trim((string)appealParam('appeal_text', appealParam('text', '')));

    if (trim((string)$uid) === '') {
        appealJson('error', 'user_id is required', null, 422);
    }
    if ($appealText === '') {
        appealJson('error', 'appeal_text is required', null, 422);
    }
    if (mb_strlen($appealText) > 3000) {
        appealJson('error', 'appeal_text is too long. Maximum 3000 characters.', null, 422);
    }

    $user = resolveAppealUser($conn, $uid);
    if (!$user) {
        appealJson('error', 'User not found', null, 404);
    }

    $banInfo = getActiveBanInfo($conn, $user);
    if (!$banInfo) {
        appealJson('error', 'User is not currently banned', null, 403);
    }

    $userId = (int)$user['id'];
    $stmt = $conn->prepare("SELECT id, status, created_at FROM ban_appeals WHERE user_id = ? AND status = 'under_reviewed' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $existing = $stmt->get_result();
    if ($existing && $row = $existing->fetch_assoc()) {
        appealJson('success', 'Appeal already under review', [
            'appeal_id' => (int)$row['id'],
            'status' => $row['status'],
            'created_at' => $row['created_at'],
        ]);
    }

    $imagePath = null;
    if (isset($_FILES['image']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
        $maxBytes = 5 * 1024 * 1024;
        if ((int)$_FILES['image']['size'] > $maxBytes) {
            appealJson('error', 'Image must be 5MB or smaller', null, 422);
        }

        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowed, true)) {
            appealJson('error', 'Image must be JPG, PNG, or WEBP', null, 422);
        }

        $uploadDir = __DIR__ . '/uploads/ban_appeals';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
            appealJson('error', 'Failed to create appeal upload directory', null, 500);
        }

        $fileName = 'appeal_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = $uploadDir . '/' . $fileName;
        if (!move_uploaded_file($_FILES['image']['tmp_name'], $targetPath)) {
            appealJson('error', 'Failed to upload image', null, 500);
        }
        $imagePath = 'uploads/ban_appeals/' . $fileName;
    }

    $banType = $banInfo['ban_type'];
    $roomId = $banInfo['room_id'];
    $banId = $banInfo['ban_id'];
    $stmt = $conn->prepare("INSERT INTO ban_appeals (user_id, ban_type, room_id, ban_id, appeal_text, image_path, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, 'under_reviewed', NOW(), NOW())");
    $stmt->bind_param('isiiss', $userId, $banType, $roomId, $banId, $appealText, $imagePath);
    if (!$stmt->execute()) {
        appealJson('error', 'Failed to submit appeal: ' . $stmt->error, null, 500);
    }

    appealJson('success', 'Appeal submitted and marked under_reviewed', [
        'appeal_id' => (int)$stmt->insert_id,
        'status' => 'under_reviewed',
        'image_url' => $imagePath ? absoluteAppealUrl($imagePath) : null,
        'ban' => $banInfo,
    ]);
}

function handleListAppeals($conn) {
    $status = trim((string)appealParam('status', ''));
    $allowedStatuses = ['under_reviewed', 'approved', 'rejected'];
    $limit = max(1, min(200, (int)appealParam('limit', 100)));

    $where = '';
    $types = '';
    $params = [];
    if ($status !== '' && in_array($status, $allowedStatuses, true)) {
        $where = 'WHERE ba.status = ?';
        $types = 's';
        $params[] = $status;
    }

    $sql = "SELECT ba.*, u.unique_user_id, u.username, u.name, u.email, u.profile_url
        FROM ban_appeals ba
        LEFT JOIN users u ON u.id = ba.user_id
        $where
        ORDER BY ba.created_at DESC
        LIMIT ?";
    $types .= 'i';
    $params[] = $limit;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['user_id'] = (int)$row['user_id'];
        $row['image_url'] = !empty($row['image_path']) ? absoluteAppealUrl($row['image_path']) : null;
        $row['profile_url'] = !empty($row['profile_url']) ? absoluteAppealUrl($row['profile_url']) : '';
        $items[] = $row;
    }

    appealJson('success', 'Appeals loaded', [
        'total' => count($items),
        'appeals' => $items,
    ]);
}

function handleAppealStatus($conn) {
    $uid = appealParam('user_id', appealParam('uid', ''));
    if (trim((string)$uid) === '') {
        appealJson('error', 'user_id is required', null, 422);
    }

    $user = resolveAppealUser($conn, $uid);
    if (!$user) {
        appealJson('error', 'User not found', null, 404);
    }

    $userId = (int)$user['id'];
    $banInfo = getActiveBanInfo($conn, $user);

    $stmt = $conn->prepare("SELECT id, status, appeal_text, image_path, admin_note, reviewed_at, created_at, updated_at
        FROM ban_appeals
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $latestAppeal = null;
    if ($result && $row = $result->fetch_assoc()) {
        $latestAppeal = [
            'appeal_id' => (int)$row['id'],
            'status' => $row['status'],
            'appeal_text' => $row['appeal_text'],
            'image_url' => !empty($row['image_path']) ? absoluteAppealUrl($row['image_path']) : null,
            'admin_note' => $row['admin_note'],
            'reviewed_at' => $row['reviewed_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    $canSubmitAppeal = $banInfo !== null && (
        $latestAppeal === null || $latestAppeal['status'] !== 'under_reviewed'
    );

    appealJson('success', 'User appeal status loaded', [
        'user' => [
            'id' => $userId,
            'unique_user_id' => $user['unique_user_id'] ?? null,
            'username' => $user['username'] ?? $user['name'] ?? '',
            'email' => $user['email'] ?? '',
            'profile_url' => !empty($user['profile_url']) ? absoluteAppealUrl($user['profile_url']) : '',
        ],
        'is_banned' => $banInfo !== null,
        'ban' => $banInfo,
        'has_appeal' => $latestAppeal !== null,
        'appeal' => $latestAppeal,
        'can_submit_appeal' => $canSubmitAppeal,
    ]);
}

function handleUpdateAppealStatus($conn) {
    $appealId = (int)appealParam('appeal_id', appealParam('id', 0));
    $status = trim((string)appealParam('status', ''));
    $adminId = (int)appealParam('admin_id', ($_SESSION['user_id'] ?? 0));
    $adminNote = trim((string)appealParam('admin_note', appealParam('note', '')));

    if ($appealId <= 0) {
        appealJson('error', 'appeal_id is required', null, 422);
    }
    if (!in_array($status, ['approved', 'rejected'], true)) {
        appealJson('error', 'status must be approved or rejected', null, 422);
    }

    $stmt = $conn->prepare("SELECT * FROM ban_appeals WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $appealId);
    $stmt->execute();
    $result = $stmt->get_result();
    if (!$result || !($appeal = $result->fetch_assoc())) {
        appealJson('error', 'Appeal not found', null, 404);
    }

    $conn->begin_transaction();
    try {
        $update = $conn->prepare("UPDATE ban_appeals
            SET status = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
            WHERE id = ?");
        $update->bind_param('ssii', $status, $adminNote, $adminId, $appealId);
        $update->execute();

        if ($status === 'approved') {
            $userId = (int)$appeal['user_id'];
            $clearAccount = $conn->prepare("UPDATE users
                SET is_banned = 0, ban_reason = NULL, banned_by = NULL, banned_at = NULL, ban_expires_at = NULL, last_unban_at = NOW(), unbanned_by = ?
                WHERE id = ?");
            $clearAccount->bind_param('ii', $adminId, $userId);
            @$clearAccount->execute();

            $clearRooms = $conn->prepare("UPDATE user_bans SET banned_until = NOW() WHERE user_id = ? AND (banned_until IS NULL OR banned_until > NOW())");
            $clearRooms->bind_param('i', $userId);
            @$clearRooms->execute();
        }

        $conn->commit();
        appealJson('success', 'Appeal status updated', [
            'appeal_id' => $appealId,
            'status' => $status,
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        appealJson('error', 'Failed to update appeal: ' . $e->getMessage(), null, 500);
    }
}

ensureBanAppealsSchema($conn);

$action = trim((string)appealParam('action', 'submit'));

switch ($action) {
    case 'submit':
        handleSubmitAppeal($conn);
        break;
    case 'list':
        handleListAppeals($conn);
        break;
    case 'status':
    case 'get_status':
        handleAppealStatus($conn);
        break;
    case 'update_status':
        handleUpdateAppealStatus($conn);
        break;
    default:
        appealJson('error', 'Invalid action. Use submit, status, list, or update_status.', null, 400);
}
