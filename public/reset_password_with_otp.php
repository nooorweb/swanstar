<?php
/**
 * Reset password after verifying email OTP.
 *
 * POST JSON/form:
 *   user_id OR email OR api_token,
 *   otp,
 *   new_password,
 *   confirm_password
 */
error_reporting(0);
ini_set('display_errors', 0);

include_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

function reset_otp_input(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($json, $_POST);
}

function reset_otp_error(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

function resolve_reset_otp_user(mysqli $conn, array $input): ?array
{
    $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
    $email = trim((string) ($input['email'] ?? ''));
    $apiToken = trim((string) ($input['api_token'] ?? ''));
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if ($apiToken === '' && preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
        $apiToken = trim($matches[1]);
    }

    if ($userId > 0) {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $userId, $userId);
    } elseif ($apiToken !== '') {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE api_token = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $apiToken);
    } elseif ($email !== '') {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE email = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $email);
    } else {
        reset_otp_error('user_id, email, or api_token is required');
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    return $user ?: null;
}

$input = reset_otp_input();
$otp = trim((string) ($input['otp'] ?? ''));
$newPassword = (string) ($input['new_password'] ?? $input['password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? $input['password_confirmation'] ?? '');

if (!preg_match('/^\d{6}$/', $otp)) {
    reset_otp_error('OTP must be 6 digits');
}
if ($newPassword === '' || $confirmPassword === '') {
    reset_otp_error('New password and confirm password are required');
}
if ($newPassword !== $confirmPassword) {
    reset_otp_error('New password and confirm password do not match');
}
if (strlen($newPassword) < 6) {
    reset_otp_error('Password must be at least 6 characters');
}

$user = resolve_reset_otp_user($conn, $input);
if (!$user) {
    reset_otp_error('User not found', 404);
}

$email = trim((string) ($user['email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    reset_otp_error('No valid email is attached to this account');
}
$email = filter_var($email, FILTER_SANITIZE_EMAIL);

$otpHash = hash('sha256', $otp);
$now = date('Y-m-d H:i:s');
$stmt = $conn->prepare('SELECT id FROM email_otp WHERE email = ? AND otp_hash = ? AND expires_at > ? LIMIT 1');
if (!$stmt) {
    reset_otp_error('Failed to verify OTP', 500);
}
$stmt->bind_param('sss', $email, $otpHash, $now);
$stmt->execute();
$otpRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$otpRow) {
    reset_otp_error('Invalid or expired OTP', 401);
}

$hash = password_hash($newPassword, PASSWORD_DEFAULT);
if ($hash === false) {
    reset_otp_error('Failed to hash password', 500);
}

$upd = $conn->prepare('UPDATE users SET password = ?, updated_at = NOW() WHERE id = ? LIMIT 1');
if (!$upd) {
    reset_otp_error('Failed to prepare password update', 500);
}
$userId = (int) $user['id'];
$upd->bind_param('si', $hash, $userId);
if (!$upd->execute()) {
    $upd->close();
    reset_otp_error('Failed to update password', 500);
}
$upd->close();

$del = $conn->prepare('DELETE FROM email_otp WHERE id = ?');
$otpId = (int) $otpRow['id'];
$del->bind_param('i', $otpId);
$del->execute();
$del->close();

echo json_encode([
    'status' => 'success',
    'message' => 'Password reset successfully',
    'data' => [
        'user_id' => $userId,
        'unique_user_id' => $user['unique_user_id'] ?? null,
    ],
]);

