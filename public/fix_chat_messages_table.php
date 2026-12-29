<?php
/**
 * FIX CHAT MESSAGES TABLE
 * Quick fix to add missing receiver_id column to chat_messages table
 * Run this if you get "Unknown column 'receiver_id'" error
 */

include 'config.php';

echo "🔧 Fixing chat_messages table...\n\n";

try {
    // Check if table exists
    $table_check = $conn->query("SHOW TABLES LIKE 'chat_messages'");
    if ($table_check->num_rows === 0) {
        echo "❌ chat_messages table does not exist.\n";
        echo "💡 Please run chat_database_setup.php first to create all tables.\n";
        exit;
    }
    
    echo "✅ chat_messages table exists\n";
    
    // Check for receiver_id column
    $col_check = $conn->query("SHOW COLUMNS FROM chat_messages LIKE 'receiver_id'");
    if ($col_check->num_rows > 0) {
        echo "✅ receiver_id column already exists\n";
        echo "✅ No fix needed!\n";
    } else {
        echo "📝 Adding receiver_id column...\n";
        
        // Add receiver_id column after sender_id
        $alter_query = "ALTER TABLE chat_messages ADD COLUMN receiver_id INT NOT NULL AFTER sender_id";
        if ($conn->query($alter_query)) {
            echo "✅ receiver_id column added successfully\n";
            
            // Add index
            $conn->query("ALTER TABLE chat_messages ADD INDEX idx_receiver_id (receiver_id)");
            echo "✅ Index added\n";
            
            // Add foreign key if users table exists
            $users_table = $conn->query("SHOW TABLES LIKE 'users'");
            if ($users_table->num_rows > 0) {
                try {
                    $conn->query("ALTER TABLE chat_messages ADD FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE");
                    echo "✅ Foreign key added\n";
                } catch (Exception $e) {
                    echo "⚠️ Could not add foreign key (may already exist): " . $e->getMessage() . "\n";
                }
            }
            
            echo "\n🎉 Fix completed successfully!\n";
        } else {
            echo "❌ Error adding column: " . $conn->error . "\n";
        }
    }
    
    // Check and fix chatroom_id column
    echo "\n📝 Checking chatroom_id column...\n";
    $col_check = $conn->query("SHOW COLUMNS FROM chat_messages WHERE Field = 'chatroom_id'");
    if ($col_check->num_rows > 0) {
        $col_info = $col_check->fetch_assoc();
        if ($col_info['Null'] === 'NO' && $col_info['Default'] === null) {
            echo "   Making chatroom_id nullable...\n";
            if ($conn->query("ALTER TABLE chat_messages MODIFY COLUMN chatroom_id INT DEFAULT NULL")) {
                echo "   ✅ chatroom_id is now nullable\n";
            } else {
                echo "   ❌ Error: " . $conn->error . "\n";
            }
        } else {
            echo "   ✅ chatroom_id is already nullable\n";
        }
    } else {
        echo "   Adding chatroom_id column (nullable)...\n";
        if ($conn->query("ALTER TABLE chat_messages ADD COLUMN chatroom_id INT DEFAULT NULL COMMENT 'Optional: for group chats' AFTER receiver_id")) {
            $conn->query("ALTER TABLE chat_messages ADD INDEX idx_chatroom_id (chatroom_id)");
            echo "   ✅ chatroom_id column added\n";
        } else {
            echo "   ❌ Error: " . $conn->error . "\n";
        }
    }
    
    // Check for other required columns
    echo "\n📝 Checking other required columns...\n";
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
            if ($conn->query("ALTER TABLE chat_messages ADD COLUMN $col_name $col_def")) {
                echo "   ✅ $col_name added\n";
            } else {
                echo "   ❌ Error adding $col_name: " . $conn->error . "\n";
            }
        } else {
            echo "   ✅ $col_name exists\n";
        }
    }
    
} catch (Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
}

$conn->close();
?>
