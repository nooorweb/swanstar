<?php
/**
 * Mobile alias: banUserApi → ban_user.php
 * Accepts GET ?user_id=, POST form, or JSON body {user_id}.
 */
$raw = file_get_contents('php://input');
$json = json_decode($raw, true);
if (is_array($json) && isset($json['user_id'])) {
    $_GET['user_id'] = $json['user_id'];
}
if (isset($_POST['user_id']) && empty($_GET['user_id'])) {
    $_GET['user_id'] = $_POST['user_id'];
}

require __DIR__ . '/check_user_ban_status.php';
