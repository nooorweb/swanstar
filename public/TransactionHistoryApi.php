<?php
/**
 * TRANSACTION HISTORY API
 * Retrieves coin transaction history for users
 * Endpoint: transaction_history.php
 * Method: GET/POST
 * Parameters: user_id, [type, limit, offset]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : 0;
$type = $_REQUEST['type'] ?? 'all'; // 'all', 'sent', 'received'
$limit = isset($_REQUEST['limit']) ? intval($_REQUEST['limit']) : 20;
$offset = isset($_REQUEST['offset']) ? intval($_REQUEST['offset']) : 0;

// Validate user_id
if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid user_id is required"
    ]);
    exit;
}

// Validate limit and offset
$limit = max(1, min(100, $limit)); // Limit between 1-100
$offset = max(0, $offset);

try {
    // ✅ Build query based on type
    $query = "
        SELECT 
            ct.*,
            sender.username as sender_username,
            receiver.username as receiver_username,
            r.name as room_name
        FROM coin_transactions ct
        LEFT JOIN users sender ON ct.sender_id = sender.id
        LEFT JOIN users receiver ON ct.receiver_id = receiver.id
        LEFT JOIN rooms r ON ct.room_id = r.id
        WHERE 1=1
    ";
    
    $params = [];
    $param_types = "";
    
    switch ($type) {
        case 'sent':
            $query .= " AND ct.sender_id = ?";
            $params[] = $user_id;
            $param_types .= "i";
            break;
        case 'received':
            $query .= " AND ct.receiver_id = ?";
            $params[] = $user_id;
            $param_types .= "i";
            break;
        case 'all':
        default:
            $query .= " AND (ct.sender_id = ? OR ct.receiver_id = ?)";
            $params[] = $user_id;
            $params[] = $user_id;
            $param_types .= "ii";
            break;
    }
    
    $query .= " ORDER BY ct.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= "ii";
    
    // ✅ Execute query
    $stmt = $conn->prepare($query);
    
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    $total_sent = 0;
    $total_received = 0;
    
    while ($row = $result->fetch_assoc()) {
        // Determine if user is sender or receiver
        $is_sender = ($row['sender_id'] == $user_id);
        $transaction_type = $is_sender ? 'sent' : 'received';
        
        $transaction_data = [
            "transaction_id" => $row['id'],
            "type" => $transaction_type,
            "transaction_type" => $row['transaction_type'],
            "amount" => $is_sender ? $row['gold_coins_sent'] : $row['diamond_coins_received'],
            "other_party" => $is_sender ? $row['receiver_username'] : $row['sender_username'],
            "other_party_id" => $is_sender ? $row['receiver_id'] : $row['sender_id'],
            "gold_coins_sent" => $row['gold_coins_sent'],
            "diamond_coins_received" => $row['diamond_coins_received'],
            "room_name" => $row['room_name'],
            "seat_number" => $row['seat_number'],
            "description" => $row['description'] ?? null,
            "timestamp" => $row['created_at']
        ];
        
        $transactions[] = $transaction_data;
        
        // Calculate totals
        if ($is_sender) {
            $total_sent += $row['gold_coins_sent'];
        } else {
            $total_received += $row['diamond_coins_received'];
        }
    }
    
    // ✅ Get total count for pagination
    $count_query = "
        SELECT COUNT(*) as total 
        FROM coin_transactions 
        WHERE 1=1
    ";
    
    switch ($type) {
        case 'sent':
            $count_query .= " AND sender_id = ?";
            break;
        case 'received':
            $count_query .= " AND receiver_id = ?";
            break;
        case 'all':
        default:
            $count_query .= " AND (sender_id = ? OR receiver_id = ?)";
            break;
    }
    
    $count_stmt = $conn->prepare($count_query);
    
    if ($type === 'all') {
        $count_stmt->bind_param("ii", $user_id, $user_id);
    } else {
        $count_stmt->bind_param("i", $user_id);
    }
    
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total'];
    
    echo json_encode([
        "status" => "success",
        "message" => "Transaction history retrieved successfully",
        "data" => [
            "user_id" => $user_id,
            "type" => $type,
            "total_transactions" => $total_count,
            "total_sent" => $total_sent,
            "total_received" => $total_received,
            "current_page" => floor($offset / $limit) + 1,
            "total_pages" => ceil($total_count / $limit),
            "transactions" => $transactions
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Failed to retrieve transaction history: " . $e->getMessage()
    ]);
}
?>

<!-- 
HOW TO CALL THIS API:

GET Request:
http://yourserver.com/transaction_history.php?user_id=123&type=all&limit=10&offset=0

POST Request:
POST http://yourserver.com/transaction_history.php
Content-Type: application/x-www-form-urlencoded

user_id=123&type=sent&limit=5&offset=0

RESPONSE:
{
    "status": "success",
    "message": "Transaction history retrieved successfully",
    "data": {
        "user_id": 123,
        "type": "all",
        "total_transactions": 15,
        "total_sent": "150.50",
        "total_received": "75.25",
        "current_page": 1,
        "total_pages": 2,
        "transactions": [
            {
                "transaction_id": 8,
                "type": "sent",
                "transaction_type": "user_to_user",
                "amount": "25.50",
                "other_party": "jane_smith",
                "other_party_id": 456,
                "gold_coins_sent": "25.50",
                "diamond_coins_received": "25.50",
                "room_name": "Music Room",
                "seat_number": 5,
                "timestamp": "2025-01-20 15:40:30"
            },
            ...
        ]
    }
}
-->