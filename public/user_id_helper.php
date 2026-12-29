<?php

/**
 * Generate user IDs in the format:
 *   50010001, 10010001, 70023456
 * Structure: [3-digit prefix][5-digit suffix]
 *   prefix: random from configured list (100, 500, etc.)
 *   suffix: random number from 10001 to 99999
 */
function generate_formatted_user_id(mysqli $conn, int $maxAttempts = 60): int|false
{
    $prefixes = [100, 200, 300, 500, 600, 700, 800, 900];

    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        $prefix = $prefixes[random_int(0, count($prefixes) - 1)];
        $suffix = random_int(10001, 99999);
        $candidate = ($prefix * 100000) + $suffix;

        if ($candidate < 10000000) {
            continue;
        }

        if (!is_formatted_user_id_available($conn, $candidate)) {
            continue;
        }

        return $candidate;
    }

    return false;
}

function is_formatted_user_id_available(mysqli $conn, $candidate): bool
{
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ss', $candidate, $candidate);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    return !$exists;
}

function sync_users_auto_increment(mysqli $conn, int $assignedId): void
{
    $next = $assignedId + 1;
    $result = $conn->query("SHOW TABLE STATUS LIKE 'users'");
    if (!$result) {
        return;
    }

    $status = $result->fetch_assoc();
    $current = (int) ($status['Auto_increment'] ?? 0);
    if ($next > $current) {
        $conn->query('ALTER TABLE users AUTO_INCREMENT = ' . $next);
    }
}

/** @deprecated Use generate_formatted_user_id() */
function generate_unique_user_id(mysqli $conn, int $maxAttempts = 60): int|false
{
    return generate_formatted_user_id($conn, $maxAttempts);
}
