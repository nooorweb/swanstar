<?php
define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'POST only']);
    exit;
}

function payment_proof_reply(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function payment_proof_schema(mysqli $conn): void
{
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
    if ($conn->error) {
        throw new RuntimeException('Unable to initialize payment submissions');
    }
    $emailColumn = $conn->query("SHOW COLUMNS FROM payment_proof_submissions LIKE 'applicant_email'");
    if (!$emailColumn || $emailColumn->num_rows === 0) {
        $conn->query("
            ALTER TABLE payment_proof_submissions
            ADD COLUMN applicant_email VARCHAR(190) NOT NULL DEFAULT '' AFTER submitted_user_id
        ");
    }
}

try {
    payment_proof_schema($conn);

    $submittedUserId = trim((string) ($_POST['user_id'] ?? ''));
    $applicantEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
    $amountRaw = trim((string) ($_POST['amount_usdt'] ?? ''));
    $txid = trim((string) ($_POST['txid'] ?? ''));

    if ($submittedUserId === '' || !preg_match('/^\d{1,20}$/', $submittedUserId)) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Enter a valid Sukoon User ID']);
    }
    if (!filter_var($applicantEmail, FILTER_VALIDATE_EMAIL) || strlen($applicantEmail) > 190) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Enter a valid Gmail or email address']);
    }
    if (!is_numeric($amountRaw) || (float) $amountRaw <= 0 || (float) $amountRaw > 1000000) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Enter a valid USDT amount']);
    }
    if (!preg_match('/^[A-Za-z0-9_-]{20,150}$/', $txid)) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Enter a valid transaction ID (TXID)']);
    }

    $lookup = $conn->prepare("
        SELECT id, unique_user_id
        FROM users
        WHERE id = ? OR unique_user_id = ?
        LIMIT 1
    ");
    $numericUserId = (int) $submittedUserId;
    $lookup->bind_param('ii', $numericUserId, $numericUserId);
    $lookup->execute();
    $user = $lookup->get_result()->fetch_assoc();
    $lookup->close();
    if (!$user) {
        payment_proof_reply(404, ['status' => 'error', 'message' => 'Sukoon user not found']);
    }

    if (!isset($_FILES['payment_screenshot'])
        || !is_array($_FILES['payment_screenshot'])
        || ($_FILES['payment_screenshot']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Payment screenshot is required']);
    }

    $file = $_FILES['payment_screenshot'];
    if (($file['size'] ?? 0) <= 0 || (int) $file['size'] > 8 * 1024 * 1024) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Screenshot must be smaller than 8 MB']);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime])) {
        payment_proof_reply(422, ['status' => 'error', 'message' => 'Only JPG, PNG, or WebP screenshots are allowed']);
    }

    $duplicate = $conn->prepare("SELECT id FROM payment_proof_submissions WHERE txid = ? LIMIT 1");
    $duplicate->bind_param('s', $txid);
    $duplicate->execute();
    $duplicateExists = $duplicate->get_result()->num_rows > 0;
    $duplicate->close();
    if ($duplicateExists) {
        payment_proof_reply(409, ['status' => 'error', 'message' => 'This TXID has already been submitted']);
    }

    $relativeDir = 'uploads/payment_proofs/' . date('Y/m');
    $absoluteDir = __DIR__ . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('Unable to create screenshot directory');
    }

    $fileName = 'proof_' . (int) $user['id'] . '_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    $absolutePath = $absoluteDir . '/' . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
        throw new RuntimeException('Unable to save payment screenshot');
    }
    @chmod($absolutePath, 0644);
    $webPath = $relativeDir . '/' . $fileName;

    $amount = round((float) $amountRaw, 4);
    $insert = $conn->prepare("
        INSERT INTO payment_proof_submissions
            (user_id, submitted_user_id, applicant_email, amount_usdt, txid, screenshot_path)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $internalUserId = (int) $user['id'];
    $insert->bind_param('issdss', $internalUserId, $submittedUserId, $applicantEmail, $amount, $txid, $webPath);
    if (!$insert->execute()) {
        @unlink($absolutePath);
        if ($insert->errno === 1062) {
            payment_proof_reply(409, ['status' => 'error', 'message' => 'This TXID has already been submitted']);
        }
        throw new RuntimeException('Unable to submit payment proof');
    }
    $submissionId = (int) $insert->insert_id;
    $insert->close();

    $mailResult = ['ok' => false, 'message' => 'email_not_sent'];
    try {
        require_once __DIR__ . '/payment_verification_mail.php';
        $mailResult = sukoon_send_payment_received_email(
            $applicantEmail,
            $submittedUserId,
            date('Y-m-d H:i:s')
        );
    } catch (Throwable $mailError) {
        $mailResult = ['ok' => false, 'message' => $mailError->getMessage()];
        error_log('Sukoon payment received email: ' . $mailError->getMessage());
    }

    try {
        require_once __DIR__ . '/realtime_events.php';
        realtime_notify('payment_proof:submitted', [
            'submission_id' => $submissionId,
            'user_id' => $submittedUserId,
            'amount_usdt' => $amount,
            'status' => 'pending',
        ], 'admin');
    } catch (Throwable $e) {
        // ignore
    }

    payment_proof_reply(201, [
        'status' => 'success',
        'message' => 'Payment proof submitted successfully. The Sukoon Support Team will verify it.',
        'submission_id' => $submissionId,
        'review_status' => 'pending',
        'email_sent' => !empty($mailResult['ok']),
    ]);
} catch (Throwable $e) {
    error_log('Sukoon payment proof submit: ' . $e->getMessage());
    payment_proof_reply(500, [
        'status' => 'error',
        'message' => 'Unable to submit payment proof right now. Please try again.',
    ]);
}
