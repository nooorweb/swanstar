<?php
/**
 * One-time migration: WhatsApp-style delivery/read receipts on chat_messages.
 * Adds delivery_status, delivered_at, read_at and backfills from is_read.
 *
 * Usage: php migrate_chat_delivery_receipts.php
 */
include __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "Migrating chat_messages delivery receipts...\n\n";

try {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_messages'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        echo "❌ chat_messages table does not exist. Run chat_database_setup.php first.\n";
        exit(1);
    }

    $columns = [
        'delivery_status' => "ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent'",
        'delivered_at' => 'DATETIME NULL DEFAULT NULL',
        'read_at' => 'DATETIME NULL DEFAULT NULL',
    ];

    foreach ($columns as $name => $def) {
        $col = $conn->query("SHOW COLUMNS FROM chat_messages LIKE '" . $conn->real_escape_string($name) . "'");
        if ($col && $col->num_rows > 0) {
            echo "✅ {$name} already exists\n";
            continue;
        }
        $after = $name === 'delivery_status' ? 'is_read' : (
            $name === 'delivered_at' ? 'delivery_status' : 'delivered_at'
        );
        $sql = "ALTER TABLE chat_messages ADD COLUMN {$name} {$def} AFTER {$after}";
        if ($conn->query($sql)) {
            echo "✅ Added {$name}\n";
        } else {
            echo "❌ Failed to add {$name}: {$conn->error}\n";
            exit(1);
        }
    }

    // Index for undelivered lookups
    $idx = $conn->query("SHOW INDEX FROM chat_messages WHERE Key_name = 'idx_delivery_status'");
    if (!$idx || $idx->num_rows === 0) {
        if ($conn->query('ALTER TABLE chat_messages ADD INDEX idx_delivery_status (delivery_status)')) {
            echo "✅ Added idx_delivery_status\n";
        } else {
            echo "⚠️ Could not add idx_delivery_status: {$conn->error}\n";
        }
    } else {
        echo "✅ idx_delivery_status exists\n";
    }

    // Backfill: already-read messages → read
    $backfillRead = $conn->query("
        UPDATE chat_messages
        SET delivery_status = 'read',
            read_at = COALESCE(read_at, updated_at, created_at),
            delivered_at = COALESCE(delivered_at, updated_at, created_at)
        WHERE is_read = 1
          AND (delivery_status IS NULL OR delivery_status IN ('sent', 'delivered'))
    ");
    if ($backfillRead) {
        echo "✅ Backfilled read receipts: {$conn->affected_rows} row(s)\n";
    } else {
        echo "⚠️ Read backfill skipped: {$conn->error}\n";
    }

    echo "\n🎉 Delivery receipts migration complete.\n";
    echo "Restart the chat WebSocket server so column caches refresh.\n";
} catch (Throwable $e) {
    echo '❌ ' . $e->getMessage() . "\n";
    exit(1);
}
