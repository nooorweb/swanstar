<?php

if (!function_exists('room_seats_ensure_columns')) {
    function room_seats_ensure_columns(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'occupied_at'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN occupied_at DATETIME NULL DEFAULT NULL'
            );
        }

        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'receiving_value'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN receiving_value DECIMAL(15,2) NOT NULL DEFAULT 0.00'
            );
        }

        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'is_reserved'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN is_reserved TINYINT(1) NOT NULL DEFAULT 0'
            );
        }

        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'reserved_until'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN reserved_until DATETIME NULL DEFAULT NULL AFTER is_reserved'
            );
        }

        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'locked_by_user_id'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN locked_by_user_id INT NULL DEFAULT NULL AFTER is_reserved'
            );
        }

        // Seat-level admin mute (independent of occupant / user mic mute).
        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'is_seat_muted'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN is_seat_muted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_reserved'
            );
        }
    }
}
