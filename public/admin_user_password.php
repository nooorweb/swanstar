<?php
error_reporting(0);
ini_set('display_errors', 0);

include 'config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

function admin_password_response(string $status, string $message, array $data = [], int $code = 200): void
{
    http_response_code($code);
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function admin_password_input(): array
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

function ensure_admin_visible_password_column(mysqli $conn): void
{
    $check = $conn->query("SHOW COLUMNS FROM users LIKE 'admin_visible_password'");
    if ($check && $check->num_rows > 0) {
        return;
    }
    $conn->query("ALTER TABLE users ADD COLUMN admin_visible_password VARCHAR(255) DEFAULT NULL AFTER password");
}

ensure_admin_visible_password_column($conn);

$headers = function_exists('getallheaders') ? getallheaders() : [];
$token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
if (isset($API_TOKEN) && $API_TOKEN !== '' && $token !== "Bearer $API_TOKEN") {
    admin_password_response('error', 'Unauthorized access', [], 401);
}

$input = admin_password_input();
$action = trim((string) ($input['action'] ?? $_GET['action'] ?? ''));
$userId = (int) ($input['user_id'] ?? $_GET['user_id'] ?? 0);

if ($userId <= 0) {
    admin_password_response('error', 'Valid user_id is required', [], 400);
}

if ($action === 'get') {
    $stmt = $conn->prepare('SELECT id, name, username, email, password, admin_visible_password FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        admin_password_response('error', 'Failed to prepare user lookup', [], 500);
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        admin_password_response('error', 'User not found', [], 404);
    }

    $visiblePassword = trim((string) ($user['admin_visible_password'] ?? ''));
    $hasPassword = trim((string) ($user['password'] ?? '')) !== '';

    admin_password_response('success', 'Password status loaded', [
        'user_id' => (int) $user['id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'has_password' => $hasPassword,
        'password_visible' => $visiblePassword !== '',
        'admin_visible_password' => $visiblePassword,
    ]);
}

if ($action === 'set') {
    $newPassword = (string) ($input['password'] ?? $input['new_password'] ?? '');
    $confirmPassword = (string) ($input['confirm_password'] ?? $input['password_confirmation'] ?? $newPassword);

    if ($newPassword === '') {
        admin_password_response('error', 'Password is required', [], 400);
    }
    if ($newPassword !== $confirmPassword) {
        admin_password_response('error', 'Password and confirm password do not match', [], 400);
    }
    if (strlen($newPassword) < 6) {
        admin_password_response('error', 'Password must be at least 6 characters', [], 400);
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($hash === false) {
        admin_password_response('error', 'Failed to hash password', [], 500);
    }

    $stmt = $conn->prepare('UPDATE users SET password = ?, admin_visible_password = ?, updated_at = NOW() WHERE id = ? LIMIT 1');
    if (!$stmt) {
        admin_password_response('error', 'Failed to prepare password update', [], 500);
    }

    $stmt->bind_param('ssi', $hash, $newPassword, $userId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected < 0) {
        admin_password_response('error', 'Failed to update password', [], 500);
    }

    admin_password_response('success', 'Password set successfully', [
        'user_id' => $userId,
        'has_password' => true,
        'password_visible' => true,
        'admin_visible_password' => $newPassword,
    ]);
}

admin_password_response('error', 'Invalid action', [], 400);
