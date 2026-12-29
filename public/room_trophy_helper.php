<?php
/**
 * Room gold-trophy totals (room header).
 * Values are derived from gift_transactions AFTER rooms.trophy_reset_at.
 * Weekly payout / manual reset bumps trophy_reset_at so totals read as 0.
 */

if (!function_exists('room_trophy_ensure_schema')) {
    function room_trophy_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $chk = @$conn->query("SHOW COLUMNS FROM rooms LIKE 'trophy_reset_at'");
        if (!$chk || $chk->num_rows === 0) {
            @$conn->query('ALTER TABLE rooms ADD COLUMN trophy_reset_at DATETIME NULL DEFAULT NULL');
        }
        $done = true;
    }
}

if (!function_exists('room_trophy_reset_all')) {
    /**
     * Zero trophy display for every room by advancing the watermark.
     * Does NOT delete gift history.
     * @return int rooms updated
     */
    function room_trophy_reset_all(mysqli $conn, ?string $resetAt = null): int
    {
        room_trophy_ensure_schema($conn);
        $resetAt = $resetAt ?: date('Y-m-d H:i:s');
        $ok = $conn->query(
            "UPDATE rooms SET trophy_reset_at = '" . $conn->real_escape_string($resetAt) . "'"
        );
        if (!$ok) {
            return 0;
        }
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('room_stats:');
        }
        return (int) $conn->affected_rows;
    }
}

if (!function_exists('room_trophy_reset_one')) {
    function room_trophy_reset_one(mysqli $conn, int $roomId, ?string $resetAt = null): bool
    {
        if ($roomId <= 0) {
            return false;
        }
        room_trophy_ensure_schema($conn);
        $resetAt = $resetAt ?: date('Y-m-d H:i:s');
        $stmt = $conn->prepare('UPDATE rooms SET trophy_reset_at = ? WHERE id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $resetAt, $roomId);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok && function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('room_stats:');
        }
        return $ok;
    }
}

if (!function_exists('room_trophy_reset_at')) {
    /** @return string|null Y-m-d H:i:s watermark, or null if never reset */
    function room_trophy_reset_at(mysqli $conn, int $roomId): ?string
    {
        if ($roomId <= 0) {
            return null;
        }
        room_trophy_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT trophy_reset_at FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $v = trim((string) ($row['trophy_reset_at'] ?? ''));
        return $v !== '' && $v !== '0000-00-00 00:00:00' ? $v : null;
    }
}

if (!function_exists('room_trophy_sql_since')) {
    /**
     * SQL fragment: gifts count toward trophy only after last reset.
     * Example: " AND created_at >= '2026-09-14 00:00:00'"
     */
    function room_trophy_sql_since(mysqli $conn, int $roomId, string $createdAtExpr = 'created_at'): string
    {
        $at = room_trophy_reset_at($conn, $roomId);
        if ($at === null) {
            return '';
        }
        return ' AND ' . $createdAtExpr . " >= '" . $conn->real_escape_string($at) . "'";
    }
}
