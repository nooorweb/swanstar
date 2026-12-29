<?php
/**
 * Review Reward API — screenshot + review + WhatsApp → admin approve → 5,000 gold coins
 *
 * Public:
 *   GET  ?action=info
 *   GET  ?action=status&user_id=
 *   POST action=submit (multipart: user_id, whatsapp_number, review_text, screenshot)
 *
 * Admin (session role=admin):
 *   GET  ?action=list&status=pending|approved|rejected|all
 *   POST action=approve|reject  { id, admin_note? }
 */
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

if (!isset($_SESSION['user_id']) && isset($conn) && $conn instanceof mysqli) {
    $ash = __DIR__ . '/admin/src/admin_session_helper.php';
    if (is_file($ash)) {
        require_once $ash;
        if (function_exists('admin_try_remember_login')) {
            admin_try_remember_login($conn);
        }
    }
}

const REVIEW_REWARD_COINS = 5000.0;
const REVIEW_REWARD_UPLOAD_DIR = 'uploads/review_rewards';

function rr_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function rr_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("
        CREATE TABLE IF NOT EXISTS review_reward_submissions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            review_text TEXT NOT NULL,
            whatsapp_number VARCHAR(32) NULL,
            screenshot_path VARCHAR(500) NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            coins_awarded DECIMAL(20,2) NOT NULL DEFAULT 0.00,
            admin_note TEXT NULL,
            reviewed_by INT NULL,
            reviewed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_rr_user (user_id),
            INDEX idx_rr_status (status),
            INDEX idx_rr_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $col = $conn->query("SHOW COLUMNS FROM review_reward_submissions LIKE 'whatsapp_number'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE review_reward_submissions ADD COLUMN whatsapp_number VARCHAR(32) NULL AFTER review_text");
    }

    $cCol = $conn->query("SHOW COLUMNS FROM review_reward_submissions LIKE 'coins_awarded'");
    if ($cCol && $cCol->num_rows > 0) {
        $row = $cCol->fetch_assoc();
        if (isset($row['Type']) && strtolower((string) $row['Type']) !== 'decimal(20,2)') {
            @$conn->query("ALTER TABLE review_reward_submissions MODIFY COLUMN coins_awarded DECIMAL(20,2) NOT NULL DEFAULT 0.00");
        }
    }

    $dir = __DIR__ . '/' . REVIEW_REWARD_UPLOAD_DIR;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

function rr_is_admin(): bool
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
    return $role === 'admin' || $role === 'super_admin';
}

function rr_require_admin(): void
{
    if (!rr_is_admin()) {
        rr_json(401, ['status' => 'error', 'message' => 'Admin login required']);
    }
}

/**
 * Send System / Assistant Inbox Message and FCM Push Notification to User
 */
function rr_send_system_message(mysqli $conn, int $userId, string $title, string $content, array $meta = []): void
{
    if ($userId <= 0 || trim($title) === '' || trim($content) === '') {
        return;
    }

    try {
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $messageType = 'system';
        $country = '';
        $isGlobal = 0;
        $imagePath = '';

        $hasMeta = false;
        $metaCol = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
        if ($metaCol && $metaCol->num_rows > 0) {
            $hasMeta = true;
        }

        $hasTuid = false;
        $tuidCol = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'target_user_id'");
        if ($tuidCol && $tuidCol->num_rows > 0) {
            $hasTuid = true;
        }

        $mid = 0;
        if ($hasMeta && $hasTuid) {
            $stmt = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, message, image_path, country, is_global, target_type, target_user_id, metadata, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'user', ?, ?, NOW())
            ");
            if ($stmt) {
                $stmt->bind_param('ssssssiis', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal, $userId, $metaJson);
                if ($stmt->execute()) {
                    $mid = (int) $stmt->insert_id;
                }
                $stmt->close();
            }
        }

        if ($mid <= 0) {
            $stmt = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, message, image_path, country, is_global, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            if ($stmt) {
                $stmt->bind_param('ssssssi', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal);
                if ($stmt->execute()) {
                    $mid = (int) $stmt->insert_id;
                }
                $stmt->close();
            }

            if ($mid > 0) {
                @$conn->query(
                    "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
                     is_global = 0,
                     country = '',
                     target_type = 'user',
                     target_user_id = " . (int) $userId . "
                     WHERE id = " . (int) $mid
                );
                if ($hasMeta) {
                    @$conn->query(
                        "UPDATE admin_messages SET metadata = '" . $conn->real_escape_string($metaJson) . "' WHERE id = " . (int) $mid
                    );
                }
            }
        }

        if ($mid > 0) {
            // Fan-out to user_messages
            $um = $conn->prepare("
                INSERT INTO user_messages (user_id, message_id, is_read, created_at)
                VALUES (?, ?, 0, NOW())
            ");
            if ($um) {
                $um->bind_param('ii', $userId, $mid);
                $um->execute();
                $um->close();
            }

            // FCM Push notification if helper is available
            $fcmHelper = __DIR__ . '/fcm_send_helper.php';
            if (is_file($fcmHelper)) {
                require_once $fcmHelper;
                if (function_exists('fcm_notify_assistant')) {
                    @fcm_notify_assistant($conn, $userId, $title, $content, array_merge([
                        'type' => 'system',
                        'sub_type' => 'review_reward',
                    ], $meta));
                } elseif (function_exists('send_fcm_to_user')) {
                    @send_fcm_to_user($conn, $userId, $title, $content, array_merge([
                        'type' => 'system',
                        'sub_type' => 'review_reward',
                    ], $meta));
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Failed to send review reward system message: ' . $e->getMessage());
    }
}

function rr_screenshot_url(string $path): string
{
    $path = ltrim($path, '/');
    return '/' . $path;
}

function rr_resolve_user_id(mysqli $conn, $ref): int
{
    $raw = trim((string) $ref);
    if ($raw === '') {
        return 0;
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $raw);
        if ($id > 0) {
            return $id;
        }
    }

    return ctype_digit($raw) ? (int) $raw : 0;
}

function rr_normalize_whatsapp(mixed $raw): string
{
    $raw = trim((string) ($raw ?? ''));
    $raw = preg_replace('/[\s\-()]/', '', $raw) ?? '';
    if ($raw === '') {
        return '';
    }
    if ($raw[0] === '+') {
        return '+' . (preg_replace('/\D/', '', substr($raw, 1)) ?? '');
    }

    return preg_replace('/\D/', '', $raw) ?? '';
}

function rr_valid_whatsapp(mixed $number): bool
{
    $digits = preg_replace('/\D/', '', (string) ($number ?? '')) ?? '';
    $len = strlen($digits);

    return $len >= 10 && $len <= 15;
}

function rr_input(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $_POST, $json);
}

rr_ensure_schema($conn);

$data = rr_input();
$action = strtolower(trim((string) ($data['action'] ?? ($_GET['action'] ?? 'info'))));

try {
    switch ($action) {
        case 'info':
            rr_json(200, [
                'status' => 'success',
                'data' => [
                    'reward_coins' => REVIEW_REWARD_COINS,
                    'coin_type' => 'gold',
                    'rules' => [
                        'Submit Play Store / app review screenshot, WhatsApp number, and short review text.',
                        'WhatsApp number is required and is shown to admin.',
                        'Admin will check and approve.',
                        'On approve you receive ' . number_format((int) REVIEW_REWARD_COINS) . ' gold coins.',
                        'One approved reward per user. One pending request at a time.',
                    ],
                ],
            ]);
            break;

        case 'status':
            $userId = rr_resolve_user_id($conn, $data['user_id'] ?? 0);
            if ($userId <= 0) {
                rr_json(400, ['status' => 'error', 'message' => 'user_id is required']);
            }
            $stmt = $conn->prepare("
                SELECT id, user_id, review_text, whatsapp_number, screenshot_path, status, coins_awarded, admin_note, created_at, reviewed_at
                FROM review_reward_submissions
                WHERE user_id = ?
                ORDER BY id DESC
                LIMIT 10
            ");
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $items = [];
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int) $row['id'];
                $row['user_id'] = (int) $row['user_id'];
                $row['coins_awarded'] = (float) $row['coins_awarded'];
                $row['screenshot_url'] = rr_screenshot_url((string) $row['screenshot_path']);
                $items[] = $row;
            }
            $stmt->close();
            rr_json(200, ['status' => 'success', 'data' => ['submissions' => $items]]);
            break;

        case 'submit':
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                rr_json(405, ['status' => 'error', 'message' => 'POST required']);
            }

            $userId = rr_resolve_user_id($conn, $data['user_id'] ?? 0);
            $reviewText = trim((string) ($data['review_text'] ?? $data['review'] ?? ''));
            $whatsapp = rr_normalize_whatsapp((string) ($data['whatsapp_number'] ?? $data['whatsapp'] ?? ''));

            if ($userId <= 0) {
                rr_json(400, ['status' => 'error', 'message' => 'Valid user_id is required']);
            }
            if (!rr_valid_whatsapp($whatsapp)) {
                rr_json(400, ['status' => 'error', 'message' => 'Valid WhatsApp number is required']);
            }
            if ($reviewText === '' || mb_strlen($reviewText) < 10) {
                rr_json(400, ['status' => 'error', 'message' => 'Review text must be at least 10 characters']);
            }
            if (mb_strlen($reviewText) > 2000) {
                rr_json(400, ['status' => 'error', 'message' => 'Review text is too long (max 2000)']);
            }

            $u = $conn->prepare('SELECT id, name, username FROM users WHERE id = ? LIMIT 1');
            $u->bind_param('i', $userId);
            $u->execute();
            $user = $u->get_result()->fetch_assoc();
            $u->close();
            if (!$user) {
                rr_json(404, ['status' => 'error', 'message' => 'User not found']);
            }

            $chk = $conn->prepare("
                SELECT id, status FROM review_reward_submissions
                WHERE user_id = ? AND status IN ('pending','approved')
                ORDER BY id DESC LIMIT 1
            ");
            $chk->bind_param('i', $userId);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($existing) {
                if ($existing['status'] === 'approved') {
                    rr_json(409, ['status' => 'error', 'message' => 'You already received this reward']);
                }
                rr_json(409, ['status' => 'error', 'message' => 'You already have a pending submission']);
            }

            if (!isset($_FILES['screenshot']) || !is_array($_FILES['screenshot'])) {
                rr_json(400, ['status' => 'error', 'message' => 'screenshot file is required']);
            }
            $file = $_FILES['screenshot'];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                rr_json(400, ['status' => 'error', 'message' => 'Screenshot upload failed']);
            }
            if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
                rr_json(400, ['status' => 'error', 'message' => 'Screenshot max size is 5MB']);
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']) ?: '';
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            if (!isset($allowed[$mime])) {
                rr_json(400, ['status' => 'error', 'message' => 'Only JPG, PNG, WEBP, GIF allowed']);
            }

            $name = 'rr_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
            $rel = REVIEW_REWARD_UPLOAD_DIR . '/' . $name;
            $abs = __DIR__ . '/' . $rel;
            if (!move_uploaded_file($file['tmp_name'], $abs)) {
                rr_json(500, ['status' => 'error', 'message' => 'Failed to save screenshot']);
            }

            $ins = $conn->prepare("
                INSERT INTO review_reward_submissions (user_id, review_text, whatsapp_number, screenshot_path, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");
            $ins->bind_param('isss', $userId, $reviewText, $whatsapp, $rel);
            if (!$ins->execute()) {
                @unlink($abs);
                rr_json(500, ['status' => 'error', 'message' => 'Failed to save submission']);
            }
            $newId = (int) $ins->insert_id;
            $ins->close();

            rr_json(200, [
                'status' => 'success',
                'message' => 'Submitted successfully. Waiting for admin approval.',
                'data' => [
                    'id' => $newId,
                    'user_id' => $userId,
                    'status' => 'pending',
                    'whatsapp_number' => $whatsapp,
                    'reward_coins' => REVIEW_REWARD_COINS,
                    'screenshot_url' => rr_screenshot_url($rel),
                ],
            ]);
            break;

        case 'list':
            rr_require_admin();
            $status = strtolower(trim((string) ($data['status'] ?? 'pending')));
            if (!in_array($status, ['all', 'pending', 'approved', 'rejected'], true)) {
                $status = 'pending';
            }

            $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0];
            $cr = $conn->query('SELECT status, COUNT(*) AS c FROM review_reward_submissions GROUP BY status');
            if ($cr) {
                while ($row = $cr->fetch_assoc()) {
                    $counts[(string) $row['status']] = (int) $row['c'];
                    $counts['total'] += (int) $row['c'];
                }
            }

            $sql = "
                SELECT r.*, u.name AS user_name, u.username, u.unique_user_id
                FROM review_reward_submissions r
                LEFT JOIN users u ON u.id = r.user_id
            ";
            if ($status !== 'all') {
                $sql .= ' WHERE r.status = ?';
            }
            $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 300';

            $stmt = $conn->prepare($sql);
            if ($status !== 'all') {
                $stmt->bind_param('s', $status);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $items = [];
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int) $row['id'];
                $row['user_id'] = (int) $row['user_id'];
                $row['coins_awarded'] = (float) $row['coins_awarded'];
                $row['screenshot_url'] = rr_screenshot_url((string) $row['screenshot_path']);
                $items[] = $row;
            }
            $stmt->close();

            rr_json(200, [
                'status' => 'success',
                'counts' => $counts,
                'submissions' => $items,
                'reward_coins' => REVIEW_REWARD_COINS,
            ]);
            break;

        case 'approve':
        case 'reject':
            rr_require_admin();
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                rr_json(405, ['status' => 'error', 'message' => 'POST required']);
            }

            $id = (int) ($data['id'] ?? 0);
            $note = trim((string) ($data['admin_note'] ?? ''));
            $decision = $action === 'approve' ? 'approved' : 'rejected';
            $adminId = (int) ($_SESSION['user_id'] ?? 0);

            if ($id <= 0) {
                rr_json(400, ['status' => 'error', 'message' => 'id is required']);
            }

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('SELECT * FROM review_reward_submissions WHERE id = ? FOR UPDATE');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    throw new RuntimeException('Submission not found');
                }
                if ($row['status'] !== 'pending') {
                    throw new RuntimeException('Already ' . $row['status']);
                }

                $userId = (int) $row['user_id'];
                $coins = 0.0;

                if ($decision === 'approved') {
                    // Prevent double reward if another approved submission already exists for this user
                    $dup = $conn->prepare("
                        SELECT id FROM review_reward_submissions
                        WHERE user_id = ? AND status = 'approved' AND id != ?
                        LIMIT 1
                    ");
                    $dup->bind_param('ii', $userId, $id);
                    $dup->execute();
                    if ($dup->get_result()->fetch_assoc()) {
                        $dup->close();
                        throw new RuntimeException('User already has an approved reward');
                    }
                    $dup->close();

                    $coins = REVIEW_REWARD_COINS;
                    $credit = $conn->prepare("
                        INSERT INTO user_coins (user_id, gold_coins, diamond_coins)
                        VALUES (?, ?, 0)
                        ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
                    ");
                    $credit->bind_param('id', $userId, $coins);
                    if (!$credit->execute()) {
                        throw new RuntimeException('Failed to credit coins');
                    }
                    $credit->close();

                    $desc = 'Review reward approved (submission #' . $id . ')';
                    $zero = 0.0;
                    $txType = 'merchant_to_user';
                    $tx = $conn->prepare("
                        INSERT INTO coin_transactions
                            (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    if ($tx) {
                        $tx->bind_param('iiddss', $adminId, $userId, $coins, $zero, $txType, $desc);
                        $tx->execute();
                        $tx->close();
                    }

                    $hasAct = @$conn->query("SHOW TABLES LIKE 'admin_coin_transactions'");
                    if ($hasAct && $hasAct->num_rows > 0) {
                        $act = $conn->prepare("
                            INSERT INTO admin_coin_transactions
                                (admin_id, user_id, operation, gold_coins, diamond_coins, reason, coin_type, amount, action, note)
                            VALUES (?, ?, 'add', ?, 0, ?, 'gold', ?, 'adjust', ?)
                        ");
                        if ($act) {
                            $act->bind_param('iiddds', $adminId, $userId, $coins, $desc, $coins, $note);
                            $act->execute();
                            $act->close();
                        }
                    }
                }

                $upd = $conn->prepare("
                    UPDATE review_reward_submissions
                    SET status = ?, coins_awarded = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW()
                    WHERE id = ?
                ");
                $upd->bind_param('sdsii', $decision, $coins, $note, $adminId, $id);
                if (!$upd->execute()) {
                    throw new RuntimeException('Failed to update submission');
                }
                $upd->close();

                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                rr_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
            }

            // Send System / Assistant message to user
            if ($decision === 'approved') {
                $msgTitle = '🎉 Review Reward Approved!';
                $msgContent = "Congratulations! Your review submission has been approved.\n"
                    . "5,000 gold coins have been credited to your Swan Star wallet.\n"
                    . "Thank you for supporting Swan Star!";
                if ($note !== '') {
                    $msgContent .= "\n\nAdmin note: " . $note;
                }
                rr_send_system_message($conn, $userId, $msgTitle, $msgContent, [
                    'type' => 'review_reward',
                    'status' => 'approved',
                    'coins' => REVIEW_REWARD_COINS,
                    'submission_id' => $id,
                ]);
            } else {
                $msgTitle = 'Review Submission Update';
                $msgContent = "Your review submission was reviewed and could not be approved at this time.";
                if ($note !== '') {
                    $msgContent .= "\n\nReason: " . $note;
                }
                rr_send_system_message($conn, $userId, $msgTitle, $msgContent, [
                    'type' => 'review_reward',
                    'status' => 'rejected',
                    'coins' => 0,
                    'submission_id' => $id,
                ]);
            }

            rr_json(200, [
                'status' => 'success',
                'message' => $decision === 'approved'
                    ? ('Approved. ' . number_format((int) REVIEW_REWARD_COINS) . ' gold coins credited.')
                    : 'Rejected.',
                'data' => [
                    'id' => $id,
                    'decision' => $decision,
                    'coins_awarded' => $decision === 'approved' ? REVIEW_REWARD_COINS : 0,
                ],
            ]);
            break;

        default:
            rr_json(400, [
                'status' => 'error',
                'message' => 'Unknown action',
                'actions' => ['info', 'submit', 'status', 'list', 'approve', 'reject'],
            ]);
    }
} catch (Throwable $e) {
    rr_json(500, ['status' => 'error', 'message' => 'Server error']);
}
