<?php
/**
 * GOOGLE PLAY REVIEW MIDDLEWARE
 * 
 * This middleware restricts review accounts from accessing certain features:
 * - Payments
 * - Wallet deposits
 * - Admin panel
 * - Sets wallet balance to 0
 * 
 * USAGE:
 * Include this file at the top of any file that handles:
 * - Payments
 * - Wallet operations
 * - Admin panel access
 * - Balance queries
 * 
 * Example:
 * require_once 'review-middleware.php';
 * 
 * The middleware will automatically:
 * - Check if user is a review account
 * - Block restricted operations
 * - Override wallet balance to 0
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include review configuration
require_once __DIR__ . '/review-config.php';

// ============================================
// CHECK IF USER IS REVIEW ACCOUNT
// ============================================
/**
 * Check if current user is a review account
 * @return bool
 */
function isReviewAccount() {
    return isset($_SESSION['is_review']) && $_SESSION['is_review'] === true;
}

// ============================================
// BLOCK PAYMENT OPERATIONS
// ============================================
/**
 * Block payment operations for review accounts
 * Call this function in payment processing files
 */
function blockReviewPayments() {
    if (isReviewAccount()) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'Payment operations are disabled for review accounts.'
        ]);
        exit;
    }
}

// ============================================
// BLOCK WALLET DEPOSITS
// ============================================
/**
 * Block wallet deposit operations for review accounts
 * Call this function in wallet deposit files
 */
function blockReviewWalletDeposits() {
    if (isReviewAccount()) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'Wallet deposit operations are disabled for review accounts.'
        ]);
        exit;
    }
}

// ============================================
// BLOCK ADMIN PANEL ACCESS
// ============================================
/**
 * Block admin panel access for review accounts
 * Call this function in admin panel files
 */
function blockReviewAdminAccess() {
    if (isReviewAccount()) {
        http_response_code(403);
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode([
            'status' => 'error',
            'message' => 'Admin panel access is restricted for review accounts.'
        ]);
        exit;
    }
}

// ============================================
// OVERRIDE WALLET BALANCE
// ============================================
/**
 * Get wallet balance for user (overridden to 0 for review accounts)
 * Use this function instead of direct database queries for balance
 * 
 * @param mysqli $conn Database connection
 * @param int $user_id User ID
 * @param string $coin_type 'gold_coins' or 'diamond_coins'
 * @return float Balance (0 for review accounts)
 */
function getReviewSafeBalance($conn, $user_id, $coin_type = 'gold_coins') {
    // If review account, always return 0
    if (isReviewAccount()) {
        return 0.00;
    }
    
    // For normal users, query database
    $allowed_types = ['gold_coins', 'diamond_coins'];
    if (!in_array($coin_type, $allowed_types)) {
        $coin_type = 'gold_coins';
    }
    
    $stmt = $conn->prepare("SELECT {$coin_type} FROM user_coins WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return floatval($row[$coin_type] ?? 0.00);
    }
    
    return 0.00;
}

/**
 * Override balance in user data array
 * Use this to modify user data before sending to frontend
 * 
 * @param array $user_data User data array
 * @return array Modified user data with balance set to 0 for review accounts
 */
function overrideReviewBalance($user_data) {
    if (isReviewAccount()) {
        // Set all coin balances to 0
        if (isset($user_data['gold_coins'])) {
            $user_data['gold_coins'] = 0.00;
        }
        if (isset($user_data['diamond_coins'])) {
            $user_data['diamond_coins'] = 0.00;
        }
        if (isset($user_data['merchant_coins'])) {
            $user_data['merchant_coins'] = 0.00;
        }
        
        // Also check nested structures
        if (isset($user_data['wallet'])) {
            $user_data['wallet']['gold_coins'] = 0.00;
            $user_data['wallet']['diamond_coins'] = 0.00;
        }
    }
    
    return $user_data;
}

// ============================================
// AUTO-BLOCK COMMON RESTRICTED OPERATIONS
// ============================================
/**
 * Auto-block common restricted operations
 * Call this at the start of payment/wallet/admin files
 */
function applyReviewRestrictions() {
    // Get the current script name
    $script_name = basename($_SERVER['PHP_SELF']);
    
    // List of restricted file patterns
    $restricted_patterns = [
        'payment',
        'deposit',
        'withdraw',
        'wallet',
        'admin',
        'purchase',
        'buy',
        'recharge'
    ];
    
    // Check if current file matches restricted patterns
    foreach ($restricted_patterns as $pattern) {
        if (stripos($script_name, $pattern) !== false) {
            // This is a restricted operation
            if (isReviewAccount()) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'status' => 'error',
                    'message' => 'This operation is disabled for review accounts.'
                ]);
                exit;
            }
            break;
        }
    }
}

// ============================================
// HELPER: GET REVIEW ACCOUNT INFO
// ============================================
/**
 * Get review account information
 * @return array|null Review account info or null if not review account
 */
function getReviewAccountInfo() {
    if (!isReviewAccount()) {
        return null;
    }
    
    return [
        'is_review' => true,
        'email' => $_SESSION['review_email'] ?? 'unknown',
        'user_id' => $_SESSION['user_id'] ?? null,
        'role' => $_SESSION['role'] ?? 'review',
        'login_time' => $_SESSION['login_time'] ?? null
    ];
}

// ============================================
// DATABASE QUERY OVERRIDE (Optional)
// ============================================
/**
 * Override user_coins query results for review accounts
 * This can be used to intercept database queries
 * 
 * @param mysqli $conn Database connection
 * @param int $user_id User ID
 * @return array User coins data with balance set to 0 for review accounts
 */
function getReviewSafeUserCoins($conn, $user_id) {
    if (isReviewAccount()) {
        // Return zero balance for review accounts
        return [
            'user_id' => $user_id,
            'gold_coins' => 0.00,
            'diamond_coins' => 0.00,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    // For normal users, query database
    $stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    
    // Return default if no record exists
    return [
        'user_id' => $user_id,
        'gold_coins' => 0.00,
        'diamond_coins' => 0.00,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ];
}

?>
