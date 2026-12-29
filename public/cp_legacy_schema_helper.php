<?php

if (!function_exists('cp_legacy_ensure_user_columns')) {
    function cp_legacy_ensure_user_columns(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $column = @$conn->query('SHOW COLUMNS FROM users LIKE \'cp_since\'');
        if (!$column || $column->num_rows === 0) {
            $conn->query('ALTER TABLE users ADD COLUMN cp_since DATETIME NULL DEFAULT NULL AFTER cp_maker');
        }
        $done = true;
    }
}
