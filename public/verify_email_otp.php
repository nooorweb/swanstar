<?php
/**
 * Verify OTP sent to email.
 *
 * POST (JSON or form): email (required), otp (required)
 * Response: { "status": "success", "message": "OTP verified" } or error
 */

include_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST ?? [];
}

$email = isset($input['email']) ? trim((string) $input['email']) : '';
$otp   = isset($input['otp'])   ? trim((string) $input['otp'])   : '';

if ($email === '' || $otp === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Email and OTP are required']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid email format']);
    exit;
}

$email = filter_var($email, FILTER_SANITIZE_EMAIL);

// OTP must be 6 digits
if (!preg_match('/^\d{6}$/', $otp)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'OTP must be 6 digits']);
    exit;
}

$otp_hash = hash('sha256', $otp);
$now = date('Y-m-d H:i:s');

$stmt = $conn->prepare("
    SELECT id FROM email_otp
    WHERE email = ? AND otp_hash = ? AND expires_at > ?
    LIMIT 1
");
$stmt->bind_param("sss", $email, $otp_hash, $now);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    // Optional: delete expired OTPs for this email to avoid hinting
    $del_exp = $conn->prepare("DELETE FROM email_otp WHERE email = ? AND expires_at <= ?");
    if ($del_exp) {
        $del_exp->bind_param("ss", $email, $now);
        $del_exp->execute();
        $del_exp->close();
    }
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid or expired OTP. Please request a new code.',
    ]);
    exit;
}

// Success: delete this OTP so it cannot be reused
$del_stmt = $conn->prepare("DELETE FROM email_otp WHERE id = ?");
if ($del_stmt) {
    $del_stmt->bind_param("i", $row['id']);
    $del_stmt->execute();
    $del_stmt->close();
}

echo json_encode([
    'status'  => 'success',
    'message' => 'OTP verified',
    'email'   => $email,
]);
