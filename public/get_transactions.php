<?php
include 'config.php';
header('Content-Type: application/json');

$merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : 0;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;

if ($merchant_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid merchant_id is required"
    ]);
    exit;
}

try {
    $stmt = $conn->prepare("
        SELECT 
            ct.*,
            s.username as sender_name,
            r.username as receiver_name,
            CASE 
                WHEN s.merchant = 1 AND r.merchant = 0 THEN 'merchant_to_user'
                WHEN s.merchant = 1 AND r.merchant = 1 THEN 'merchant_to_merchant'
                WHEN s.id = ? AND r.id != s.id THEN 'merchant_to_user'
                ELSE 'other'
            END as transaction_type_dynamic
        FROM coin_transactions ct
        LEFT JOIN users s ON ct.sender_id = s.id
        LEFT JOIN users r ON ct.receiver_id = r.id
        WHERE ct.sender_id = ? OR ct.receiver_id = ?
        ORDER BY ct.created_at DESC
        LIMIT ?
    ");
    $stmt->bind_param("iiii", $merchant_id, $merchant_id, $merchant_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "transactions" => $transactions,
        "count" => count($transactions)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => $e->getMessage()
    ]);
}
?>



































