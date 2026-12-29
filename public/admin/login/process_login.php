<?php
// process_login.php
include __DIR__ . '/../config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$SUSPEND_MSG = 'Your Sub Admin access has been suspended due to a policy violation. For assistance, please contact support.';

function login_redirect_error(string $message): void
{
    header('Location: ./?error=' . urlencode($message));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ./');
    exit();
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$remember = isset($_POST['remember']) && $_POST['remember'] == '1';

if ($username === '' || $password === '') {
    login_redirect_error('Please enter username and password.');
}

// Ensure is_active exists
$col = @$conn->query("SHOW COLUMNS FROM admins LIKE 'is_active'");
if (!$col || $col->num_rows === 0) {
    @$conn->query("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role");
}

$stmt = $conn->prepare("SELECT id, password, role, is_active FROM admins WHERE username = ? LIMIT 1");
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    login_redirect_error('Invalid credentials.');
}

if (!password_verify($password, $user['password'])) {
    login_redirect_error('Invalid credentials.');
}

$isActive = isset($user['is_active']) ? (int) $user['is_active'] : 1;
if ($isActive !== 1) {
    login_redirect_error($SUSPEND_MSG);
}

session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = $user['role'] ?? '';
$_SESSION['admin_last_activity'] = time();

if ($remember) {
    $selector = bin2hex(random_bytes(6));
    $token = random_bytes(32);
    $token_b64 = base64_encode($token);
    $token_hash = hash('sha256', $token_b64);
    $expires = new DateTime('+30 days');
    $expires_sql = $expires->format('Y-m-d H:i:s');

    $stmt = $conn->prepare("INSERT INTO remember_tokens (admin_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $user['id'], $selector, $token_hash, $expires_sql);
    $stmt->execute();
    $stmt->close();

    $cookie_value = $selector . ':' . $token_b64;
    setcookie('remember', $cookie_value, [
        'expires' => $expires->getTimestamp(),
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

header('Location: ../src/');
exit();
