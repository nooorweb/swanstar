<?php
/**
 * Migration: Add last_read_at timestamps to chat_conversations.
 * Persists read state so unread badges stay 0 after app restart.
 *
 * Usage: php migrate_chat_last_read_at.php
 */
include __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "Migrating chat_conversations last_read_at columns...\n\n";

try {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_conversations'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        echo "❌ chat_conversations table does not exist.\n";
        exit(1);
    }

    $columns = [
        'user1_last_read_at' => [
            'def' => 'TIMESTAMP NULL DEFAULT NULL',
            'after' => 'user2_unread_count',
        ],
        'user2_last_read_at' => [
            'def' => 'TIMESTAMP NULL DEFAULT NULL',
            'after' => 'user1_last_read_at',
        ],
    ];

    foreach ($columns as $name => $spec) {
        $col = $conn->query("SHOW COLUMNS FROM chat_conversations LIKE '" . $conn->real_escape_string($name) . "'");
        if ($col && $col->num_rows > 0) {
            echo "✅ {$name} already exists\n";
            continue;
        }
        $sql = "ALTER TABLE chat_conversations ADD COLUMN {$name} {$spec['def']} AFTER {$spec['after']}";
        if ($conn->query($sql)) {
            echo "✅ Added {$name}\n";
        } else {
            echo "❌ Failed to add {$name}: {$conn->error}\n";
            exit(1);
        }
    }

    // Backfill: if unread_count is 0, anchor last_read_at to latest activity so old chats stay read
    $backfill1 = $conn->query("
        UPDATE chat_conversations
        SET user1_last_read_at = COALESCE(last_message_at, updated_at, created_at, NOW())
        WHERE user1_unread_count = 0 AND user1_last_read_at IS NULL
    ");
    if ($backfill1) {
        echo "✅ Backfilled user1_last_read_at: {$conn->affected_rows} row(s)\n";
    }

    $backfill2 = $conn->query("
        UPDATE chat_conversations
        SET user2_last_read_at = COALESCE(last_message_at, updated_at, created_at, NOW())
        WHERE user2_unread_count = 0 AND user2_last_read_at IS NULL
    ");
    if ($backfill2) {
        echo "✅ Backfilled user2_last_read_at: {$conn->affected_rows} row(s)\n";
    }

    echo "\n🎉 chat_conversations last_read_at migration complete.\n";
} catch (Throwable $e) {
    echo '❌ ' . $e->getMessage() . "\n";
    exit(1);
}
