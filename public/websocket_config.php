<?php
/**
 * Database bootstrap for WebSocket CLI workers (per-app public folder).
 * Credentials: DB_* env vars, else same config.php as HTTP APIs.
 * Uses non-persistent mysqli — avoids "No database selected" from p: pool.
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$host = getenv('DB_HOST') ?: null;
$user = getenv('DB_USER') ?: null;
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : null;
$db   = getenv('DB_NAME') ?: null;

if ($host === null || $db === null) {
    $configFile = __DIR__ . '/config.php';
    if (is_readable($configFile)) {
        include $configFile;
        if (isset($conn) && $conn instanceof mysqli) {
            @$conn->close();
        }
    }
}

$host = $host ?: 'localhost';
$user = $user ?: 'root';
$pass = $pass ?? '';
$db   = $db ?: 'swanstar_api';

$wsHost = $host;
if (str_starts_with($wsHost, 'p:')) {
    $wsHost = substr($wsHost, 2);
}
// WS workers must never use persistent mysqli host — ping() can drop default DB.
$host = $wsHost;

$conn = new mysqli($wsHost, $user, $pass, $db);

if ($conn->connect_error) {
    throw new RuntimeException('Database connection failed: ' . $conn->connect_error);
}

if ($db === '' || !$conn->select_db($db)) {
    throw new RuntimeException('No database selected (db=' . $db . ')');
}

$conn->set_charset('utf8mb4');
@$conn->query('SET SESSION wait_timeout=28800');
@$conn->query('SET SESSION interactive_timeout=28800');
