<?php
/**
 * RESET USERS TABLE AUTO INCREMENT ID
 * This script resets the auto_increment value for the users table
 * to start from a 7-digit number (1000000 or next available)
 * 
 * Usage: Run this file directly in browser or via command line
 * 
 * WARNING: This will change the auto_increment value. Make sure to backup your database first!
 */

include 'config.php';

// Set content type for browser viewing
header('Content-Type: text/html; charset=utf-8');

// Safety confirmation (set to false to skip confirmation)
$require_confirmation = true;

echo "<!DOCTYPE html>
<html>
<head>
    <title>Reset Users Auto Increment ID</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 10px; }
        .info { background: #e3f2fd; padding: 15px; border-left: 4px solid #2196F3; margin: 15px 0; border-radius: 4px; }
        .success { background: #e8f5e9; padding: 15px; border-left: 4px solid #4CAF50; margin: 15px 0; border-radius: 4px; }
        .warning { background: #fff3e0; padding: 15px; border-left: 4px solid #FF9800; margin: 15px 0; border-radius: 4px; }
        .error { background: #ffebee; padding: 15px; border-left: 4px solid #f44336; margin: 15px 0; border-radius: 4px; }
        .code { background: #f5f5f5; padding: 10px; border-radius: 4px; font-family: monospace; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background-color: #4CAF50; color: white; }
        tr:hover { background-color: #f5f5f5; }
        .btn { background: #4CAF50; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-block; margin: 10px 5px; }
        .btn:hover { background: #45a049; }
        .btn-danger { background: #f44336; }
        .btn-danger:hover { background: #da190b; }
    </style>
</head>
<body>
<div class='container'>";

try {
    // Check database connection
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    echo "<h1>Reset Users Table Auto Increment ID</h1>";
    
    // Get current auto_increment value
    $auto_increment_query = "SHOW TABLE STATUS LIKE 'users'";
    $result = $conn->query($auto_increment_query);
    
    if (!$result) {
        throw new Exception("Failed to get table status: " . $conn->error);
    }
    
    $table_status = $result->fetch_assoc();
    $current_auto_increment = intval($table_status['Auto_increment'] ?? 0);
    
    // Get highest ID in users table
    $max_id_query = "SELECT MAX(id) as max_id FROM users";
    $max_result = $conn->query($max_id_query);
    
    if (!$max_result) {
        throw new Exception("Failed to get max ID: " . $conn->error);
    }
    
    $max_id_row = $max_result->fetch_assoc();
    $max_id = intval($max_id_row['max_id'] ?? 0);
    
    // Get total user count
    $count_query = "SELECT COUNT(*) as total FROM users";
    $count_result = $conn->query($count_query);
    $count_row = $count_result->fetch_assoc();
    $total_users = intval($count_row['total'] ?? 0);
    
    // Display current status
    echo "<div class='info'>";
    echo "<h2>Current Status</h2>";
    echo "<table>";
    echo "<tr><th>Property</th><th>Value</th></tr>";
    echo "<tr><td>Current Auto Increment Value</td><td><strong>" . number_format($current_auto_increment) . "</strong></td></tr>";
    echo "<tr><td>Highest User ID</td><td><strong>" . number_format($max_id) . "</strong></td></tr>";
    echo "<tr><td>Total Users</td><td><strong>" . number_format($total_users) . "</strong></td></tr>";
    echo "<tr><td>Digits in Auto Increment</td><td><strong>" . strlen((string)$current_auto_increment) . " digits</strong></td></tr>";
    echo "</table>";
    echo "</div>";
    
    // Check if reset is needed
    $needs_reset = false;
    $target_value = 0;
    
    if ($current_auto_increment > 9999999) {
        $needs_reset = true;
        // Set target to next 7-digit number after max_id, or 1000000 if max_id is less
        if ($max_id < 1000000) {
            $target_value = 1000000;
        } else {
            // Find next 7-digit number (ensure it's at least max_id + 1)
            $target_value = max(1000000, $max_id + 1);
            // Ensure it's exactly 7 digits
            if ($target_value > 9999999) {
                $target_value = 9999999; // Maximum 7-digit number
            }
        }
    } else {
        echo "<div class='success'>";
        echo "<h2>✓ No Reset Needed</h2>";
        echo "<p>The auto_increment value is already within 7 digits (" . number_format($current_auto_increment) . ").</p>";
        echo "<p>Current value is acceptable. No changes needed.</p>";
        echo "</div>";
    }
    
    // If reset is needed, show options
    if ($needs_reset) {
        echo "<div class='warning'>";
        echo "<h2>⚠ Reset Required</h2>";
        echo "<p>The auto_increment value (" . number_format($current_auto_increment) . ") exceeds 7 digits.</p>";
        echo "<p><strong>Proposed new auto_increment value:</strong> <span style='color: #4CAF50; font-size: 18px;'>" . number_format($target_value) . "</span></p>";
        echo "<p>This will ensure new users get IDs starting from this 7-digit number.</p>";
        echo "</div>";
        
        // Check if confirmation is required
        if ($require_confirmation && !isset($_GET['confirm'])) {
            echo "<div class='warning'>";
            echo "<h3>⚠ Confirmation Required</h3>";
            echo "<p>To proceed with the reset, click the button below:</p>";
            echo "<a href='?confirm=yes' class='btn btn-danger' onclick='return confirm(\"Are you sure you want to reset the auto_increment? This action cannot be undone!\")'>Reset Auto Increment</a>";
            echo "<a href='?' class='btn'>Cancel</a>";
            echo "</div>";
        } else {
            // Perform the reset
            if (isset($_GET['confirm']) && $_GET['confirm'] === 'yes') {
                $reset_query = "ALTER TABLE users AUTO_INCREMENT = " . intval($target_value);
                
                if ($conn->query($reset_query)) {
                    // Verify the change
                    $verify_result = $conn->query($auto_increment_query);
                    $verify_status = $verify_result->fetch_assoc();
                    $new_auto_increment = intval($verify_status['Auto_increment'] ?? 0);
                    
                    echo "<div class='success'>";
                    echo "<h2>✓ Reset Successful!</h2>";
                    echo "<table>";
                    echo "<tr><th>Property</th><th>Before</th><th>After</th></tr>";
                    echo "<tr><td>Auto Increment Value</td><td>" . number_format($current_auto_increment) . "</td><td><strong style='color: #4CAF50;'>" . number_format($new_auto_increment) . "</strong></td></tr>";
                    echo "</table>";
                    echo "<p><strong>Next new user will get ID:</strong> " . number_format($new_auto_increment) . "</p>";
                    echo "</div>";
                    
                    echo "<div class='info'>";
                    echo "<h3>What was done:</h3>";
                    echo "<p>The auto_increment value has been reset from <strong>" . number_format($current_auto_increment) . "</strong> to <strong>" . number_format($new_auto_increment) . "</strong>.</p>";
                    echo "<p>All existing user IDs remain unchanged. Only the next ID to be assigned has been updated.</p>";
                    echo "</div>";
                } else {
                    throw new Exception("Failed to reset auto_increment: " . $conn->error);
                }
            }
        }
    }
    
    // Show SQL command for reference
    if ($needs_reset && $target_value > 0) {
        echo "<div class='info'>";
        echo "<h3>SQL Command (for reference):</h3>";
        echo "<div class='code'>ALTER TABLE users AUTO_INCREMENT = " . $target_value . ";</div>";
        echo "</div>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>";
    echo "<h2>✗ Error</h2>";
    echo "<p><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><strong>File:</strong> " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p><strong>Line:</strong> " . htmlspecialchars($e->getLine()) . "</p>";
    echo "</div>";
    
    error_log("reset_users_auto_increment.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
}

echo "</div></body></html>";

// Close connection
if (isset($conn)) {
    $conn->close();
}
?>
