<?php
include 'config.php';
require_once __DIR__ . '/session_auth_helper.php';
header('Content-Type: application/json');

$user = session_validate_bearer_token($conn, true);
$GLOBALS['user'] = $user;
?>
