<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function payment_admin_reply(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    payment_admin_reply(401, ['status' => 'error', 'message' => 'Admin login required']);
}

$conn->query("
    CREATE TABLE IF NOT EXISTS payment_proof_submissions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        submitted_user_id VARCHAR(50) NOT NULL,
        applicant_email VARCHAR(190) NOT NULL,
        amount_usdt DECIMAL(14,4) NOT NULL,
        txid VARCHAR(150) NOT NULL,
        screenshot_path VARCHAR(500) NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        admin_note TEXT DEFAULT NULL,
        reviewed_by INT DEFAULT NULL,
        reviewed_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_payment_txid (txid),
        INDEX idx_payment_user (user_id),
        INDEX idx_payment_status (status),
        INDEX idx_payment_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
$emailColumn = $conn->query("SHOW COLUMNS FROM payment_proof_submissions LIKE 'applicant_email'");
if (!$emailColumn || $emailColumn->num_rows === 0) {
    $conn->query("
        ALTER TABLE payment_proof_submissions
        ADD COLUMN applicant_email VARCHAR(190) NOT NULL DEFAULT '' AFTER submitted_user_id
    ");
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    if (!in_array($status, ['all', 'pending', 'approved', 'rejected'], true)) {
        $status = 'all';
    }

    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0];
    $countResult = $conn->query("SELECT status, COUNT(*) AS total FROM payment_proof_submissions GROUP BY status");
    if ($countResult) {
        while ($row = $countResult->fetch_assoc()) {
            $key = (string) $row['status'];
            $counts[$key] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }
    }

    $sql = "
        SELECT
            p.*,
            u.name AS user_name,
            u.username,
            u.email,
            u.unique_user_id
        FROM payment_proof_submissions p
        LEFT JOIN users u ON u.id = p.user_id
    ";
    if ($status !== 'all') {
        $sql .= " WHERE p.status = ?";
    }
    $sql .= " ORDER BY p.created_at DESC, p.id DESC LIMIT 500";

    $stmt = $conn->prepare($sql);
    if ($status !== 'all') {
        $stmt->bind_param('s', $status);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['amount_usdt'] = (float) $row['amount_usdt'];
        $row['screenshot_url'] = '/' . ltrim((string) $row['screenshot_path'], '/');
        $items[] = $row;
    }
    $stmt->close();

    payment_admin_reply(200, [
        'status' => 'success',
        'counts' => $counts,
        'submissions' => $items,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    payment_admin_reply(405, ['status' => 'error', 'message' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$id = (int) ($input['id'] ?? 0);
$decision = strtolower(trim((string) ($input['status'] ?? '')));
$note = trim((string) ($input['admin_note'] ?? ''));
if ($id <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
    payment_admin_reply(422, ['status' => 'error', 'message' => 'Valid submission and decision are required']);
}

$adminId = (int) $_SESSION['user_id'];
$get = $conn->prepare("
    SELECT id, submitted_user_id, applicant_email, created_at
    FROM payment_proof_submissions
    WHERE id = ?
    LIMIT 1
");
$get->bind_param('i', $id);
$get->execute();
$submission = $get->get_result()->fetch_assoc();
$get->close();
if (!$submission) {
    payment_admin_reply(404, ['status' => 'error', 'message' => 'Submission not found']);
}

$stmt = $conn->prepare("
    UPDATE payment_proof_submissions
    SET status = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW()
    WHERE id = ?
");
$stmt->bind_param('ssii', $decision, $note, $adminId, $id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();
if ($affected < 1) {
    payment_admin_reply(404, ['status' => 'error', 'message' => 'Submission not found or unchanged']);
}

$mailResult = ['ok' => false, 'message' => 'email_not_sent'];
try {
    require_once __DIR__ . '/payment_verification_mail.php';
    $mailResult = sukoon_send_payment_decision_email(
        (string) ($submission['applicant_email'] ?? ''),
        (string) ($submission['submitted_user_id'] ?? ''),
        (string) ($submission['created_at'] ?? ''),
        $decision,
        $note
    );
} catch (Throwable $e) {
    $mailResult = ['ok' => false, 'message' => $e->getMessage()];
    error_log('Sukoon payment verification email: ' . $e->getMessage());
}

try {
    require_once __DIR__ . '/realtime_events.php';
    realtime_notify('payment_proof:reviewed', [
        'submission_id' => $id,
        'status' => $decision,
        'email_sent' => !empty($mailResult['ok']),
    ], 'admin');
} catch (Throwable $e) {
    // ignore
}

payment_admin_reply(200, [
    'status' => 'success',
    'message' => 'Payment proof marked as ' . $decision
        . (!empty($mailResult['ok']) ? ' and email sent' : ', but email could not be sent'),
    'email_sent' => !empty($mailResult['ok']),
]);
