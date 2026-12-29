<?php
header('Content-Type: application/json');
require_once 'config.php';

function payment_mgr_normalize_withdrawal_row(array $row): array
{
    foreach (['id', 'user_id', 'payment_method_id', 'bank_id', 'admin_id', 'merchant_id', 'processed_by', 'unique_user_id', 'request_id'] as $field) {
        if (!array_key_exists($field, $row)) {
            continue;
        }
        if ($row[$field] === null || $row[$field] === '') {
            $row[$field] = null;
            continue;
        }
        if (is_numeric($row[$field])) {
            $row[$field] = (int) $row[$field];
        }
    }
    foreach (['amount', 'diamond_coins', 'diamond_amount', 'coins'] as $field) {
        if (!array_key_exists($field, $row) || $row[$field] === null || $row[$field] === '') {
            continue;
        }
        if (is_numeric($row[$field])) {
            $num = (float) $row[$field];
            $row[$field] = (floor($num) == $num) ? (int) $num : $num;
        }
    }
    foreach (['user_account', 'account_number', 'account_holder_name', 'bank_name', 'payment_method_name', 'payment_month', 'payment_method', 'status', 'created_at', 'admin_notes'] as $field) {
        if (!array_key_exists($field, $row) || $row[$field] === null) {
            continue;
        }
        $row[$field] = (string) $row[$field];
    }
    return $row;
}

class PaymentManagerUser {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    // Get user's diamond coins balance
    public function getUserBalance($user_id) {
        $stmt = $this->conn->prepare("SELECT diamond_coins FROM user_coins WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return is_numeric($row['diamond_coins']) ? (float) $row['diamond_coins'] : 0;
        }
        return 0;
    }
    
    // Get available payment methods
    public function getPaymentMethods() {
        $stmt = $this->conn->prepare("SELECT id, name, account_number, description FROM payment_methods WHERE is_active = 1");
        $stmt->execute();
        $result = $stmt->get_result();
        
        $methods = [];
        while ($row = $result->fetch_assoc()) {
            if (isset($row['id']) && is_numeric($row['id'])) {
                $row['id'] = (int) $row['id'];
            }
            if (isset($row['account_number']) && $row['account_number'] !== null) {
                $row['account_number'] = (string) $row['account_number'];
            }
            $methods[] = $row;
        }
        return $methods;
    }
    
    // Get payment months (you can customize this)
    public function getPaymentMonths() {
        return [
            ['value' => 'january', 'label' => 'January'],
            ['value' => 'february', 'label' => 'February'],
            ['value' => 'march', 'label' => 'March'],
            ['value' => 'april', 'label' => 'April'],
            ['value' => 'may', 'label' => 'May'],
            ['value' => 'june', 'label' => 'June'],
            ['value' => 'july', 'label' => 'July'],
            ['value' => 'august', 'label' => 'August'],
            ['value' => 'september', 'label' => 'September'],
            ['value' => 'october', 'label' => 'October'],
            ['value' => 'november', 'label' => 'November'],
            ['value' => 'december', 'label' => 'December']
        ];
    }
    
    // Submit withdrawal request
    public function submitWithdrawalRequest($user_id, $amount, $payment_method_id, $payment_month, $user_account) {
        require_once __DIR__ . '/withdrawal_seller_credit_helper.php';

        $amount = (float) $amount;
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Valid withdrawal amount is required'];
        }

        $minCheck = withdrawal_validate_minimum($amount);
        if (!$minCheck['ok']) {
            return [
                'success' => false,
                'message' => $minCheck['message'],
                'code' => $minCheck['code'] ?? 'withdrawal_below_minimum',
                'minimum_amount' => $minCheck['min'] ?? 0,
            ];
        }

        // Check if user has sufficient balance
        $current_balance = $this->getUserBalance($user_id);
        if ($current_balance < $amount) {
            return ['success' => false, 'message' => 'Insufficient diamond coins balance'];
        }
        
        // Insert withdrawal request
        $stmt = $this->conn->prepare("
            INSERT INTO withdrawal_requests 
            (user_id, amount, payment_method_id, user_account, payment_month, status, created_at) 
            VALUES (?, ?, NULLIF(?, 0), ?, ?, 'pending', NOW())
        ");
        $stmt->bind_param("idiss", $user_id, $amount, $payment_method_id, $user_account, $payment_month);
        
        if ($stmt->execute()) {
            $deduct_stmt = $this->conn->prepare("UPDATE user_coins SET diamond_coins = diamond_coins - ?, updated_at = NOW() WHERE user_id = ?");
            if ($deduct_stmt) {
                $deduct_stmt->bind_param("di", $amount, $user_id);
                $deduct_stmt->execute();
                $deduct_stmt->close();
            }
            return ['success' => true, 'message' => 'Withdrawal request submitted successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to submit withdrawal request'];
        }
    }
    
    // Get user's withdrawal history
    public function getWithdrawalHistory($user_id) {
        $stmt = $this->conn->prepare("
            SELECT wr.*, pm.name as payment_method_name 
            FROM withdrawal_requests wr 
            LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id 
            WHERE wr.user_id = ? 
            ORDER BY wr.created_at DESC
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = payment_mgr_normalize_withdrawal_row($row);
        }
        return $history;
    }
}

// Handle API requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }
    $action = $input['action'] ?? '';
    $user_id = intval($input['user_id'] ?? 0);
    
    $paymentManager = new PaymentManagerUser($conn);
    
    switch ($action) {
        case 'get_balance':
            $balance = $paymentManager->getUserBalance($user_id);
            echo json_encode(['success' => true, 'balance' => $balance]);
            break;
            
        case 'get_payment_methods':
            $methods = $paymentManager->getPaymentMethods();
            echo json_encode(['success' => true, 'methods' => $methods]);
            break;
            
        case 'get_payment_months':
            $months = $paymentManager->getPaymentMonths();
            echo json_encode(['success' => true, 'months' => $months]);
            break;
            
        case 'submit_withdrawal':
            $amount = $input['amount'] ?? 0;
            $payment_method_id = $input['payment_method_id'] ?? 0;
            $payment_month = $input['payment_month'] ?? '';
            $user_account = $input['user_account'] ?? '';
            
            $result = $paymentManager->submitWithdrawalRequest($user_id, $amount, $payment_method_id, $payment_month, $user_account);
            echo json_encode($result);
            break;
            
        case 'get_history':
            $history = $paymentManager->getWithdrawalHistory($user_id);
            echo json_encode(['success' => true, 'history' => $history], JSON_UNESCAPED_UNICODE);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}
?>
