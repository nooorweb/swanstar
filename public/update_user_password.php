<?php
error_reporting(0);
ini_set('display_errors', 0);

include 'config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

function read_update_password_payload(): array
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

function update_password_error(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode([
        'status' => 'error',
        'message' => $message,
    ]);
    exit;
}

function fetch_update_password_user(mysqli $conn, array $input): ?array
{
    $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
    $email = trim((string) ($input['email'] ?? ''));
    $apiToken = trim((string) ($input['api_token'] ?? ''));

    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($apiToken === '' && preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
        $apiToken = trim($matches[1]);
    }

    if ($userId > 0) {
        $stmt = $conn->prepare('SELECT id, email, google_id, password FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ss", $userId, $userId);
    } elseif ($email !== '') {
        $stmt = $conn->prepare('SELECT id, email, google_id, password FROM users WHERE email = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $email);
    } elseif ($apiToken !== '') {
        $stmt = $conn->prepare('SELECT id, email, google_id, password FROM users WHERE api_token = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $apiToken);
    } else {
        update_password_error('Missing user_id, email, or api_token');
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    return $user ?: null;
}

$input = read_update_password_payload();

$newPassword = (string) ($input['new_password'] ?? $input['password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? $input['password_confirmation'] ?? '');
$oldPassword = (string) ($input['old_password'] ?? '');

if ($newPassword === '' || $confirmPassword === '') {
    update_password_error('New password and confirm password are required');
}

if ($newPassword !== $confirmPassword) {
    update_password_error('New password and confirm password do not match');
}

if (strlen($newPassword) < 6) {
    update_password_error('Password must be at least 6 characters');
}

$user = fetch_update_password_user($conn, $input);
if (!$user) {
    update_password_error('User not found', 404);
}

$currentPasswordHash = trim((string) ($user['password'] ?? ''));
$hasPassword = $currentPasswordHash !== '';

if ($hasPassword) {
    if ($oldPassword === '') {
        update_password_error('Old password is required');
    }

    if (!password_verify($oldPassword, $currentPasswordHash)) {
        update_password_error('Old password is incorrect', 401);
    }
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
if ($newHash === false) {
    update_password_error('Failed to hash password', 500);
}

$stmt = $conn->prepare('UPDATE users SET password = ?, updated_at = NOW() WHERE id = ? LIMIT 1');
if (!$stmt) {
    update_password_error('Failed to prepare password update', 500);
}

$userId = (int) $user['id'];
$stmt->bind_param('si', $newHash, $userId);
if (!$stmt->execute()) {
    $stmt->close();
    update_password_error('Failed to update password', 500);
}
$stmt->close();

echo json_encode([
    'status' => 'success',
    'message' => $hasPassword ? 'Password changed successfully' : 'Password set successfully',
    'data' => [
        'user_id' => $userId,
        'had_password_before' => $hasPassword,
        'requires_old_password_next_time' => true,
    ],
]);

