<?php
include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    // Check database connection
    if (!$conn || $conn->connect_error) {
        throw new Exception("Database connection failed");
    }
    
    // Ensure table exists (just in case)
    $conn->query("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(50) PRIMARY KEY,
            setting_value TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $stmt = $conn->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'privacy_policy'");
    $stmt->execute();
    $result = $stmt->get_result();
    
    $policy = '';
    if ($row = $result->fetch_assoc()) {
        $policy = $row['setting_value'];
    }
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "policy" => $policy
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>
