<?php
// Alias for Flutter clients calling get_posts.php
$_GET['action'] = $_GET['action'] ?? 'get_posts';
if (empty($_POST['action'])) {
    $_POST['action'] = $_GET['action'];
}
foreach (['limit', 'offset', 'user_id', 'unique_user_id', 'nocache'] as $param) {
    if (!isset($_POST[$param]) && isset($_GET[$param])) {
        $_POST[$param] = $_GET[$param];
    }
}
if ((empty($_POST['user_id']) || $_POST['user_id'] === '0') && !empty($_POST['unique_user_id'])) {
    $_POST['user_id'] = $_POST['unique_user_id'];
}
require __DIR__ . '/moment_gift_system.php';
