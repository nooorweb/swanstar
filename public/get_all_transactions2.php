<?php
include 'config.php';

header('Content-Type: application/json');

try {
    // Get filters from request
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 1000;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    $merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : null;
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;

    // Build query
    $query = "SELECT 
                t.*,
                u_sender.merchant as sender_is_merchant,
                u_receiver.merchant as receiver_is_merchant
              FROM coin_transactions t
              LEFT JOIN users u_sender ON t.sender_id = u_sender.id
              LEFT JOIN users u_receiver ON t.receiver_id = u_receiver.id
              WHERE 1=1";
    
    $params = [];
    
    if ($merchant_id) {
        $query .= " AND (t.sender_id = ? OR t.receiver_id = ?)";
        $params[] = $merchant_id;
        $params[] = $merchant_id;
    }
    
    if ($user_id) {
        $query .= " AND (t.sender_id = ? OR t.receiver_id = ?)";
        $params[] = $user_id;
        $params[] = $user_id;
    }
    
    $query .= " ORDER BY t.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;

    // Prepare and execute statement
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }
    
    // Bind parameters
    $types = str_repeat('i', count($params));
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    $result = $stmt->get_result();
    $transactions = [];
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    // Get total count for stats
    $countQuery = "SELECT COUNT(*) as total FROM coin_transactions";
    if ($merchant_id) {
        $countQuery .= " WHERE sender_id = $merchant_id OR receiver_id = $merchant_id";
    }
    $countResult = $conn->query($countQuery);
    $total = $countResult->fetch_assoc()['total'];
    
    // Get merchant stats
    $merchantQuery = "SELECT COUNT(DISTINCT id) as total_merchants FROM users WHERE merchant = 1";
    $merchantResult = $conn->query($merchantQuery);
    $merchantStats = $merchantResult->fetch_assoc();
    
    // Get total coins
    $coinsQuery = "SELECT SUM(gold_coins_sent) as total_coins FROM coin_transactions";
    if ($merchant_id) {
        $coinsQuery .= " WHERE sender_id = $merchant_id OR receiver_id = $merchant_id";
    }
    $coinsResult = $conn->query($coinsQuery);
    $coinsStats = $coinsResult->fetch_assoc();
    
    echo json_encode([
        'status' => 'success',
        'transactions' => $transactions,
        'total' => $total,
        'stats' => [
            'total_transactions' => $total,
            'total_coins' => $coinsStats['total_coins'] ?? 0,
            'total_merchants' => $merchantStats['total_merchants'] ?? 0
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}
?>






