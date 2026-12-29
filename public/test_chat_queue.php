<?php
/**
 * TEST CHAT QUEUE
 * Simple test script to verify queue system is working
 */

$queue_dir = __DIR__ . '/chat_websocket_queue';

echo "🧪 Testing Chat Queue System\n";
echo "============================\n\n";

// Check if queue directory exists
if (!is_dir($queue_dir)) {
    echo "❌ Queue directory does not exist: $queue_dir\n";
    echo "   Creating it now...\n";
    if (!mkdir($queue_dir, 0755, true)) {
        echo "   ❌ Failed to create queue directory\n";
        exit(1);
    }
    echo "   ✅ Created queue directory\n";
} else {
    echo "✅ Queue directory exists: $queue_dir\n";
}

// Check permissions
if (!is_writable($queue_dir)) {
    echo "❌ Queue directory is not writable\n";
    exit(1);
} else {
    echo "✅ Queue directory is writable\n";
}

// List existing queue files
$files = glob($queue_dir . '/broadcast_*.json');
echo "\n📁 Existing queue files: " . count($files) . "\n";
if (count($files) > 0) {
    foreach ($files as $file) {
        $age = time() - filemtime($file);
        echo "   - " . basename($file) . " (age: {$age}s)\n";
        $content = file_get_contents($file);
        $data = json_decode($content, true);
        if ($data && isset($data['event']) && isset($data['data']['receiver_id'])) {
            echo "     Event: {$data['event']}, Receiver: {$data['data']['receiver_id']}\n";
        }
    }
} else {
    echo "   (no files)\n";
}

// Test creating a queue file
echo "\n🧪 Creating test queue file...\n";
$test_file = $queue_dir . '/broadcast_' . time() . '_test.json';
$test_data = [
    'event' => 'chat:message',
    'data' => [
        'message_id' => 999,
        'sender_id' => 1928798,
        'receiver_id' => 1928800,
        'message_type' => 'text',
        'message' => 'Test message',
        'created_at' => date('Y-m-d H:i:s')
    ],
    'timestamp' => time(),
    'created_at' => date('Y-m-d H:i:s')
];

if (file_put_contents($test_file, json_encode($test_data)) !== false) {
    echo "✅ Test queue file created: " . basename($test_file) . "\n";
    echo "   You should see this file processed by the WebSocket server\n";
    echo "   Check WebSocket server logs for: '📬 Processing queued event'\n";
} else {
    echo "❌ Failed to create test queue file\n";
    exit(1);
}

echo "\n✅ Test completed!\n";
echo "\nNext steps:\n";
echo "1. Check WebSocket server logs to see if it processes the test file\n";
echo "2. If user 1928800 is connected, they should receive the test message\n";
echo "3. The test file will be deleted after processing\n";
?>
