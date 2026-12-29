<?php
error_reporting(0);
ini_set('display_errors', 0);

include 'config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

function read_password_payload(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }

    return array_merge($json, $_POST, $_GET);
}

function password_api_error(string $message, int $code = 400): void
{
    http_response_code($code);
    echo json_encode([
        'status' => 'error',
        'message' => $message,
    ]);
    exit;
}

function fetch_password_user(mysqli $conn, array $input): ?array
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
        password_api_error('Missing user_id, email, or api_token');
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    return $user ?: null;
}

$input = read_password_payload();
$user = fetch_password_user($conn, $input);
if (!$user) {
    password_api_error('User not found', 404);
}

$hasPassword = trim((string) ($user['password'] ?? '')) !== '';

echo json_encode([
    'status' => 'success',
    'message' => 'Password status fetched',
    'data' => [
        'user_id' => (int) $user['id'],
        'email' => $user['email'],
        'is_google_user' => trim((string) ($user['google_id'] ?? '')) !== '',
        'has_password' => $hasPassword,
        'requires_old_password' => $hasPassword,
    ],
]);

