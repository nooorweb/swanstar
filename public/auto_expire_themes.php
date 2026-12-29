<?php
/**
 * AUTO EXPIRE THEMES SCRIPT
 * This script should be run via cron job daily to expire themes after their validity period
 * 
 * Cron job example (run daily at midnight):
 * 0 0 * * * /usr/bin/php /var/www/swanstar/public/auto_expire_themes.php
 */

require_once 'config.php';

echo "Starting theme expiration process...\n";

// Get all active purchases that have expired
$expired_purchases_query = "
    SELECT id, user_id, theme_id, room_id, expires_at 
    FROM room_theme_purchases 
    WHERE is_active = 1 AND expires_at <= NOW()
";

$result = $conn->query($expired_purchases_query);
$expired_count = 0;

if ($result && $result->num_rows > 0) {
    $conn->begin_transaction();
    
    try {
        while ($row = $result->fetch_assoc()) {
            $purchase_id = $row['id'];
            $room_id = $row['room_id'];
            
            // Deactivate purchase
            $deactivate_purchase = $conn->prepare("
                UPDATE room_theme_purchases 
                SET is_active = 0 
                WHERE id = ?
            ");
            $deactivate_purchase->bind_param("i", $purchase_id);
            $deactivate_purchase->execute();
            $deactivate_purchase->close();
            
            // Deactivate active theme for room
            $deactivate_active = $conn->prepare("
                UPDATE room_active_themes 
                SET is_active = 0 
                WHERE room_id = ? AND purchase_id = ? AND is_active = 1
            ");
            $deactivate_active->bind_param("ii", $room_id, $purchase_id);
            $deactivate_active->execute();
            $deactivate_active->close();
            
            // Update purchase history
            $update_history = $conn->prepare("
                UPDATE theme_purchase_history 
                SET expired_at = NOW() 
                WHERE user_id = ? AND theme_id = ? AND room_id = ? 
                AND expired_at IS NULL
                ORDER BY purchased_at DESC LIMIT 1
            ");
            $update_history->bind_param("iii", $row['user_id'], $row['theme_id'], $row['room_id']);
            $update_history->execute();
            $update_history->close();
            
            $expired_count++;
            echo "Expired purchase ID: $purchase_id for room ID: $room_id\n";
        }
        
        $conn->commit();
        echo "Successfully expired $expired_count theme purchases.\n";
        
    } catch (Exception $e) {
        $conn->rollback();
        echo "Error expiring themes: " . $e->getMessage() . "\n";
        exit(1);
    }
} else {
    echo "No expired themes found.\n";
}

// Also clean up expired active themes that might not have been caught
$cleanup_query = "
    UPDATE room_active_themes 
    SET is_active = 0 
    WHERE is_active = 1 AND expires_at <= NOW()
";

$cleanup_result = $conn->query($cleanup_query);
if ($cleanup_result) {
    $cleaned = $conn->affected_rows;
    echo "Cleaned up $cleaned expired active room themes.\n";
}

echo "Theme expiration process completed.\n";

?>
