<?php
// Alias for Flutter clients calling get_moments.php (video/image moments feed)
$_GET['action'] = $_GET['action'] ?? 'get_posts';
if (empty($_POST['action'])) {
    $_POST['action'] = $_GET['action'];
}
$feedAliases = ['get_feed' => 'get_posts', 'feed' => 'get_posts', 'get_following_feed' => 'get_following_posts'];
if (isset($_GET['action']) && isset($feedAliases[$_GET['action']])) {
    $_GET['action'] = $feedAliases[$_GET['action']];
}
if (isset($_POST['action']) && isset($feedAliases[$_POST['action']])) {
    $_POST['action'] = $feedAliases[$_POST['action']];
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
