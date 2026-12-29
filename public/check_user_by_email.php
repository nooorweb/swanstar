<?php
/**
 * Mobile: checkUserByEmail — returns {exists: true|false}
 */
define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$email = trim((string) ($_REQUEST['email'] ?? $_REQUEST['identifier'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Valid email required', 'exists' => false]);
    exit;
}

$stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error', 'exists' => false]);
    exit;
}

$stmt->bind_param('s', $email);
$stmt->execute();
$exists = $stmt->get_result()->num_rows > 0;
$stmt->close();

echo json_encode([
    'status' => 'success',
    'exists' => $exists,
    'email' => $email,
]);
