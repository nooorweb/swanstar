<?php
/**
 * ADMIN MERCHANT TRANSACTIONS API
 * Retrieves transaction history for a specific merchant
 * Endpoint: admin_merchant_transactions.php
 * Method: GET
 * Parameters: merchant_id, [limit, offset, type]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// ✅ Input validation
$merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : 0;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
$type = $_GET['type'] ?? 'all'; // 'all', 'sent', 'received', 'admin'

if ($merchant_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid merchant_id is required"
    ]);
    exit;
}

// Validate limit
$limit = max(1, min(100, $limit));
$offset = max(0, $offset);

try {
    // ✅ Check if merchant exists
    $merchant_check = $conn->prepare("SELECT id, username FROM users WHERE id = ?");
    $merchant_check->bind_param("i", $merchant_id);
    $merchant_check->execute();
    
    if ($merchant_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Merchant not found"
        ]);
        exit;
    }
    
    // ✅ Build query based on type
    $transactions = [];
    $total_count = 0;
    
    // Get coin transactions (user-to-user)
    if (in_array($type, ['all', 'sent', 'received'])) {
        $coin_query = "
            SELECT 
                ct.id,
                'coin_transfer' as transaction_type,
                CASE 
                    WHEN ct.sender_id = ? THEN 'sent'
                    ELSE 'received'
                END as direction,
                CASE 
                    WHEN ct.sender_id = ? THEN -ct.gold_coins_sent
                    ELSE ct.diamond_coins_received
                END as amount,
                CASE 
                    WHEN ct.sender_id = ? THEN 'gold'
                    ELSE 'diamond'
                END as currency,
                CONCAT(
                    'Coin transfer ',
                    CASE 
                        WHEN ct.sender_id = ? THEN 'to '
                        ELSE 'from '
                    END,
                    CASE 
                        WHEN ct.sender_id = ? THEN r.username
                        ELSE s.username
                    END
                ) as description,
                ct.created_at,
                'completed' as status,
                CONCAT('CT-', ct.id) as reference
            FROM coin_transactions ct
            LEFT JOIN users s ON ct.sender_id = s.id
            LEFT JOIN users r ON ct.receiver_id = r.id
            WHERE (ct.sender_id = ? OR ct.receiver_id = ?)
        ";
        
        $params = [$merchant_id, $merchant_id, $merchant_id, $merchant_id, $merchant_id, $merchant_id, $merchant_id];
        $types = "iiiiiii";
        
        if ($type === 'sent') {
            $coin_query .= " AND ct.sender_id = ?";
            $params[] = $merchant_id;
            $types .= "i";
        } elseif ($type === 'received') {
            $coin_query .= " AND ct.receiver_id = ?";
            $params[] = $merchant_id;
            $types .= "i";
        }
        
        $coin_query .= " ORDER BY ct.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";
        
        $coin_stmt = $conn->prepare($coin_query);
        $coin_stmt->bind_param($types, ...$params);
        $coin_stmt->execute();
        $coin_result = $coin_stmt->get_result();
        
        while ($row = $coin_result->fetch_assoc()) {
            $transactions[] = $row;
        }
    }
    
    // Get admin transactions
    if (in_array($type, ['all', 'admin'])) {
        $admin_query = "
            SELECT 
                act.id,
                'admin_adjustment' as transaction_type,
                'admin' as direction,
                CASE 
                    WHEN act.operation = 'deduct' THEN -act.gold_coins
                    ELSE act.gold_coins
                END as amount,
                'gold' as currency,
                CONCAT(
                    'Admin ',
                    act.operation,
                    ' - ',
                    COALESCE(act.reason, 'Balance adjustment')
                ) as description,
                act.created_at,
                'completed' as status,
                CONCAT('ADMIN-', act.id) as reference
            FROM admin_coin_transactions act
            WHERE act.user_id = ?
        ";
        
        $admin_params = [$merchant_id];
        $admin_types = "i";
        
        if ($type === 'admin') {
            // Only admin transactions
        } else {
            $admin_query .= " AND act.gold_coins > 0";
        }
        
        $admin_query .= " 
            UNION ALL
            SELECT 
                act.id,
                'admin_adjustment' as transaction_type,
                'admin' as direction,
                CASE 
                    WHEN act.operation = 'deduct' THEN -act.diamond_coins
                    ELSE act.diamond_coins
                END as amount,
                'diamond' as currency,
                CONCAT(
                    'Admin ',
                    act.operation,
                    ' - ',
                    COALESCE(act.reason, 'Balance adjustment')
                ) as description,
                act.created_at,
                'completed' as status,
                CONCAT('ADMIN-', act.id) as reference
            FROM admin_coin_transactions act
            WHERE act.user_id = ?
        ";
        
        $admin_params[] = $merchant_id;
        $admin_types .= "i";
        
        if ($type === 'admin') {
            // Only admin transactions
        } else {
            $admin_query .= " AND act.diamond_coins > 0";
        }
        
        $admin_query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $admin_params[] = $limit;
        $admin_params[] = $offset;
        $admin_types .= "ii";
        
        $admin_stmt = $conn->prepare($admin_query);
        $admin_stmt->bind_param($admin_types, ...$admin_params);
        $admin_stmt->execute();
        $admin_result = $admin_stmt->get_result();
        
        while ($row = $admin_result->fetch_assoc()) {
            $transactions[] = $row;
        }
    }
    
    // Sort all transactions by date
    usort($transactions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // Apply limit and offset
    $transactions = array_slice($transactions, $offset, $limit);
    
    echo json_encode([
        "status" => "success",
        "message" => "Merchant transactions retrieved successfully",
        "data" => [
            "merchant_id" => $merchant_id,
            "total_transactions" => count($transactions),
            "transactions" => $transactions
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>