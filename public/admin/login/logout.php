<?php
// logout.php — admin panel only
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include __DIR__ . '/../config.php';

// Remove remember cookie + DB token
if (!empty($_COOKIE['remember'])) {
    $parts = explode(':', (string) $_COOKIE['remember'], 2);
    $selector = $parts[0] ?? '';
    if ($selector !== '' && isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare('DELETE FROM remember_tokens WHERE selector = ?');
        if ($stmt) {
            $stmt->bind_param('s', $selector);
            $stmt->execute();
            $stmt->close();
        }
    }
    setcookie('remember', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

$reason = trim((string) ($_GET['reason'] ?? ''));
$q = $reason === 'idle'
    ? '?error=' . urlencode('Session expired after 10 minutes of inactivity. Please login again.')
    : '';
header('Location: ./' . $q);
exit();
