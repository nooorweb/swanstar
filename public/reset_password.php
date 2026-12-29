<?php
/**
 * Reset user password (OTP required – request OTP via send_email_otp first).
 *
 * POST (JSON or form): email (required), otp (required, 6 digits), new_password (required)
 * Response: { "status": "success", "message": "Password reset successfully" } or error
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

$email        = isset($input['email'])        ? trim((string) $input['email'])        : '';
$otp          = isset($input['otp'])         ? trim((string) $input['otp'])          : '';
$new_password = isset($input['new_password']) ? $input['new_password']                : '';

if ($email === '' || $otp === '' || $new_password === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Email, otp and new_password are required']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid email format']);
    exit;
}

$email = filter_var($email, FILTER_SANITIZE_EMAIL);

if (!preg_match('/^\d{6}$/', $otp)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'OTP must be 6 digits']);
    exit;
}

if (strlen($new_password) < 6) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Password must be at least 6 characters']);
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
$otp_row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$otp_row) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Invalid or expired OTP. Request a new code from send_email_otp.']);
    exit;
}

$user_check = $conn->prepare("SELECT id, password FROM users WHERE email = ? LIMIT 1");
$user_check->bind_param("s", $email);
$user_check->execute();
$user = $user_check->get_result()->fetch_assoc();
$user_check->close();

if (!$user) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'No account found with this email']);
    exit;
}

// if (empty($user['password'])) {
//     http_response_code(400);
//     echo json_encode(['status' => 'error', 'message' => 'This account uses Google login. Password cannot be reset.']);
//     exit;
// }

$password_hash = password_hash($new_password, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
$upd->bind_param("si", $password_hash, $user['id']);
if (!$upd->execute()) {
    $upd->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to update password']);
    exit;
}
$upd->close();

$del_otp = $conn->prepare("DELETE FROM email_otp WHERE id = ?");
$del_otp->bind_param("i", $otp_row['id']);
$del_otp->execute();
$del_otp->close();

echo json_encode([
    'status'  => 'success',
    'message' => 'Password reset successfully',
]);
