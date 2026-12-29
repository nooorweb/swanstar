<?php
include 'config.php';
header('Content-Type: application/json');

$merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : 0;

if ($merchant_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid merchant_id is required"
    ]);
    exit;
}

try {
    // Get users who received coins from this merchant (without transaction_type check)
    $stmt = $conn->prepare("
        SELECT 
            ct.receiver_id as user_id,
            u.username,
            SUM(ct.gold_coins_sent) as total_received,
            MAX(ct.created_at) as last_transaction,
            COUNT(ct.id) as transaction_count
        FROM coin_transactions ct
        LEFT JOIN users u ON ct.receiver_id = u.id
        WHERE ct.sender_id = ? 
          AND ct.receiver_id != ct.sender_id  -- Exclude self-transfers
        GROUP BY ct.receiver_id, u.username
        ORDER BY total_received DESC
    ");
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    $total_users = 0;
    $total_coins = 0;
    
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
        $total_users++;
        $total_coins += $row['total_received'];
    }
    
    echo json_encode([
        "status" => "success",
        "users" => $users,
        "total" => $total_users,
        "total_coins_distributed" => $total_coins
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => $e->getMessage()
    ]);
}
?>