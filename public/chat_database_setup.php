<?php
/**
 * CHAT SYSTEM DATABASE SETUP
 * Creates all necessary tables for the chat system
 * Run this file once to set up the database tables
 */

include 'config.php';

echo "🚀 Starting Chat System Database Setup...\n\n";

// Table 1: Chat Messages
$create_chat_messages = "
    CREATE TABLE IF NOT EXISTS chat_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        chatroom_id INT DEFAULT NULL COMMENT 'Optional: for group chats',
        message_type ENUM('text', 'image', 'voice') DEFAULT 'text',
        message TEXT,
        media_url TEXT,
        media_duration INT DEFAULT NULL COMMENT 'Duration in seconds for voice messages',
        file_size INT DEFAULT NULL COMMENT 'File size in bytes',
        is_read TINYINT(1) DEFAULT 0,
        delivery_status ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent',
        delivered_at DATETIME NULL DEFAULT NULL,
        read_at DATETIME NULL DEFAULT NULL,
        is_deleted TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_sender_id (sender_id),
        INDEX idx_receiver_id (receiver_id),
        INDEX idx_chatroom_id (chatroom_id),
        INDEX idx_created_at (created_at),
        INDEX idx_is_read (is_read),
        INDEX idx_delivery_status (delivery_status),
        INDEX idx_message_type (message_type),
        FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

// Table 2: Chat Conversations (to track conversation metadata)
$create_chat_conversations = "
    CREATE TABLE IF NOT EXISTS chat_conversations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user1_id INT NOT NULL,
        user2_id INT NOT NULL,
        last_message_id INT DEFAULT NULL,
        last_message_at TIMESTAMP NULL,
        user1_unread_count INT DEFAULT 0,
        user2_unread_count INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_conversation (user1_id, user2_id),
        INDEX idx_user1_id (user1_id),
        INDEX idx_user2_id (user2_id),
        INDEX idx_last_message_at (last_message_at),
        FOREIGN KEY (user1_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (user2_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (last_message_id) REFERENCES chat_messages(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

// Table 3: Chat Message Status (for delivery/read receipts)
$create_chat_message_status = "
    CREATE TABLE IF NOT EXISTS chat_message_status (
        id INT AUTO_INCREMENT PRIMARY KEY,
        message_id INT NOT NULL,
        user_id INT NOT NULL,
        status ENUM('sent', 'delivered', 'read') DEFAULT 'sent',
        status_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_message_id (message_id),
        INDEX idx_user_id (user_id),
        INDEX idx_status (status),
        FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

// Table 4: Chat Blocked Users
$create_chat_blocked_users = "
    CREATE TABLE IF NOT EXISTS chat_blocked_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        blocked_user_id INT NOT NULL,
        blocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_block (user_id, blocked_user_id),
        INDEX idx_user_id (user_id),
        INDEX idx_blocked_user_id (blocked_user_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (blocked_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

try {
    // Create chat_messages table
    echo "📝 Creating chat_messages table...\n";
    if ($conn->query($create_chat_messages)) {
        echo "✅ chat_messages table created successfully\n";
    } else {
        echo "⚠️ chat_messages table may already exist: " . $conn->error . "\n";
    }
    
    // Check and add missing columns if table exists
    $table_exists = $conn->query("SHOW TABLES LIKE 'chat_messages'");
    if ($table_exists->num_rows > 0) {
        echo "📝 Checking chat_messages table structure...\n";
        
        // Check for receiver_id column
        $col_check = $conn->query("SHOW COLUMNS FROM chat_messages LIKE 'receiver_id'");
        if ($col_check->num_rows === 0) {
            echo "   Adding missing receiver_id column...\n";
            $conn->query("ALTER TABLE chat_messages ADD COLUMN receiver_id INT NOT NULL AFTER sender_id");
            $conn->query("ALTER TABLE chat_messages ADD INDEX idx_receiver_id (receiver_id)");
            $conn->query("ALTER TABLE chat_messages ADD FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE");
            echo "   ✅ receiver_id column added\n";
        }
        
        // Check for chatroom_id column (make it nullable if exists and is NOT NULL)
        $col_check = $conn->query("SHOW COLUMNS FROM chat_messages WHERE Field = 'chatroom_id'");
        if ($col_check->num_rows > 0) {
            $col_info = $col_check->fetch_assoc();
            if ($col_info['Null'] === 'NO' && $col_info['Default'] === null) {
                echo "   Making chatroom_id nullable...\n";
                $conn->query("ALTER TABLE chat_messages MODIFY COLUMN chatroom_id INT DEFAULT NULL");
                echo "   ✅ chatroom_id is now nullable\n";
            }
        } else {
            // Add chatroom_id if it doesn't exist
            echo "   Adding chatroom_id column...\n";
            $conn->query("ALTER TABLE chat_messages ADD COLUMN chatroom_id INT DEFAULT NULL COMMENT 'Optional: for group chats' AFTER receiver_id");
            $conn->query("ALTER TABLE chat_messages ADD INDEX idx_chatroom_id (chatroom_id)");
            echo "   ✅ chatroom_id column added\n";
        }
        
        // Check for other required columns
        $required_columns = [
            'message_type' => "ENUM('text', 'image', 'voice') DEFAULT 'text'",
            'media_url' => 'TEXT',
            'media_duration' => 'INT DEFAULT NULL',
            'file_size' => 'INT DEFAULT NULL',
            'is_read' => 'TINYINT(1) DEFAULT 0',
            'delivery_status' => "ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent'",
            'delivered_at' => 'DATETIME NULL DEFAULT NULL',
            'read_at' => 'DATETIME NULL DEFAULT NULL',
            'is_deleted' => 'TINYINT(1) DEFAULT 0'
        ];
        
        foreach ($required_columns as $col_name => $col_def) {
            $col_check = $conn->query("SHOW COLUMNS FROM chat_messages LIKE '$col_name'");
            if ($col_check->num_rows === 0) {
                echo "   Adding missing $col_name column...\n";
                $conn->query("ALTER TABLE chat_messages ADD COLUMN $col_name $col_def");
                echo "   ✅ $col_name column added\n";
            }
        }
    }
    
    // Create chat_conversations table
    echo "\n📝 Creating chat_conversations table...\n";
    if ($conn->query($create_chat_conversations)) {
        echo "✅ chat_conversations table created successfully\n";
    } else {
        echo "❌ Error creating chat_conversations: " . $conn->error . "\n";
    }
    
    // Create chat_message_status table
    echo "\n📝 Creating chat_message_status table...\n";
    if ($conn->query($create_chat_message_status)) {
        echo "✅ chat_message_status table created successfully\n";
    } else {
        echo "❌ Error creating chat_message_status: " . $conn->error . "\n";
    }
    
    // Create chat_blocked_users table
    echo "\n📝 Creating chat_blocked_users table...\n";
    if ($conn->query($create_chat_blocked_users)) {
        echo "✅ chat_blocked_users table created successfully\n";
    } else {
        echo "❌ Error creating chat_blocked_users: " . $conn->error . "\n";
    }
    
    echo "\n🎉 Chat System Database Setup Completed!\n";
    echo "✅ All tables are ready to use.\n";
    
} catch (Exception $e) {
    echo "\n❌ Error during setup: " . $e->getMessage() . "\n";
}

$conn->close();
?>
