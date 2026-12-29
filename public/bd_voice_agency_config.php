<?php
/** Reuse the application's configured database connection. */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
require_once __DIR__ . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
    throw new RuntimeException('Database connection is not available');
}
