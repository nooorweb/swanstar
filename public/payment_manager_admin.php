<?php
header('Content-Type: application/json');
require_once 'config.php';

class PaymentManagerAdmin {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    // Get all withdrawal requests
    public function getWithdrawalRequests($status = '') {
        $sql = "
            SELECT wr.*, u.name as user_name, u.email, u.unique_user_id, pm.name as payment_method_name 
            FROM withdrawal_requests wr 
            LEFT JOIN users u ON wr.user_id = u.id 
            LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id 
        ";
        
        if (!empty($status)) {
            $sql .= " WHERE wr.status = ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("s", $status);
        } else {
            $stmt = $this->conn->prepare($sql);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $requests = [];
        while ($row = $result->fetch_assoc()) {
            $requests[] = $row;
        }
        return $requests;
    }
    
    // Approve withdrawal request
    // public function approveWithdrawalRequest($request_id, $admin_id, $payment_proof_path = '') {
    //     $this->conn->begin_transaction();
        
    //     try {
    //         // Get request details
    //         $stmt = $this->conn->prepare("
    //             SELECT user_id, amount FROM withdrawal_requests 
    //             WHERE id = ? AND status = 'pending'
    //         ");
    //         $stmt->bind_param("i", $request_id);
    //         $stmt->execute();
    //         $result = $stmt->get_result();
            
    //         if ($result->num_rows === 0) {
    //             throw new Exception("Request not found or already processed");
    //         }
            
    //         $request = $result->fetch_assoc();
    //         $user_id = $request['user_id'];
    //         $amount = $request['amount'];
            
    //         // Check user balance
    //         $balance_stmt = $this->conn->prepare("SELECT diamond_coins FROM user_coins WHERE user_id = ?");
    //         $balance_stmt->bind_param("i", $user_id);
    //         $balance_stmt->execute();
    //         $balance_result = $balance_stmt->get_result();
            
    //         if ($balance_result->num_rows === 0) {
    //             throw new Exception("User balance not found");
    //         }
            
    //         $balance = $balance_result->fetch_assoc()['diamond_coins'];
    //         if ($balance < $amount) {
    //             throw new Exception("User has insufficient balance");
    //         }
            
    //         // Deduct coins from user
    //         $update_stmt = $this->conn->prepare("
    //             UPDATE user_coins 
    //             SET diamond_coins = diamond_coins - ? 
    //             WHERE user_id = ?
    //         ");
    //         $update_stmt->bind_param("di", $amount, $user_id);
    //         $update_stmt->execute();
            
    //         // Update withdrawal request status
    //         $update_request_stmt = $this->conn->prepare("
    //             UPDATE withdrawal_requests 
    //             SET status = 'approved', processed_by = ?, processed_at = NOW(), 
    //                 payment_proof_path = ?, admin_notes = 'Request approved by admin'
    //             WHERE id = ?
    //         ");
    //         $update_request_stmt->bind_param("isi", $admin_id, $payment_proof_path, $request_id);
    //         $update_request_stmt->execute();
            
    //         // Add to withdrawal records
    //         $record_stmt = $this->conn->prepare("
    //             INSERT INTO withdrawal_records 
    //             (user_id, amount, bank_name, account_number, processed_by, created_at) 
    //             SELECT user_id, amount, pm.name, user_account, ?, NOW()
    //             FROM withdrawal_requests wr
    //             LEFT JOIN payment_methods pm ON wr.payment_method_id = pm.id
    //             WHERE wr.id = ?
    //         ");
    //         $record_stmt->bind_param("ii", $admin_id, $request_id);
    //         $record_stmt->execute();
            
    //         $this->conn->commit();
    //         return ['success' => true, 'message' => 'Withdrawal request approved successfully'];
            
    //     } catch (Exception $e) {
    //         $this->conn->rollback();
    //         return ['success' => false, 'message' => $e->getMessage()];
    //     }
    // }
    // Approve withdrawal request
    public function approveWithdrawalRequest($request_id, $admin_id, $payment_proof_path = '', $merchant_id = 0) {
        require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
        require_once __DIR__ . '/withdrawal_coin_seller_helper.php';
        require_once __DIR__ . '/coin_seller_helpers.php';
        coin_seller_ensure_schema($this->conn);
        if (function_exists('withdrawal_cs_ensure_schema')) {
            withdrawal_cs_ensure_schema($this->conn);
        }

        $this->conn->begin_transaction();

        try {
            $stmt = $this->conn->prepare("
                SELECT wr.*, u.id AS resolved_user_id
                FROM withdrawal_requests wr
                LEFT JOIN users u ON wr.user_id = u.id OR wr.user_id = u.unique_user_id
                WHERE wr.id = ? AND wr.status = 'pending'
                LIMIT 1
            ");
            $stmt->bind_param("i", $request_id);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 0) {
                throw new Exception("Request not found or already processed");
            }

            $request = $result->fetch_assoc();
            $stmt->close();

            $user_id = (int) ($request['resolved_user_id'] ?? $request['user_id'] ?? 0);
            $amount = (float) ($request['amount'] ?? 0);
            if ($user_id <= 0 || $amount <= 0) {
                throw new Exception("Invalid withdrawal request data");
            }

            $merchant_id = (int) $merchant_id;
            if ($merchant_id <= 0) {
                $merchant_id = (int) ($request['merchant_id'] ?? 0);
            }

            $update_request_stmt = $this->conn->prepare("
                UPDATE withdrawal_requests
                SET status = 'approved', processed_by = ?, processed_at = NOW(),
                    payment_proof_path = ?, admin_notes = 'Request approved by admin',
                    merchant_id = CASE WHEN ? > 0 THEN ? ELSE merchant_id END,
                    merchant_processed_at = CASE WHEN ? > 0 THEN NOW() ELSE merchant_processed_at END
                WHERE id = ? AND status = 'pending'
            ");
            $update_request_stmt->bind_param("isiiii", $admin_id, $payment_proof_path, $merchant_id, $merchant_id, $merchant_id, $request_id);
            $update_request_stmt->execute();
            if ($update_request_stmt->affected_rows <= 0) {
                $update_request_stmt->close();
                throw new Exception("Failed to approve withdrawal");
            }
            $update_request_stmt->close();

            // Safe deduct (skips if already reserved at request time)
            withdrawal_deduct_user_balance_on_approve($this->conn, $user_id, $amount);

            $seller_credit = null;
            $request['resolved_user_id'] = $user_id;
            $resolvedSellerId = withdrawal_resolve_seller_id($this->conn, $request, $merchant_id);
            if ($resolvedSellerId > 0) {
                $seller = coin_seller_fetch($this->conn, $resolvedSellerId);
                if ($seller && coin_seller_is_active($seller)) {
                    $seller_credit = withdrawal_credit_seller_on_approve(
                        $this->conn,
                        $request_id,
                        $resolvedSellerId,
                        $amount,
                        $user_id,
                        $seller
                    );
                }
            }

            if (function_exists('withdrawal_insert_history_record')) {
                withdrawal_insert_history_record($this->conn, (int) $request_id, (int) $admin_id);
            }

            $this->conn->commit();

            $response = [
                'success' => true,
                'message' => 'Withdrawal request approved successfully',
                'withdrawal_amount' => $amount,
                'expected_seller_credit' => withdrawal_seller_credit_calculate($amount),
                'seller_credit_amount' => withdrawal_seller_credit_calculate($amount),
            ];
            if (is_array($seller_credit)) {
                $response['seller_credit'] = $seller_credit;
                if (!empty($seller_credit['credit'])) {
                    $response['message'] .= '. Seller credited ' . $seller_credit['credit'] . ' coins (60%)';
                } elseif (!empty($seller_credit['already_applied'])) {
                    $response['message'] .= '. Seller credit already applied';
                }
            } elseif ($resolvedSellerId > 0) {
                $response['message'] .= '. Seller credit skipped (seller inactive/suspended)';
            }

            return $response;
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    // Reject withdrawal request
    public function rejectWithdrawalRequest($request_id, $admin_id, $admin_notes) {
        $stmt = $this->conn->prepare("
            UPDATE withdrawal_requests 
            SET status = 'rejected', processed_by = ?, processed_at = NOW(), 
                admin_notes = ?
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->bind_param("isi", $admin_id, $admin_notes, $request_id);
        
        if ($stmt->execute()) {
            return ['success' => true, 'message' => 'Withdrawal request rejected successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to reject withdrawal request'];
        }
    }
    
    // Upload payment proof
    public function uploadPaymentProof($file) {
        $upload_dir = '../uploads/payment_proofs/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_name = time() . '_' . basename($file['name']);
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            return $target_path;
        }
        return '';
    }
}
// Handle API requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. TRY TO DECODE JSON (For Reject/Get Requests)
    $input = json_decode(file_get_contents('php://input'), true);

    // 2. IF JSON IS EMPTY, USE $_POST (For Approve/File Upload Requests)
    if (!$input) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';
    // Use input admin_id, or fallback to default
    $admin_id = $input['admin_id'] ?? 1; 
    
    $paymentManager = new PaymentManagerAdmin($conn);
    
    switch ($action) {
        case 'get_requests':
            $status = $input['status'] ?? '';
            $requests = $paymentManager->getWithdrawalRequests($status);
            echo json_encode(['success' => true, 'requests' => $requests]);
            break;
            
        case 'approve_request':
            $request_id = $input['request_id'] ?? 0;
            $payment_proof_path = '';

            // 3. HANDLE FILE UPLOAD HERE
            // We check $_FILES because FormData sends files separately from $_POST
            if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
                $payment_proof_path = $paymentManager->uploadPaymentProof($_FILES['payment_proof']);
            }
            
            $result = $paymentManager->approveWithdrawalRequest($request_id, $admin_id, $payment_proof_path);
            echo json_encode($result);
            break;
            
        case 'reject_request':
            $request_id = $input['request_id'] ?? 0;
            $admin_notes = $input['admin_notes'] ?? '';
            
            $result = $paymentManager->rejectWithdrawalRequest($request_id, $admin_id, $admin_notes);
            echo json_encode($result);
            break;
            
        case 'upload_proof':
            if (isset($_FILES['payment_proof'])) {
                $proof_path = $paymentManager->uploadPaymentProof($_FILES['payment_proof']);
                if ($proof_path) {
                    echo json_encode(['success' => true, 'file_path' => $proof_path]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'File upload failed']);
                }
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}
// // Handle API requests
// if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//     $input = json_decode(file_get_contents('php://input'), true);
//     $action = $input['action'] ?? '';
//     $admin_id = $input['admin_id'] ?? 1; // Default to admin ID 1
    
//     $paymentManager = new PaymentManagerAdmin($conn);
    
//     switch ($action) {
//         case 'get_requests':
//             $status = $input['status'] ?? '';
//             $requests = $paymentManager->getWithdrawalRequests($status);
//             echo json_encode(['success' => true, 'requests' => $requests]);
//             break;
            
//         case 'approve_request':
//             $request_id = $input['request_id'] ?? 0;
//             $payment_proof_path = $input['payment_proof_path'] ?? '';
            
//             $result = $paymentManager->approveWithdrawalRequest($request_id, $admin_id, $payment_proof_path);
//             echo json_encode($result);
//             break;
            
//         case 'reject_request':
//             $request_id = $input['request_id'] ?? 0;
//             $admin_notes = $input['admin_notes'] ?? '';
            
//             $result = $paymentManager->rejectWithdrawalRequest($request_id, $admin_id, $admin_notes);
//             echo json_encode($result);
//             break;
            
//         case 'upload_proof':
//             if (isset($_FILES['payment_proof'])) {
//                 $proof_path = $paymentManager->uploadPaymentProof($_FILES['payment_proof']);
//                 if ($proof_path) {
//                     echo json_encode(['success' => true, 'file_path' => $proof_path]);
//                 } else {
//                     echo json_encode(['success' => false, 'message' => 'File upload failed']);
//                 }
//             }
//             break;
            
//         default:
//             echo json_encode(['success' => false, 'message' => 'Invalid action']);
//     }
// }
?>







































