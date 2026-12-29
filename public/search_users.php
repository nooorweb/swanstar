<?php
/** Legacy alias */
$_GET['action'] = $_GET['action'] ?? 'search_users';
require __DIR__ . '/search_api.php';
