<?php
/**
 * One-time migration: unique non-empty 1:1 chat sessions.
 *
 * - Deletes chatrooms with zero messages
 * - Merges duplicate rooms / conversations for the same canonical peer pair
 * - Adds UNIQUE (user1_id, user2_id) on chatrooms when possible
 *
 * Usage: php migrate_chat_unique_sessions.php
 */
include __DIR__ . '/config.php';
require_once __DIR__ . '/chat_realtime_helper.php';

header('Content-Type: text/plain; charset=utf-8');

echo "Migrating 1:1 chat sessions (dedupe + drop empties)...\n\n";

try {
    if (!$conn || $conn->connect_error) {
        throw new Exception('Database connection failed');
    }

    $result = chat_cleanup_empty_and_duplicate_sessions($conn);

    echo "✅ Empty chatrooms deleted: {$result['empty_chatrooms_deleted']}\n";
    echo "✅ Twin groups merged: {$result['twin_groups_merged']}\n";
    echo "✅ Empty conversations deleted: {$result['empty_conversations_deleted']}\n";
    echo ($result['unique_pair_ok'] ? '✅' : '⚠️')
        . ' unique_pair index on chatrooms: '
        . ($result['unique_pair_ok'] ? "OK\n" : "FAILED (resolve remaining duplicates and re-run)\n");

    echo "\n🎉 Chat session migration complete.\n";
    echo "Restart chat WebSocket servers if they cache schema/queries.\n";
} catch (Throwable $e) {
    echo '❌ ' . $e->getMessage() . "\n";
    exit(1);
}
