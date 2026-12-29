<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "swanstar_api";

$publicLocal = dirname(__DIR__) . '/config.local.php';
if (is_file($publicLocal)) {
    require $publicLocal;
}
$adminSrcLocal = __DIR__ . '/src/config.local.php';
if (is_file($adminSrcLocal)) {
    require $adminSrcLocal;
}

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
  die(json_encode(["status" => "error", "message" => "Database connection failed"]));
}

// header("Content-Type: application/json");
$API_TOKEN = getenv('API_TOKEN') ?: '<CHANGE_ME>';


// Session cookie settings, secure and strict
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '', // set if needed
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Start session only if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

?>
