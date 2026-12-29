<?php
include 'config.php';
header('Content-Type: application/json');

try {
    // Total merchants
    $stmt1 = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE merchant = 1");
    $stmt1->execute();
    $total_merchants = $stmt1->get_result()->fetch_assoc()['total'];
    
    // Total merchant coins
    $stmt2 = $conn->prepare("SELECT SUM(merchant_coins) as total FROM users WHERE merchant = 1");
    $stmt2->execute();
    $total_coins = $stmt2->get_result()->fetch_assoc()['total'] ?? 0;
    
    // Total coins distributed
    $stmt3 = $conn->prepare("
        SELECT SUM(gold_coins_sent) as total 
        FROM coin_transactions 
        WHERE transaction_type = 'merchant_to_user'
    ");
    $stmt3->execute();
    $total_distributed = $stmt3->get_result()->fetch_assoc()['total'] ?? 0;
    
    // Total transactions
    $stmt4 = $conn->prepare("SELECT COUNT(*) as total FROM coin_transactions");
    $stmt4->execute();
    $total_transactions = $stmt4->get_result()->fetch_assoc()['total'];
    
    echo json_encode([
        "status" => "success",
        "total_merchants" => $total_merchants,
        "total_merchant_coins" => $total_coins,
        "total_coins_distributed" => $total_distributed,
        "total_transactions" => $total_transactions
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => $e->getMessage()
    ]);
}
?>